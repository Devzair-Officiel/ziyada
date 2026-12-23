<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Product;
use App\Tests\Functional\Admin\AdminWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Accueil en catalogue complet paginé (phase 2.2, PR 2a) : produits disponibles
 * seulement, 16 par page, mêmes règles d'URL que les catégories (?page=1 → 301,
 * numéro invalide ou hors limites → 404). La page 1 porte l'intro et les données
 * du site ; les pages suivantes, la suite du catalogue sous leur propre titre.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 */
final class HomePaginationTest extends AdminWebTestCase
{
    private const DESCRIPTION = 'Ziyada, boutique en ligne de produits naturels de bien-être : huiles, gélules, gummies, savons, résines et déodorants.';

    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testSeventeenProductsSpreadOverTwoPagesInStableOrderWithoutDuplicates(): void
    {
        $expected = $this->createProducts(17);

        $first = $this->productSlugs($this->client->request('GET', '/'));
        self::assertResponseIsSuccessful();
        $second = $this->productSlugs($this->client->request('GET', '/?page=2'));
        self::assertResponseIsSuccessful();

        self::assertCount(16, $first);
        self::assertCount(1, $second);
        self::assertSame($expected, [...$first, ...$second], 'Ordre par id, sans doublon ni oubli.');
    }

    public function testUnavailableProductsAreNotListedNorCounted(): void
    {
        $this->createProducts(2);
        $this->createProducts(1, 'retire', available: false);

        $crawler = $this->client->request('GET', '/');

        self::assertSame(['produit-01', 'produit-02'], $this->productSlugs($crawler));
        self::assertSame('2 produits', trim($crawler->filter('.zy-home__count')->text()));
    }

    public function testFirstPageHasTheIntroASingleH1AndCardTitlesInH2(): void
    {
        $this->createProducts(3);

        $crawler = $this->client->request('GET', '/');

        $h1 = $crawler->filter('h1');
        self::assertCount(1, $h1);
        self::assertSame('Produits naturels de bien-être', trim($h1->text()));
        self::assertCount(1, $crawler->filter('#catalogue .zy-home__intro svg.zy-home__ornament[aria-hidden="true"]'));
        self::assertSame('3 produits', trim($crawler->filter('.zy-home__count')->text()));
        self::assertCount(3, $crawler->filter('.zy-grid h2.zy-card__title'));
        self::assertCount(0, $crawler->filter('.zy-breadcrumb'), 'Pas de fil d\'Ariane visible sur l\'accueil.');
    }

    public function testOldHomeSectionsAreGoneAndTheHeaderStaysOpaque(): void
    {
        $this->createProducts(3);

        $crawler = $this->client->request('GET', '/');

        self::assertSame('zy-page-cream', $crawler->filter('body')->attr('class'));
        self::assertCount(0, $crawler->filter('.zy-header--overlay'), 'Sans image d\'accueil déposée (dossier des tests vide) : en-tête opaque.');
        foreach (['.banner_section', '.carousel', '.nide-reassurance', '.nide-selection-intro', '.nide-tabs', '.nide-trust', '.nide-faq', 'video'] as $selector) {
            self::assertCount(0, $crawler->filter($selector), $selector);
        }
    }

    public function testFollowingPagesHaveTheirOwnH1AndBreadcrumbWithoutTheIntro(): void
    {
        $this->createProducts(17);

        $crawler = $this->client->request('GET', '/?page=2');

        $h1 = $crawler->filter('h1');
        self::assertCount(1, $h1);
        self::assertSame('Tous nos produits — page 2', trim($h1->text()));
        self::assertCount(0, $crawler->filter('.zy-home__intro'));
        self::assertSame('17 produits', trim($crawler->filter('.zy-home__count')->text()));

        $breadcrumb = $crawler->filter('nav.zy-breadcrumb');
        self::assertSame('/', $breadcrumb->filter('a')->attr('href'));
        self::assertSame('Tous nos produits — page 2', trim($breadcrumb->filter('[aria-current="page"]')->text()));
    }

    public function testPageOneParameterRedirectsPermanentlyToTheUrlWithoutParameter(): void
    {
        $this->createProducts(17);

        $this->client->request('GET', '/?page=1');
        self::assertResponseStatusCodeSame(301);
        self::assertResponseHeaderSame('Location', '/');

        // Les autres paramètres (suivi de campagne…) sont conservés.
        $this->client->request('GET', '/?utm_source=lettre&page=1');
        self::assertResponseStatusCodeSame(301);
        self::assertResponseHeaderSame('Location', '/?utm_source=lettre');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPages(): iterable
    {
        yield 'au-delà de la dernière page' => ['page=3'];
        yield 'zéro' => ['page=0'];
        yield 'négatif' => ['page=-1'];
        yield 'texte' => ['page=abc'];
        yield 'décimal' => ['page=2.5'];
        yield 'vide' => ['page='];
        yield 'zéro initial' => ['page=02'];
        yield 'tableau' => ['page[]=2'];
    }

    #[DataProvider('invalidPages')]
    public function testInvalidOrOutOfRangePageIsNotFound(string $query): void
    {
        $this->createProducts(17);

        $this->client->request('GET', '/?' . $query);

        self::assertResponseStatusCodeSame(404);
    }

    public function testEmptyCatalogueHasOnlyAFirstPage(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Aucun produit disponible pour le moment.', $crawler->filter('#catalogue')->text());
        self::assertCount(0, $crawler->filter('.zy-home__count'));
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));

