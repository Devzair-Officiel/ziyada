<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use App\Entity\Media;
use App\Entity\Product;
use App\Enum\MediaType as MediaTypeEnum;
use App\Form\MediaType;
use App\Service\MediaFileManager;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Photos produit (phase 1) : 1200 × 1200 px minimum pour une image envoyée, texte alternatif
 * obligatoire sur l'image principale ; les vidéos envoyées gardent leurs limites ; le blog n'est
 * pas concerné.
 *
 * Fichiers écrits dans un dossier temporaire (MediaFileManager remplacé), jamais dans public/.
 */
final class ProductMediaValidationAdminTest extends AdminWebTestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir().'/ziyada-media-'.bin2hex(random_bytes(4));
        $dirs = array_map(fn (string $name): string => $this->tmpDir.'/'.$name, ['products', 'categories', 'sliders', 'setting', 'blogs', 'payment', 'videos', 'hero', 'src']);
        (new Filesystem())->mkdir($dirs);
        self::getContainer()->set(MediaFileManager::class, new MediaFileManager(new Filesystem(), ...array_slice($dirs, 0, 8), slugger: new AsciiSlugger()));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tmpDir);
        parent::tearDown();
    }

    public function testTooSmallImageIsRejected(): void
    {
        $product = $this->loginAndCreateProduct();

        $this->submitWithMedia($product, ['type' => 'image', 'alt' => 'Flacon d\'huile de nigelle', 'isCover' => '1'], $this->image(800, 1200));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Product"]', 'L\'image est trop petite (800 px de large) : 1200 px minimum.');
        self::assertCount(0, $this->reloadProduct()->getMedias());
    }

    public function testMainImageWithoutAltIsRejected(): void
    {
        $product = $this->loginAndCreateProduct();

        $this->submitWithMedia($product, ['type' => 'image', 'alt' => '  ', 'isCover' => '1'], $this->image(1200, 1200));

        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('.invalid-feedback', 'L\'image principale doit avoir un texte alternatif.');
        self::assertCount(0, $this->reloadProduct()->getMedias());
    }

    public function testValidImageIsSaved(): void
    {
        $product = $this->loginAndCreateProduct();

        $this->submitWithMedia($product, ['type' => 'image', 'alt' => 'Flacon d\'huile de nigelle', 'isCover' => '1'], $this->image(1200, 1300));

        self::assertResponseRedirects(null, 302);
        $media = $this->reloadProduct()->getMainImageMedia();
        self::assertInstanceOf(Media::class, $media);
        self::assertSame('Flacon d\'huile de nigelle', $media->getAlt());
        self::assertFileExists($this->tmpDir.'/products/'.$media->getFilename());
    }

    public function testUploadedVideoIsStillAccepted(): void
    {
        $product = $this->loginAndCreateProduct();

        $this->submitWithMedia($product, ['type' => 'video', 'alt' => ''], $this->video());

        self::assertResponseRedirects(null, 302);
        $medias = $this->reloadProduct()->getMedias();
        self::assertCount(1, $medias);
        $media = $medias->first();
        self::assertInstanceOf(Media::class, $media);
        self::assertTrue($media->isVideo());
        self::assertFileExists($this->tmpDir.'/videos/'.$media->getFilename());
    }

    public function testExistingMainImageWithoutAltDoesNotBlockTheOperator(): void
    {
        $product = $this->createProduct();
        $product->addMedia((new Media())->setType(MediaTypeEnum::Image->value)->setFilename('ancienne.webp')->setIsCover(true));
        $this->em->flush();
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));

        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]')->form();
        $values = $form->getPhpValues();
        $values['Product']['stock'] = '4';
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects(null, 302);
        self::assertSame(4, $this->reloadProduct()->getStock());
    }

    public function testBlogMediaKeepsItsRules(): void
    {
        $factory = self::getContainer()->get('form.factory');

        $blogForm = $factory->create(MediaType::class, new Media(), ['csrf_protection' => false]);
        $blogForm->submit(['type' => 'image', 'upload' => $this->image(400, 300)]);
        self::assertTrue($blogForm->isValid(), 'Le blog accepte une image sous 1200 px.');

        $productForm = $factory->create(MediaType::class, new Media(), ['csrf_protection' => false, 'product_media' => true]);
        $productForm->submit(['type' => 'image', 'upload' => $this->image(400, 300)]);
        self::assertFalse($productForm->isValid());
    }

    /** @param array<string, string> $media */
    private function submitWithMedia(Product $product, array $media, UploadedFile $file): void
    {
        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]')->form();
        $values = $form->getPhpValues();
        $values['Product']['medias'] = [0 => $media];
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values, ['Product' => ['medias' => [0 => ['upload' => $file]]]]);
    }

    private function image(int $width, int $height): UploadedFile
    {
        $path = $this->tmpDir.'/src/'.bin2hex(random_bytes(4)).'.png';
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagepng($image, $path);

        return new UploadedFile($path, 'photo.png', 'image/png', null, true);
    }

    private function video(): UploadedFile
    {
        $path = $this->tmpDir.'/src/'.bin2hex(random_bytes(4)).'.mp4';
        file_put_contents($path, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64));

        return new UploadedFile($path, 'demo.mp4', 'video/mp4', null, true);
    }

    private function loginAndCreateProduct(): Product
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        return $this->createProduct();
    }

    private function createProduct(): Product
    {
        $product = (new Product())
            ->setTitle('Huile de nigelle')
            ->setSlug('huile-de-nigelle')
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10);
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    private function reloadProduct(): Product
    {
        $this->em->clear();
        $product = $this->em->getRepository(Product::class)->findOneBy(['slug' => 'huile-de-nigelle']);
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }
}
