<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\ProductCrudController;
use App\Entity\Product;
use App\Enum\NetQuantityUnit;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Champs du produit bien-être dans l'admin (phase 1) : ingrédients, conseils d'utilisation,
 * précautions d'emploi et contenance, saisis et modifiés par ADMIN et SUPER_ADMIN ; l'opérateur
 * ne les voit pas et garde la seule saisie du stock.
 *
 * Base SQLite : voir AdminWebTestCase.
 */
final class ProductWellnessFieldsAdminTest extends AdminWebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function editorRoles(): iterable
    {
        yield 'admin' => ['ROLE_ADMIN'];
        yield 'super admin' => ['ROLE_SUPER_ADMIN'];
    }

    #[DataProvider('editorRoles')]
    public function testWellnessFieldsAreSavedOnCreate(string $role): void
    {
        $this->client->loginUser($this->createUser($role));

        $this->submitForm($this->url(ProductCrudController::class, Action::NEW), [
            'title' => 'Huile de nigelle',
            'slug' => 'huile-de-nigelle',
            'description' => 'Description de test.',
            'regular_price' => '12,90',
            'ingredients' => '<div>Huile de graines de nigelle</div>',
            'usageInstructions' => '<div>Conseils de test.</div>',
            'precautions' => '<div>Précautions de test.</div>',
            'netQuantity' => '100',
            'netQuantityUnit' => 'ml',
        ]);

        self::assertResponseRedirects(null, 302);
        $product = $this->reloadProduct('huile-de-nigelle');
        self::assertSame('<div>Huile de graines de nigelle</div>', $product->getIngredients());
        self::assertSame('<div>Conseils de test.</div>', $product->getUsageInstructions());
        self::assertSame('<div>Précautions de test.</div>', $product->getPrecautions());
        self::assertSame(100, $product->getNetQuantity());
        self::assertSame(NetQuantityUnit::Ml, $product->getNetQuantityUnit());
    }

    #[DataProvider('editorRoles')]
    public function testWellnessFieldsAreSavedOnEdit(string $role): void
    {
        $this->client->loginUser($this->createUser($role));
        $product = $this->createProduct();

        $this->submitForm($this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()), [
            'ingredients' => '<div>Gélatine, huile de nigelle</div>',
            'netQuantity' => '60',
            'netQuantityUnit' => 'gelules',
        ]);

        self::assertResponseRedirects(null, 302);
        $product = $this->reloadProduct('huile-de-nigelle');
        self::assertSame('<div>Gélatine, huile de nigelle</div>', $product->getIngredients());
        self::assertSame('60 gélules', $product->getNetQuantityLabel());
    }

    public function testUnitIsShownWithItsLabel(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $product = $this->createProduct();
        $product->setNetQuantity(60)->setNetQuantityUnit(NetQuantityUnit::Gelules);
        $this->em->flush();
        $id = (int) $product->getId();

        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::EDIT, $id));
        self::assertResponseIsSuccessful();
        $selected = $crawler->filter('select[name="Product[netQuantityUnit]"] option[selected]');
        self::assertSame('gelules', $selected->attr('value'));
        self::assertSame('gélules', trim($selected->text()));

        $this->client->request('GET', $this->url(ProductCrudController::class, Action::DETAIL, $id));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'gélules');

        $this->client->request('GET', $this->url(ProductCrudController::class, Action::INDEX));
        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function incompleteQuantities(): iterable
    {
        yield 'valeur sans unité' => [['netQuantity' => '100', 'netQuantityUnit' => ''], 'Renseignez la contenance et son unité ensemble.'];
        yield 'unité sans valeur' => [['netQuantity' => '', 'netQuantityUnit' => 'ml'], 'Renseignez la contenance et son unité ensemble.'];
        yield 'valeur nulle' => [['netQuantity' => '0', 'netQuantityUnit' => 'ml'], 'La contenance doit être comprise entre 1 et 100000.'];
    }

    /** @param array<string, string> $fields */
    #[DataProvider('incompleteQuantities')]
    public function testInvalidQuantityIsAFormError(array $fields, string $message): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));
        $product = $this->createProduct();

        $this->submitForm($this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()), $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="Product"]', $message);
        self::assertNull($this->reloadProduct('huile-de-nigelle')->getNetQuantity());
    }

    public function testOperatorSeesOnlyTheStock(): void
    {
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));
        $product = $this->createProduct();
        $product->setIngredients('<div>Huile de nigelle</div>')->setNetQuantity(100)->setNetQuantityUnit(NetQuantityUnit::Ml);
        $this->em->flush();

        $crawler = $this->client->request('GET', $this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()));
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]');
        foreach (['ingredients', 'usageInstructions', 'precautions', 'netQuantity', 'netQuantityUnit'] as $field) {
            self::assertCount(0, $form->filter(sprintf('[name="Product[%s]"]', $field)), $field.' absent du formulaire opérateur.');
        }

        $this->submitForm($this->url(ProductCrudController::class, Action::EDIT, (int) $product->getId()), ['stock' => '7']);

        self::assertResponseRedirects(null, 302);
        $product = $this->reloadProduct('huile-de-nigelle');
        self::assertSame(7, $product->getStock());
        self::assertSame('<div>Huile de nigelle</div>', $product->getIngredients(), 'Champs bien-être intacts.');
        self::assertSame('100 ml', $product->getNetQuantityLabel());
    }

    /** @param array<string, string> $fields */
    private function submitForm(string $url, array $fields): void
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Product"]')->form();
        $values = $form->getPhpValues();
        $values['Product'] = array_merge($values['Product'], $fields);
        $values['ea'] = ['newForm' => ['btn' => Action::SAVE_AND_RETURN]];
        $this->client->request('POST', $form->getUri(), $values);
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

    private function reloadProduct(string $slug): Product
    {
        $this->em->clear();
        $product = $this->em->getRepository(Product::class)->findOneBy(['slug' => $slug]);
        self::assertInstanceOf(Product::class, $product);

        return $product;
    }
}
