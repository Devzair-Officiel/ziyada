<?php

declare(strict_types=1);

namespace App\Service\Image;

/**
 * Dimensions d'une image lues dans les en-têtes du fichier, sans la décoder, avec celles
 * de l'image telle qu'affichée (après rotation EXIF).
 */
final readonly class ImageHeader
{
    private function __construct(
        public int $rawWidth,
        public int $rawHeight,
        /** Constante IMAGETYPE_* de getimagesize(). */
        public int $type,
        public int $orientation,
    ) {}

    /**
     * Null si le fichier n'est pas une image lisible par getimagesize().
     */
    public static function read(string $path, JpegOrientationReader $orientationReader = new JpegOrientationReader()): ?self
    {
        $size = @getimagesize($path);
        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        $orientation = $size[2] === \IMAGETYPE_JPEG ? $orientationReader->read($path) : 1;

        return new self($size[0], $size[1], $size[2], $orientation);
    }

    public function swapsAxes(): bool
    {
        return JpegOrientationReader::swapsAxes($this->orientation);
    }

    /** Largeur affichée, après rotation EXIF. */
    public function width(): int
    {
        return $this->swapsAxes() ? $this->rawHeight : $this->rawWidth;
    }

    /** Hauteur affichée, après rotation EXIF. */
    public function height(): int
    {
        return $this->swapsAxes() ? $this->rawWidth : $this->rawHeight;
    }

    public function pixels(): int
    {
        return $this->rawWidth * $this->rawHeight;
    }

    /**
     * Mémoire PHP prise par le décodage GD de l'image entière (estimation haute, en octets) :
     * GD alloue une ligne de 4 octets par pixel, et PHP arrondit chaque ligne de plus de 3 Ko
     * à la page de 4 Ko supérieure (une ligne de 4 100 octets en prend 8 192) ; un PNG passe en
     * plus par un tampon de libpng de l'image entière, compté à 4 octets par pixel (RGBA).
     * Calibrée sur des envois mesurés sous 128 Mo, voir docs/PLAN.md (2026-12-25).
     */
    public function decodingBytes(): int
    {
        $rowBytes = (int) (ceil($this->rawWidth * 4 / 4096) * 4096);
        $bytes = $this->rawHeight * $rowBytes;
        if ($this->type === \IMAGETYPE_PNG) {
            $bytes += $this->pixels() * 4;
        }

        return $bytes;
    }
}
