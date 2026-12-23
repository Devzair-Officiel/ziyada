<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Command\DemoCatalogCommand;
use App\Entity\Category;
use App\Entity\Media;
use App\Entity\Product;
use App\Service\MediaFileManager;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * app:demo:catalog (catalogue de démonstration, dev uniquement) : 22 produits dans 2 catégories,
 * cas d'affichage présents, second lancement refusé, --purge limité aux données de la commande
 * et à leurs fichiers.
 *
 * Une création coûte une dizaine de secondes (22 images et leurs variantes) : les vérifications
 * qui lisent le même catalogue sont regroupées dans un seul test.
 *
 * Base SQLite de AdminWebTestCase ; images écrites dans un dossier temporaire (MediaFileManager
 * remplacé), jamais dans public/.
 */
final class DemoCatalogCommandTest extends AdminWebTestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir().'/ziyada-demo-'.bin2hex(random_bytes(4));
        $dirs = array_map(fn (string $name): string => $this->tmpDir.'/'.$name, ['products', 'categories', 'sliders', 'setting', 'blogs', 'payment', 'videos', 'hero']);
        (new Filesystem())->mkdir($dirs);
        self::getContainer()->set(MediaFileManager::class, new MediaFileManager(new Filesystem(), ...$dirs, slugger: new AsciiSlugger()));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        parent::tearDown();
    }

    public function testCreatesTheDemoCatalog(): void
    {
        $setting = new CommandTester((new Application($this->client->getKernel()))->find('app:setting:init'));
        $setting->execute([]);

        $tester = $this->runCommand();

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('2 catégories, 22 produits, 22 images', $this->normalized($tester));

        $this->assertCategoriesAndProducts();
        $this->assertImages();
        $this->assertDisplayCases();
        $this->assertVideoFirst();
        $this->assertCategoryPages();
    }

    public function testSecondRunAndUnconfirmedPurgeChangeNothing(): void
    {
        $this->runCommand()->assertCommandIsSuccessful();
        $files = $this->productFiles();

        $second = $this->runCommand();

        self::assertSame(Command::FAILURE, $second->getStatusCode());
        self::assertStringContainsString('existent déjà', $this->normalized($second));
        self::assertStringContainsString('app:demo:catalog --purge', $this->normalized($second));
        self::assertCount(22, $this->em->getRepository(Product::class)->findAll());
        self::assertCount(2, $this->em->getRepository(Category::class)->findAll());
        self::assertSame($files, $this->productFiles(), 'Aucun fichier ajouté.');

        $unconfirmed = $this->runCommand(['--purge' => true], ['no']);

        self::assertSame(Command::FAILURE, $unconfirmed->getStatusCode());
        self::assertStringContainsString('annulée', $this->normalized($unconfirmed));
        self::assertCount(22, $this->em->getRepository(Product::class)->findAll());
        self::assertSame($files, $this->productFiles());
    }

    public function testPurgeRemovesOnlyDemoDataAndItsFilesThenCreationWorksAgain(): void
    {
        $category = (new Category())->setTitle('Huiles')->setSlug('huiles');
        $this->em->persist($category);
        $this->ownProduct('huile-de-nigelle', 'Huile de nigelle', $category);
        $this->ownProduct('demo-perso', 'Produit démo créé à la main', $category);
        $this->em->flush();
        file_put_contents($this->tmpDir.'/products/huile-de-nigelle.webp', 'image existante');

        $this->runCommand()->assertCommandIsSuccessful();
        self::assertGreaterThan(1, \count($this->productFiles()));

        $purge = $this->runCommand(['--purge' => true], ['yes']);

        $purge->assertCommandIsSuccessful();
        self::assertStringContainsString('2 catégorie(s), 22 produit(s)', $this->normalized($purge));
        self::assertSame(['demo-perso', 'huile-de-nigelle'], $this->slugs(Product::class), 'Un « demo-… » créé à la main reste.');
        self::assertSame(['huiles'], $this->slugs(Category::class));
        self::assertSame(['huile-de-nigelle.webp'], $this->productFiles(), 'Seules les images de démonstration sont supprimées.');
        $own = $this->product('huile-de-nigelle');
        self::assertSame('Huile de nigelle', $own->getTitle());
        self::assertSame(['huiles'], $own->getCategories()->map(static fn (Category $c): ?string => $c->getSlug())->getValues());

        $this->runCommand()->assertCommandIsSuccessful();
        self::assertCount(24, $this->em->getRepository(Product::class)->findAll(), 'Recréation après purge.');
    }

    public function testPurgeWithoutDemoDataDoesNothing(): void
    {
        $tester = $this->runCommand(['--purge' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('rien à supprimer', $this->normalized($tester));
    }

    private function assertCategoriesAndProducts(): void
    {
        $huiles = $this->category('demo-huiles');
        $savons = $this->category('demo-savons');

        self::assertSame('Huiles (démo)', $huiles->getTitle());
        self::assertSame('Savons (démo)', $savons->getTitle());
        self::assertCount(18, $huiles->getProducts());
        self::assertCount(4, $savons->getProducts());

        foreach ([$huiles, $savons] as $category) {
            self::assertTrue($category->isSeoNoindex());
            preg_match_all('/href="([^"]*)"/', $category->getintro().$category->getDescription(), $links);
            self::assertNotEmpty($links[1]);
            foreach ($links[1] as $href) {
                self::assertStringStartsWith('https://', $href, 'Liens absolus seulement.');
            }
        }

        $products = $this->em->getRepository(Product::class)->findAll();
        self::assertCount(22, $products);
        foreach ($products as $product) {
            self::assertStringStartsWith('demo-', (string) $product->getSlug());
            self::assertTrue($product->isSeoNoindex(), $product->getSlug().' en noindex');
            self::assertStringContainsString('Produit fictif de démonstration', (string) $product->getDescription());
        }
    }

    private function assertImages(): void
    {
        $media = $this->product('demo-huile-ambre')->getMainImageMedia();

        self::assertNotNull($media);
        $filename = (string) $media->getFilename();
        self::assertMatchesRegularExpression('/^demo-huile-ambre-[0-9a-f]{16}\.webp$/', $filename);
        self::assertSame('Visuel de démonstration : Huile démo Ambre', $media->getAlt());
        self::assertSame([1200, 1200], \array_slice((array) getimagesize($this->tmpDir.'/products/'.$filename), 0, 2));
        self::assertFileExists($this->tmpDir.'/products/'.MediaFileManager::variantName($filename, '-thumb'));
        self::assertFileExists($this->tmpDir.'/products/'.MediaFileManager::variantName($filename, '-share', 'jpg'));

        foreach ($this->productFiles() as $file) {
            self::assertStringStartsWith('demo-', $file);
        }
    }

    private function assertDisplayCases(): void
    {
        $products = $this->category('demo-huiles')->getProducts()->toArray();
        $count = static fn (callable $filter): int => \count(array_filter($products, $filter));

        self::assertSame(3, $count(static fn (Product $p): bool => $p->isNewArrival() === true), 'Nouveautés');
        self::assertSame(2, $count(static fn (Product $p): bool => $p->getStock() === 0), 'Ruptures');
        self::assertSame(1, $count(static fn (Product $p): bool => $p->isOnQualityHold()), 'Pause qualité');
        self::assertSame(1, $count(static fn (Product $p): bool => $p->isOnSale()), 'Promo');
        self::assertSame(2, $count(static fn (Product $p): bool => $p->getAccroche() === null), 'Sans accroche');
        self::assertSame(1, $count(static fn (Product $p): bool => $p->getNetQuantity() === null), 'Sans contenance');
        self::assertSame(2, $count(static fn (Product $p): bool => mb_strlen((string) $p->getTitle()) >= 45), 'Titres longs');
        self::assertSame(1, $count(static fn (Product $p): bool => $p->getMedias()->isEmpty()), 'Sans image');
        self::assertSame(1, $count(static fn (Product $p): bool => $p->isAvailable() === false), 'Non disponible');
        self::assertFalse($this->product('demo-huile-iris')->isAvailable());
    }

    private function assertVideoFirst(): void
    {
        $product = $this->product('demo-huile-bleuet');
        /** @var list<Media> $medias */
        $medias = $product->getMedias()->getValues();

        self::assertCount(3, $medias);
        self::assertTrue($medias[0]->isVideoEmbed(), 'La vidéo est le 1er média.');
        self::assertSame('youtube', $medias[0]->getVideoProvider());
        self::assertSame(DemoCatalogCommand::VIDEO_URL, $medias[0]->getVideoUrl());
        self::assertSame([1, 2, 3], array_map(static fn (Media $m): ?int => $m->getPosition(), $medias));
        self::assertTrue($medias[1]->isImage() && $medias[1]->isCover() === true, 'La couverture est la 1re image, jamais la vidéo.');
        self::assertTrue($medias[2]->isImage());
        self::assertSame($medias[1], $product->getMainImageMedia());
    }

    private function assertCategoryPages(): void
    {
        $page1 = $this->client->request('GET', '/categorie/demo-huiles');
        self::assertResponseIsSuccessful();
        self::assertSame('Huiles (démo)', trim($page1->filter('h1')->text()));
        self::assertCount(16, $page1->filter('.zy-card'));
        self::assertCount(1, $page1->filter('nav.zy-pagination'));
        self::assertSame('17 produits', trim($page1->filter('.zy-category__count')->text()), 'Iris, non disponible, n\'est pas compté.');

        $page2 = $this->client->request('GET', '/categorie/demo-huiles?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page2->filter('.zy-card'));
        self::assertStringNotContainsString('demo-huile-iris', $page1->html().$page2->html());

        $savons = $this->client->request('GET', '/categorie/demo-savons');
        self::assertResponseIsSuccessful();
        self::assertCount(4, $savons->filter('.zy-card'));
        self::assertCount(0, $savons->filter('nav.zy-pagination'));
    }

    /**
     * Lance la commande puis vide l'EntityManager : les lectures suivantes viennent de la base.
     *
     * @param array<string, mixed> $arguments
     * @param list<string>         $inputs    réponses aux questions (mode interactif si non vide)
     */
    private function runCommand(array $arguments = [], array $inputs = []): CommandTester
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:demo:catalog'));
        $tester->setInputs($inputs);
        $tester->execute($arguments, ['interactive' => $inputs !== []]);
        $this->em->clear();

        return $tester;
    }

    private function normalized(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    private function category(string $slug): Category
    {
        $category = $this->em->getRepository(Category::class)->findOneBy(['slug' => $slug]);
        self::assertInstanceOf(Category::class, $category);

        return $category;
    }

    private function product(string $slug): Product
    {
        $product = $this->em->getRepository(Product::class)->findOneBy(['slug' => $slug]);
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }

    private function ownProduct(string $slug, string $title, Category $category): void
    {
        $product = (new Product())
            ->setTitle($title)
            ->setSlug($slug)
            ->setDescription('Description existante.')
            ->setRegularPrice(1290)
            ->setStock(10)
            ->setIsAvailable(true);
        $product->addCategory($category);
        $this->em->persist($product);
    }

    /**
     * @param class-string<Category|Product> $class
     *
     * @return list<string>
     */
    private function slugs(string $class): array
    {
        $slugs = array_map(static fn (Category|Product $e): string => (string) $e->getSlug(), $this->em->getRepository($class)->findAll());
        sort($slugs);

        return $slugs;
    }

    /** @return list<string> */
    private function productFiles(): array
    {
        $files = array_values(array_diff((array) scandir($this->tmpDir.'/products'), ['.', '..']));
        sort($files);

        return $files;
    }
}
