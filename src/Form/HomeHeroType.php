<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\HomeHeroUpload;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Formulaire de la page d'admin « Haut de l'accueil ». Non lié à l'entité : le contrôleur
 * passe les fichiers à HomeHeroImageUpdater, qui génère les variantes et met à jour le Setting.
 */
final class HomeHeroType extends AbstractType
{
    public const MAX_SIZE = '15M';
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('landscape', FileType::class, [
                'label' => 'Image paysage (ordinateur et tablette)',
                'required' => false,
                'help' => sprintf(
                    'JPEG, PNG ou WebP, %s Mo au plus, au moins %d px de large, plus large que haute, environ 12 mégapixels au plus (6 en PNG). '
                    . 'L\'image couvre tout le haut de l\'accueil : sur mobile, seule sa partie centrale reste visible (environ 37 %% de la largeur). '
                    . 'Sans portrait envoyé à part, le portrait est recadré au centre de cette image : il peut être flou si elle fait moins de 1920 px de haut. '
                    . 'Envoyer une nouvelle image remplace aussi le portrait, sauf si vous en envoyez un en même temps. '
                    . 'Seules les versions optimisées sont gardées sur le serveur : gardez votre original de votre côté.',
                    rtrim(self::MAX_SIZE, 'M'),
                    HomeHeroUpload::LANDSCAPE_MIN_WIDTH,
                ),
                'attr' => ['accept' => implode(',', self::MIME_TYPES)],
                'constraints' => [new Sequentially([
                    $this->fileConstraint(),
                    new HomeHeroUpload(orientation: HomeHeroUpload::LANDSCAPE),
                ])],
            ])
            ->add('portrait', FileType::class, [
                'label' => 'Image portrait (mobile), facultative',
                'required' => false,
                'help' => sprintf(
                    'Pour choisir vous-même le cadrage sur mobile. JPEG, PNG ou WebP, %s Mo au plus, au moins %d × %d px, plus haute que large, environ 12 mégapixels au plus (6 en PNG). '
                    . 'Gardez votre original de votre côté.',
                    rtrim(self::MAX_SIZE, 'M'),
                    HomeHeroUpload::PORTRAIT_MIN_WIDTH,
                    HomeHeroUpload::PORTRAIT_MIN_HEIGHT,
                ),
                'attr' => ['accept' => implode(',', self::MIME_TYPES)],
                'constraints' => [new Sequentially([
                    $this->fileConstraint(),
                    new HomeHeroUpload(orientation: HomeHeroUpload::PORTRAIT),
                ])],
            ]);

        if ($options['portrait_custom']) {
            $builder->add('autoPortrait', CheckboxType::class, [
                'label' => 'Revenir au recadrage automatique du portrait',
                'required' => false,
                'help' => 'Le portrait est alors recadré depuis la version 2560 px de l\'image paysage, un peu moins nette que l\'original.',
            ]);
        }

        if ($options['has_image']) {
            $builder->add('remove', CheckboxType::class, [
                'label' => 'Supprimer l\'image d\'accueil',
                'required' => false,
                'help' => 'L\'accueil retrouve son haut de page sans image.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'has_image' => false,
            'portrait_custom' => false,
            'csrf_protection' => true,
            'csrf_token_id' => 'admin_home_hero',
            'constraints' => fn (Options $options): array => [new Callback(
                fn (mixed $data, ExecutionContextInterface $context) => $this->validateCombination($data, $context, $options['has_image']),
            )],
        ]);
        $resolver->setAllowedTypes('has_image', 'bool');
        $resolver->setAllowedTypes('portrait_custom', 'bool');
    }

    private function validateCombination(mixed $data, ExecutionContextInterface $context, bool $hasImage): void
    {
        if (!\is_array($data)) {
            return;
        }
        $landscape = $data['landscape'] ?? null;
        $portrait = $data['portrait'] ?? null;
        $remove = (bool) ($data['remove'] ?? false);
        $autoPortrait = (bool) ($data['autoPortrait'] ?? false);

        if ($remove && ($landscape !== null || $portrait !== null || $autoPortrait)) {
            $context->buildViolation('Pour supprimer l\'image, décochez les autres choix et n\'envoyez aucun fichier.')->addViolation();
        } elseif ($autoPortrait && $portrait !== null) {
            $context->buildViolation('Envoyez un portrait ou revenez au recadrage automatique, pas les deux.')->addViolation();
        } elseif ($portrait !== null && $landscape === null && !$hasImage) {
            $context->buildViolation('Envoyez d\'abord l\'image paysage : le portrait la complète.')->addViolation();
        }
    }

    private function fileConstraint(): File
    {
        return new File(
            maxSize: self::MAX_SIZE,
            mimeTypes: self::MIME_TYPES,
            maxSizeMessage: 'Ce fichier pèse {{ size }} {{ suffix }} : {{ limit }} {{ suffix }} au maximum.',
            mimeTypesMessage: 'Ce fichier n\'est pas une image JPEG, PNG ou WebP.',
        );
    }
}
