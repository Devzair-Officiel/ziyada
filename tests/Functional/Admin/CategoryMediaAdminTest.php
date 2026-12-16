<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Entity\Category;
use App\Entity\Media;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Image d'une catégorie dans l'admin (ImageField « media.filename ») : création et édition par
 * un ADMIN, avec et sans image ; catégorie existante sans média (créée hors de l'admin), dont le
 * formulaire d'édition levait une erreur 500 ; retrait de l'image.
 *
 * L'ImageField d'EasyAdmin écrit dans public/assets/images/categories/ (dossier ignoré par Git) :
 * les fichiers de ces tests portent un préfixe aléatoire (nom du fichier envoyé, repris par le
 * motif [slug]-[timestamp].[extension]) et sont supprimés au tearDown(), comme le dossier s'il
 * n'existait pas avant.
 */
final class CategoryMediaAdminTest extends AdminWebTestCase
{
    private string $uploadDir;
    private bool $uploadDirExisted;
    private string $prefix;
    private string $srcDir;

    protected function setUp(): void
    {
        parent::setUp();

        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);
        $this->uploadDir = $projectDir.'/public/assets/images/categories';
        $this->uploadDirExisted = is_dir($this->uploadDir);
        $this->prefix = 'test-'.bin2hex(random_bytes(4));
        $this->srcDir = sys_get_temp_dir().'/ziyada-category-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->srcDir);

        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
    }

    protected function tearDown(): void
    {
        $fs = new Filesystem();
        $fs->remove($this->srcDir);
        $fs->remove(glob($this->uploadDir.'/'.$this->prefix.'*') ?: []);
        if (!$this->uploadDirExisted && is_dir($this->uploadDir) && [] === array_diff(scandir($this->uploadDir) ?: [], ['.', '..'])) {
            $fs->remove($this->uploadDir);
        }

        parent::tearDown();
    }

    public function testEditFormOfCategoryWithoutMediaIsDisplayed(): void
    {
        $category = $this->createCategory(null);

        $this->client->request('GET', $this->url(CategoryCrudController::class, Action::EDIT, (int) $category->getId()));

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[type="file"][name="Category[media_filename][file]"]');
        $this->em->clear();
        self::assertNull($this->reload($category)->getMedia(), 'Afficher le formulaire n\'écrit rien.');
        self::assertSame(0, $this->mediaCount());
    }

    public function testCategoryWithoutMediaIsSavedWithoutImage(): void
    {
        $category = $this->createCategory(null);

        $this->submitEdit($category, ['title' => 'Huiles végétales']);

        self::assertResponseRedirects(null, 302);
        $reloaded = $this->reload($category);
        self::assertSame('Huiles végétales', $reloaded->getTitle());
        self::assertInstanceOf(Media::class, $reloaded->getMedia(), 'Média vide, comme une catégorie créée dans l\'admin.');
        self::assertNull($reloaded->getMedia()->getFilename());
        self::assertSame(1, $this->mediaCount());
    }

    public function testCategoryWithoutMediaIsSavedWithImage(): void
    {
        $category = $this->createCategory(null);

        $this->submitEdit($category, [], $this->image());

        self::assertResponseRedirects(null, 302);
        $filename = $this->reload($category)->getMedia()?->getFilename();
        self::assertIsString($filename);
        self::assertStringStartsWith($this->prefix, $filename);
        self::assertFileExists($this->uploadDir.'/'.$filename);
    }

    public function testCategoryWithEmptyMediaIsEdited(): void
    {
        $category = $this->createCategory(new Media());

        $this->submitEdit($category, ['title' => 'Huiles végétales']);

        self::assertResponseRedirects(null, 302);
        self::assertSame('Huiles végétales', $this->reload($category)->getTitle());
        self::assertSame(1, $this->mediaCount());
    }

    public function testImageIsRemoved(): void
    {
        $filename = $this->prefix.'-image.png';
        (new Filesystem())->copy($this->image()->getPathname(), $this->uploadDir.'/'.$filename);
        $category = $this->createCategory((new Media())->setFilename($filename));

        $this->submitEdit($category, ['media_filename' => ['delete' => '1']]);

        self::assertResponseRedirects(null, 302);
        self::assertNull($this->reload($category)->getMedia()?->getFilename());
        self::assertFileDoesNotExist($this->uploadDir.'/'.$filename);
    }

    public function testCategoryIsCreatedWithoutImage(): void
    {
        $this->submitNew('Huiles');

        self::assertResponseRedirects(null, 302);
        $category = $this->findBySlug($this->prefix);
        self::assertInstanceOf(Media::class, $category->getMedia());
        self::assertNull($category->getMedia()->getFilename());
    }

    public function testCategoryIsCreatedWithImage(): void
    {
        $this->submitNew('Huiles', $this->image());

        self::assertResponseRedirects(null, 302);
        $filename = $this->findBySlug($this->prefix)->getMedia()?->getFilename();
        self::assertIsString($filename);
        self::assertStringStartsWith($this->prefix, $filename);
        self::assertFileExists($this->uploadDir.'/'.$filename);
    }

    public function testIndexAndDetailOfCategoryWithoutMediaAreDisplayed(): void
    {
        $category = $this->createCategory(null);

        $this->client->request('GET', $this->url(CategoryCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
        $this->client->request('GET', $this->url(CategoryCrudController::class, Action::DETAIL, (int) $category->getId()));
        self::assertResponseIsSuccessful();
    }

    /** @param array<string, mixed> $fields */
    private function submitEdit(Category $category, array $fields, ?UploadedFile $file = null): void
    {
        $crawler = $this->client->request('GET', $this->url(CategoryCrudController::class, Action::EDIT, (int) $category->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Category"]')->form();
        $values = $form->getPhpValues();
        $values['Category'] = array_replace_recursive($values['Category'], $fields);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values, $this->files($file));
        $this->em->clear();
    }

    private function submitNew(string $title, ?UploadedFile $file = null): void
    {
        $crawler = $this->client->request('GET', $this->url(CategoryCrudController::class, Action::NEW));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Category"]')->form();
        $values = $form->getPhpValues();
        $values['Category'] = array_merge($values['Category'], ['title' => $title, 'slug' => $this->prefix]);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values, $this->files($file));
        $this->em->clear();
    }

    /** @return array<string, mixed> */
    private function files(?UploadedFile $file): array
    {
        return null === $file ? [] : ['Category' => ['media_filename' => ['file' => $file]]];
    }

    private function createCategory(?Media $media): Category
    {
        $category = (new Category())->setTitle('Huiles')->setSlug($this->prefix);
        if (null !== $media) {
            $category->setMedia($media);
        }
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    private function reload(Category $category): Category
    {
        $reloaded = $this->em->getRepository(Category::class)->find($category->getId());
        self::assertInstanceOf(Category::class, $reloaded);

        return $reloaded;
    }

    private function findBySlug(string $slug): Category
    {
        $category = $this->em->getRepository(Category::class)->findOneBy(['slug' => $slug]);
        self::assertInstanceOf(Category::class, $category);

        return $category;
    }

    private function mediaCount(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM media');
    }

    private function image(): UploadedFile
    {
        $path = $this->srcDir.'/'.bin2hex(random_bytes(4)).'.png';
        $image = imagecreatetruecolor(400, 400);
        self::assertNotFalse($image);
        imagepng($image, $path);

        return new UploadedFile($path, $this->prefix.'.png', 'image/png', null, true);
    }
}
