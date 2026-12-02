<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\DashboardController;
use App\Controller\Admin\OrderCrudController;
use App\Controller\Admin\ShipmentCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\Shipment;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Les statuts d'une commande ne changent que par les actions (expédier, rembourser), le suivi du
 * transporteur et le webhook Stripe : l'édition native d'Order est retirée pour tous les rôles,
 * la fiche reste.
 *
 * Le verrou est côté serveur : EasyAdmin refuse une action désactivée avant de construire le
 * formulaire et avant la modification AJAX (AbstractCrudController::edit()). Un POST forgé avec un
 * jeton CSRF valide ne doit rien écrire.
 *
 * Base SQLite et dépréciation linkToCrud ignorée : voir AdminWebTestCase. La fiche d'une
 * expédition utilise encore FormField::addPanel() (même migration EasyAdmin 5).
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)|FormField::addPanel\\(\\)')]
final class OrderEditDisabledTest extends AdminWebTestCase
{
    use OrderAdminTestTrait;

    private const DASHBOARD_METRICS_CACHE_KEY = 'admin.dashboard.metrics';

    protected function tearDown(): void
    {
        /** @var CacheInterface $cache */
        $cache = self::getContainer()->get('cache.app');
        $cache->delete(self::DASHBOARD_METRICS_CACHE_KEY);

        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function roles(): iterable
    {
        yield 'opérateur' => ['ROLE_OPERATOR'];
        yield 'admin' => ['ROLE_ADMIN'];
        yield 'super admin' => ['ROLE_SUPER_ADMIN'];
    }

    /**
     * Deux charges : les valeurs exactes des enums, et les valeurs qu'acceptait réellement le
     * formulaire retiré (ses options étaient numérotées dans l'ordre des choix : « Payé » = 1,
     * « Expédiée » = 2).
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function forgedEdits(): iterable
    {
        $payloads = [
            'valeurs des enums' => [PaymentStatus::Paye->value, FulfillmentStatus::Expedie->value],
            'options du formulaire retiré' => ['1', '2'],
        ];
        foreach (self::roles() as $roleLabel => [$role]) {
            foreach ($payloads as $payloadLabel => [$payment, $fulfillment]) {
                yield $roleLabel.', '.$payloadLabel => [$role, $payment, $fulfillment];
            }
        }
    }

    #[DataProvider('forgedEdits')]
    public function testForgedEditPostChangesNothing(string $role, string $payment, string $fulfillment): void
    {
        $orderId = $this->createPendingOrder();
        $this->client->loginUser($this->createUser($role));
        $this->client->request('GET', $this->url(OrderCrudController::class, Action::DETAIL, $orderId));
        self::assertResponseIsSuccessful();
        $queuedBefore = $this->queuedMessageCount();

        $this->client->request('POST', $this->url(OrderCrudController::class, Action::EDIT, $orderId), [
            'Order' => [
                'paymentStatus' => $payment,
                'fulfillmentStatus' => $fulfillment,
                '_token' => $this->sessionCsrfToken('Order'),
            ],
            'ea' => ['newForm' => ['btn' => Action::SAVE_AND_RETURN]],
        ]);
        $status = $this->client->getResponse()->getStatusCode();

        $this->assertOrderUntouched($orderId);
        self::assertSame($queuedBefore, $this->queuedMessageCount(), 'Aucun message en file (e-mail « expédiée »).');
        self::assertSame(403, $status);
    }

    #[DataProvider('roles')]
    public function testEditPageIsForbidden(string $role): void
    {
        $orderId = $this->createPendingOrder();
        $this->client->loginUser($this->createUser($role));

        $this->client->request('GET', $this->url(OrderCrudController::class, Action::EDIT, $orderId));

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Modification AJAX d'EasyAdmin (interrupteurs des listes) : même méthode edit(), même refus.
     */
    #[DataProvider('roles')]
    public function testAjaxEditIsForbidden(string $role): void
    {
        $orderId = $this->createPendingOrder();
        $this->client->loginUser($this->createUser($role));
        $this->client->request('GET', $this->url(OrderCrudController::class, Action::DETAIL, $orderId));
        $editUrl = $this->url(OrderCrudController::class, Action::EDIT, $orderId);

        $this->client->request('PATCH', $editUrl.(str_contains($editUrl, '?') ? '&' : '?').http_build_query([
            'fieldName' => 'paymentStatus',
            'newValue' => 'true',
            'csrfToken' => $this->sessionCsrfToken(BooleanField::CSRF_TOKEN_NAME),
        ]), server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        $status = $this->client->getResponse()->getStatusCode();

        $this->assertOrderUntouched($orderId);
        self::assertSame(403, $status);
    }

    /**
     * Les pages de l'admin qui mènent à une commande (tableau de bord, liste et fiche des
     * commandes, fiche d'une expédition) pointent vers la fiche, jamais vers l'édition, et la
     * fiche s'ouvre avec les statuts affichés.
     */
    #[DataProvider('roles')]
    public function testOrderLinksLeadToTheDetailPage(string $role): void
    {
        $orderId = $this->createPendingOrder();
        $shipmentId = $this->createShipmentFor($orderId);
        $this->client->loginUser($this->createUser($role));
        $this->cacheDashboardMetricsWithRecentOrder($orderId);

        $detailPath = self::path($this->url(OrderCrudController::class, Action::DETAIL, $orderId));
        $editPath = self::path($this->url(OrderCrudController::class, Action::EDIT, $orderId));
        $pages = [
            'tableau de bord' => $this->url(DashboardController::class, Action::INDEX),
            'liste des commandes' => $this->url(OrderCrudController::class, Action::INDEX),
            'fiche de la commande' => $this->url(OrderCrudController::class, Action::DETAIL, $orderId),
            'fiche de l\'expédition' => $this->url(ShipmentCrudController::class, Action::DETAIL, $shipmentId),
        ];

        foreach ($pages as $label => $url) {
            $crawler = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($label);
            $links = self::links($crawler);

            self::assertNotContains($editPath, $links, sprintf('Lien vers l\'édition de la commande sur la page « %s ».', $label));
            if (str_contains($label, 'commande')) {
                self::assertCount(0, $crawler->filter('.action-edit'), sprintf('Bouton « Modifier » sur la page « %s ».', $label));
            }
            if ('fiche de la commande' !== $label) {
                self::assertContains($detailPath, $links, sprintf('Lien vers la fiche sur la page « %s ».', $label));
            }
        }

        $this->client->request('GET', $this->url(OrderCrudController::class, Action::DETAIL, $orderId));
        self::assertResponseIsSuccessful();
        // Badges de la fiche : EasyAdmin y affiche le nom du cas de l'enum.
        self::assertAnySelectorTextContains('.badge', PaymentStatus::Attente->name);
        self::assertAnySelectorTextContains('.badge', FulfillmentStatus::Brouillon->name);
    }

    /** Commande non payée, à l'état initial : le cas que l'inventaire a fait passer à « Payé / Expédiée ». */
    private function createPendingOrder(): int
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);

        return $this->persistOrder((new Order())
            ->setUser($this->createUser('ROLE_USER'))
            ->setCarrier($carrier)
            ->setCarrierNameSnapshot('Colissimo')
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris")
            ->setPaymentStatus(PaymentStatus::Attente)
            ->setFulfillmentStatus(FulfillmentStatus::Brouillon), $carrier);
    }

