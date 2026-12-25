<?php

declare(strict_types=1);

namespace App\Service;

use App\Service\Image\ImageHeader;
use App\Storefront\HomeHeroImageLocator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Génère les variantes WebP de l'image du haut de l'accueil depuis l'image envoyée par l'admin
 * (déjà validée par la contrainte HomeHeroUpload). L'original n'est pas conservé.
 *
 * Mémoire (128 Mo en production) : GD seul, sans Intervention Image, dont chaque redimensionnement
 * remplit la nouvelle toile par imagefill (pile de remplissage d'environ 4 octets par pixel en plus).
 * L'image est décodée une fois par jeu de variantes, réduite tout de suite à la plus grande
 * variante, puis descendue en cascade ; au plus haut, la mémoire tient l'image décodée et une toile
 * de 2560 px. La rotation EXIF est appliquée après la réduction, sur la petite image. Le plafond
 * de l'image envoyée (HomeHeroUpload::MAX_DECODING_BYTES) découle de ce schéma : le modifier
 * impose de refaire les mesures (docs/PLAN.md, 2026-12-25).
 *
 * Chaque appel écrit des fichiers neufs (nouvelle clé aléatoire) et n'efface rien : l'appelant
 * supprime les anciens après l'enregistrement réussi en base, ou les nouveaux si celui-ci échoue.
 */
final class HomeHeroImageGenerator
{
    private const QUALITY = 75;
    private const FILENAME_PATTERN = '/^accueil-(portrait-)?[a-f0-9]{16}-\d+\.webp$/';

    public function __construct(
        #[Autowire('%app.home_hero_dir%')]
        private readonly string $directory,
        private readonly Filesystem $fs,
    ) {}

    /**
     * Variantes paysage (960 à 2560 px de large), à la proportion de l'image envoyée.
     *
     * @return array{key: string, width: int, height: int, files: list<string>}
     */
    public function createLandscape(string $sourcePath): array
    {
        $header = $this->header($sourcePath);
        $widths = HomeHeroImageLocator::LANDSCAPE_WIDTHS;
        rsort($widths);
        $maxWidth = $widths[0];
        $maxHeight = HomeHeroImageLocator::scaledHeight($maxWidth, $header->width(), $header->height());
        $key = self::newKey();

        $files = [];
        $this->fs->mkdir($this->directory, 0o775);
        try {
            // Image entière, réduite dans le sens du fichier, puis tournée.
            $image = $this->decodeReduced($sourcePath, $header, [0, 0, $header->rawWidth, $header->rawHeight], $maxWidth, $maxHeight);

            foreach ($widths as $width) {
                if ($width !== $maxWidth) {
                    $image = self::resample($image, [0, 0, imagesx($image), imagesy($image)], $width, HomeHeroImageLocator::scaledHeight($width, $maxWidth, $maxHeight));
                }
                $files[] = $this->save($image, HomeHeroImageLocator::landscapeFilename($key, $width));
            }
        } catch (\Throwable $e) {
            $this->delete($files);

            throw $e;
        }

        return ['key' => $key, 'width' => $maxWidth, 'height' => $maxHeight, 'files' => $files];
    }

    /**
     * Variantes portrait (1080 × 1920 et 720 × 1280), recadrées au centre : depuis un portrait
     * envoyé à part, ou depuis l'image paysage (recadrage automatique).
     *
     * @return array{key: string, files: list<string>}
     */
    public function createPortrait(string $sourcePath): array
    {
        $header = $this->header($sourcePath);
        $sizes = HomeHeroImageLocator::PORTRAIT_SIZES;
        krsort($sizes);
        $key = self::newKey();

        $files = [];
        $this->fs->mkdir($this->directory, 0o775);
        try {
            $image = null;
            foreach ($sizes as $width => $height) {
                if ($image === null) {
                    $image = $this->decodeReduced($sourcePath, $header, self::centerCrop($header, $width, $height), $width, $height);
                } else {
                    $image = self::resample($image, [0, 0, imagesx($image), imagesy($image)], $width, $height);
                }
                $files[] = $this->save($image, HomeHeroImageLocator::portraitFilename($key, $width));
            }
        } catch (\Throwable $e) {
            $this->delete($files);

            throw $e;
        }

        return ['key' => $key, 'files' => $files];
    }

    /**
     * @return list<string>
     */
    public function landscapeFiles(string $key): array
    {
        return array_map(
            static fn (int $width): string => HomeHeroImageLocator::landscapeFilename($key, $width),
            HomeHeroImageLocator::LANDSCAPE_WIDTHS,
        );
    }

    /**
     * @return list<string>
     */
    public function portraitFiles(string $key): array
    {
        return array_map(
            static fn (int $width): string => HomeHeroImageLocator::portraitFilename($key, $width),
            array_keys(HomeHeroImageLocator::PORTRAIT_SIZES),
        );
    }

    /**
     * Supprime des variantes du dossier (noms produits par cette classe, jamais un chemin reçu).
     *
     * @param list<string> $filenames
     */
    public function delete(array $filenames): void
    {
        foreach ($filenames as $filename) {
            if (preg_match(self::FILENAME_PATTERN, $filename) === 1) {
                $this->fs->remove($this->directory . '/' . $filename);
            }
        }
    }

    private function header(string $sourcePath): ImageHeader
    {
        $header = ImageHeader::read($sourcePath);
        if ($header === null) {
            throw new \RuntimeException('Image illisible.');
        }

        return $header;
    }

    /**
     * Décode le fichier, en copie la zone $crop (coordonnées du fichier) réduite à la taille
     * affichée $width × $height, puis applique l'orientation EXIF. L'image décodée est libérée
     * dès la réduction faite.
     *
     * La toile est créée avant le décodage : sinon ses lignes se logent dans les pages restées
     * libres au bout des blocs de 2 Mo de l'image décodée, et PHP ne peut plus rendre ces blocs
     * à sa libération (mesuré : jusqu'à 25 Mo de plus au pic). gc_mem_caches() rend ensuite les
     * blocs vidés, que PHP garderait en réserve et compterait encore dans memory_limit.
     *
     * @param array{int, int, int, int} $crop x, y, largeur, hauteur dans le fichier
     */
    private function decodeReduced(string $path, ImageHeader $header, array $crop, int $width, int $height): \GdImage
    {
        // Dans le sens du fichier : largeur et hauteur inversées si l'EXIF fait tourner d'un quart.
        [$rawWidth, $rawHeight] = $header->swapsAxes() ? [$height, $width] : [$width, $height];
        $reduced = self::canvas($rawWidth, $rawHeight);

        $source = match ($header->type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            \IMAGETYPE_PNG => @imagecreatefrompng($path),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$source instanceof \GdImage) {
            throw new \RuntimeException('Image illisible.');
        }

        imagecopyresampled($reduced, $source, 0, 0, $crop[0], $crop[1], $rawWidth, $rawHeight, $crop[2], $crop[3]);
        unset($source);
        gc_mem_caches();

        return self::orient($reduced, $header->orientation);
    }

    /**
     * Copie réduite d'une zone de l'image, sur fond blanc (une transparence éventuelle est aplatie).
     *
     * @param array{int, int, int, int} $crop x, y, largeur, hauteur
     */
    private static function resample(\GdImage $source, array $crop, int $width, int $height): \GdImage
    {
        $target = self::canvas($width, $height);
        imagecopyresampled($target, $source, 0, 0, $crop[0], $crop[1], $width, $height, $crop[2], $crop[3]);

        return $target;
    }

    /**
     * Toile blanche en couleurs vraies.
     */
    private static function canvas(int $width, int $height): \GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        // Rectangle plein plutôt qu'imagefill : pas de pile de remplissage.
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($canvas, 255, 255, 255));

        return $canvas;
    }

    /**
     * Zone centrée du fichier qui, une fois tournée, a la proportion $width:$height.
     *
     * @return array{int, int, int, int}
     */
    private static function centerCrop(ImageHeader $header, int $width, int $height): array
    {
        // Proportion voulue exprimée dans le sens du fichier.
        $ratio = $header->swapsAxes() ? $height / $width : $width / $height;
        $cropWidth = $header->rawWidth;
        $cropHeight = (int) round($cropWidth / $ratio);
        if ($cropHeight > $header->rawHeight) {
            $cropHeight = $header->rawHeight;
            $cropWidth = (int) round($cropHeight * $ratio);
        }

        return [
            intdiv($header->rawWidth - $cropWidth, 2),
            intdiv($header->rawHeight - $cropHeight, 2),
            $cropWidth,
            $cropHeight,
        ];
    }

    /**
     * Remet l'image à l'endroit selon le drapeau EXIF (imagerotate tourne dans le sens antihoraire).
     */
    private static function orient(\GdImage $image, int $orientation): \GdImage
    {
        $rotation = match ($orientation) {
            3 => 180,
            5, 6, 7 => 270, // quart de tour horaire
            8 => 90,        // quart de tour antihoraire
            default => 0,
        };
        if ($rotation !== 0) {
            $rotated = imagerotate($image, $rotation, 0);
            if (!$rotated instanceof \GdImage) {
                throw new \RuntimeException('Rotation de l\'image impossible.');
            }
            $image = $rotated;
        }

        match ($orientation) {
            2, 5 => imageflip($image, \IMG_FLIP_HORIZONTAL),
            4, 7 => imageflip($image, \IMG_FLIP_VERTICAL),
            default => true,
        };

        return $image;
    }

    private function save(\GdImage $image, string $filename): string
    {
        $path = $this->directory . '/' . $filename;
        if (!imagewebp($image, $path, self::QUALITY)) {
            throw new \RuntimeException('Écriture de la variante impossible.');
        }

        return $filename;
    }

    private static function newKey(): string
    {
        return bin2hex(random_bytes(8));
    }
}
