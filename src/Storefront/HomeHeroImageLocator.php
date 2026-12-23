<?php

declare(strict_types=1);

namespace App\Storefront;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Dit si l'image du haut de l'accueil est déposée et en donne les variantes
 * (procédure : docs/PRODUIT-ET-THEME.md, « Image d'accueil »).
 *
 * L'image existe seulement si les 6 fichiers sont là et lisibles comme images :
 * sinon l'accueil garde son haut de page sans image, sans aucune requête vers un fichier absent.
 *
 * Le disque est lu une fois par processus : le résultat est gardé dans le service, que le
 * worker FrankenPHP conserve d'une requête à l'autre. Les fichiers sont versionnés avec le code
 * et arrivent par un déploiement, qui redémarre les workers ; en local, après un dépôt ou un
 * retrait de fichier, redémarrer le worker (le mode watch ne suit pas les images).
 */
final class HomeHeroImageLocator
{
    public const URL_PREFIX = '/assets/images/home/';
    public const LANDSCAPE_WIDTHS = [960, 1280, 1920, 2560];
    public const PORTRAIT_WIDTHS = [720, 1080];

    private bool $resolved = false;
    private ?HomeHeroImage $image = null;

    public function __construct(
        #[Autowire('%app.home_hero_dir%')]
        private readonly string $directory,
    ) {}

    public function find(): ?HomeHeroImage
    {
        if (!$this->resolved) {
            $this->image = $this->read();
            $this->resolved = true;
        }

        return $this->image;
    }

    private function read(): ?HomeHeroImage
    {
        $landscape = $this->variants('accueil-%d.webp', self::LANDSCAPE_WIDTHS);
        $portrait = $this->variants('accueil-portrait-%d.webp', self::PORTRAIT_WIDTHS);

        if ($landscape === null || $portrait === null) {
            return null;
        }

        return new HomeHeroImage($landscape, $portrait);
    }

    /**
     * @param non-empty-list<int> $widths
     *
     * @return non-empty-list<array{url: string, width: int, height: int}>|null
     */
    private function variants(string $pattern, array $widths): ?array
    {
        $variants = [];
        foreach ($widths as $width) {
            $filename = sprintf($pattern, $width);
            $path = $this->directory . '/' . $filename;
            $size = is_file($path) ? @getimagesize($path) : false;
            if ($size === false || $size[2] !== \IMAGETYPE_WEBP) {
                return null;
            }

            $variants[] = ['url' => self::URL_PREFIX . $filename, 'width' => $size[0], 'height' => $size[1]];
        }

        return $variants;
    }
}
