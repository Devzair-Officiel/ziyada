<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Image;

use App\Service\Image\ImageHeader;
use App\Tests\ImageFileFixture;
use App\Validator\HomeHeroUpload;
use PHPUnit\Framework\TestCase;

/**
 * Dimensions lues dans l'en-tête, jugées après rotation EXIF, et mémoire de décodage estimée
 * (base du plafond de l'image d'accueil, mesures du 2026-12-25 dans docs/PLAN.md).
 */
final class ImageHeaderTest extends TestCase
{
    private const MIB = 1024 * 1024;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ziyada-header-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o775, true);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testPhonePortraitStoredAsLandscapeIsAPortrait(): void
    {
        $header = $this->header(ImageFileFixture::withOrientation(ImageFileFixture::jpeg(60, 40), 6));

        self::assertSame([60, 40], [$header->rawWidth, $header->rawHeight]);
        self::assertSame([40, 60], [$header->width(), $header->height()]);
        self::assertSame(\IMAGETYPE_JPEG, $header->type);
        self::assertSame(6, $header->orientation);
    }

    public function testHalfTurnKeepsTheAxes(): void
    {
        $header = $this->header(ImageFileFixture::withOrientation(ImageFileFixture::jpeg(60, 40), 3));

        self::assertSame([60, 40], [$header->width(), $header->height()]);
    }

    public function testNonImageIsNull(): void
    {
        $path = $this->directory . '/faux.jpg';
        file_put_contents($path, 'pas une image');

        self::assertNull(ImageHeader::read($path));
    }

    public function testDimensionsComeFromTheHeaderWithoutDecoding(): void
    {
        // 30 000 × 20 000 déclarés : décodée, l'image prendrait plus de 2 Go.
        $header = $this->header(ImageFileFixture::withDeclaredSize(ImageFileFixture::jpeg(16, 16), 30000, 20000));

        self::assertSame([30000, 20000], [$header->width(), $header->height()]);
        self::assertGreaterThan(HomeHeroUpload::MAX_DECODING_BYTES, $header->decodingBytes());
    }

    public function testDecodingBytesRoundEachRowToWholePages(): void
    {
        // 4 096 px : 16 384 octets par ligne, 4 pages pleines.
        self::assertSame(48 * self::MIB, $this->declared('jpeg', 4096, 3072)->decodingBytes());
        // 4 100 px : 16 400 octets, arrondis à 20 480.
        self::assertSame(3075 * 20480, $this->declared('jpeg', 4100, 3075)->decodingBytes());
        // Drapeau EXIF 6 : ce sont les lignes du fichier qui comptent (2 049 px, 8 196 octets → 12 288).
        self::assertSame(4096 * 12288, $this->declared('jpeg', 2049, 4096, 6)->decodingBytes());
        // PNG : tampon de libpng en plus, 4 octets par pixel.
        self::assertSame(2000 * 12288 + 3000 * 2000 * 4, $this->declared('png', 3000, 2000)->decodingBytes());
    }

    public function testCeilingLetsATwelveMegapixelPhonePass(): void
    {
        self::assertLessThanOrEqual(HomeHeroUpload::MAX_DECODING_BYTES, $this->declared('jpeg', 4032, 3024)->decodingBytes(), 'Photo de téléphone 4:3.');
        self::assertLessThanOrEqual(HomeHeroUpload::MAX_DECODING_BYTES, $this->declared('jpeg', 4032, 3024, 6)->decodingBytes(), 'Même photo, prise en portrait.');
        self::assertLessThanOrEqual(HomeHeroUpload::MAX_DECODING_BYTES, $this->declared('png', 3000, 2000)->decodingBytes());
        self::assertGreaterThan(HomeHeroUpload::MAX_DECODING_BYTES, $this->declared('png', 3100, 2067)->decodingBytes());
        self::assertGreaterThan(HomeHeroUpload::MAX_DECODING_BYTES, $this->declared('jpeg', 4300, 2867)->decodingBytes());
    }

    private function declared(string $format, int $width, int $height, int $orientation = 1): ImageHeader
    {
        $image = ImageFileFixture::withDeclaredSize($format === 'png' ? ImageFileFixture::png(16, 16) : ImageFileFixture::jpeg(16, 16), $width, $height);
        if ($orientation !== 1) {
            $image = ImageFileFixture::withOrientation($image, $orientation);
        }

        return $this->header($image);
    }

    private function header(string $content): ImageHeader
    {
        $path = $this->directory . '/' . bin2hex(random_bytes(4));
        file_put_contents($path, $content);
        $header = ImageHeader::read($path);
        self::assertNotNull($header);

        return $header;
    }
}
