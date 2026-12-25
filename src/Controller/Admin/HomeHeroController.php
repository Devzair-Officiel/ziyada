<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Setting;
use App\Form\HomeHeroType;
use App\Repository\SettingRepository;
use App\Service\HomeHeroImageUpdater;
use App\Storefront\HomeHeroImageLocator;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page d'admin « Haut de l'accueil » : envoi, remplacement et suppression de l'image du haut
 * de l'accueil (paysage, portrait facultatif). Formulaire Symfony (jeton CSRF), POST seulement
 * pour toute modification ; la génération et l'ordre d'écriture sont dans HomeHeroImageUpdater.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute('/home-hero', name: 'home_hero', options: ['methods' => ['GET', 'POST']])]
final class HomeHeroController extends AbstractController
{
    public function __construct(
        private readonly SettingRepository $settings,
        private readonly HomeHeroImageUpdater $updater,
        private readonly HomeHeroImageLocator $locator,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): Response
    {
        $setting = $this->settings->findOneBy([], ['id' => 'ASC']);
        if (!$setting instanceof Setting) {
            return $this->render('admin/home_hero.html.twig', ['form' => null, 'image' => null, 'setting' => null]);
        }

        $form = $this->createForm(HomeHeroType::class, null, [
            'has_image' => $setting->hasHomeHeroImage(),
            'portrait_custom' => $setting->hasHomeHeroImage() && $setting->isHomeHeroPortraitCustom(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $landscape = $form->get('landscape')->getData();
            $portrait = $form->get('portrait')->getData();

            try {
                $changed = $this->updater->update(
                    $setting,
                    $landscape instanceof UploadedFile ? $landscape->getPathname() : null,
                    $portrait instanceof UploadedFile ? $portrait->getPathname() : null,
                    $form->has('autoPortrait') && $form->get('autoPortrait')->getData() === true,
                    $form->has('remove') && $form->get('remove')->getData() === true,
                );
            } catch (\Throwable $e) {
                $this->logger->error('Image d\'accueil : traitement impossible.', ['exception' => $e::class, 'message' => $e->getMessage()]);
                $this->addFlash('danger', 'L\'image n\'a pas pu être traitée : rien n\'a changé. Essayez avec un autre fichier (JPEG, PNG ou WebP).');

                return $this->redirectToRoute('admin_home_hero');
            }

            $this->addFlash($changed ? 'success' : 'info', $changed ? 'Haut de l\'accueil mis à jour.' : 'Aucun changement : choisissez un fichier ou une option.');

            return $this->redirectToRoute('admin_home_hero');
        }

        return $this->render('admin/home_hero.html.twig', [
            'form' => $form,
            'image' => $this->locator->find(),
            'setting' => $setting,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
