<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\NetQuantityUnit;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Fiche produit bien-être (phase 1) : sections Ingrédients, Conseils d'utilisation et Précautions
 * d'emploi, contenance, accroche sur les cartes ; plus de profil gustatif ni d'analyse labo.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin.
 */
final class ProductPageTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testFilledSectionsAreShownWithAnchors(): void
    {
        $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            $product
                ->setIngredients('<div>Huile de graines de nigelle</div>')
                ->setUsageInstructions('<div>Une cuillère à café par jour.</div>')
                ->setPrecautions('<div>Tenir hors de portée des enfants.</div>');
        });

        $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('#pd-ingredients h2', 'Ingrédients');
        self::assertSelectorTextContains('#pd-ingredients', 'Huile de graines de nigelle');
        self::assertSelectorTextSame('#pd-conseils h2', "Conseils d'utilisation");
        self::assertSelectorTextContains('#pd-conseils', 'Une cuillère à café par jour.');
        self::assertSelectorTextSame('#pd-precautions h2', "Précautions d'emploi");
        self::assertSelectorTextContains('#pd-precautions', 'Tenir hors de portée des enfants.');
    }

    public function testEmptySectionsAreHidden(): void
    {
        $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            // Balisage laissé par Trix quand le champ est vidé.
            $product->setIngredients('<div><br></div>')->setUsageInstructions('   ');
        });

        $crawler = $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        foreach (['#pd-ingredients', '#pd-conseils', '#pd-precautions'] as $selector) {
            self::assertCount(0, $crawler->filter($selector), $selector.' masquée.');
        }
    }

    public function testSectionHtmlIsSanitized(): void
    {
        $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            $product->setIngredients('<div>Nigelle<script>alert(1)</script><img src="x" onerror="alert(2)"></div>');
        });

        $crawler = $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        $section = $crawler->filter('#pd-ingredients');
        self::assertCount(1, $section);
        self::assertStringContainsString('Nigelle', $section->text());
        self::assertCount(0, $section->filter('script'));
        self::assertStringNotContainsString('onerror', $section->html());
        self::assertStringNotContainsString('alert(1)', $section->html());
    }

    public function testNoTastingProfileNorLabAnalysis(): void
    {
        $this->createProduct('huile-de-nigelle');

        $this->client->request('GET', '/produits/huile-de-nigelle');

        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        foreach (['Profil gustatif', 'Analyse labo', 'Analyse laboratoire', 'Texture', 'Poids net'] as $text) {
            self::assertStringNotContainsStringIgnoringCase($text, $html, $text.' absent de la fiche.');
        }
        self::assertSelectorTextSame('.nide-pd__tab[data-tab="caract"]', 'Caractéristiques');
    }

    public function testNetQuantityIsShownNextToThePrice(): void
    {
        $this->createProduct('nigelle-gelules', static function (Product $product): void {
            $product->setNetQuantity(60)->setNetQuantityUnit(NetQuantityUnit::Gelules)->setWeightGrams(120);
        });

        $crawler = $this->client->request('GET', '/produits/nigelle-gelules');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.nide-pd__price-unit', '/ 60 gélules');
        self::assertStringContainsString('60 gélules', $crawler->filter('.nide-pd__charac-val')->text());
        // Le poids d'expédition n'est pas affiché en vitrine.
        self::assertStringNotContainsString('120 g', (string) $this->client->getResponse()->getContent());
    }

    public function testCardsShowTheAccroche(): void
    {
        $category = (new Category())->setTitle('Huiles')->setSlug('huiles');
        $this->em->persist($category);
        $related = $this->createProduct('savon-nigelle', static function (Product $product) use ($category): void {
            $product->setAccroche('Savon saponifié à froid.')->addCategory($category);
        });
        $this->createProduct('huile-de-nigelle', static function (Product $product) use ($related): void {
            $product->addRelatedProduct($related);
        });

        $crawler = $this->client->request('GET', '/produits/huile-de-nigelle');
        self::assertResponseIsSuccessful();
        self::assertSame('Savon saponifié à froid.', trim($crawler->filter('.nide-card__tasting')->first()->text()));

        $crawler = $this->client->request('GET', '/categorie/huiles');
        self::assertResponseIsSuccessful();
        self::assertSame('Savon saponifié à froid.', trim($crawler->filter('.nide-card__tasting')->first()->text()));
    }

    /** @param (callable(Product): void)|null $configure */
    private function createProduct(string $slug, ?callable $configure = null): Product
    {
        $product = (new Product())
            ->setTitle('Produit '.$slug)
            ->setSlug($slug)
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        if ($configure !== null) {
            $configure($product);
        }
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }
}
