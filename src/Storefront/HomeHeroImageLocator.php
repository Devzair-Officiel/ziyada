<?php

declare(strict_types=1);

namespace App\Storefront;

/**
 * Dit si l'image du haut de l'accueil est en place et en donne les variantes
 * (envoi par la page d'admin « Haut de l'accueil », voir docs/PRODUIT-ET-THEME.md).
 *
 * L'état vient du Setting, lu par les « globals » du storefront (cache taggé, invalidé à chaque
 * modification du Setting) : aucun accès disque à l'affichage, et un remplacement est visible
 * à la requête suivante, sans redémarrer les workers.
 *
 * Les noms de fichiers portent une clé aléatoire changée à chaque envoi : les images sont servies
 * avec un cache « immutable » d'un an, une nouvelle image doit donc avoir une nouvelle URL.
 */
final class HomeHeroImageLocator
{
    public const URL_PREFIX = '/assets/images/home/';
    public const LANDSCAPE_WIDTHS = [960, 1280, 1920, 2560];
    /** Largeur => hauteur des variantes portrait (9:16). */
    public const PORTRAIT_SIZES = [720 => 1280, 1080 => 1920];

    private const KEY_PATTERN = '/^[a-f0-9]{16}$/';

    public function __construct(
        private readonly StorefrontGlobalsProvider $globals,
    ) {}

    public function find(): ?HomeHeroImage
    {
        $setting = $this->globals->getGlobals()['globalSetting'];

        $key = $setting['home_hero_image_key'] ?? null;
        $portraitKey = $setting['home_hero_portrait_key'] ?? null;
        $width = $setting['home_hero_image_width'] ?? null;
        $height = $setting['home_hero_image_height'] ?? null;

        if (!self::isKey($key) || !self::isKey($portraitKey) || !\is_int($width) || !\is_int($height) || $width <= 0 || $height <= 0) {
            return null;
        }

        $landscape = [];
        foreach (self::LANDSCAPE_WIDTHS as $variantWidth) {
            $landscape[] = [
                'url' => self::URL_PREFIX . self::landscapeFilename($key, $variantWidth),
                'width' => $variantWidth,
                'height' => self::scaledHeight($variantWidth, $width, $height),
            ];
        }

        $portrait = [];
        foreach (self::PORTRAIT_SIZES as $variantWidth => $variantHeight) {
            $portrait[] = [
                'url' => self::URL_PREFIX . self::portraitFilename($portraitKey, $variantWidth),
                'width' => $variantWidth,
                'height' => $variantHeight,
            ];
        }

        return new HomeHeroImage($landscape, $portrait);
    }

    public static function landscapeFilename(string $key, int $width): string
    {
        return sprintf('accueil-%s-%d.webp', $key, $width);
    }

    public static function portraitFilename(string $key, int $width): string
    {
        return sprintf('accueil-portrait-%s-%d.webp', $key, $width);
    }

    /**
     * Hauteur d'une variante paysage, déduite des dimensions de la plus grande : le générateur
     * produit chaque variante à exactement cette taille, les attributs width et height du
     * gabarit sont donc justes sans lire les fichiers.
     */
    public static function scaledHeight(int $width, int $referenceWidth, int $referenceHeight): int
    {
        return max(1, (int) round($width * $referenceHeight / $referenceWidth));
    }

    /**
     * @phpstan-assert-if-true string $key
     */
    private static function isKey(mixed $key): bool
    {
        return \is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1;
    }
}
