<?php

namespace App\Controller\Admin;

use App\Controller\Admin\ContactCrudController;
use App\Entity\Page;
use App\Entity\User;
use App\Entity\Order;
use App\Entity\Carrier;
use App\Entity\Product;
use App\Entity\Setting;
use App\Entity\Sliders;
use App\Entity\Category;
use App\Entity\PaymentMethod;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use App\Controller\Admin\Dashboard\DashboardMetricsProvider;
use App\Entity\Review;
use App\Enum\PaymentStatus;
use App\Enum\ReviewStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Menu\ControllerMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Controller\CrudControllerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Menu\MenuItemInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point d'entrée principal du back-office EasyAdmin, affiche le tableau de bord
 * avec les métriques clés (commandes, chiffre d'affaires, clients) et configure le menu de navigation.
 *
 * Les droits du menu et des liens du tableau de bord viennent du contrôleur cible (requiredRole()) :
 * une entrée ou un lien n'est affiché qu'au compte que la cible accepte.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    /** Rôle de l'access_control ^/admin (config/packages/security.yaml). */
    private const ADMIN_AREA_ROLE = 'ROLE_OPERATOR';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdminUrlGenerator $adminUrlGenerator,
        private readonly DashboardMetricsProvider $metrics,
    ) {}

    public function index(): Response
    {
        $counts = [
            'products' => (int) $this->em->getRepository(Product::class)->count([]),
            'users' => (int) $this->em->getRepository(User::class)->count([]),
            'orders' => (int) $this->em->getRepository(Order::class)->count([]),
            'categories' => (int) $this->em->getRepository(Category::class)->count([]),
            'pages' => (int) $this->em->getRepository(Page::class)->count([]),
            'sliders' => (int) $this->em->getRepository(Sliders::class)->count([]),
            'paymentMethods' => (int) $this->em->getRepository(PaymentMethod::class)->count([]),
            'carriers' => (int) $this->em->getRepository(Carrier::class)->count([]),
        ];

        $setting = $this->em->getRepository(Setting::class)->findOneBy([], ['id' => 'DESC']);

        $urls = [
            'products'          => (clone $this->adminUrlGenerator)->setController(ProductCrudController::class)->generateUrl(),
            'users' => $this->isGranted($this->requiredRole(UserCrudController::class))
                ? (clone $this->adminUrlGenerator)->setController(UserCrudController::class)->generateUrl()
                : null,
            'orders' => (clone $this->adminUrlGenerator)->setController(OrderCrudController::class)->generateUrl(),
            'categories' => (clone $this->adminUrlGenerator)->setController(CategoryCrudController::class)->generateUrl(),
            'pages' => (clone $this->adminUrlGenerator)->setController(PageCrudController::class)->generateUrl(),
            'sliders' => (clone $this->adminUrlGenerator)->setController(SlidersCrudController::class)->generateUrl(),
            'paymentMethods' => (clone $this->adminUrlGenerator)->setController(PaymentMethodCrudController::class)->generateUrl(),
            'carriers' => (clone $this->adminUrlGenerator)->setController(CarrierCrudController::class)->generateUrl(),
            'contacts' => (clone $this->adminUrlGenerator)->setController(ContactCrudController::class)->generateUrl(),
        ];

        $canManageSettings = $this->isGranted($this->requiredRole(SettingCrudController::class));
        $urls['settings_index'] = $canManageSettings
            ? (clone $this->adminUrlGenerator)->setController(SettingCrudController::class)->generateUrl()
            : null;
        $urls['settings_edit'] = $canManageSettings && $setting
            ? (clone $this->adminUrlGenerator)
            ->setController(SettingCrudController::class)
            ->setAction('edit')
            ->setEntityId((string) $setting->getId())
            ->generateUrl()
            : null;

        $metrics = $this->metrics->getMetrics();

        $baseOrderUrl = (clone $this->adminUrlGenerator)->setController(OrderCrudController::class)->generateUrl();
        $sep = str_contains($baseOrderUrl, '?') ? '&' : '?';
        $urls['orders_to_ship']  = $baseOrderUrl . $sep . http_build_query(['filters' => [
            'paymentStatus'     => ['comparison' => '=', 'value' => \App\Enum\PaymentStatus::Paye->value],
            'fulfillmentStatus' => ['comparison' => '=', 'value' => [\App\Enum\FulfillmentStatus::Brouillon->value, \App\Enum\FulfillmentStatus::Preparation->value]],
        ]]);
        $urls['orders_pending']  = $baseOrderUrl . $sep . http_build_query(['filters' => ['paymentStatus' => ['comparison' => '=', 'value' => \App\Enum\PaymentStatus::Attente->value]]]);
        $urls['orders_failed']   = $baseOrderUrl . $sep . http_build_query(['filters' => ['paymentStatus' => ['comparison' => '=', 'value' => \App\Enum\PaymentStatus::Echoue->value]]]);
        $urls['orders_refunded'] = $baseOrderUrl . $sep . http_build_query(['filters' => ['paymentStatus' => ['comparison' => '=', 'value' => \App\Enum\PaymentStatus::Rembourse->value]]]);

        $baseProductUrl = (clone $this->adminUrlGenerator)->setController(ProductCrudController::class)->generateUrl();
        $sepP = str_contains($baseProductUrl, '?') ? '&' : '?';
        $urls['products_low_stock'] = $baseProductUrl . $sepP . http_build_query(['filters' => [
            'stock' => ['comparison' => '<=', 'value' => 5],
        ]]);

        foreach ($metrics['recentOrders'] as &$order) {
            $order['detailUrl'] = (clone $this->adminUrlGenerator)
                ->setController(OrderCrudController::class)
                ->setAction(\EasyCorp\Bundle\EasyAdminBundle\Config\Action::DETAIL)
                ->setEntityId($order['id'])
                ->generateUrl();
        }
        unset($order);

        return $this->render('admin/dashboard.html.twig', [
            'counts' => $counts,
            'setting' => $setting,
            'urls' => $urls,
            'metrics' => $metrics,
        ]);
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addCssFile('assets/css/admin.css')
            ->addCssFile('https://cdn.jsdelivr.net/npm/shepherd.js@11/dist/css/shepherd.css')
            ->addJsFile('https://cdn.jsdelivr.net/npm/shepherd.js@11/dist/js/shepherd.min.js')
            ->addJsFile('assets/js/admin-tour.js');
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()->setTitle('App');
    }

    public function configureMenuItems(): iterable
    {
        $pendingReviews = $this->em->getRepository(Review::class)->count(['status' => ReviewStatus::Pending]);
        $pendingOrders  = $this->em->getRepository(Order::class)->count(['paymentStatus' => PaymentStatus::Attente]);
        $lowStockCount  = $this->em->getRepository(Product::class)->count(['stock' => 0])
            + (int) $this->em->createQueryBuilder()
                ->select('COUNT(p.id)')
                ->from(Product::class, 'p')
                ->andWhere('p.stock > 0')->andWhere('p.stock <= 5')
                ->getQuery()->getSingleScalarResult();

        yield MenuItem::linkToDashboard('Dashboard', 'fa fa-home');

        $productsItem = $this->crudLink(ProductCrudController::class, 'Produits', 'fa fa-box');
        if ($lowStockCount > 0) {
            $productsItem->setBadge($lowStockCount, 'warning');
        }
        yield from $this->section('Catalogue', [
            $productsItem,
            $this->crudLink(CategoryCrudController::class, 'Catégories', 'fa fa-tags'),
        ]);

        yield from $this->section('Contenu', [
            $this->crudLink(PageCrudController::class, 'Pages', 'fa fa-file'),
            MenuItem::linkToRoute('Haut de l\'accueil', 'fa fa-panorama', 'admin_home_hero')
                ->setPermission($this->requiredRole(HomeHeroController::class)),
            $this->crudLink(SlidersCrudController::class, 'Sliders', 'fa fa-image'),
            $this->crudLink(BlogCrudController::class, 'Blog', 'fas fa-code'),
            $this->crudLink(FaqCrudController::class, 'FAQ', 'fa fa-circle-question'),
            $this->crudLink(FaqLinkCrudController::class, 'Liens utiles FAQ', 'fa fa-link'),
        ]);

        $ordersItem = $this->crudLink(OrderCrudController::class, 'Commandes', 'fas fa-shopping-cart');
        if ($pendingOrders > 0) {
            $ordersItem->setBadge($pendingOrders, 'danger');
        }
        yield from $this->section('Vente', [
            $ordersItem,
            $this->crudLink(ShipmentCrudController::class, 'Expéditions', 'fa fa-truck-fast'),
            $this->crudLink(InvoiceCrudController::class, 'Factures', 'fa fa-file-invoice'),
            $this->crudLink(PaymentMethodCrudController::class, 'Modes de paiement', 'fa fa-credit-card'),
            $this->crudLink(CarrierCrudController::class, 'Transporteurs', 'fa fa-truck'),
        ]);

        $reviewsItem = $this->crudLink(ReviewCrudController::class, 'Avis clients', 'fa fa-star');
        if ($pendingReviews > 0) {
            $reviewsItem->setBadge($pendingReviews, 'warning');
        }
        yield from $this->section('Avis', [$reviewsItem]);

        yield from $this->section('Utilisateurs', [
            $this->crudLink(UserCrudController::class, 'Utilisateurs', 'fa fa-users'),
            $this->crudLink(AddressCrudController::class, 'Adresses', 'fas fa-address-card'),
            $this->crudLink(ContactCrudController::class, 'Messages', 'fas fa-envelope'),
        ]);

        yield from $this->section('Configuration', [
            $this->crudLink(SettingCrudController::class, 'Réglages', 'fa fa-gear'),
        ]);

        yield from $this->section('Audit', [
            $this->crudLink(AuditLogCrudController::class, 'Journal d\'audit', 'fa fa-shield-halved'),
        ]);

        yield from $this->section('', [
            MenuItem::linkToRoute('Guide d\'utilisation', 'fa fa-circle-question', 'admin_guide')
                ->setPermission($this->requiredRole(GuideController::class)),
        ]);
    }

    /**
     * Entrée vers la liste d'un CRUD, visible des seuls comptes que ce CRUD accepte.
     *
     * @param class-string<CrudControllerInterface> $controllerFqcn
     */
    private function crudLink(string $controllerFqcn, string $label, string $icon): ControllerMenuItem
    {
        return MenuItem::linkTo($controllerFqcn, $label, $icon)
            ->setPermission($this->requiredRole($controllerFqcn));
    }

    /**
     * Titre de section suivi de ses entrées, omis (avec elles) quand le compte n'a droit à aucune.
     *
     * @param list<MenuItemInterface> $items
     *
     * @return iterable<MenuItemInterface>
     */
    private function section(string $label, array $items): iterable
    {
        $granted = array_filter(
            $items,
            fn (MenuItemInterface $item): bool => $this->isGranted($item->getAsDto()->getPermission()),
        );
        if ([] === $granted) {
            return;
        }

        yield MenuItem::section($label);
        yield from $granted;
    }

    /**
     * Rôle exigé par un contrôleur de l'admin : celui de son #[IsGranted] de classe, sinon
     * ADMIN_AREA_ROLE. Un #[IsGranted] qui ne se réduit pas à un rôle (expression, sujet, plusieurs
     * attributs) est refusé plutôt que deviné.
     *
     * @param class-string $controllerFqcn
     */
    private function requiredRole(string $controllerFqcn): string
    {
        $attributes = (new \ReflectionClass($controllerFqcn))->getAttributes(IsGranted::class);
        if ([] === $attributes) {
            return self::ADMIN_AREA_ROLE;
        }

        $isGranted = $attributes[0]->newInstance();
        if (1 !== \count($attributes) || !\is_string($isGranted->attribute) || null !== $isGranted->subject) {
            throw new \LogicException(sprintf('Le #[IsGranted] de %s ne se réduit pas à un rôle : DashboardController::requiredRole() ne sait pas le lire.', $controllerFqcn));
        }

        return $isGranted->attribute;
    }
}
