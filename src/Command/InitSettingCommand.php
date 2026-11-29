<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Media;
use App\Entity\Setting;
use App\Repository\SettingRepository;
use App\Storefront\StorefrontGlobalsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crée l'enregistrement Setting unique sur une base neuve.
 *
 * Le panier, le checkout et le formulaire de contact exigent un Setting en base.
 * Les valeurs créées sont neutres : nom du site, devise, et chaînes vides pour les
 * champs obligatoires (description, adresse, téléphone). Aucune donnée légale
 * ni aucun taux de TVA : tout se complète ensuite dans l'admin (« Réglages »).
 *
 * Idempotente : si un Setting existe déjà, la commande ne modifie rien.
 *
 *   bin/console app:setting:init
 */
#[AsCommand(
    name: 'app:setting:init',
    description: 'Crée le Setting unique avec des valeurs neutres s\'il n\'existe pas (aucune modification sinon).',
)]
final class InitSettingCommand extends Command
{
    private const WEBSITE_NAME = 'Ziyada';
    private const CURRENCY = 'EUR';

    public function __construct(
        private readonly SettingRepository $settingRepository,
        private readonly EntityManagerInterface $em,
        private readonly StorefrontGlobalsProvider $globalsProvider,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $existing = $this->settingRepository->findOneBy([], ['id' => 'ASC']);
        if ($existing !== null) {
            $count = $this->settingRepository->count([]);
            if ($count > 1) {
                $io->warning(sprintf('%d Setting en base : un seul est attendu.', $count));
            }

            $io->success(sprintf('Setting déjà présent (id %d) : aucune modification.', (int) $existing->getId()));

            return Command::SUCCESS;
        }

        $setting = (new Setting())
            ->setWebsiteName(self::WEBSITE_NAME)
            ->setDescription('')
            ->setCurrency(self::CURRENCY)
            ->setTaxeRate(null)
            ->setStreet('')
            ->setCity('')
            ->setCodePostal('')
            ->setState('')
            ->setPhone('');

        // Même logique que SettingCrudController::createEntity() : le formulaire
        // d'édition de l'admin attend un Media pour le logo (persisté par cascade).
        $setting->setLogoMedia(new Media());

        $this->em->persist($setting);
        $this->em->flush();

        // Un repli « Mon site » a pu être mis en cache avant la création.
        $this->globalsProvider->invalidateSetting();

        $io->success(sprintf('Setting créé (id %d).', (int) $setting->getId()));
        $io->table(['Champ', 'Valeur'], [
            ['website_name', self::WEBSITE_NAME],
            ['currency', self::CURRENCY],
            ['taxe_rate', 'NULL'],
            ['description, street, city, code_postal, state, phone', '(vide)'],
            ['email, emailNoReply, ownerName, siret, legalMentions', 'NULL'],
        ]);
        $io->note('À compléter dans l\'admin (Réglages), dont email et emailNoReply, nécessaires à l\'envoi du formulaire de contact.');

        return Command::SUCCESS;
    }
}
