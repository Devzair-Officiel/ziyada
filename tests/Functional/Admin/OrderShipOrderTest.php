<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\Shipment;
use App\Entity\User;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use App\Security\AdminActionCsrf;
use App\Service\Carrier\ColissimoClient;
use App\Service\Carrier\ColissimoTrackingService;
use App\Service\Carrier\ShipmentService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Garde-fous serveur de l'action « Expédier » (OrderCrudController::shipOrder).
 *
 * - Seule une commande expédiable (Order::isShippable(), aussi utilisé par le bouton) est
 *   expédiée : sinon 302 vers la fiche avec un message, sans écriture, message en file ni appel
 *   à Colissimo.
 * - Transporteur Colissimo : jamais « expédiée » sans étiquette. Un clic après un échec retente la
 *   création ; une étiquette existante n'est jamais recréée.
 *
 * Colissimo est simulé (MockHttpClient) : chaque appel consomme la réponse suivante de
 * $colissimoOutcomes, succès par défaut. Base SQLite et dépréciation linkToCrud : voir AdminWebTestCase.
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)')]
final class OrderShipOrderTest extends AdminWebTestCase
{
    use OrderAdminTestTrait;

    /**
     * Résultat attendu de Order::isShippable() pour chaque combinaison (transporteur renseigné).
     * Un cas d'enum ajouté doit être déclaré ici : testExpectedTableCoversEveryEnumCase échoue sinon.
     */
    private const SHIPPABLE = [
        'pending' => ['draft' => false, 'preparing' => false, 'shipped' => false, 'delivered' => false, 'cancelled' => false],
        'paid' => ['draft' => true, 'preparing' => true, 'shipped' => false, 'delivered' => false, 'cancelled' => false],
        'refunded' => ['draft' => false, 'preparing' => false, 'shipped' => false, 'delivered' => false, 'cancelled' => false],
        'failed' => ['draft' => false, 'preparing' => false, 'shipped' => false, 'delivered' => false, 'cancelled' => false],
        'disputed' => ['draft' => false, 'preparing' => false, 'shipped' => false, 'delivered' => false, 'cancelled' => false],
    ];

    private const SOAP_URL = 'POST https://ws.colissimo.fr/sls-ws/SlsServiceWS';

    /** @var list<string> réponses à venir : 'label' (succès), 'soapError' ou 'unreachable' */
    private array $colissimoOutcomes = [];
    /** @var list<string> */
    private array $colissimoRequests = [];
    private ColissimoClient $colissimoClient;

