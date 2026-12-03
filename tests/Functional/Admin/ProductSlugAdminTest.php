<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use App\Entity\Product;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Slug produit saisi dans l'admin : un slug vide, hors [a-z0-9-]+ ou déjà pris donne une erreur
 * de formulaire (422) sans écriture, jamais une exception SQL ni une 500. Le slug est proposé
 * par le navigateur (SlugField) mais reste modifiable : seul le serveur fait foi.
 *
 * Base SQLite : voir AdminWebTestCase.
 */
final class ProductSlugAdminTest extends AdminWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
    }

    public function testValidSlugIsSaved(): void
    {
        $this->submitNewProduct('Huile de nigelle', 'huile-de-nigelle-100-ml');

        self::assertResponseRedirects(null, 302);
        self::assertSame(['huile-de-nigelle-100-ml'], $this->storedSlugs());
    }

    public function testDuplicateSlugIsAFormError(): void
    {
        $this->createProduct('huile-de-nigelle');

        $this->submitNewProduct('Huile de nigelle bis', 'huile-de-nigelle');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Product"]', 'Ce slug est déjà utilisé par un autre produit.');
        self::assertSame(['huile-de-nigelle'], $this->storedSlugs());
    }

    public function testDuplicateSlugOnEditIsAFormError(): void
    {
        $this->createProduct('huile-de-nigelle');
        $other = $this->createProduct('savon-au-karite');

        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::EDIT, (int) $other->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]')->form();
        $values = $form->getPhpValues();
        $values['Product']['slug'] = 'huile-de-nigelle';
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Product"]', 'Ce slug est déjà utilisé par un autre produit.');
        $this->em->clear();
        self::assertSame(['huile-de-nigelle', 'savon-au-karite'], $this->storedSlugs());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSlugs(): iterable
    {
        yield 'majuscules' => ['Huile-De-Nigelle'];
        yield 'accent' => ['huile-de-nigelle-bio-é'];
        yield 'espace' => ['huile de nigelle'];
        yield 'tiret bas' => ['huile_de_nigelle'];
        yield 'barre oblique' => ['huile/nigelle'];
    }

    #[DataProvider('invalidSlugs')]
    public function testInvalidSlugIsAFormError(string $slug): void
    {
        $this->submitNewProduct('Huile de nigelle', $slug);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains(
            'form[name="Product"]',
            'Le slug ne doit contenir que des lettres minuscules sans accent, des chiffres et des tirets.',
        );
        self::assertSame([], $this->storedSlugs());
    }

    public function testEmptySlugIsAFormError(): void
    {
        $this->submitNewProduct('Huile de nigelle', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Product"]', 'Le slug est obligatoire.');
        self::assertSame([], $this->storedSlugs());
    }

    private function submitNewProduct(string $title, string $slug): void
    {
        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::NEW));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]')->form();
        $values = $form->getPhpValues();
        $values['Product'] = array_merge($values['Product'], [
            'title' => $title,
            'slug' => $slug,
            'description' => 'Description de test.',
            'regular_price' => '12,90',
        ]);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);
    }

    private function createProduct(string $slug): Product
    {
        $product = (new Product())
            ->setTitle('Produit '.$slug)
            ->setSlug($slug)
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10);
        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    /** @return list<string> */
    private function storedSlugs(): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->em->getConnection()->fetchFirstColumn('SELECT slug FROM product ORDER BY slug');

        return $slugs;
    }
}
