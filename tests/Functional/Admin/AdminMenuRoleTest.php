<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Contact;
use App\Entity\Media;
use App\Entity\Setting;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Menu et tableau de bord de l'admin alignés sur les rôles : une entrée ou un lien n'est affiché
 * qu'au compte que sa cible accepte.
 *
 * Les entrées et les liens contrôlés sont lus dans le HTML, pas dans une liste du test : une entrée
 * ou un lien ajouté plus tard fait échouer le test tant que sa cible refuse le rôle qui le voit.
 *
 * Base SQLite : voir AdminWebTestCase. Métriques du tableau de bord en cache : voir
 * DashboardMetricsCacheTrait.
 */
final class AdminMenuRoleTest extends AdminWebTestCase
{
    use DashboardMetricsCacheTrait;
    use OrderAdminTestTrait;

    private const ROLE_RANKS = ['ROLE_OPERATOR' => 1, 'ROLE_ADMIN' => 2, 'ROLE_SUPER_ADMIN' => 3];

    /**
     * Menu cible, dans l'ordre d'affichage : sections (null : hors section) et leurs entrées
     * [libellé, URL, rôle minimal]. Une section sans entrée visible n'est pas affichée.
     */
    private const MENU = [
        [null, [['Dashboard', '/admin', 'ROLE_OPERATOR']]],
        ['Catalogue', [
            ['Produits', '/admin/product', 'ROLE_OPERATOR'],
            ['Catégories', '/admin/category', 'ROLE_ADMIN'],
        ]],
        ['Contenu', [
            ['Pages', '/admin/page', 'ROLE_ADMIN'],
            ['Haut de l\'accueil', '/admin/home-hero', 'ROLE_ADMIN'],
            ['Sliders', '/admin/sliders', 'ROLE_ADMIN'],
            ['Blog', '/admin/blog', 'ROLE_ADMIN'],
            ['FAQ', '/admin/faq', 'ROLE_ADMIN'],
            ['Liens utiles FAQ', '/admin/faq-link', 'ROLE_ADMIN'],
        ]],
        ['Vente', [
            ['Commandes', '/admin/order', 'ROLE_OPERATOR'],
            ['Expéditions', '/admin/shipment', 'ROLE_OPERATOR'],
            ['Factures', '/admin/invoice', 'ROLE_ADMIN'],
            ['Modes de paiement', '/admin/payment-method', 'ROLE_ADMIN'],
            ['Transporteurs', '/admin/carrier', 'ROLE_ADMIN'],
        ]],
        ['Avis', [['Avis clients', '/admin/review', 'ROLE_OPERATOR']]],
        ['Utilisateurs', [
            ['Utilisateurs', '/admin/user', 'ROLE_SUPER_ADMIN'],
            ['Adresses', '/admin/address', 'ROLE_ADMIN'],
            ['Messages', '/admin/contact', 'ROLE_OPERATOR'],
        ]],
        ['Configuration', [['Réglages', '/admin/setting', 'ROLE_SUPER_ADMIN']]],
        ['Audit', [['Journal d\'audit', '/admin/audit-log', 'ROLE_ADMIN']]],
        ['', [['Guide d\'utilisation', '/admin?routeName=admin_guide', 'ROLE_ADMIN']]],
    ];

