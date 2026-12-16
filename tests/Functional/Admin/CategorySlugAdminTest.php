<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\CategoryCrudController;
use App\Entity\Category;
use App\Entity\Media;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Slug de catégorie saisi dans l'admin (URL /categorie/{slug}) : un slug vide, hors [a-z0-9-]+
 * ou déjà pris donne une erreur de formulaire (422) sans écriture, jamais une exception SQL.
 *
 * Base SQLite : voir AdminWebTestCase.
 */
final class CategorySlugAdminTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
    }

    public function testValidSlugIsSaved(): void
    {
        $this->submitNewCategory('Huiles', 'huiles');

        self::assertResponseRedirects(null, 302);
        self::assertSame(['huiles'], $this->storedSlugs());
    }

    public function testDuplicateSlugIsAFormError(): void
    {
        $this->createCategory('huiles');

        $this->submitNewCategory('Huiles bis', 'huiles');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Category"]', 'Ce slug est déjà utilisé par une autre catégorie.');
        self::assertSame(['huiles'], $this->storedSlugs());
    }

    public function testDuplicateSlugOnEditIsAFormError(): void
    {
        $this->createCategory('huiles');
        $other = $this->createCategory('savons');

        $crawler = $this->client->request('GET', $this->url(CategoryCrudController::class, Action::EDIT, (int) $other->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Category"]')->form();
        $values = $form->getPhpValues();
        $values['Category']['slug'] = 'huiles';
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Category"]', 'Ce slug est déjà utilisé par une autre catégorie.');
        $this->em->clear();
        self::assertSame(['huiles', 'savons'], $this->storedSlugs());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSlugs(): iterable
    {
        yield 'majuscules' => ['Huiles'];
        yield 'accent' => ['epices-et-herbes-é'];
        yield 'espace' => ['huiles vegetales'];
        yield 'tiret bas' => ['huiles_vegetales'];
        yield 'barre oblique' => ['huiles/vegetales'];
    }

    #[DataProvider('invalidSlugs')]
    public function testInvalidSlugIsAFormError(string $slug): void
    {
        $this->submitNewCategory('Huiles', $slug);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains(
            'form[name="Category"]',
            'Le slug ne doit contenir que des lettres minuscules sans accent, des chiffres et des tirets.',
        );
        self::assertSame([], $this->storedSlugs());
    }

    public function testEmptySlugIsAFormError(): void
    {
        $this->submitNewCategory('Huiles', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Category"]', 'Le slug est obligatoire.');
        self::assertSame([], $this->storedSlugs());
    }

    private function submitNewCategory(string $title, string $slug): void
    {
        $crawler = $this->client->request('GET', $this->url(CategoryCrudController::class, Action::NEW));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Category"]')->form();
        $values = $form->getPhpValues();
        $values['Category'] = array_merge($values['Category'], [
            'title' => $title,
            'slug' => $slug,
        ]);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);
    }

    private function createCategory(string $slug): Category
    {
        // Média vide, comme une catégorie créée dans l'admin (CategoryCrudController::createEntity()).
        $category = (new Category())->setTitle('Catégorie '.$slug)->setSlug($slug)->setMedia(new Media());
        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    /** @return list<string> */
    private function storedSlugs(): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->em->getConnection()->fetchFirstColumn('SELECT slug FROM category ORDER BY slug');

        return $slugs;
    }
}
