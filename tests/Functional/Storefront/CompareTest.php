<?php

declare(strict_types=1);

namespace App\Tests\Functional\Storefront;

use App\Entity\Product;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\NetQuantityUnit;
use App\Enum\ReviewStatus;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Comparateur (phase 1) : prix, contenance, origine, ingrédients, conseils d'utilisation et note
 * moyenne ; ingrédients et conseils en texte brut tronqué, sans HTML interprété.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin.
 */
final class CompareTest extends AdminWebTestCase
{
    private int $customers = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $command = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    public function testRowsOfTheWellnessComparator(): void
    {
        $product = $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            $product
                ->setNetQuantity(100)
                ->setNetQuantityUnit(NetQuantityUnit::Ml)
                ->setOriginCountry('EG')
                ->setIngredients('<div>Huile de graines de nigelle</div>')
                ->setUsageInstructions('<div>Une cuillère à café par jour.</div>');
        });
        $this->addReview($product, 5);
        $this->addReview($product, 4);
        $this->addReview($product, 1, ReviewStatus::Pending);

        $crawler = $this->compare($product);

        $labels = $crawler->filter('th.nide-compare__label')->each(static fn ($th): string => trim($th->text()));
        self::assertSame(['Disponibilité', 'Prix', 'Contenance', 'Origine', 'Ingrédients', "Conseils d'utilisation", 'Note moyenne'], $labels);
        // Le tableau seul : l'en-tête hérité (menu « Qualité & analyses ») relève de la phase 2.
        $html = $crawler->filter('table')->html();
        foreach (['Poids net', 'Texture', 'Humidité', 'Analyse'] as $text) {
            self::assertStringNotContainsStringIgnoringCase($text, $html, $text.' absent du comparateur.');
        }
        self::assertStringContainsString('100 ml', $html);
        self::assertStringContainsString('Huile de graines de nigelle', $html);
        self::assertStringContainsString('Une cuillère à café par jour.', $html);
        // Moyenne des seuls avis approuvés : (5 + 4) / 2.
        self::assertStringContainsString('4,5/5', $html);
        self::assertStringContainsString('2 avis', $html);
        self::assertSame(
            'Comparez les produits côte à côte : prix, contenance, ingrédients, conseils d’utilisation et avis.',
            $crawler->filter('meta[name="description"]')->attr('content'),
        );
    }

    public function testExcerptIsPlainTextWithoutTags(): void
    {
        $product = $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            $product->setIngredients('<div><strong>Nigelle</strong><script>alert(1)</script> &amp; huile <img src="x" onerror="alert(2)">&lt;b&gt;</div>');
        });

        $crawler = $this->compare($product);

        $cell = $crawler->filter('th.nide-compare__label')->reduce(static fn ($th): bool => trim($th->text()) === 'Ingrédients')->closest('tr')->filter('td');
        self::assertSame('Nigelle & huile <b>', trim($cell->text()));
        self::assertCount(0, $cell->filter('strong, script, img, b'));
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('alert(1)', $html);
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringContainsString('&lt;b&gt;', $cell->html());
    }

    public function testLongExcerptIsTruncatedWithALinkToTheProductPage(): void
    {
        $product = $this->createProduct('huile-de-nigelle', static function (Product $product): void {
            $product->setIngredients('<div>'.str_repeat('nigelle ', 40).'</div>');
        });

        $crawler = $this->compare($product);

        $link = $crawler->filter('a[href$="/produits/huile-de-nigelle#pd-ingredients"]');
        self::assertCount(1, $link);
        self::assertSame('Lire la suite sur la fiche', trim($link->text()));
        self::assertStringContainsString('…', $link->closest('td')->text());
        self::assertCount(0, $crawler->filter('a[href$="#pd-conseils"]'), 'Pas de lien sans troncature.');
    }

    private function compare(Product $product): Crawler
    {
        $this->client->request('POST', '/compare/add/'.$product->getId());
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/compare');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function addReview(Product $product, int $rating, ReviewStatus $status = ReviewStatus::Approved): void
    {
        $review = (new Review())
            ->setRating($rating)
            ->setStatus($status)
            ->setProduct($product)
            ->setUser($this->createCustomer());
        $this->em->persist($review);
        $this->em->flush();
    }

    private function createCustomer(): User
    {
        $user = (new User())
            ->setEmail(sprintf('client%d@example.test', ++$this->customers))
            ->setRoles(['ROLE_USER'])
            ->setIsVerified(true)
            ->setPassword('inutilise');
        $this->em->persist($user);

        return $user;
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