        $this->client->request('GET', '/?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testNoPaginationWhenEverythingFitsOnOnePage(): void
    {
        $this->createProducts(16);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(16, $this->productSlugs($crawler));
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));

        $this->client->request('GET', '/?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPaginationLinksPointToTheHomeUrls(): void
    {
        $this->createProducts(17);

        $first = $this->client->request('GET', '/')->filter('nav[aria-label="Pagination"]');
        self::assertSame('/', $first->filter('[aria-current="page"]')->attr('href'), 'Page 1 sans paramètre.');
        self::assertSame('/?page=2', $first->filter('a[rel="next"]')->attr('href'));

        $second = $this->client->request('GET', '/?page=2')->filter('nav[aria-label="Pagination"]');
        self::assertSame('/?page=2', $second->filter('[aria-current="page"]')->attr('href'));
        self::assertSame('/', $second->filter('a[rel="prev"]')->attr('href'), 'Retour en page 1 sans ?page=1.');
    }

    public function testFirstPageSeo(): void
    {
        $this->createProducts(17);

        $crawler = $this->client->request('GET', '/');

        self::assertSame('Produits naturels de bien-être | Ziyada', trim($crawler->filter('title')->text()));
        self::assertSame(self::DESCRIPTION, $crawler->filter('meta[name="description"]')->attr('content'));

        $canonical = (string) $crawler->filter('link[rel="canonical"]')->attr('href');
        self::assertStringEndsWith('/', $canonical);
        self::assertStringNotContainsString('?', $canonical);
        self::assertSame($canonical, $crawler->filter('meta[property="og:url"]')->attr('content'));

        self::assertSame($canonical, $this->jsonLd($crawler, 'WebPage')['url']);
        self::assertSame($canonical, $this->jsonLd($crawler, 'WebSite')['url']);
        self::assertSame('Ziyada', $this->jsonLd($crawler, 'Organization')['name']);
        $breadcrumb = $this->jsonLd($crawler, 'BreadcrumbList');
        self::assertCount(1, $breadcrumb['itemListElement']);
    }

    public function testFollowingPageSeo(): void
    {
        $this->createProducts(17);

        $first = $this->client->request('GET', '/');
        $second = $this->client->request('GET', '/?page=2');

        self::assertSame('Tous nos produits — page 2 | Ziyada', trim($second->filter('title')->text()));
        self::assertSame('Tous nos produits — page 2 | Ziyada', $second->filter('meta[property="og:title"]')->attr('content'));
        self::assertSame('Page 2 — ' . self::DESCRIPTION, $second->filter('meta[name="description"]')->attr('content'));

        $firstCanonical = (string) $first->filter('link[rel="canonical"]')->attr('href');
        $secondCanonical = (string) $second->filter('link[rel="canonical"]')->attr('href');
        self::assertSame($firstCanonical . '?page=2', $secondCanonical);
        self::assertSame($secondCanonical, $second->filter('meta[property="og:url"]')->attr('content'));

        $collection = $this->jsonLd($second, 'CollectionPage');
        self::assertSame($secondCanonical, $collection['url']);
        self::assertSame('Tous nos produits — page 2', $collection['name']);
        $breadcrumb = $this->jsonLd($second, 'BreadcrumbList');
        self::assertSame($firstCanonical, $breadcrumb['itemListElement'][0]['item']);
        self::assertSame($secondCanonical, end($breadcrumb['itemListElement'])['item']);

        // Les données qui décrivent le site restent sur la page 1.
        foreach (['WebSite', 'Organization'] as $type) {
            self::assertFalse($this->hasJsonLd($second, $type), $type);
        }
    }

    /**
     * @return list<string> slugs dans l'ordre de création (ids croissants)
     */
    private function createProducts(int $count, string $prefix = 'produit', bool $available = true): array
    {
        $slugs = [];
        for ($i = 1; $i <= $count; ++$i) {
            $slug = sprintf('%s-%02d', $prefix, $i);
            $product = (new Product())
                ->setTitle(sprintf('Produit %02d', $i))
                ->setSlug($slug)
                ->setDescription('Description de test.')
                ->setRegularPrice(1290)
                ->setStock(10)
                ->setIsAvailable($available);
            $this->em->persist($product);
            $slugs[] = $slug;
        }
        $this->em->flush();

        return $slugs;
    }

    /**
     * @return list<string>
     */
    private function productSlugs(Crawler $crawler): array
    {
        return $crawler->filter('.zy-grid a.zy-card__link')->each(
            static fn (Crawler $link): string => basename((string) $link->attr('href')),
        );
    }

    private function hasJsonLd(Crawler $crawler, string $type): bool
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            if (\is_array($data) && ($data['@type'] ?? null) === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(Crawler $crawler, string $type): array
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            if (\is_array($data) && ($data['@type'] ?? null) === $type) {
                return $data;
            }
        }

        self::fail(sprintf('Pas de JSON-LD %s.', $type));
    }
}
