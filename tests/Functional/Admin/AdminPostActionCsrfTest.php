<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ReviewCrudController;
use App\Controller\Admin\ShipmentCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\Shipment;
use App\Entity\ShipmentStatus;
use App\Entity\User;
use App\Enum\CarrierType;
use App\Enum\ReviewStatus;
use App\Service\Carrier\ColissimoClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Actions personnalisées de l'admin en POST avec un jeton CSRF propre à l'action et à l'entité
 * (approuver ou rejeter un avis, créer une étiquette, synchroniser le suivi).
 *
 * Colissimo est remplacé par un client HTTP simulé qui compte les appels : un refus ne doit en
 * faire aucun, une action valide exactement un.
 *
 * Base SQLite et dépréciation linkToCrud ignorée : voir AdminWebTestCase. La fiche d'une expédition
 * utilise aussi FormField::addPanel() (dépréciation suivie dans docs/PLAN.md, EasyAdmin 5).
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)|FormField::addPanel\\(\\)')]
final class AdminPostActionCsrfTest extends AdminWebTestCase
{
    private const TRACKING_NUMBER = '6A00000000001';
    private const NEW_TRACKING_NUMBER = '6A99999999999';

    /** @var list<string> */
    private array $colissimoRequests = [];
    /** @var array{review: array{int, int}, shipment: array{int, int}} */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->colissimoRequests[] = $method.' '.strtok($url, '?');

            return str_contains($url, '/tracking-cxf/')
                ? new MockResponse((string) json_encode([
                    'errorCode' => '000',
                    'shipment' => [
                        'statusCode' => 'PCHCFM',
                        'status' => 'Colis pris en charge',
                        'eventDetailList' => [
                            ['code' => 'PCHCFM', 'label' => 'Colis pris en charge', 'date' => '2026-11-30T10:00:00+01:00', 'site' => 'Paris'],
                        ],
                    ],
                ]), ['response_headers' => ['content-type' => 'application/json']])
                : new MockResponse(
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

        $customer = $this->createUser('ROLE_USER');
        $this->ids = [
            'review' => [$this->createPendingReview($customer, 'a'), $this->createPendingReview($customer, 'b')],
            'shipment' => [$this->createColissimoShipment($customer), $this->createColissimoShipment($customer)],
        ];
    }

    /**
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function postActions(): iterable
    {
        // [contrôleur, action, autre action de la même entité]
        yield 'approveReview' => [ReviewCrudController::class, 'approveReview', 'rejectReview'];
        yield 'rejectReview' => [ReviewCrudController::class, 'rejectReview', 'approveReview'];
        yield 'createLabel' => [ShipmentCrudController::class, 'createLabel', 'syncTracking'];
        yield 'syncTracking' => [ShipmentCrudController::class, 'syncTracking', 'createLabel'];
    }

    /**
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function postActionsByRole(): iterable
    {
        foreach (self::postActions() as $name => [$controller, $action]) {
            foreach (['ROLE_ADMIN', 'ROLE_OPERATOR'] as $role) {
                yield $name.' '.$role => [$controller, $action, $role];
            }
        }
    }

    /**
     * Jeton absent, vide, en tableau, quelconque, passé dans l'URL, ou valide pour une autre action
     * ou une autre entité : 403, sans écriture en base ni appel à Colissimo.
     *
     * @param class-string $controller
     */
    #[DataProvider('postActions')]
    public function testInvalidTokenIsDeniedWithoutAnyWrite(string $controller, string $action, string $siblingAction): void
    {
        [$entityId, $otherEntityId] = $this->entityIds($controller);
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $actionUrl = $this->url($controller, $action, $entityId);

        $otherActionToken = $this->tokenFromDetailPage($controller, $siblingAction, $entityId);
        $otherEntityToken = $this->tokenFromDetailPage($controller, $action, $otherEntityId);
        $validToken = $this->tokenFromDetailPage($controller, $action, $entityId);
        $before = $this->snapshot();

        $cases = [
            'sans jeton' => [$actionUrl, []],
            'jeton vide' => [$actionUrl, ['_token' => '']],
            'jeton en tableau' => [$actionUrl, ['_token' => ['x']]],
            'jeton quelconque' => [$actionUrl, ['_token' => 'jeton-invalide']],
            'jeton valide dans l\'URL' => [$actionUrl.(str_contains($actionUrl, '?') ? '&' : '?').http_build_query(['_token' => $validToken]), []],
            'jeton d\'une autre action' => [$actionUrl, ['_token' => $otherActionToken]],
            'jeton d\'une autre entité' => [$actionUrl, ['_token' => $otherEntityToken]],
        ];
        foreach ($cases as $case => [$url, $body]) {
            $this->client->request('POST', $url, $body);

            self::assertResponseStatusCodeSame(403, sprintf('%s, %s.', $action, $case));
            self::assertFalse($this->client->getResponse()->headers->has('Location'), sprintf('%s, %s : pas de redirection.', $action, $case));
            self::assertSame($before, $this->snapshot(), sprintf('%s, %s : base inchangée.', $action, $case));
            self::assertSame([], $this->colissimoRequests, sprintf('%s, %s : aucun appel à Colissimo.', $action, $case));
        }
    }

