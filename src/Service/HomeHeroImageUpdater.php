<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Setting;
use App\Storefront\HomeHeroImageLocator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Applique les choix de la page d'admin « Haut de l'accueil » : génère les nouvelles variantes,
 * met à jour le Setting, puis supprime les anciens fichiers.
 *
 * Ordre : fichiers neufs (nouvelle clé) → colonnes → flush. Si le flush réussit, les anciens
 * fichiers sont supprimés ; s'il échoue, ce sont les nouveaux. La base ne désigne donc jamais
 * un fichier absent, et l'accueil change à la requête suivante (globals invalidés au flush).
 */
final class HomeHeroImageUpdater
{
    public function __construct(
        private readonly HomeHeroImageGenerator $generator,
        private readonly EntityManagerInterface $em,
        #[Autowire('%app.home_hero_dir%')]
        private readonly string $directory,
    ) {}

    /**
     * @return bool vrai si quelque chose a changé
     */
    public function update(Setting $setting, ?string $landscapePath, ?string $portraitPath, bool $autoPortrait, bool $remove): bool
    {
        $oldFiles = $this->currentFiles($setting);
        $newFiles = [];

        try {
            if ($remove) {
                if (!$setting->hasHomeHeroImage()) {
                    return false;
                }
                $setting->removeHomeHeroImage();
            } elseif ($landscapePath !== null) {
                $landscape = $this->generator->createLandscape($landscapePath);
                $newFiles = $landscape['files'];
                $portrait = $this->generator->createPortrait($portraitPath ?? $landscapePath);
                $newFiles = [...$newFiles, ...$portrait['files']];
                $setting->replaceHomeHeroImage($landscape['key'], $landscape['width'], $landscape['height'], $portrait['key'], $portraitPath !== null);
            } elseif ($setting->hasHomeHeroImage() && ($portraitPath !== null || ($autoPortrait && $setting->isHomeHeroPortraitCustom()))) {
                $oldFiles = $this->generator->portraitFiles((string) $setting->getHomeHeroPortraitKey());
                // Sans original conservé, le recadrage automatique part de la plus grande variante paysage.
                $source = $portraitPath ?? $this->largestLandscapePath($setting);
                $portrait = $this->generator->createPortrait($source);
                $newFiles = $portrait['files'];
                $setting->replaceHomeHeroPortrait($portrait['key'], $portraitPath !== null);
            } else {
                return false;
            }

            $this->em->flush();
        } catch (\Throwable $e) {
            $this->generator->delete($newFiles);

            throw $e;
        }

        $this->generator->delete($oldFiles);

        return true;
    }

    /**
     * @return list<string>
     */
    private function currentFiles(Setting $setting): array
    {
        $files = [];
        if ($setting->getHomeHeroImageKey() !== null) {
            $files = $this->generator->landscapeFiles($setting->getHomeHeroImageKey());
        }
        if ($setting->getHomeHeroPortraitKey() !== null) {
            $files = [...$files, ...$this->generator->portraitFiles($setting->getHomeHeroPortraitKey())];
        }

        return $files;
    }

    private function largestLandscapePath(Setting $setting): string
    {
        $widths = HomeHeroImageLocator::LANDSCAPE_WIDTHS;

        return $this->directory . '/' . HomeHeroImageLocator::landscapeFilename((string) $setting->getHomeHeroImageKey(), $widths[array_key_last($widths)]);
    }
}
