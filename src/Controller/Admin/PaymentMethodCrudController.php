<?php

namespace App\Controller\Admin;

use App\Entity\Media;
use App\Entity\PaymentMethod;
use App\Service\MediaFileManager;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Contrôleur EasyAdmin pour la gestion CRUD des moyens de paiement affichés sur le site (Stripe, virement, etc.).
 */
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class PaymentMethodCrudController extends AbstractCrudController
{
    private const UPLOAD_DIR = 'public/assets/images/payment_methods_logos';
    private const BASE_PATH  = '/assets/images/payment_methods_logos';

    public function __construct(private readonly MediaFileManager $files) {}

    public static function getEntityFqcn(): string
    {
        return PaymentMethod::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->add(Crud::PAGE_EDIT, Action::INDEX)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_EDIT, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        // INDEX : simple, lisible (pas de clés/API, pas de gros éditeurs)
        if (Crud::PAGE_INDEX === $pageName) {
            // Sur la liste seulement : la fiche utilise des onglets, et EasyAdmin refuse un
            // champ placé avant le premier onglet.
            yield IdField::new('id');
            yield TextField::new('name', 'Nom');
            // Optionnel : afficher le logo sur l’index
            // yield ImageField::new('mediaPayment.filename', 'Logo')
            //     ->setBasePath(self::BASE_PATH)
            //     ->onlyOnIndex();
            return;
        }

        // ===== TAB 1 : INFOS =====
        yield FormField::addTab('Infos')->setIcon('fa fa-circle-info');
        yield FormField::addFieldset('Informations générales')->setIcon('fa fa-pen-to-square');

        yield TextField::new('name', 'Nom')
            ->setColumns(6)
            ->setHelp('Nom affiché côté client (checkout, pages).');

        yield TextEditorField::new('description', 'Description courte')
            ->setColumns(6)
            ->setHelp('Résumé affiché dans l’interface client (optionnel).');

        yield TextEditorField::new('more_description', 'Description détaillée')
            ->setColumns(12)
            ->setHelp('Texte long (optionnel).');

        // ===== TAB 2 : LOGO =====
        yield FormField::addTab('Logo')->setIcon('fa fa-image');
        yield FormField::addFieldset('Image / Branding')->setHelp('Formats recommandés : PNG (fond transparent) ou SVG.');

        yield ImageField::new('mediaPayment.filename', 'Logo')
            ->setColumns(12)
            ->setUploadDir(self::UPLOAD_DIR)
            ->setBasePath(self::BASE_PATH)
            ->setUploadedFileNamePattern('[randomhash].[extension]')
            ->setRequired(false);

        // ===== TAB 3 : CLÉS API =====
        yield FormField::addTab('Clés API')->setIcon('fa fa-key');
        yield FormField::addFieldset('Environnement TEST')->setIcon('fa fa-vial');

        yield TextField::new('test_public_api_key', 'Public key (TEST)')
            ->setColumns(6)
            ->setHelp('Clé publique TEST.');

        yield TextField::new('test_private_api_key', 'Private key (TEST)')
            ->setColumns(6)
            ->setHelp('Clé privée TEST.')
            ->setFormTypeOption('attr', ['autocomplete' => 'off']);

        // yield FormField::addFieldset('Environnement PROD')->setIcon('fa fa-rocket');

        // yield TextField::new('prod_public_api_key', 'Public key (PROD)')
        //     ->setColumns(6)
        //     ->setHelp('Clé publique PROD.');

        // yield TextField::new('prod_private_api_key', 'Private key (PROD)')
        //     ->setColumns(6)
        //     ->setHelp('Clé privée PROD.')
        //     ->setFormTypeOption('attr', ['autocomplete' => 'off']);

        // ===== TAB 4 : URLS =====
        yield FormField::addTab('URLs')->setIcon('fa fa-link');
        yield FormField::addFieldset('Endpoints')->setIcon('fa fa-globe');

        yield TextField::new('testBaseUrl', 'Base URL (TEST)')
            ->setColumns(6)
            ->setHelp('Endpoint de base pour l’environnement TEST.');

        // yield TextField::new('prodBaseUrl', 'Base URL (PROD)')
        //     ->setColumns(6)
        //     ->setHelp('Endpoint de base pour l’environnement PROD.');
    }

    public function createEntity(string $entityFqcn): PaymentMethod
    {
        $paymentMethod = new PaymentMethod();
        $paymentMethod->setMediaPayment(new Media());

        return $paymentMethod;
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        /** @var PaymentMethod $paymentMethod */
        $paymentMethod = $entityInstance;

        if ($paymentMethod->getMediaPayment() === null) {
            $paymentMethod->setMediaPayment(new Media());
        }

        $this->processImage($paymentMethod);
        parent::persistEntity($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->processImage($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    /** Conversion WebP de l'original (les SVG sont conservés) + variantes, avant le flush. */
    private function processImage(PaymentMethod $paymentMethod): void
    {
        $media = $paymentMethod->getMediaPayment();
        $media?->setFilename($this->files->processUploadedImage(MediaFileManager::PAYMENT, $media->getFilename()));
    }
}
