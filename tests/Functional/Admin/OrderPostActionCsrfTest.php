<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\PaymentMethod;
use App\Entity\Shipment;
use App\Entity\User;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use App\Security\AdminActionCsrf;
use App\Service\Carrier\ColissimoClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Psr\Log\NullLogger;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Stripe;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Actions de commande (expédier, rembourser, envoyer l'e-mail de remboursement) en POST avec un
 * jeton CSRF propre à l'action et à la commande.
 *
 * Colissimo et Stripe sont remplacés par des clients HTTP simulés qui comptent les appels : un
 * refus ne doit en faire aucun. Stripe passe par le client HTTP global de la librairie
 * (ApiRequestor::setHttpClient()), remis à zéro avec la clé d'API avant et après chaque test.
 *
 * Base SQLite et dépréciation linkToCrud ignorée : voir AdminWebTestCase.
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)')]
final class OrderPostActionCsrfTest extends AdminWebTestCase
{
    private const NEW_TRACKING_NUMBER = '6A99999999999';
    private const PAYMENT_REFERENCE = 'pi_factice';

    /** @var list<string> */
    private array $colissimoRequests = [];
    /** @var list<array{string, string, mixed}> */
    private array $stripeRequests = [];
    /**
     * Deux commandes par usage, la seconde sert de « commande voisine » (jeton d'une autre entité).
     *
     * @var array{paid: array{int, int}, refunded: array{int, int}, manual: int, emailSent: int}
     */
    private array $ids;