    protected function setUp(): void
    {
        parent::setUp();

        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->colissimoRequests[] = $method.' '.strtok($url, '?');

            return match (array_shift($this->colissimoOutcomes) ?? 'label') {
                'label' => self::colissimoLabelResponse(),
                'soapError' => new MockResponse(
                    '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
                    .'<ns2:generateLabelResponse xmlns:ns2="http://sls.ws.coliposte.fr"><return>'
                    .'<messages><id>30000</id><messageContent>Erreur factice</messageContent><type>ERROR</type></messages>'
                    .'</return></ns2:generateLabelResponse></soap:Body></soap:Envelope>',
                    ['response_headers' => ['content-type' => 'text/xml; charset=utf-8']],
                ),
                'unreachable' => new MockResponse('', ['error' => 'hôte injoignable (simulé)']),
            };
        });
        $this->colissimoClient = new ColissimoClient($httpClient, new NullLogger(), new ArrayAdapter(), 'test', 'test', 'Ziyada');
        self::getContainer()->set(ColissimoClient::class, $this->colissimoClient);
    }

    public function testExpectedTableCoversEveryEnumCase(): void
    {
        $payments = array_map(static fn (PaymentStatus $status): string => $status->value, PaymentStatus::cases());
        $fulfillments = array_map(static fn (FulfillmentStatus $status): string => $status->value, FulfillmentStatus::cases());

        self::assertSame($payments, array_keys(self::SHIPPABLE));
        foreach (self::SHIPPABLE as $payment => $row) {
            self::assertSame($fulfillments, array_keys($row), 'Paiement '.$payment);
        }
    }

    /**
     * @return iterable<string, array{PaymentStatus, FulfillmentStatus}>
     */
    public static function statusCombinations(): iterable
    {
        foreach (PaymentStatus::cases() as $payment) {
            foreach (FulfillmentStatus::cases() as $fulfillment) {
                yield $payment->label().' / '.$fulfillment->label() => [$payment, $fulfillment];
            }
        }
    }

    /**
     * Source unique du bouton et du contrôle serveur : Order::isShippable() suit le tableau attendu.
     */
    #[DataProvider('statusCombinations')]
    public function testIsShippableMatchesTheExpectedTable(PaymentStatus $payment, FulfillmentStatus $fulfillment): void
    {
        $shippable = self::SHIPPABLE[$payment->value][$fulfillment->value] ?? null;
        self::assertNotNull($shippable, sprintf('Combinaison %s / %s absente du tableau attendu.', $payment->value, $fulfillment->value));
        $order = static fn (?Carrier $carrier): Order => (new Order())
            ->setPaymentStatus($payment)
            ->setFulfillmentStatus($fulfillment)
            ->setCarrier($carrier);

        self::assertSame($shippable, $order(new Carrier())->isShippable());
        self::assertFalse($order(null)->isShippable(), 'Sans transporteur.');
    }

    /**
     * Les 25 combinaisons de statuts (transporteur Colissimo) : bouton affiché et POST accepté
     * exactement pour les commandes expédiables ; sinon 302 vers la fiche, message de refus, aucune
     * expédition, statuts inchangés, aucun message en file ni appel à Colissimo.
     */
    #[DataProvider('statusCombinations')]
    public function testOnlyShippableOrdersAreShipped(PaymentStatus $payment, FulfillmentStatus $fulfillment): void
    {
        $shippable = self::SHIPPABLE[$payment->value][$fulfillment->value] ?? null;
        self::assertNotNull($shippable, sprintf('Combinaison %s / %s absente du tableau attendu.', $payment->value, $fulfillment->value));

        $orderId = $this->createColissimoOrder($this->createUser('ROLE_USER'), $payment, $fulfillment);
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter(sprintf('form[method="post"][action="%s"]', $this->url(OrderCrudController::class, 'shipOrder', $orderId)));
        self::assertCount($shippable ? 1 : 0, $form, 'Bouton « Expédier » sur la fiche.');
        $token = $shippable
            ? $this->tokenFromDetailPage('shipOrder', $orderId)
            : $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, 'shipOrder', $orderId));
        $before = $this->snapshot();

        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        if (!$shippable) {
            self::assertSame($before, $this->snapshot());
            self::assertSame([], $this->colissimoRequests);
            $this->assertFlashAfterRedirect('.alert-danger', self::refusal($orderId, $payment, $fulfillment));

            return;
        }

        self::assertSame([self::SOAP_URL], $this->colissimoRequests);
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Expedie, $order->getFulfillmentStatus());
        self::assertCount(1, $order->getShipments());
        self::assertSame(self::NEW_TRACKING_NUMBER, $order->getShipments()->first()?->getTrackingNumber());
        self::assertSame(1, $this->queuedMessageCount());
        $this->assertFlashAfterRedirect('.alert-success', sprintf('Commande #%d marquée comme expédiée.', $orderId));
    }

    /**
     * Commande payée en préparation sans transporteur : pas de bouton, refus sans écriture.
     */
    public function testOrderWithoutCarrierIsNotShipped(): void
    {
        $orderId = $this->persistOrder((new Order())
            ->setUser($this->createUser('ROLE_USER'))
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation));
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
        self::assertCount(0, $crawler->filter(sprintf('form[action="%s"]', $this->url(OrderCrudController::class, 'shipOrder', $orderId))));
        $token = $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, 'shipOrder', $orderId));
        $before = $this->snapshot();

        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->colissimoRequests);
        $this->assertFlashAfterRedirect('.alert-danger', sprintf(
            'Expédition refusée pour la commande #%d : seule une commande au paiement « Payé », en « Brouillon » ou « Préparation » et avec un transporteur peut être expédiée. Statut actuel : paiement « Payé », préparation « Préparation », sans transporteur.',
            $orderId,
        ));
    }

    /**
     * Le rôle ne change rien au contrôle du statut : un opérateur expédie une commande expédiable
     * et se voit refuser une commande en attente de paiement.
     */
    public function testOperatorIsSubjectToTheSameStatusCheck(): void
    {
        $customer = $this->createUser('ROLE_USER');
        $shippableId = $this->createColissimoOrder($customer, PaymentStatus::Paye, FulfillmentStatus::Preparation);
        $pendingId = $this->createColissimoOrder($customer, PaymentStatus::Attente, FulfillmentStatus::Preparation);
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));

        $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $pendingId));
        self::assertResponseIsSuccessful();
        $token = $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, 'shipOrder', $pendingId));
        $before = $this->snapshot();
        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $pendingId), ['_token' => $token]);
        $this->assertRedirectsToTheDetailPage($pendingId);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->colissimoRequests);
        $this->assertFlashAfterRedirect('.alert-danger', self::refusal($pendingId, PaymentStatus::Attente, FulfillmentStatus::Preparation));

        $token = $this->tokenFromDetailPage('shipOrder', $shippableId);
        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $shippableId), ['_token' => $token]);
        $this->assertRedirectsToTheDetailPage($shippableId);
        self::assertSame(FulfillmentStatus::Expedie, $this->reloadOrder($shippableId)->getFulfillmentStatus());
        self::assertSame([self::SOAP_URL], $this->colissimoRequests);
        self::assertSame(1, $this->queuedMessageCount());
    }

    /**
     * Sonde D : deux échecs Colissimo (erreur de l'API, hôte injoignable) laissent la commande en
     * préparation, sans numéro de suivi ni message en file, chaque clic retentant la création ; les
     * tentatives échouées restent consultables. Le troisième clic réussit : commande expédiée avec
     * le numéro de suivi reçu et un message en file. Un clic de plus est refusé sans appel.
     */
    public function testRetryAfterColissimoFailuresUntilALabelIsCreated(): void
    {
        $orderId = $this->createPaidColissimoOrder($this->createUser('ROLE_USER'));
        $this->colissimoOutcomes = ['soapError', 'unreachable', 'label'];
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $failures = [
            'Erreur lors de l\'expédition : Colissimo error 30000: Erreur factice',
            'Erreur lors de l\'expédition : Colissimo API unreachable: ',
        ];

        foreach ($failures as $attempt => $message) {
            $token = $this->tokenFromDetailPage('shipOrder', $orderId);
            $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

            $this->assertRedirectsToTheDetailPage($orderId);
            self::assertCount($attempt + 1, $this->colissimoRequests, 'Chaque clic retente la création de l\'étiquette.');
            $order = $this->reloadOrder($orderId);
            self::assertSame(FulfillmentStatus::Preparation, $order->getFulfillmentStatus());
            self::assertCount($attempt + 1, $order->getShipments());
            foreach ($order->getShipments() as $shipment) {
                self::assertNull($shipment->getTrackingNumber());
                self::assertNull($shipment->getLabelUrl());
                self::assertNull($shipment->getShippedAt());
                self::assertNotNull($shipment->getErrorMessage(), 'Tentative échouée conservée avec son erreur.');
            }
            self::assertSame(0, $this->queuedMessageCount());
            $this->assertFlashAfterRedirect('.alert-danger', $message);
        }

        $token = $this->tokenFromDetailPage('shipOrder', $orderId);
        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertSame(array_fill(0, 3, self::SOAP_URL), $this->colissimoRequests);
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Expedie, $order->getFulfillmentStatus());
        self::assertCount(3, $order->getShipments());
        $labelled = $order->getShipments()->filter(static fn (Shipment $shipment): bool => null !== $shipment->getLabelUrl());
        self::assertCount(1, $labelled);
        self::assertSame(self::NEW_TRACKING_NUMBER, $labelled->first()?->getTrackingNumber());
        self::assertNull($labelled->first()?->getErrorMessage());
        self::assertSame(1, $this->queuedMessageCount());
        $this->assertFlashAfterRedirect('.alert-success', sprintf('Commande #%d marquée comme expédiée.', $orderId));

        // Commande expédiée : un POST de plus (jeton encore valide en session) est refusé.
        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);
        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertCount(3, $this->colissimoRequests);
        self::assertCount(3, $this->reloadOrder($orderId)->getShipments());
        self::assertSame(1, $this->queuedMessageCount());
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function existingLabels(): iterable
    {
        yield 'étiquette créée' => [false];
        yield 'étiquette dont la dernière synchronisation du suivi a échoué' => [true];
    }

    /**
     * Étiquette déjà créée par un vrai succès (ShipmentService::createLabel, Colissimo simulé), la
     * commande restant en préparation : l'expédition la réutilise, sans appel à Colissimo ni
     * deuxième étiquette, y compris quand la synchronisation du suivi a écrit son erreur dans
     * errorMessage (ColissimoTrackingService::syncShipment).
     */
    #[DataProvider('existingLabels')]
    public function testExistingLabelIsNotCreatedAgain(bool $failedTrackingSync): void
    {
        $orderId = $this->createPaidColissimoOrder($this->createUser('ROLE_USER'));
        $shipment = (new ShipmentService($this->colissimoClient, $this->em, new NullLogger()))
            ->createLabel($this->reloadOrder($orderId), 500);
        self::assertSame(self::NEW_TRACKING_NUMBER, $shipment->getTrackingNumber());
        self::assertNotNull($shipment->getLabelUrl());
        if ($failedTrackingSync) {
            $this->colissimoOutcomes = ['unreachable'];
            /** @var MessageBusInterface $bus */
            $bus = self::getContainer()->get(MessageBusInterface::class);
            (new ColissimoTrackingService($this->colissimoClient, $this->em, new NullLogger(), $bus))->syncShipment($shipment);
            self::assertNotNull($shipment->getErrorMessage());
        }
        $callsBefore = \count($this->colissimoRequests);
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Preparation, $order->getFulfillmentStatus());
        self::assertCount(1, $order->getShipments());

        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $token = $this->tokenFromDetailPage('shipOrder', $orderId);
        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertCount($callsBefore, $this->colissimoRequests, 'Aucun appel à Colissimo.');
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Expedie, $order->getFulfillmentStatus());
        self::assertCount(1, $order->getShipments(), 'Une seule étiquette.');
        self::assertSame(self::NEW_TRACKING_NUMBER, $order->getShipments()->first()?->getTrackingNumber());
        self::assertSame(1, $this->queuedMessageCount());
        $this->assertFlashAfterRedirect('.alert-success', sprintf('Commande #%d marquée comme expédiée.', $orderId));
    }

    private static function refusal(int $orderId, PaymentStatus $payment, FulfillmentStatus $fulfillment): string
    {
        return sprintf(
            'Expédition refusée pour la commande #%d : seule une commande au paiement « Payé », en « Brouillon » ou « Préparation » et avec un transporteur peut être expédiée. Statut actuel : paiement « %s », préparation « %s ».',
            $orderId,
            $payment->label(),
            $fulfillment->label(),
        );
    }

    private function createColissimoOrder(User $customer, PaymentStatus $payment, FulfillmentStatus $fulfillment): int
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);

        return $this->persistOrder((new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris")
            ->setPaymentReference(self::PAYMENT_REFERENCE)
            ->setPaymentStatus($payment)
            ->setFulfillmentStatus($fulfillment), $carrier);
    }
}
