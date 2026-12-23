<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Controller\Admin\PageCrudController;
use App\Entity\Category;
use App\Tests\Functional\Admin\AdminWebTestCase;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * En-tête et pied de page du storefront (phase 2.1) : catégories par ordre de création, liens
 * /page/{slug} du pied de page affichés seulement si la page existe (cache taggé « pages », invalidé
 * par l'admin), lien d'évitement vers <main id="contenu">, aria-current, mini-panier (balisage ;
 * comportement vérifié en navigateur). Même règle pour le lien « À propos » de l'accueil (2.2 PR 2b).
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin ; Setting de base créé par
 * app:setting:init, comme sur une base neuve. Le cache du storefront n'est jamais vidé à la main.
 */
final class HeaderFooterTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testCategoriesAreListedByCreationDateInHeaderDrawerAndFooter(): void
    {
        // Ids dans un autre ordre que les dates : l'ordre suit la date de création.
        $this->createCategory('Savons', 'savons', '2026-01-03');
        $this->createCategory('Huiles', 'huiles', '2026-01-01');
        $this->createCategory('Gummies', 'gummies', '2026-01-02');

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $expected = ['Huiles', 'Gummies', 'Savons'];
        self::assertSame($expected, $this->texts($crawler, '#zy-header-categories a'));
        self::assertSame($expected, $this->texts($crawler, '#zy-drawer-categories a'));
        self::assertSame($expected, $this->texts($crawler, 'nav[aria-labelledby="zy-footer-shop"] a'));
        self::assertSame('/categorie/huiles', $crawler->filter('#zy-header-categories a')->first()->attr('href'));
    }

    public function testCategoriesMenuIsHiddenWithoutCategories(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#zy-header-categories'));
        self::assertCount(0, $crawler->filter('nav[aria-labelledby="zy-footer-shop"]'));
    }

    public function testFooterPageLinkFollowsPageLifecycleInTheAdmin(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        // Sans page : pas de lien (et l'absence est mise en cache).
        self::assertSame([], $this->footerPageLinks());

        // Création dans l'admin : le lien apparaît sans vider le cache à la main.
        $this->submitPageForm($this->url(PageCrudController::class, Action::NEW), 'Mentions légales', 'mentions-legales');
        self::assertResponseRedirects(null, 302);
        self::assertSame(['/page/mentions-legales' => 'Mentions légales'], $this->footerPageLinks());

        // Modification du slug hors de la liste fixe : le lien disparaît.
        $id = (int) $this->em->getConnection()->fetchOne("SELECT id FROM page WHERE slug = 'mentions-legales'");
        $this->submitPageForm($this->url(PageCrudController::class, Action::EDIT, $id), 'Mentions légales', 'mentions');
        self::assertResponseRedirects(null, 302);
        self::assertSame([], $this->footerPageLinks());

        // Retour au slug fixe, puis suppression : le lien revient, puis disparaît.
        $this->submitPageForm($this->url(PageCrudController::class, Action::EDIT, $id), 'Mentions légales', 'mentions-legales');
        self::assertSame(['/page/mentions-legales' => 'Mentions légales'], $this->footerPageLinks());

        $this->client->request('GET', $this->url(PageCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
        $this->client->request('POST', $this->url(PageCrudController::class, Action::DELETE, $id), [
            'token' => $this->sessionCsrfToken('ea-delete'),
        ]);
        self::assertResponseRedirects(null, 302);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM page'));
        self::assertSame([], $this->footerPageLinks());
    }

    public function testHomeAboutLinkFollowsPageLifecycleInTheAdmin(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        // Sans page : bloc affiché, sans lien (et l'absence est mise en cache).
        self::assertSame([], $this->homeAboutLinks());

        $this->submitPageForm($this->url(PageCrudController::class, Action::NEW), 'À propos', 'a-propos');
        self::assertResponseRedirects(null, 302);
        self::assertSame(['/page/a-propos' => 'En savoir plus'], $this->homeAboutLinks());
        self::assertSame([], $this->footerPageLinks(), 'Le pied de page ne la liste pas.');

        $id = (int) $this->em->getConnection()->fetchOne("SELECT id FROM page WHERE slug = 'a-propos'");
        $this->client->request('GET', $this->url(PageCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
        $this->client->request('POST', $this->url(PageCrudController::class, Action::DELETE, $id), [
            'token' => $this->sessionCsrfToken('ea-delete'),
        ]);
        self::assertResponseRedirects(null, 302);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM page'));
        self::assertSame([], $this->homeAboutLinks());
    }

    public function testFooterShowsDefaultCopyrightAndCookieButton(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame('© 2026 Ziyada', trim($crawler->filter('.zy-footer__copy')->text()));
        self::assertCount(1, $crawler->filter('footer.zy-footer button.zy-footer__cookie-button'));
    }

    public function testSkipLinkTargetsTheSingleMainLandmark(): void
    {
        $crawler = $this->client->request('GET', '/faq');

        self::assertResponseIsSuccessful();
        $skip = $crawler->filter('body > a.zy-skip-link');
        self::assertCount(1, $skip);
        self::assertSame('#contenu', $skip->attr('href'));
        self::assertSame('zy-skip-link', $crawler->filter('body > *')->first()->attr('class'), 'Premier élément du <body>.');
        self::assertCount(1, $crawler->filter('main'));
        self::assertCount(1, $crawler->filter('main#contenu[tabindex="-1"]'));
    }

    public function testHeaderHasNoHeadingAndLabelledNavigation(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('header.zy-header h1, header.zy-header h2'));
        self::assertCount(1, $crawler->filter('header.zy-header nav[aria-label="Navigation principale"]'));
        self::assertCount(1, $crawler->filter('dialog#zy-drawer nav[aria-label="Navigation mobile"]'));
        self::assertCount(1, $crawler->filter('header.zy-header [data-zy-cart-count][hidden]'));
    }

    public function testMiniCartPanelIsRenderedHiddenUnderTheCartLink(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        $minicart = $crawler->filter('header.zy-header li[data-zy-minicart]');
        self::assertCount(1, $minicart);
        // L'icône reste un lien vers /cart (tactile, sans JS) ; le panneau suit le lien (ordre de tabulation).
        self::assertSame('/cart', $minicart->filter('a[data-zy-cart-link]')->attr('href'));
        self::assertCount(1, $minicart->filter('a[data-zy-cart-link] + #zy-minicart[role="region"][aria-label="Aperçu du panier"][hidden]'));
        self::assertSame(['Sous-total HT', 'TVA', 'Sous-total TTC'], $this->texts($minicart, '.zy-minicart__totals dt'));
        self::assertSame(
            ['/cart' => 'Voir le panier', '/checkout' => 'Paiement'],
            $this->links($minicart, '.zy-minicart__buttons a'),
        );
        self::assertSame(['/' => "Retour à l'accueil"], $this->links($minicart, '[data-zy-minicart-empty][hidden] a'));
        self::assertSame(['Votre panier est vide'], $this->texts($minicart, '[data-zy-minicart-empty] p'));
    }

    public function testMiniCartIsAbsentOnTheCartPage(): void
    {
        $crawler = $this->client->request('GET', '/cart');

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('[data-zy-minicart], #zy-minicart'));
        self::assertCount(1, $crawler->filter('header.zy-header a[data-zy-cart-link][href="/cart"][aria-current="page"]'));
    }

    public function testCurrentPageIsMarkedInHeaderAndDrawer(): void
    {
        $crawler = $this->client->request('GET', '/faq');

        self::assertResponseIsSuccessful();
        self::assertSame(['FAQ'], $this->texts($crawler, '.zy-header__nav [aria-current="page"]'));
        self::assertSame(['FAQ'], $this->texts($crawler, '#zy-drawer [aria-current="page"]'));
    }

    public function testCurrentCategoryIsMarked(): void
    {
        $this->createCategory('Huiles', 'huiles', '2026-01-01');
        $this->createCategory('Savons', 'savons', '2026-01-02');

        $crawler = $this->client->request('GET', '/categorie/savons');

        self::assertResponseIsSuccessful();
        self::assertSame(['Savons'], $this->texts($crawler, '.zy-header__nav [aria-current="page"]'));
        self::assertSame(['Savons'], $this->texts($crawler, '#zy-drawer [aria-current="page"]'));
    }

    private function createCategory(string $title, string $slug, string $createdAt): Category
    {
        $category = (new Category())->setTitle($title)->setSlug($slug)->setCreatedAt(new \DateTimeImmutable($createdAt));
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    private function submitPageForm(string $url, string $title, string $slug): void
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Page"]')->form();
        $values = $form->getPhpValues();
        $values['Page'] = array_merge($values['Page'], [
            'title' => $title,
            'slug' => $slug,
            'content' => '<p>Contenu.</p>',
        ]);
        // EasyAdmin nomme le bouton « ea[newForm][btn] » en création comme en modification.
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);
    }

    /** @return array<string, string> href => texte des liens /page/{slug} du pied de page */
    private function footerPageLinks(): array
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $this->links($crawler, 'footer.zy-footer a[href^="/page/"]');
    }

    /** @return array<string, string> href => texte des liens du bloc « À propos » de l'accueil */
    private function homeAboutLinks(): array
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('section.zy-about'), 'Bloc affiché même sans la page.');

        return $this->links($crawler, 'section.zy-about a');
    }

    /** @return array<string, string> href => texte */
    private function links(Crawler $crawler, string $selector): array
    {
        $links = [];
        $crawler->filter($selector)->each(function (Crawler $a) use (&$links): void {
            $links[(string) $a->attr('href')] = trim($a->text());
        });

        return $links;
    }

    /** @return list<string> */
    private function texts(Crawler $crawler, string $selector): array
    {
        return array_values($crawler->filter($selector)->each(static fn (Crawler $node): string => trim($node->text())));
    }
}