    protected function setUp(): void
    {
        self::resetStripe();
        parent::setUp();

        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->colissimoRequests[] = $method.' '.strtok($url, '?');

            return new MockResponse(
                '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
                .'<ns2:generateLabelResponse xmlns:ns2="http://sls.ws.coliposte.fr"><return>'
                .'<messages><id>0</id><messageContent>OK</messageContent><type>SUCCESS</type></messages>'
                .'<labelV2Response><parcelNumber>'.self::NEW_TRACKING_NUMBER.'</parcelNumber><label>JVBERi0xLjQK</label></labelV2Response>'
                .'</return></ns2:generateLabelResponse></soap:Body></soap:Envelope>',
                ['response_headers' => ['content-type' => 'text/xml; charset=utf-8']],
            );
        });
        self::getContainer()->set(
            ColissimoClient::class,
            new ColissimoClient($httpClient, new NullLogger(), new ArrayAdapter(), 'test', 'test', 'Ziyada'),
        );

        $stripeRequests = &$this->stripeRequests;
        ApiRequestor::setHttpClient(new class($stripeRequests) implements ClientInterface {
            /** @param list<array{string, string, mixed}> $requests */
            public function __construct(private array &$requests)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->requests[] = [strtoupper($method), $absUrl, $params];

                return [(string) json_encode([
                    'id' => 're_factice',
                    'object' => 'refund',
                    'status' => 'succeeded',
                    'payment_intent' => \is_array($params) ? ($params['payment_intent'] ?? null) : null,
                ]), 200, []];
            }
        });

        // Clé de test lue en base hors production (PaymentConfigResolver) : valeur manifestement factice.
        $this->em->persist((new PaymentMethod())->setName('stripe')->setDescription('Stripe')->setTestPrivateApiKey('cle-factice'));

        $customer = $this->createUser('ROLE_USER');
        $this->ids = [
            'paid' => [$this->createPaidColissimoOrder($customer), $this->createPaidColissimoOrder($customer)],
            'refunded' => [$this->createRefundedOrder($customer, false), $this->createRefundedOrder($customer, false)],
            'manual' => $this->createPaidManualOrder($customer),
            'emailSent' => $this->createRefundedOrder($customer, true),
        ];
    }

    protected function tearDown(): void
    {
        self::resetStripe();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function orderActions(): iterable
    {
        // [action, autre action de commande]
        yield 'shipOrder' => ['shipOrder', 'processRefund'];
        yield 'processRefund' => ['processRefund', 'shipOrder'];
        yield 'sendRefundEmail' => ['sendRefundEmail', 'processRefund'];
    }

    /**
     * Jeton absent, vide, en tableau, quelconque, passé dans l'URL (nouveau et ancien paramètre),
     * ancien jeton partagé, ou valide pour une autre action ou une autre commande : 403, sans
     * écriture en base, sans message en file ni appel à Colissimo ou Stripe.
     */
    #[DataProvider('orderActions')]
    public function testInvalidTokenIsDeniedWithoutAnyWrite(string $action, string $siblingAction): void
    {
        [$orderId, $otherOrderId] = 'sendRefundEmail' === $action ? $this->ids['refunded'] : $this->ids['paid'];
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $actionUrl = $this->url(OrderCrudController::class, $action, $orderId);

        $validToken = $this->tokenFromDetailPage($action, $orderId);
        $otherOrderToken = $this->tokenFromDetailPage($action, $otherOrderId);
        $otherActionToken = $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, $siblingAction, $orderId));
        $sharedToken = $this->sessionCsrfToken('admin_order_action');
        $before = $this->snapshot();

        $cases = [
            'sans jeton' => [$actionUrl, []],
            'jeton vide' => [$actionUrl, ['_token' => '']],
            'jeton en tableau' => [$actionUrl, ['_token' => ['x']]],
            'jeton quelconque' => [$actionUrl, ['_token' => 'jeton-invalide']],
            'jeton valide dans l\'URL' => [self::withQuery($actionUrl, ['_token' => $validToken]), []],
            'jeton valide dans l\'URL, ancien paramètre' => [self::withQuery($actionUrl, ['token' => $validToken]), []],
            'ancien jeton partagé dans l\'URL' => [self::withQuery($actionUrl, ['token' => $sharedToken]), []],
            'ancien jeton partagé' => [$actionUrl, ['_token' => $sharedToken]],
            'jeton d\'une autre action' => [$actionUrl, ['_token' => $otherActionToken]],
            'jeton d\'une autre commande' => [$actionUrl, ['_token' => $otherOrderToken]],
        ];
        foreach ($cases as $case => [$url, $body]) {
            $this->client->request('POST', $url, $body);

            self::assertResponseStatusCodeSame(403, sprintf('%s, %s.', $action, $case));
            self::assertFalse($this->client->getResponse()->headers->has('Location'), sprintf('%s, %s : pas de redirection.', $action, $case));
            self::assertSame($before, $this->snapshot(), sprintf('%s, %s : base et file inchangées.', $action, $case));
            self::assertSame([], $this->colissimoRequests, sprintf('%s, %s : aucun appel à Colissimo.', $action, $case));
            self::assertSame([], $this->stripeRequests, sprintf('%s, %s : aucun appel à Stripe.', $action, $case));
        }
    }

    /**
     * GET refusé (405), y compris avec un jeton valide dans l'URL.
     */
    #[DataProvider('orderActions')]
    public function testGetIsRejected(string $action, string $siblingAction): void
    {
        $orderId = 'sendRefundEmail' === $action ? $this->ids['refunded'][0] : $this->ids['paid'][0];
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $token = $this->tokenFromDetailPage($action, $orderId);
        $before = $this->snapshot();

        $url = $this->url(OrderCrudController::class, $action, $orderId);
        foreach (['_token', 'token'] as $parameter) {
            $this->client->request('GET', self::withQuery($url, [$parameter => $token]));

            self::assertResponseStatusCodeSame(405);
            self::assertSame($before, $this->snapshot());
            self::assertSame([], $this->colissimoRequests);
            self::assertSame([], $this->stripeRequests);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function adminOnlyActions(): iterable
    {
        yield 'processRefund' => ['processRefund', 'refunded'];
        yield 'sendRefundEmail' => ['sendRefundEmail', 'paid'];
    }

    /**
     * Un opérateur est refusé (403) sur le remboursement et l'e-mail de remboursement, même avec un
     * jeton valide pour cette action et cette commande dans sa propre session : le rôle est
     * contrôlé avant le jeton.
     */
    #[DataProvider('adminOnlyActions')]
    public function testOperatorIsDeniedAdminActionsEvenWithAValidToken(string $action, string $unused): void
    {
        $orderId = 'sendRefundEmail' === $action ? $this->ids['refunded'][0] : $this->ids['paid'][0];
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));
        $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
        self::assertResponseIsSuccessful();
        $token = $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, $action, $orderId));
        $before = $this->snapshot();

        $this->client->request('POST', $this->url(OrderCrudController::class, $action, $orderId), ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->client->getResponse()->headers->has('Location'));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->stripeRequests);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shippingRoles(): iterable
    {
        yield 'ROLE_ADMIN' => ['ROLE_ADMIN'];
        yield 'ROLE_OPERATOR' => ['ROLE_OPERATOR'];
    }

    /**
     * Transporteur manuel : expédition « À renseigner » de 500 g, commande expédiée, aucun appel
     * HTTP ; redirection vers la fiche, sans jeton.
     */
    #[DataProvider('shippingRoles')]
    public function testShipOrderWithAManualCarrier(string $role): void
    {
        $orderId = $this->ids['manual'];
        $this->client->loginUser($this->createUser($role));
        $token = $this->tokenFromDetailPage('shipOrder', $orderId);

        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Expedie, $order->getFulfillmentStatus());
        self::assertCount(1, $order->getShipments());
        $shipment = $order->getShipments()->first();
        self::assertInstanceOf(Shipment::class, $shipment);
        self::assertSame('À renseigner', $shipment->getTrackingNumber());
        self::assertSame(500, $shipment->getWeightGrams());
        self::assertSame([], $this->colissimoRequests);
        $this->assertFlashAfterRedirect('.alert-success', sprintf('Commande #%d marquée comme expédiée.', $orderId));
    }

    /**
     * Colissimo : un appel de création d'étiquette (500 g), expédition avec le numéro de suivi
     * reçu, commande expédiée.
     */
    public function testShipOrderWithColissimoCreatesALabel(): void
    {
        $orderId = $this->ids['paid'][0];
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $token = $this->tokenFromDetailPage('shipOrder', $orderId);

        $this->client->request('POST', $this->url(OrderCrudController::class, 'shipOrder', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertSame(['POST https://ws.colissimo.fr/sls-ws/SlsServiceWS'], $this->colissimoRequests);
        $order = $this->reloadOrder($orderId);
        self::assertSame(FulfillmentStatus::Expedie, $order->getFulfillmentStatus());
        $shipment = $order->getShipments()->first();
        self::assertInstanceOf(Shipment::class, $shipment);
        self::assertSame(self::NEW_TRACKING_NUMBER, $shipment->getTrackingNumber());
        self::assertSame(500, $shipment->getWeightGrams());
        self::assertSame([], $this->stripeRequests);
    }

    /**
     * Un remboursement Stripe du PaymentIntent de la commande, commande remboursée et annulée.
     */
    public function testAdminRefundsAnOrderThroughStripe(): void
    {
        $orderId = $this->ids['paid'][0];
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $token = $this->tokenFromDetailPage('processRefund', $orderId);

        $this->client->request('POST', $this->url(OrderCrudController::class, 'processRefund', $orderId), ['_token' => $token]);

        $this->assertRedirectsToTheDetailPage($orderId);
        self::assertCount(1, $this->stripeRequests);
        [$method, $url, $params] = $this->stripeRequests[0];
        self::assertSame(['POST', 'https://api.stripe.com/v1/refunds'], [$method, $url]);
        self::assertIsArray($params);
        self::assertSame(self::PAYMENT_REFERENCE, $params['payment_intent'] ?? null);
        $order = $this->reloadOrder($orderId);
        self::assertSame(PaymentStatus::Rembourse, $order->getPaymentStatus());
        self::assertSame(FulfillmentStatus::Annule, $order->getFulfillmentStatus());
        self::assertSame([], $this->colissimoRequests);
        $this->assertFlashAfterRedirect('.alert-success', sprintf('Commande #%d remboursée avec succès.', $orderId));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function orderPages(): iterable
    {
        foreach (['index', 'detail'] as $page) {
            foreach (['ROLE_ADMIN', 'ROLE_OPERATOR'] as $role) {
                yield $page.' '.$role => [$page, $role];
            }
        }
    }

    /**
     * Liste et fiches : chaque bouton d'action est un formulaire POST avec son jeton dans un champ
     * caché, aucun lien vers les actions, aucun jeton dans une URL de la page. Les boutons réservés
     * aux administrateurs n'apparaissent pas pour un opérateur. « Email remboursement envoyé ✓ »
     * est un simple indicateur (ni lien, ni formulaire, ni bouton) affiché seulement quand l'e-mail
     * est parti.
     */
    #[DataProvider('orderPages')]
    public function testButtonsAreFormsWithAHiddenToken(string $page, string $role): void
    {
        $this->client->loginUser($this->createUser($role));
        $isAdmin = 'ROLE_ADMIN' === $role;
        $expected = [
            // commande => actions affichées
            $this->ids['paid'][0] => $isAdmin ? ['shipOrder', 'processRefund'] : ['shipOrder'],
            $this->ids['manual'] => $isAdmin ? ['shipOrder', 'processRefund'] : ['shipOrder'],
            $this->ids['refunded'][0] => $isAdmin ? ['sendRefundEmail'] : [],
            $this->ids['emailSent'] => [],
        ];

        if ('index' === $page) {
            $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'index'));
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsStringIgnoringCase('token=', (string) $this->client->getResponse()->getContent());
            $this->assertOrderButtons($crawler, $expected, $isAdmin);

            return;
        }

        foreach ($expected as $orderId => $shown) {
            $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsStringIgnoringCase('token=', (string) $this->client->getResponse()->getContent());
            $this->assertOrderButtons($crawler, [$orderId => $shown], $isAdmin);
        }
    }

    /**
     * @param array<int, list<string>> $expected actions affichées par commande
     */
    private function assertOrderButtons(Crawler $crawler, array $expected, bool $isAdmin): void
    {
        foreach ($expected as $orderId => $shown) {
            foreach (['shipOrder', 'processRefund', 'sendRefundEmail'] as $action) {
                $actionUrl = $this->url(OrderCrudController::class, $action, $orderId);
                $form = $crawler->filter(sprintf('form[method="post"][action="%s"]', $actionUrl));
                $label = sprintf('« %s » pour la commande %d', $action, $orderId);
                self::assertCount(\in_array($action, $shown, true) ? 1 : 0, $form, 'Formulaire POST '.$label);
                self::assertCount(0, $crawler->filter(sprintf('[href*="%s"]', (string) parse_url($actionUrl, \PHP_URL_PATH))), 'Lien '.$label);
                if (0 === $form->count()) {
                    continue;
                }

                self::assertNotSame('', (string) $form->filter('input[type="hidden"][name="_token"]')->attr('value'));
                $button = $form->filter('button[type="submit"]');
                self::assertCount(1, $button);
                $confirmation = match ($action) {
                    'processRefund' => ['Rembourser intégralement cette commande via Stripe ?', 'Rembourser'],
                    'sendRefundEmail' => ['Envoyer un email de confirmation de remboursement au client ?', 'Envoyer'],
                    'shipOrder' => null,
                };
                self::assertNull($button->attr('onclick'), 'Pas de confirm() JS '.$label);
                if (null === $confirmation) {
                    self::assertNull($button->attr('data-action-confirmation'), 'Pas de confirmation '.$label);
                } else {
                    self::assertSame('true', $button->attr('data-action-confirmation'));
                    self::assertSame($confirmation, [$button->attr('data-action-confirmation-message'), $button->attr('data-action-confirmation-button')]);
                }
            }
        }

        // Indicateur « envoyé ✓ » : uniquement pour la commande dont l'e-mail est parti, et pour un administrateur.
        $indicator = $crawler->filter('.action-refundEmailSent');
        $sentShown = $isAdmin && \array_key_exists($this->ids['emailSent'], $expected);
        self::assertCount($sentShown ? 1 : 0, $indicator, 'Indicateur « envoyé ✓ ».');
        if ($sentShown) {
            self::assertSame('span', $indicator->nodeName());
            self::assertNull($indicator->attr('href'));
            self::assertSame('true', $indicator->attr('aria-disabled'));
            self::assertStringContainsString('Email remboursement envoyé ✓', $indicator->text());
            self::assertCount(0, $indicator->ancestors()->reduce(static fn (Crawler $node): bool => 'form' === $node->nodeName()), 'Hors de tout formulaire.');
            self::assertCount(0, $indicator->filter('a, button, form'));
        }
    }

    private function assertRedirectsToTheDetailPage(int $orderId): void
    {
        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame($this->url(OrderCrudController::class, 'detail', $orderId), $location);
        self::assertStringNotContainsStringIgnoringCase('token', $location);
    }

    private function assertFlashAfterRedirect(string $selector, string $message): void
    {
        $this->client->followRedirect();
        self::assertSame('GET', $this->client->getRequest()->getMethod());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains($selector, $message);
    }

    /**
     * Jeton lu dans le formulaire de l'action sur la fiche de la commande, comme le navigateur l'enverrait.
     */
    private function tokenFromDetailPage(string $action, int $orderId): string
    {
        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
        self::assertResponseIsSuccessful();

        $input = $crawler->filter(sprintf('form[method="post"][action="%s"] input[name="_token"]', $this->url(OrderCrudController::class, $action, $orderId)));
        self::assertCount(1, $input, sprintf('Formulaire « %s » sur la fiche %d.', $action, $orderId));
        $token = (string) $input->attr('value');
        self::assertNotSame('', $token);

        return $token;
    }

    /**
     * État en base de tout ce que les 3 actions peuvent écrire, et messages en file.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        $this->em->clear();
        $state = [
            'shipments' => $this->em->getRepository(Shipment::class)->count([]),
            'queuedMessages' => $this->queuedMessageCount(),
        ];
        foreach ($this->em->getRepository(Order::class)->findBy([], ['id' => 'ASC']) as $order) {
            $state['order '.$order->getId()] = [
                $order->getPaymentStatus(),
                $order->getFulfillmentStatus(),
                $order->isRefundEmailSent(),
            ];
        }

        return $state;
    }

    private function queuedMessageCount(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(MessageCountAwareInterface::class, $transport);

        return $transport->getMessageCount();
    }

    private function reloadOrder(int $id): Order
    {
        $this->em->clear();
        $order = $this->em->find(Order::class, $id);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    /**
     * @param array<string, string> $query
     */
    private static function withQuery(string $url, array $query): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query);
    }

    /** Client HTTP et clé d'API de Stripe : état statique global de la librairie. */
    private static function resetStripe(): void
    {
        ApiRequestor::setHttpClient(null);
        Stripe::setApiKey(null);
    }

    /** Commande payée, en préparation, livrée par Colissimo : « Expédier » et « Rembourser » s'affichent. */
    private function createPaidColissimoOrder(User $customer): int
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);

        return $this->persistOrder((new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris")
            ->setPaymentReference(self::PAYMENT_REFERENCE)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation), $carrier);
    }

    /** Commande payée, en préparation, transporteur manuel. */
    private function createPaidManualOrder(User $customer): int
    {
        $carrier = (new Carrier())->setName('Transporteur de test')->setPrice(490);

        return $this->persistOrder((new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setPaymentReference(self::PAYMENT_REFERENCE)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation), $carrier);
    }

    private function createRefundedOrder(User $customer, bool $emailSent): int
    {
        $order = (new Order())
            ->setUser($customer)
            ->setPaymentStatus(PaymentStatus::Rembourse)
            ->setFulfillmentStatus(FulfillmentStatus::Annule);
        if ($emailSent) {
            $order->markRefundEmailSent();
        }

        return $this->persistOrder($order);
    }

    private function persistOrder(Order $order, ?Carrier $carrier = null): int
    {
        if (null !== $carrier) {
            $this->em->persist($carrier);
        }
        $this->em->persist($order);
        $this->em->flush();

        return (int) $order->getId();
    }
}
