<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Entity\Media;
use App\Entity\Product;
use App\Entity\Wishlist;
use App\Enum\MediaType;
use App\Enum\NetQuantityUnit;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Carte produit Ziyada (components/_product_card.html.twig) sur la page catégorie (phase 2.2) :
 * un seul lien vers la fiche, « + » étiqueté et en nofollow, cœur favoris en bouton aria-pressed,
 * badge « Nouveau », « Rupture de stock », pause qualité, champs facultatifs, chargement des images.
 *
 * Base SQLite et client de AdminWebTestCase ; Setting de base créé par app:setting:init.
 */
final class ProductCardTest extends AdminWebTestCase
{
    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();

        $this->category = (new Category())->setTitle('Huiles')->setSlug('huiles');
        $this->em->persist($this->category);
        $this->em->flush();
    }

    public function testCardHasASingleLinkToTheProductPageOnItsTitle(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle');

        $card = $this->card($this->categoryPage());
        $links = $card->filter('a[href$="/produits/huile-de-nigelle"]');

        self::assertCount(1, $links, 'Un seul lien vers la fiche par carte.');
        self::assertSame('Huile de nigelle', trim($links->text()));
        self::assertCount(1, $card->filter('.zy-card__title a.zy-card__link'), 'Le lien est le titre.');
    }

    public function testAddButtonNamesTheProductAndIsNofollow(): void
    {
        $product = $this->createProduct('huile-de-nigelle', 'Huile de nigelle');

        $add = $this->card($this->categoryPage())->filter('a.add-to-cart');

        self::assertCount(1, $add);
        self::assertSame('Ajouter Huile de nigelle au panier', $add->attr('aria-label'));
        self::assertSame('nofollow', $add->attr('rel'));
        self::assertSame('/cart/add/'.$product->getId().'/1', $add->attr('href'));
        self::assertSame((string) $product->getId(), $add->attr('data-product-id'));
    }

    public function testFocusOrderIsTitleThenAddThenWishlist(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle');

        $focusable = $this->card($this->categoryPage())->filter('a, button')->each(
            static fn (Crawler $node): string => (string) $node->attr('class'),
        );

        self::assertSame(['zy-card__link', 'zy-card__add add-to-cart', 'zy-card__wish add-to-wishlist'], $focusable);
    }

    public function testOutOfStockCardShowsALabelInsteadOfTheAddButton(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static fn (Product $p) => $p->setStock(0));

        $card = $this->card($this->categoryPage());

        self::assertSame('Rupture de stock', trim($card->filter('.zy-card__status')->text()));
        self::assertCount(0, $card->filter('.add-to-cart'));
        self::assertStringContainsString('zy-card--unavailable', (string) $card->attr('class'));
    }

    public function testUnlimitedStockIsNotOutOfStock(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static fn (Product $p) => $p->setStock(null));

        $card = $this->card($this->categoryPage());

        self::assertCount(1, $card->filter('.add-to-cart'), 'Stock null = illimité.');
        self::assertCount(0, $card->filter('.zy-card__status'));
    }

    public function testQualityHoldShowsAButtonThatOpensTheExistingModal(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static function (Product $p): void {
            $p->setQualityHoldLabel('Lot en contrôle')->setQualityHoldReason('Contrôle en cours sur ce lot.');
        });

        $card = $this->card($this->categoryPage());
        $button = $card->filter('button[data-quality-modal]');

        self::assertCount(1, $button);
        self::assertSame('Lot en contrôle', trim($button->text()));
        self::assertSame('Huile de nigelle', $button->attr('data-quality-title'));
        self::assertSame('Lot en contrôle', $button->attr('data-quality-label'));
        self::assertSame('Contrôle en cours sur ce lot.', $button->attr('data-quality-reason'));
        self::assertSame('Voir pourquoi Huile de nigelle n\'est pas disponible', $button->attr('aria-label'));
        self::assertCount(0, $card->filter('.add-to-cart'), 'Pas d\'ajout au panier pendant la pause.');
        self::assertCount(1, $this->categoryPage()->filter('#qualityHoldModal'), 'La modale existante est sur la page.');
    }

    public function testNewArrivalBadge(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static fn (Product $p) => $p->setIsNewArrival(true));
        $this->createProduct('savon-nigelle', 'Savon à la nigelle', static fn (Product $p) => $p->setIsNewArrival(false));

        $cards = $this->categoryPage()->filter('.zy-card');

        self::assertSame('Nouveau', trim($cards->eq(0)->filter('.zy-card__badge')->text()));
        self::assertCount(0, $cards->eq(1)->filter('.zy-card__badge'));
    }

    public function testAccrocheAndQuantityAreShownWhenFilled(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static function (Product $p): void {
            $p->setAccroche('Pressée à froid.')->setNetQuantity(100)->setNetQuantityUnit(NetQuantityUnit::Ml)->setRegularPrice(1290);
        });

        $card = $this->card($this->categoryPage());

        self::assertSame('Pressée à froid.', trim($card->filter('.zy-card__accroche')->text()));
        self::assertSame("12,90\u{a0}€", trim($card->filter('.zy-card__amount')->text()));
        self::assertSame('· 100 ml', trim($card->filter('.zy-card__quantity')->text()));
    }

    public function testAccrocheAndQuantityAreAbsentWhenEmpty(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle');

        $card = $this->card($this->categoryPage());

        self::assertCount(0, $card->filter('.zy-card__accroche'));
        self::assertCount(0, $card->filter('.zy-card__quantity'));
        self::assertStringNotContainsString('·', $card->filter('.zy-card__price')->text(), 'Pas de séparateur orphelin.');
    }

    public function testPriceIsTheEffectivePriceOnlyWithoutStrikethroughRatingOrCompare(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle', static fn (Product $p) => $p->setRegularPrice(1990)->setSoldePrice(1490));

        $card = $this->card($this->categoryPage());

        self::assertSame("14,90\u{a0}€", trim($card->filter('.zy-card__amount')->text()));
        self::assertStringNotContainsString('19,90', $card->text());
        self::assertCount(0, $card->filter('.add-to-compare, [aria-label^="Note"], del, s'));
    }

    public function testWishlistButtonIsNotPressedForAVisitor(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle');

        $wish = $this->card($this->categoryPage())->filter('button.add-to-wishlist');

        self::assertCount(1, $wish);
        self::assertSame('false', $wish->attr('aria-pressed'));
        self::assertSame('button', $wish->attr('type'));
        self::assertSame('Mettre Huile de nigelle en favori', $wish->attr('aria-label'));
    }

    public function testWishlistButtonIsPressedForACustomerWhoLikedTheProduct(): void
    {
        $liked = $this->createProduct('huile-de-nigelle', 'Huile de nigelle');
        $this->createProduct('savon-nigelle', 'Savon à la nigelle');
        $customer = $this->createUser('ROLE_USER');
        $wishlist = (new Wishlist($customer))->addProduct($liked);
        $this->em->persist($wishlist);
        $this->em->flush();
        $this->client->loginUser($customer);

        $cards = $this->categoryPage()->filter('.zy-card');

        self::assertSame('true', $cards->eq(0)->filter('button.add-to-wishlist')->attr('aria-pressed'));
        self::assertSame('false', $cards->eq(1)->filter('button.add-to-wishlist')->attr('aria-pressed'));
    }

    public function testFirstRowLoadsEagerlyAndTheRestLazily(): void
    {
        for ($i = 1; $i <= 6; ++$i) {
            $this->createProduct(sprintf('produit-%02d', $i), sprintf('Produit %02d', $i), static function (Product $p) use ($i): void {
                $p->addMedia((new Media())->setType(MediaType::Image)->setFilename(sprintf('produit-%02d.jpg', $i))->setAlt(sprintf('Flacon %02d', $i))->setPosition(0));
            });
        }

        $images = $this->categoryPage()->filter('.zy-card__img');

        self::assertSame(['eager', 'eager', 'eager', 'eager', 'lazy', 'lazy'], $images->each(static fn (Crawler $img): string => (string) $img->attr('loading')));
        self::assertSame('high', $images->eq(0)->attr('fetchpriority'));
        self::assertCount(1, $this->categoryPage()->filter('.zy-card__img[fetchpriority]'), 'Seule la 1re image est prioritaire.');
        self::assertSame('/assets/images/products/produit-01-thumb.webp', $images->eq(0)->attr('src'));
        self::assertSame('Flacon 01', $images->eq(0)->attr('alt'), 'Texte alternatif du média.');
        self::assertSame(['650', '650'], [$images->eq(0)->attr('width'), $images->eq(0)->attr('height')]);
    }

    public function testCategoryPageHasASingleH1AndABreadcrumb(): void
    {
        $this->createProduct('huile-de-nigelle', 'Huile de nigelle');
        $this->createProduct('savon-nigelle', 'Savon à la nigelle');

        $crawler = $this->categoryPage();

        self::assertCount(1, $crawler->filter('h1'));
        self::assertSame('Huiles', trim($crawler->filter('h1')->text()));
        self::assertSame('2 produits', trim($crawler->filter('.zy-category__count')->text()));
        self::assertSame(['Accueil', 'Huiles'], $crawler->filter('nav[aria-label="Fil d\'Ariane"] li')->each(static fn (Crawler $li): string => trim($li->text())));
        self::assertSame('Huiles', trim($crawler->filter('nav[aria-label="Fil d\'Ariane"] [aria-current="page"]')->text()));
        self::assertCount(2, $crawler->filter('.zy-grid h2.zy-card__title'), 'Titres des cartes en h2 sous le h1.');
        self::assertStringNotContainsStringIgnoringCase('miel', $crawler->filter('main')->text());
        self::assertStringContainsString('zy-page-cream', (string) $crawler->filter('body')->attr('class'));
    }

    public function testCreamBackgroundIsLimitedToTheCategoryPage(): void
    {
        $crawler = $this->client->request('GET', '/faq');

        self::assertResponseIsSuccessful();
        self::assertNull($crawler->filter('body')->attr('class'));
    }

    private function categoryPage(): Crawler
    {
        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function card(Crawler $crawler): Crawler
    {
        $cards = $crawler->filter('.zy-card');
        self::assertCount(1, $cards);

        return $cards;
    }

    /** @param (callable(Product): mixed)|null $configure */
    private function createProduct(string $slug, string $title, ?callable $configure = null): Product
    {
        $product = (new Product())
            ->setTitle($title)
            ->setSlug($slug)
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        $product->addCategory($this->category);
        if ($configure !== null) {
            $configure($product);
        }
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }
}