    private function createShipmentFor(int $orderId): int
    {
        $order = $this->em->find(Order::class, $orderId);
        self::assertInstanceOf(Order::class, $order);
        $shipment = (new Shipment())
            ->setCustomerOrder($order)
            ->setCarrier($order->getCarrier())
            ->setWeightGrams(500)
            ->setCreatedAt(new \DateTimeImmutable('2026-11-30 09:00:00'));
        $this->em->persist($shipment);
        $this->em->flush();

        return (int) $shipment->getId();
    }

    private function assertOrderUntouched(int $orderId): void
    {
        $order = $this->reloadOrder($orderId);
        self::assertSame(PaymentStatus::Attente, $order->getPaymentStatus());
        self::assertSame(FulfillmentStatus::Brouillon, $order->getFulfillmentStatus());
        self::assertNull($order->getPaidAt());
    }

    /**
     * Les métriques du tableau de bord passent par du SQL propre à PostgreSQL (séries par jour) :
     * en SQLite, elles sont mises en cache d'avance, sous la clé de DashboardMetricsProvider, avec
     * la commande dans les « dernières commandes ». L'URL de la ligne reste calculée par
     * DashboardController.
     */
    private function cacheDashboardMetricsWithRecentOrder(int $orderId): void
    {
        /** @var CacheInterface $cache */
        $cache = self::getContainer()->get('cache.app');
        $cache->delete(self::DASHBOARD_METRICS_CACHE_KEY);
        $cache->get(self::DASHBOARD_METRICS_CACHE_KEY, static fn (): array => [
            'kpis' => [
                'paid30' => 0, 'paid30Trend' => null, 'revenue30Cents' => 0, 'revenue30Trend' => null,
                'pendingPayments' => 1, 'failedPayments' => 0, 'refundedPayments' => 0,
                'toShip' => 0, 'fulfillment' => [], 'usersThisMonth' => 0,
            ],
            'recentOrders' => [[
                'id' => $orderId,
                'email' => 'role_user@example.test',
                'orderReference' => null,
                'totalCents' => 0,
                'currency' => 'EUR',
                'paymentStatus' => PaymentStatus::Attente->value,
                'paymentStatusLabel' => PaymentStatus::Attente->label(),
                'fulfillmentStatus' => FulfillmentStatus::Brouillon->value,
                'fulfillmentStatusLabel' => FulfillmentStatus::Brouillon->label(),
                'paidAt' => null,
            ]],
            'lowStock' => [],
            'lowStockCount' => 0,
            'recentImportantContacts' => [],
            'charts' => ['labels' => [], 'paidCount' => [], 'paidRevenueCents' => []],
        ]);
    }

    /**
     * Chemins (avec la requête) de tous les liens, formulaires et lignes cliquables de la page.
     *
     * @return list<string>
     */
    private static function links(Crawler $crawler): array
    {
        $links = [];
        foreach (['a[href]' => 'href', 'form[action]' => 'action', '[data-detail-url]' => 'data-detail-url'] as $selector => $attribute) {
            foreach ($crawler->filter($selector) as $node) {
                \assert($node instanceof \DOMElement);
                $links[] = self::path($node->getAttribute($attribute));
            }
        }

        return $links;
    }

    private static function path(string $url): string
    {
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $query = parse_url($url, \PHP_URL_QUERY);

        return null === $query || false === $query ? $path : $path.'?'.$query;
    }
}
