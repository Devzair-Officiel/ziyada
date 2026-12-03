<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Product;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Mise en pause qualité (Product::isOnQualityHold()) : l'ajout au panier est refusé par le serveur,
 * quel que soit le bouton affiché, et la fiche ne propose l'ajout au panier ni du produit en pause
 * ni d'un produit lié en pause.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin ; Setting de base créé par
 * app:setting:init, comme sur une base neuve (le panier en a besoin).
 */
final class QualityHoldTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testAddToCartIsRefusedByTheServerDuringAHold(): void
    {
        $product = $this->createProduct('huile-de-nigelle', onHold: true);

        $this->client->request('GET', '/cart/add/'.$product->getId().'/1');

        self::assertResponseStatusCodeSame(400);
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame(['error' => 'Ce produit est temporairement retiré de la vente pour un contrôle qualité.'], $body);
        self::assertSame([], $this->cartItems(), 'Panier vide après le refus.');
    }

    public function testAddToCartWorksWithoutAHold(): void
    {
        $product = $this->createProduct('huile-de-nigelle', onHold: false);

        $this->client->request('GET', '/cart/add/'.$product->getId().'/1');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->cartItems(), 'Le même produit sans pause entre au panier.');
    }

    public function testProductPageShowsANeutralDefaultLabelAndNoAddToCart(): void
    {
        $product = $this->createProduct('huile-de-nigelle', onHold: true);

        $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.nide-pd__quality-hold-hd strong', 'Produit actuellement indisponible');
        self::assertSelectorTextNotContains('body', 'Miel');
        self::assertSelectorNotExists(sprintf('a[href="/cart/add/%d/1"]', $product->getId()));
    }

    public function testRelatedProductOnHoldHasNoAddToCartButton(): void
    {
        $product = $this->createProduct('savon-au-karite', onHold: false);
        $relatedOnHold = $this->createProduct('huile-de-nigelle', onHold: true);
        $relatedAvailable = $this->createProduct('gelules-de-nigelle', onHold: false);
        $product->addRelatedProduct($relatedOnHold)->addRelatedProduct($relatedAvailable);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/produits/savon-au-karite');

        self::assertResponseIsSuccessful();
        $related = $crawler->filter('.nide-pd__related');
        self::assertCount(0, $related->filter(sprintf('a[href="/cart/add/%d/1"]', $relatedOnHold->getId())), 'Pas d\'ajout au panier pour le produit lié en pause.');
        self::assertCount(1, $related->filter(sprintf('a[href="/cart/add/%d/1"]', $relatedAvailable->getId())), 'Ajout au panier conservé pour le produit lié disponible.');
    }

    private function createProduct(string $slug, bool $onHold): Product
    {
        $product = (new Product())
            ->setTitle('Produit '.$slug)
            ->setSlug($slug)
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        if ($onHold) {
            $product->setQualityHoldReason('Contrôle en cours sur ce lot.');
        }
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    /** @return array<mixed> */
    private function cartItems(): array
    {
        $this->client->request('GET', '/cart/get');
        self::assertResponseIsSuccessful();
        /** @var array{items: array<mixed>} $cart */
        $cart = json_decode((string) $this->client->getResponse()->getContent(), true);

        return $cart['items'];
    }
}