    /**
     * Jeton lu dans le formulaire de la fiche : l'action s'exécute pour un administrateur comme
     * pour un opérateur, puis redirige (302) vers une page GET.
     *
     * @param class-string $controller
     */
    #[DataProvider('postActionsByRole')]
    public function testValidTokenRunsTheActionAndRedirectsToAGetPage(string $controller, string $action, string $role): void
    {
        [$entityId] = $this->entityIds($controller);
        $this->client->loginUser($this->createUser($role));
        $token = $this->tokenFromDetailPage($controller, $action, $entityId);
        $shipmentsBefore = $this->countRows(Shipment::class);

        $this->client->request('POST', $this->url($controller, $action, $entityId), ['_token' => $token]);

        self::assertResponseStatusCodeSame(302);
        $expectedLocation = ReviewCrudController::class === $controller
            ? $this->url($controller, 'index')
            : $this->url($controller, 'detail', $entityId);
        self::assertSame($expectedLocation, $this->client->getResponse()->headers->get('Location'));

        $this->em->clear();
        match ($action) {
            'approveReview' => self::assertSame(ReviewStatus::Approved, $this->em->find(Review::class, $entityId)?->getStatus()),
            'rejectReview' => self::assertSame(ReviewStatus::Rejected, $this->em->find(Review::class, $entityId)?->getStatus()),
            'createLabel' => $this->assertLabelCreated($shipmentsBefore),
            'syncTracking' => $this->assertTrackingSynced($entityId),
        };

        $this->client->followRedirect();
        self::assertSame('GET', $this->client->getRequest()->getMethod());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success', match ($action) {
            'approveReview' => 'L\'avis a été approuvé.',
            'rejectReview' => 'L\'avis a été rejeté.',
            'createLabel' => 'Étiquette créée',
            'syncTracking' => 'Suivi synchronisé — statut : PCHCFM — 1 nouvel(s) événement(s) enregistré(s).',
        });
    }

    /**
     * Les routes des 4 actions refusent GET (405), y compris avec un jeton valide dans l'URL.
     *
     * @param class-string $controller
     */
    #[DataProvider('postActions')]
    public function testGetIsRejected(string $controller, string $action, string $siblingAction): void
    {
        [$entityId] = $this->entityIds($controller);
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $token = $this->tokenFromDetailPage($controller, $action, $entityId);
        $before = $this->snapshot();

        $url = $this->url($controller, $action, $entityId);
        $this->client->request('GET', $url.(str_contains($url, '?') ? '&' : '?').http_build_query(['_token' => $token]));

        self::assertResponseStatusCodeSame(405);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->colissimoRequests);
    }

    /**
     * @return iterable<string, array{class-string, string, list<string>}>
     */
    public static function pagesWithPostActions(): iterable
    {
        yield 'liste des avis' => [ReviewCrudController::class, 'index', ['approveReview', 'rejectReview']];
        yield 'fiche d\'un avis' => [ReviewCrudController::class, 'detail', ['approveReview', 'rejectReview']];
        yield 'liste des expéditions' => [ShipmentCrudController::class, 'index', ['createLabel', 'syncTracking']];
        yield 'fiche d\'une expédition' => [ShipmentCrudController::class, 'detail', ['createLabel', 'syncTracking']];
    }

    /**
     * Sur la liste et la fiche, chaque bouton est un formulaire POST avec son jeton dans un champ
     * caché : aucun lien vers l'action, aucun jeton dans une URL de la page.
     *
     * @param class-string $controller
     * @param list<string> $actions
     */
    #[DataProvider('pagesWithPostActions')]
    public function testButtonsAreFormsWithAHiddenToken(string $controller, string $page, array $actions): void
    {
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));
        $entityIds = $this->entityIds($controller);
        $shownIds = 'index' === $page ? $entityIds : [$entityIds[0]];

        $crawler = $this->client->request('GET', $this->url($controller, $page, 'detail' === $page ? $entityIds[0] : null));
        self::assertResponseIsSuccessful();

        foreach ($actions as $action) {
            foreach ($shownIds as $entityId) {
                $actionUrl = $this->url($controller, $action, $entityId);
                $form = $crawler->filter(sprintf('form[method="post"][action="%s"]', $actionUrl));
                self::assertCount(1, $form, sprintf('Formulaire POST « %s » pour l\'entité %d.', $action, $entityId));
                self::assertNotSame('', (string) $form->filter('input[type="hidden"][name="_token"]')->attr('value'));
                self::assertCount(1, $form->filter('button[type="submit"]'));
                self::assertCount(0, $crawler->filter(sprintf('a[href="%s"]', $actionUrl)), sprintf('Lien vers « %s ».', $action));
                self::assertCount(0, $crawler->filter(sprintf('a[href*="%s"]', (string) parse_url($actionUrl, \PHP_URL_PATH))));

                if ('createLabel' === $action) {
                    $button = $form->filter('button[type="submit"]');
                    self::assertSame('true', $button->attr('data-action-confirmation'));
                    self::assertSame((string) $entityId, $button->attr('data-action-entity-id'));
                    self::assertSame(
                        sprintf('Créer une étiquette Colissimo pour l\'expédition n° %d ? Chaque création génère une nouvelle étiquette.', $entityId),
                        $button->attr('data-action-confirmation-message'),
                    );
                }
            }
        }

        self::assertStringNotContainsStringIgnoringCase('token=', (string) $this->client->getResponse()->getContent());
    }

    /**
     * Jeton lu dans le formulaire de l'action sur la fiche de l'entité, comme le navigateur l'enverrait.
     *
     * @param class-string $controller
     */
    private function tokenFromDetailPage(string $controller, string $action, int $entityId): string
    {
        $crawler = $this->client->request('GET', $this->url($controller, 'detail', $entityId));
        self::assertResponseIsSuccessful();

        $input = $crawler->filter(sprintf('form[method="post"][action="%s"] input[name="_token"]', $this->url($controller, $action, $entityId)));
        self::assertCount(1, $input, sprintf('Formulaire « %s » sur la fiche %d.', $action, $entityId));
        $token = (string) $input->attr('value');
        self::assertNotSame('', $token);

        return $token;
    }

    /**
     * @param class-string $controller
     *
     * @return array{int, int}
     */
    private function entityIds(string $controller): array
    {
        return ReviewCrudController::class === $controller ? $this->ids['review'] : $this->ids['shipment'];
    }

    /**
     * État en base de tout ce que les 4 actions peuvent écrire.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        $this->em->clear();
        $state = [
            'shipments' => $this->countRows(Shipment::class),
            'shipmentStatuses' => $this->countRows(ShipmentStatus::class),
        ];
        foreach ($this->ids['review'] as $id) {
            $state['review '.$id] = $this->em->find(Review::class, $id)?->getStatus();
        }
        foreach ($this->ids['shipment'] as $id) {
            $shipment = $this->em->find(Shipment::class, $id);
            $state['shipment '.$id] = [
                $shipment?->getTrackingNumber(),
                $shipment?->getLabelUrl(),
                $shipment?->getStatusCode(),
                $shipment?->getSyncedAt()?->format(\DATE_ATOM),
                $shipment?->getErrorMessage(),
            ];
        }

        return $state;
    }

    /**
     * @param class-string $entityClass
     */
    private function countRows(string $entityClass): int
    {
        return $this->em->getRepository($entityClass)->count([]);
    }

    private function assertLabelCreated(int $shipmentsBefore): void
    {
        self::assertSame(['POST https://ws.colissimo.fr/sls-ws/SlsServiceWS'], $this->colissimoRequests);
        self::assertSame($shipmentsBefore + 1, $this->countRows(Shipment::class));
        $created = $this->em->getRepository(Shipment::class)->findOneBy(['trackingNumber' => self::NEW_TRACKING_NUMBER]);
        self::assertInstanceOf(Shipment::class, $created);
        self::assertSame('data:application/pdf;base64,JVBERi0xLjQK', $created->getLabelUrl());
    }

    private function assertTrackingSynced(int $shipmentId): void
    {
        self::assertSame(['GET https://ws.colissimo.fr/tracking-cxf/rest/v2/consolidated/search'], $this->colissimoRequests);
        self::assertSame('PCHCFM', $this->em->find(Shipment::class, $shipmentId)?->getStatusCode());
        self::assertSame(1, $this->countRows(ShipmentStatus::class));
    }

    private function createPendingReview(User $customer, string $suffix): int
    {
        $product = (new Product())
            ->setTitle('Produit de test '.$suffix)
            ->setSlug('produit-de-test-'.$suffix)
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10);
        $review = (new Review())
            ->setProduct($product)
            ->setUser($customer)
            ->setRating(4)
            ->setComment('Avis de test')
            ->setStatus(ReviewStatus::Pending);
        $this->em->persist($product);
        $this->em->persist($review);
        $this->em->flush();

        return (int) $review->getId();
    }

    /**
     * Expédition Colissimo avec numéro de suivi et sans étiquette : « Créer étiquette » et
     * « Sync suivi » sont affichés.
     */
    private function createColissimoShipment(User $customer): int
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);
        $order = (new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris");
        $shipment = (new Shipment())
            ->setCustomerOrder($order)
            ->setCarrier($carrier)
            ->setTrackingNumber(self::TRACKING_NUMBER)
            ->setWeightGrams(500)
            ->setCreatedAt(new \DateTimeImmutable('2026-11-30 09:00:00'));
        $this->em->persist($carrier);
        $this->em->persist($order);
        $this->em->persist($shipment);
        $this->em->flush();

        return (int) $shipment->getId();
    }
}
