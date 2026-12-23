<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Entity\Wishlist;
use App\Tests\Functional\Admin\AdminWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Les pages de la vitrine ne vont jamais dans un cache partagé (décision du 2026-12-23) :
 * l'état des favoris (wishlist_product_ids()) et du compte (app.user, app.flashes) y est rendu
 * côté serveur. Garde-fou : Cache-Control contient « private », ni « public » ni « s-maxage »,
 * pour un visiteur comme pour un client connecté avec un favori.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 */
final class HttpCacheHeadersTest extends AdminWebTestCase
{
    private Product $liked;

    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();

        // 17 produits : une page 2 sur l'accueil ; le 1er (en favori) en tête de l'accueil et de la catégorie.
        $category = (new Category())->setTitle('Huiles')->setSlug('huiles');
        $this->em->persist($category);
        for ($i = 1; $i <= 17; ++$i) {
            $product = (new Product())
                ->setTitle(sprintf('Produit %02d', $i))
                ->setSlug(sprintf('produit-%02d', $i))
                ->setDescription('Description de test.')
                ->setRegularPrice(1290)
                ->setStock(10)
                ->setIsAvailable(true);
            $product->addCategory($category);
            $this->em->persist($product);
            $this->liked ??= $product;
        }
        $this->em->flush();
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function storefrontPages(): iterable
    {
        foreach (['/', '/?page=2', '/categorie/huiles'] as $url) {
            yield $url.', visiteur' => [$url, false];
            yield $url.', client avec un favori' => [$url, true];
        }
    }

    #[DataProvider('storefrontPages')]
    public function testStorefrontPageIsNeverStoredByASharedCache(string $url, bool $loggedIn): void
    {
        if ($loggedIn) {
            $this->client->loginUser($this->createCustomerWithFavorite());
        }

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        if ($loggedIn && $url !== '/?page=2') {
            self::assertCount(1, $crawler->filter('button.add-to-wishlist[aria-pressed="true"]'), 'La page rend bien le favori.');
        }

        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringNotContainsString('public', $cacheControl);
        self::assertStringNotContainsString('s-maxage', $cacheControl);
    }

    private function createCustomerWithFavorite(): User
    {
        $customer = $this->createUser('ROLE_USER');
        $this->em->persist((new Wishlist($customer))->addProduct($this->liked));
        $this->em->flush();

        return $customer;
    }
}
