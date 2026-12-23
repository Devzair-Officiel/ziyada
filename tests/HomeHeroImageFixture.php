<?php

declare(strict_types=1);

namespace App\Tests;

use App\Storefront\HomeHeroImageLocator;

/**
 * Fausse image d'accueil pour les tests : les 6 variantes WebP aux dimensions attendues
 * (paysage 3:2, portrait 9:16), dessinées par GD, sans aucun fichier du dépôt.
 * Dessinées une fois par processus (≈ 0,5 s), puis copiées dans le dossier demandé.
 */
final class HomeHeroImageFixture
{
    /** @var array<string, array{int, int}> nom du fichier => [largeur, hauteur] */
    public const FILES = [
        'accueil-960.webp' => [960, 640],
        'accueil-1280.webp' => [1280, 853],
        'accueil-1920.webp' => [1920, 1280],
        'accueil-2560.webp' => [2560, 1707],
        'accueil-portrait-720.webp' => [720, 1280],
        'accueil-portrait-1080.webp' => [1080, 1920],
    ];

    private static ?string $source = null;

    /**
     * @param list<string> $except fichiers à ne pas déposer (jeu incomplet)
     */
    public static function install(string $directory, array $except = []): void
    {
        self::remove($directory);
        if (!mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Dossier %s impossible à créer.', $directory));
        }

        $source = self::source();
        foreach (array_keys(self::FILES) as $filename) {
            if (!\in_array($filename, $except, true)) {
                copy($source . '/' . $filename, $directory . '/' . $filename);
            }
        }
    }

    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (glob($directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($directory);
    }

    private static function source(): string
    {
        if (self::$source !== null) {
            return self::$source;
        }

        $directory = sys_get_temp_dir() . '/ziyada-home-hero-fixture-' . getmypid();
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(sprintf('Dossier %s impossible à créer.', $directory));
        }

        foreach (self::FILES as $filename => [$width, $height]) {
            $path = $directory . '/' . $filename;
            if (is_file($path)) {
                continue;
            }
            $image = imagecreatetruecolor($width, $height);
            imagefill($image, 0, 0, (int) imagecolorallocate($image, 233, 220, 198));
            imagewebp($image, $path, 75);
        }

        \assert(\count(self::FILES) === \count(HomeHeroImageLocator::LANDSCAPE_WIDTHS) + \count(HomeHeroImageLocator::PORTRAIT_WIDTHS));

        return self::$source = $directory;
    }
}
