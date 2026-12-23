<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Tests\Functional\Admin\AdminWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Page catégorie paginée (phase 2.2) : 16 produits par page, page 1 sans paramètre,
 * pages suivantes en ?page=N ; ?page=1 redirige (301), un numéro invalide ou hors
 * limites répond 404 ; chaque page a son titre, sa description et sa canonique.
 * Seuls les produits disponibles (isAvailable) sont listés et comptés, comme sur l'accueil ;
 * un produit en rupture de stock reste listé.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 */
final class CategoryPaginationTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testCatalogPageSizeIsSixteen(): void
    {
        self::assertSame(16, ProductRepository::CATALOG_PAGE_SIZE);
    }

    public function testSeventeenProductsSpreadOverTwoPagesInStableOrderWithoutDuplicates(): void
    {
        $category = $this->createCategory();
        $expected = $this->createProducts($category, 17);

        $first = $this->productSlugs($this->client->request('GET', '/categorie/huiles'));
        self::assertResponseIsSuccessful();
        $second = $this->productSlugs($this->client->request('GET', '/categorie/huiles?page=2'));
        self::assertResponseIsSuccessful();

        self::assertCount(16, $first);
        self::assertCount(1, $second);
        self::assertSame($expected, [...$first, ...$second], 'Ordre par id, sans doublon ni oubli.');

        // Même page, même contenu.
        self::assertSame($first, $this->productSlugs($this->client->request('GET', '/categorie/huiles')));
    }

    public function testProductsOfOtherCategoriesAreNotListed(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 2);
        $other = $this->createCategory('Savons', 'savons');
        $this->createProducts($other, 1, 'savon');

        $slugs = $this->productSlugs($this->client->request('GET', '/categorie/huiles'));

        self::assertSame(['produit-01', 'produit-02'], $slugs);
    }

    public function testUnavailableProductIsNeitherListedNorCounted(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 1, 'retire', available: false);
        $this->createProducts($category, 2);

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();

        self::assertSame(['produit-01', 'produit-02'], $this->productSlugs($crawler));
        self::assertSame('2 produits', trim($crawler->filter('.zy-category__count')->text()));
        self::assertStringNotContainsString('retire-01', (string) $this->client->getResponse()->getContent());
    }

    public function testSixteenAvailableAndOneUnavailableFitOnASinglePage(): void
    {
        $category = $this->createCategory();
        $expected = $this->createProducts($category, 8);
        $this->createProducts($category, 1, 'retire', available: false);
        $expected = [...$expected, ...$this->createProducts($category, 8, 'suite')];

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();

        self::assertSame($expected, $this->productSlugs($crawler));
        self::assertSame('16 produits', trim($crawler->filter('.zy-category__count')->text()));
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));

        $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSeventeenAvailableAndOneUnavailableSpreadOverTwoPages(): void
    {
        $category = $this->createCategory();
        $expected = $this->createProducts($category, 8);
        $this->createProducts($category, 1, 'retire', available: false);
        $expected = [...$expected, ...$this->createProducts($category, 9, 'suite')];

        $first = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();
        $second = $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertResponseIsSuccessful();

        self::assertSame($expected, [...$this->productSlugs($first), ...$this->productSlugs($second)]);
        self::assertCount(1, $this->productSlugs($second));
        foreach ([$first, $second] as $crawler) {
            self::assertSame('17 produits', trim($crawler->filter('.zy-category__count')->text()));
        }
        self::assertSame('/categorie/huiles?page=2', $first->filter('nav[aria-label="Pagination"] a[rel="next"]')->attr('href'));
        self::assertCount(0, $second->filter('nav[aria-label="Pagination"] a[rel="next"]'), 'Page 2 = dernière page.');

        $this->client->request('GET', '/categorie/huiles?page=3');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCategoryWithOnlyUnavailableProductsShowsTheEmptyState(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 3, 'retire', available: false);

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();

        self::assertSame([], $this->productSlugs($crawler));
        self::assertStringContainsString('Aucun produit disponible', $crawler->filter('.category-page')->text());
        self::assertCount(0, $crawler->filter('.zy-category__count'));
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));
        self::assertCount(0, $crawler->filter('head link[rel="preload"][as="image"]'));

        $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testOutOfStockAvailableProductIsStillListed(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 1, 'rupture', stock: 0);

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();

        self::assertSame(['rupture-01'], $this->productSlugs($crawler));
        self::assertSame('1 produit', trim($crawler->filter('.zy-category__count')->text()));
        self::assertSame('Rupture de stock', trim($crawler->filter('.zy-card__status')->text()));
    }

    public function testPageOneParameterRedirectsPermanentlyToTheUrlWithoutParameter(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 17);

        $this->client->request('GET', '/categorie/huiles?page=1');
        self::assertResponseStatusCodeSame(301);
        self::assertResponseHeaderSame('Location', '/categorie/huiles');

        // Les autres paramètres (suivi de campagne…) sont conservés.
        $this->client->request('GET', '/categorie/huiles?utm_source=lettre&page=1');
        self::assertResponseStatusCodeSame(301);
        self::assertResponseHeaderSame('Location', '/categorie/huiles?utm_source=lettre');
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
        $category = $this->createCategory();
        $this->createProducts($category, 17);

        $this->client->request('GET', '/categorie/huiles?' . $query);

        self::assertResponseStatusCodeSame(404);
    }

    public function testEmptyCategoryHasOnlyAFirstPage(): void
    {
        $this->createCategory();

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Aucun produit disponible', $crawler->filter('.category-page')->text());
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));

        $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testNoPaginationWhenEverythingFitsOnOnePage(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 16);

        $crawler = $this->client->request('GET', '/categorie/huiles');

        self::assertCount(16, $this->productSlugs($crawler));
        self::assertCount(0, $crawler->filter('nav[aria-label="Pagination"]'));

        $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPaginationOnFirstPage(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 17);

        $nav = $this->client->request('GET', '/categorie/huiles')->filter('nav[aria-label="Pagination"]');

        self::assertCount(1, $nav);
        $current = $nav->filter('[aria-current="page"]');
        self::assertCount(1, $current);
        self::assertSame('/categorie/huiles', $current->attr('href'), 'Page 1 sans paramètre.');
        self::assertSame('Page 1', trim($current->text()));
        self::assertCount(0, $nav->filter('a[rel="prev"]'), 'Pas de page précédente : flèche inactive.');
        self::assertCount(1, $nav->filter('li[aria-hidden="true"] > .zy-pagination__arrow.is-disabled'));
        self::assertSame('/categorie/huiles?page=2', $nav->filter('a[rel="next"]')->attr('href'));
        self::assertSame('Page suivante', $nav->filter('a[rel="next"]')->attr('aria-label'));
        self::assertSame('/categorie/huiles?page=2', $nav->filter('a:not([rel]):not([aria-current])')->attr('href'));
    }

    public function testPaginationOnLastPage(): void
    {
        $category = $this->createCategory();
        $this->createProducts($category, 17);

        $nav = $this->client->request('GET', '/categorie/huiles?page=2')->filter('nav[aria-label="Pagination"]');

        self::assertSame('/categorie/huiles?page=2', $nav->filter('[aria-current="page"]')->attr('href'));
        self::assertSame('/categorie/huiles', $nav->filter('a[rel="prev"]')->attr('href'), 'Retour en page 1 sans ?page=1.');
        self::assertCount(0, $nav->filter('a[rel="next"]'));
        self::assertCount(1, $nav->filter('li[aria-hidden="true"] > .zy-pagination__arrow.is-disabled'));
    }

    public function testEachPageHasItsOwnTitleDescriptionAndCanonical(): void
    {
        $category = $this->createCategory();
        $category->setDescription('Huiles végétales pressées à froid, sélectionnées pour leur origine.');
        $this->createProducts($category, 17);

        $first = $this->client->request('GET', '/categorie/huiles');
        $second = $this->client->request('GET', '/categorie/huiles?page=2');

        self::assertSame('Huiles | Ziyada', trim($first->filter('title')->text()));
        self::assertSame('Huiles — page 2 | Ziyada', trim($second->filter('title')->text()));
        self::assertSame('Huiles — page 2 | Ziyada', $second->filter('meta[property="og:title"]')->attr('content'));

        $firstDescription = (string) $first->filter('meta[name="description"]')->attr('content');
        $secondDescription = (string) $second->filter('meta[name="description"]')->attr('content');
        self::assertSame('Huiles végétales pressées à froid, sélectionnées pour leur origine.', $firstDescription);
        self::assertSame('Page 2 — ' . $firstDescription, $secondDescription);
        self::assertLessThanOrEqual(160, mb_strlen($secondDescription));

        $firstCanonical = (string) $first->filter('link[rel="canonical"]')->attr('href');
        $secondCanonical = (string) $second->filter('link[rel="canonical"]')->attr('href');
        self::assertStringEndsWith('/categorie/huiles', $firstCanonical);
        self::assertSame($firstCanonical . '?page=2', $secondCanonical);
        self::assertSame($secondCanonical, $second->filter('meta[property="og:url"]')->attr('content'));

        $collection = $this->jsonLd($second, 'CollectionPage');
        self::assertSame($secondCanonical, $collection['url']);
        self::assertSame('Huiles', $collection['name']);
        $breadcrumb = $this->jsonLd($second, 'BreadcrumbList');
        self::assertSame($firstCanonical, end($breadcrumb['itemListElement'])['item'], 'Le fil d\'Ariane désigne la catégorie (page 1).');
    }

    public function testAdminTitleOverrideKeepsTheSiteNameAndGetsThePageNumber(): void
    {
        $category = $this->createCategory();
        $category->setSeoTitle('Huiles végétales naturelles');
        $this->createProducts($category, 17);

        $first = $this->client->request('GET', '/categorie/huiles');
        $second = $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertSame('Huiles végétales naturelles | Ziyada', trim($first->filter('title')->text()));
        self::assertSame('Huiles végétales naturelles — page 2 | Ziyada', trim($second->filter('title')->text()));

        $category->setSeoTitle('Huiles végétales naturelles | Ziyada');
        $this->em->flush();
        $second = $this->client->request('GET', '/categorie/huiles?page=2');
        self::assertSame('Huiles végétales naturelles — page 2 | Ziyada', trim($second->filter('title')->text()));
    }

    public function testAdminCanonicalOverrideAppliesToTheFirstPageOnly(): void
    {
        $category = $this->createCategory();
        $category->setSeoCanonicalOverride('https://ziyada.fr/categorie/huiles-vegetales');
        $this->createProducts($category, 17);

        $first = $this->client->request('GET', '/categorie/huiles');
        $second = $this->client->request('GET', '/categorie/huiles?page=2');

        self::assertSame('https://ziyada.fr/categorie/huiles-vegetales', $first->filter('link[rel="canonical"]')->attr('href'));
        self::assertStringEndsWith('/categorie/huiles?page=2', (string) $second->filter('link[rel="canonical"]')->attr('href'));
    }

    public function testIntroAndDescriptionAreShownOnTheFirstPageOnly(): void
    {
        $category = $this->createCategory();
        $category->setintro('<p>Texte d’introduction de la catégorie.</p>');
        $category->setDescription('<p>Texte de description de la catégorie.</p>');
        $this->createProducts($category, 17);

        $first = $this->client->request('GET', '/categorie/huiles')->filter('.category-page')->text();
        $second = $this->client->request('GET', '/categorie/huiles?page=2')->filter('.category-page')->text();

        self::assertStringContainsString('Texte d’introduction de la catégorie.', $first);
        self::assertStringContainsString('Texte de description de la catégorie.', $first);
        self::assertStringNotContainsString('Texte d’introduction de la catégorie.', $second);
        self::assertStringNotContainsString('Texte de description de la catégorie.', $second);
    }

    private function createCategory(string $title = 'Huiles', string $slug = 'huiles'): Category
    {
        $category = (new Category())->setTitle($title)->setSlug($slug);
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    /**
     * @return list<string> slugs dans l'ordre de création (ids croissants)
     */
    private function createProducts(Category $category, int $count, string $prefix = 'produit', bool $available = true, int $stock = 10): array
    {
        $slugs = [];
        for ($i = 1; $i <= $count; ++$i) {
            $slug = sprintf('%s-%02d', $prefix, $i);
            $product = (new Product())
                ->setTitle(sprintf('Produit %02d', $i))
                ->setSlug($slug)
                ->setDescription('Description de test.')
                ->setRegularPrice(1290)
                ->setStock($stock)
                ->setIsAvailable($available);
            $product->addCategory($category);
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