    protected function tearDown(): void
    {
        $this->clearDashboardMetrics();
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function staffRoles(): iterable
    {
        yield 'opérateur' => ['ROLE_OPERATOR'];
        yield 'admin' => ['ROLE_ADMIN'];
        yield 'super admin' => ['ROLE_SUPER_ADMIN'];
    }

    /** @return iterable<string, array{string}> */
    public static function rolesBelowSuperAdmin(): iterable
    {
        yield 'opérateur' => ['ROLE_OPERATOR'];
        yield 'admin' => ['ROLE_ADMIN'];
    }

    public function testCustomerIsRefusedTheAdmin(): void
    {
        $this->client->loginUser($this->createUser('ROLE_USER'));
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('staffRoles')]
    public function testMenuMatchesTheTarget(string $role): void
    {
        $crawler = $this->openDashboard($role);

        self::assertSame(self::expectedMenu($role), self::menuOf($crawler));
    }

    /** Chaque entrée visible, lue dans le HTML, mène à une page que le rôle peut ouvrir. */
    #[DataProvider('staffRoles')]
    public function testEveryVisibleMenuEntryOpens(string $role): void
    {
        $entries = self::menuEntries($this->openDashboard($role));
        self::assertNotEmpty($entries);

        foreach ($entries as $label => $url) {
            $this->client->request('GET', $url);
            self::assertSame(200, $this->client->getResponse()->getStatusCode(), sprintf('« %s » (%s) pour %s.', $label, $url, $role));
        }
    }

    /** Réciproque : une entrée cachée à un rôle l'est parce que sa cible le refuse. */
    #[DataProvider('rolesBelowSuperAdmin')]
    public function testEveryHiddenMenuEntryIsRefused(string $role): void
    {
        $visible = self::menuEntries($this->openDashboard($role));
        $hidden = array_diff_key(self::allEntries(), $visible);
        self::assertNotEmpty($hidden);

        foreach ($hidden as $label => $url) {
            $this->client->request('GET', $url);
            self::assertSame(403, $this->client->getResponse()->getStatusCode(), sprintf('« %s » (%s) pour %s.', $label, $url, $role));
        }
    }

    /** Chaque lien vers l'admin présent sur le tableau de bord (href et lignes cliquables) s'ouvre pour le rôle. */
    #[DataProvider('staffRoles')]
    public function testEveryDashboardLinkOpens(string $role): void
    {
        [$orderId, $contactId] = $this->seedDashboard();
        $crawler = $this->openDashboard($role, cache: false);

        $urls = array_values(array_unique(array_filter(
            array_map(self::relativeUrl(...), [
                ...$crawler->filter('a[href]')->each(static fn (Crawler $link): string => (string) $link->attr('href')),
                ...$crawler->filter('[data-detail-url]')->each(static fn (Crawler $row): string => (string) $row->attr('data-detail-url')),
            ]),
            static fn (?string $url): bool => null !== $url && str_starts_with($url, '/admin'),
        )));
        self::assertContains('/admin/order/'.$orderId, $urls, 'Ligne des dernières commandes.');
        self::assertContains('/admin/contact/'.$contactId, $urls, 'Message important.');

        foreach ($urls as $url) {
            $this->client->request('GET', $url);
            self::assertSame(200, $this->client->getResponse()->getStatusCode(), sprintf('%s pour %s.', $url, $role));
        }
    }

    /** Tuile « Clients » et boutons « Voir » et « Modifier » des réglages : super admin seulement ; le bloc des réglages reste affiché. */
    #[DataProvider('staffRoles')]
    public function testSuperAdminOnlyDashboardLinks(string $role): void
    {
        $settingId = $this->seedDashboard()[2];
        $crawler = $this->openDashboard($role, cache: false);
        $expected = 'ROLE_SUPER_ADMIN' === $role ? 1 : 0;

        self::assertCount($expected, $crawler->filter('a.kpi2[href$="/admin/user"]'), 'Tuile « Clients ».');
        self::assertCount($expected, $crawler->filter('.panel-actions a[href$="/admin/setting"]'), 'Bouton « Voir » des réglages.');
        self::assertCount($expected, $crawler->filter('.panel-actions a[href$="/admin/setting/'.$settingId.'/edit"]'), 'Bouton « Modifier » des réglages.');
        self::assertCount($expected, $crawler->filter('.kpi2__label')->reduce(static fn (Crawler $label): bool => 'Clients' === trim($label->text())), 'Libellé « Clients ».');
        self::assertStringContainsString('Boutique de test', $crawler->filter('body')->text());
    }

    private function openDashboard(string $role, bool $cache = true): Crawler
    {
        if ($cache) {
            $this->cacheDashboardMetrics();
        }
        $this->client->loginUser($this->createUser($role));
        $crawler = $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * Réglages (avec leur logo vide, comme app:setting:init), commande payée (dernières commandes)
     * et message important, métriques en cache.
     *
     * @return array{int, int, int} identifiants de la commande, du message et des réglages
     */
    private function seedDashboard(): array
    {
        $setting = (new Setting())
            ->setWebsiteName('Boutique de test')
            ->setDescription('Description')
            ->setCurrency('EUR')
            ->setStreet('1 rue de l\'Essai')
            ->setCity('Paris')
            ->setCodePostal('75001')
            ->setState('France')
            ->setPhone('0100000000')
            ->setLogoMedia(new Media());
        $contact = (new Contact())
            ->setEmail('client@example.test')
            ->setSubject('Paiement et facturation')
            ->setContent('Question sur ma facture.')
            ->setCreatedAt(new \DateTimeImmutable('2026-12-01 10:00:00'));
        $this->em->persist($setting);
        $this->em->persist($contact);
        $this->em->flush();
        $orderId = $this->createPaidColissimoOrder($this->createUser('ROLE_USER'));
        $contactId = (int) $contact->getId();

        $this->cacheDashboardMetrics([[
            'id' => $orderId,
            'email' => 'role_user@example.test',
            'orderReference' => null,
            'totalCents' => 0,
            'currency' => 'EUR',
            'paymentStatus' => PaymentStatus::Paye->value,
            'paymentStatusLabel' => PaymentStatus::Paye->label(),
            'fulfillmentStatus' => FulfillmentStatus::Preparation->value,
            'fulfillmentStatusLabel' => FulfillmentStatus::Preparation->label(),
            'paidAt' => null,
        ]], [[
            'id' => $contactId,
            'email' => 'client@example.test',
            'subject' => 'Paiement et facturation',
            'content' => 'Question sur ma facture.',
            'snippet' => 'Question sur ma facture....',
            'createdAt' => '01/12/2026 10:00',
            'userEmail' => null,
        ]]);

        return [$orderId, $contactId, (int) $setting->getId()];
    }

    /**
     * Menu attendu pour un rôle : « § section » ou « libellé → URL ».
     *
     * @return list<string>
     */
    private static function expectedMenu(string $role): array
    {
        $menu = [];
        foreach (self::MENU as [$section, $entries]) {
            $visible = array_filter($entries, static fn (array $entry): bool => self::ROLE_RANKS[$entry[2]] <= self::ROLE_RANKS[$role]);
            if ([] === $visible) {
                continue;
            }
            if (null !== $section) {
                $menu[] = trim('§ '.$section);
            }
            foreach ($visible as [$label, $url]) {
                $menu[] = $label.' → '.$url;
            }
        }

        return $menu;
    }

    /**
     * Menu affiché : « § section » ou « libellé → URL » (URL relative, chaîne de requête comprise).
     *
     * @return list<string>
     */
    private static function menuOf(Crawler $crawler): array
    {
        $menu = [];
        $crawler->filter('#main-menu .ea-sidebar-group')->each(static function (Crawler $group) use (&$menu): void {
            $label = $group->filter('.ea-sidebar-group-label');
            if ($label->count() > 0) {
                $menu[] = trim('§ '.trim($label->text('')));
            }
            $group->filter('a.ea-sidebar-item-link')->each(static function (Crawler $link) use (&$menu): void {
                $menu[] = trim($link->filter('.ea-sidebar-item-label')->text()).' → '.self::relativeUrl((string) $link->attr('href'));
            });
        });

        return $menu;
    }

    /**
     * Entrées affichées : libellé => URL relative.
     *
     * @return array<string, string>
     */
    private static function menuEntries(Crawler $crawler): array
    {
        $entries = [];
        $crawler->filter('#main-menu a.ea-sidebar-item-link')->each(static function (Crawler $link) use (&$entries): void {
            $entries[trim($link->filter('.ea-sidebar-item-label')->text())] = (string) self::relativeUrl((string) $link->attr('href'));
        });

        return $entries;
    }

    /** @return array<string, string> toutes les entrées du menu cible : libellé => URL */
    private static function allEntries(): array
    {
        $entries = [];
        foreach (self::MENU as [, $sectionEntries]) {
            foreach ($sectionEntries as [$label, $url]) {
                $entries[$label] = $url;
            }
        }

        return $entries;
    }

    /** URL sans schéma ni hôte (null pour une ancre, un lien externe ou JavaScript). */
    private static function relativeUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['path']) || (isset($parts['host']) && 'localhost' !== $parts['host'])) {
            return null;
        }

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
