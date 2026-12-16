<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Entity\Product;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Page catégorie en /categorie/{slug} (phase 1) : l'ancienne URL /category/{nom} répond 404,
 * sans redirection ; titre neutre.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin ; Setting de base créé par
 * app:setting:init, comme sur une base neuve. Sitemap et canonical : voir CategorySeoIndexableTest.
 */
final class CategoryPageTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testCategoryPageIsServedAtCategorieSlug(): void
    {
        $this->createCategory('Huiles', 'huiles');

        $crawler = $this->client->request('GET', '/categorie/huiles');

        self::assertResponseIsSuccessful();
        $title = trim($crawler->filter('title')->text());
        self::assertStringStartsWith('Huiles | ', $title);
        self::assertStringNotContainsStringIgnoringCase('miel', $title);
    }

    public function testUnknownSlugIsNotFound(): void
    {
        $this->client->request('GET', '/categorie/inconnue');

        self::assertResponseStatusCodeSame(404);
    }

    public function testOldCategoryUrlIsNotFound(): void
    {
        $this->createCategory('Huiles', 'huiles');

        $this->client->request('GET', '/category/huiles');

        self::assertResponseStatusCodeSame(404);
    }

    public function testProductBreadcrumbLinksToTheCategoryPage(): void
    {
        $category = $this->createCategory('Huiles', 'huiles');
        $product = (new Product())
            ->setTitle('Huile de nigelle')
            ->setSlug('huile-de-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        $product->addCategory($category);
        $this->em->persist($product);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        self::assertGreaterThan(0, $crawler->filter('a[href$="/categorie/huiles"]')->count(), 'Fil d\'Ariane vers /categorie/huiles.');
        self::assertCount(0, $crawler->filter('a[href*="/category/"]'));
    }

    private function createCategory(string $title, string $slug): Category
    {
        $category = (new Category())->setTitle($title)->setSlug($slug);
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }
}
