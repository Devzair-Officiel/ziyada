<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HomeHeroImageGenerator;
use App\Storefront\HomeHeroImageLocator;
use App\Tests\ImageFileFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Variantes WebP de l'image d'accueil : tailles exactes attendues par le gabarit, image remise
 * à l'endroit selon l'EXIF, portrait recadré au centre, aucun fichier laissé en cas d'échec.
 */
final class HomeHeroImageGeneratorTest extends TestCase
{
    /** Coins du fichier à peindre pour voir, une fois tourné, rouge en haut à gauche et vert en haut à droite. */
    private const CORNERS = [
        1 => ['HG', 'HD'], 2 => ['HD', 'HG'], 3 => ['BD', 'BG'], 4 => ['BG', 'BD'],
        5 => ['HG', 'BG'], 6 => ['BG', 'HG'], 7 => ['BD', 'HD'], 8 => ['HD', 'BD'],
    ];

    private string $directory;
    private string $sources;
    private HomeHeroImageGenerator $generator;

    protected function setUp(): void
    {
        $prefix = sys_get_temp_dir() . '/ziyada-hero-gen-' . bin2hex(random_bytes(6));
        $this->directory = $prefix . '/home';
        $this->sources = $prefix . '/sources';
        mkdir($this->sources, 0o775, true);
        $this->generator = new HomeHeroImageGenerator($this->directory, new Filesystem());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->directory));
    }

    public function testLandscapeVariantsHaveTheSizesTheTemplateAnnounces(): void
    {
        $result = $this->generator->createLandscape($this->source(ImageFileFixture::jpeg(3000, 2000)));

        self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $result['key']);
        self::assertSame([2560, 1707], [$result['width'], $result['height']]);
        self::assertSame(self::sortedList($this->generator->landscapeFiles($result['key'])), self::sortedList($result['files']));
        foreach (HomeHeroImageLocator::LANDSCAPE_WIDTHS as $width) {
            $size = getimagesize($this->directory . '/' . HomeHeroImageLocator::landscapeFilename($result['key'], $width));
            self::assertNotFalse($size);
            self::assertSame([$width, HomeHeroImageLocator::scaledHeight($width, 2560, 1707), \IMAGETYPE_WEBP], [$size[0], $size[1], $size[2]]);
        }
        self::assertSame(self::sortedList($this->generator->landscapeFiles($result['key'])), $this->listDirectory(), 'Aucun autre fichier, l\'original n\'est pas gardé.');
    }

    public function testEachUploadGetsANewKey(): void
    {
        $source = $this->source(ImageFileFixture::jpeg(3000, 2000));

        self::assertNotSame($this->generator->createLandscape($source)['key'], $this->generator->createLandscape($source)['key']);
    }

    public function testPortraitVariantsAreNineBySixteen(): void
    {
        $result = $this->generator->createPortrait($this->source(ImageFileFixture::jpeg(3000, 2000)));

        foreach (HomeHeroImageLocator::PORTRAIT_SIZES as $width => $height) {
            $size = getimagesize($this->directory . '/' . HomeHeroImageLocator::portraitFilename($result['key'], $width));
            self::assertNotFalse($size);
            self::assertSame([$width, $height, \IMAGETYPE_WEBP], [$size[0], $size[1], $size[2]]);
        }
        self::assertSame(self::sortedList($this->generator->portraitFiles($result['key'])), $this->listDirectory());
    }

    /** @return iterable<string, array{int}> */
    public static function orientations(): iterable
    {
        foreach (array_keys(self::CORNERS) as $orientation) {
            yield 'EXIF ' . $orientation => [$orientation];
        }
    }

    #[DataProvider('orientations')]
    public function testImageIsTurnedUprightAccordingToExif(int $orientation): void
    {
        // Affichée : 900 × 600 ; le fichier est en 600 × 900 si l'EXIF tourne d'un quart.
        [$width, $height] = $orientation >= 5 ? [600, 900] : [900, 600];
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 120, 200));
        [$redCorner, $greenCorner] = self::CORNERS[$orientation];
        self::paintCorner($image, $redCorner, (int) imagecolorallocate($image, 255, 0, 0));
        self::paintCorner($image, $greenCorner, (int) imagecolorallocate($image, 0, 255, 0));
        $source = $this->source(ImageFileFixture::withOrientation(ImageFileFixture::encode($image, 'jpeg'), $orientation));

        $result = $this->generator->createLandscape($source);

        self::assertSame([2560, 1707], [$result['width'], $result['height']]);
        $variant = imagecreatefromwebp($this->directory . '/' . HomeHeroImageLocator::landscapeFilename($result['key'], 960));
        self::assertInstanceOf(\GdImage::class, $variant);
        self::assertSame([960, 640], [imagesx($variant), imagesy($variant)]);
        self::assertSame('rouge', self::colorAt($variant, 40, 30), 'Haut gauche.');
        self::assertSame('vert', self::colorAt($variant, 920, 30), 'Haut droit.');
        self::assertSame('bleu', self::colorAt($variant, 40, 610), 'Bas gauche.');
        self::assertSame('bleu', self::colorAt($variant, 920, 610), 'Bas droit.');
    }

    public function testPortraitIsCroppedFromTheCentre(): void
    {
        // 3 000 × 2 000 : la bande centrale 9:16 fait 1 125 px de large (x de 937 à 2 062).
        $image = imagecreatetruecolor(3000, 2000);
        imagefilledrectangle($image, 0, 0, 2999, 1999, (int) imagecolorallocate($image, 30, 120, 200));
        imagefilledrectangle($image, 937, 0, 2062, 1999, (int) imagecolorallocate($image, 255, 0, 0));

        $result = $this->generator->createPortrait($this->source(ImageFileFixture::encode($image, 'jpeg')));

        $portrait = imagecreatefromwebp($this->directory . '/' . HomeHeroImageLocator::portraitFilename($result['key'], 1080));
        self::assertInstanceOf(\GdImage::class, $portrait);
        foreach ([[20, 20], [1060, 20], [20, 1900], [1060, 1900], [540, 960]] as [$x, $y]) {
            self::assertSame('rouge', self::colorAt($portrait, $x, $y), sprintf('(%d, %d)', $x, $y));
        }
    }

    public function testPhonePortraitWithExifFlagGivesAnUprightPortrait(): void
    {
        // Fichier 3 000 × 2 000 avec EXIF 6 : affiché 2 000 × 3 000. Le haut affiché est la gauche du fichier.
        $image = imagecreatetruecolor(3000, 2000);
        imagefilledrectangle($image, 0, 0, 2999, 1999, (int) imagecolorallocate($image, 30, 120, 200));
        imagefilledrectangle($image, 0, 0, 599, 1999, (int) imagecolorallocate($image, 255, 0, 0));

        $result = $this->generator->createPortrait($this->source(ImageFileFixture::withOrientation(ImageFileFixture::encode($image, 'jpeg'), 6)));

        $portrait = imagecreatefromwebp($this->directory . '/' . HomeHeroImageLocator::portraitFilename($result['key'], 1080));
        self::assertInstanceOf(\GdImage::class, $portrait);
        self::assertSame([1080, 1920], [imagesx($portrait), imagesy($portrait)]);
        self::assertSame('rouge', self::colorAt($portrait, 540, 40), 'Haut.');
        self::assertSame('bleu', self::colorAt($portrait, 540, 1880), 'Bas.');
    }

    public function testPngAndWebpSourcesAreAccepted(): void
    {
        $image = imagecreatetruecolor(2600, 1700);
        imagefilledrectangle($image, 0, 0, 2599, 1699, (int) imagecolorallocate($image, 30, 120, 200));

        foreach (['png', 'webp'] as $format) {
            $result = $this->generator->createLandscape($this->source(ImageFileFixture::encode($image, $format)));
            self::assertSame([2560, 1674], [$result['width'], $result['height']], $format);
        }
    }

    public function testUnreadableSourceFailsWithoutLeavingFiles(): void
    {
        $source = $this->source("\xFF\xD8\xFF\xE0" . random_bytes(64));

        try {
            $this->generator->createLandscape($source);
            self::fail('Exception attendue.');
        } catch (\RuntimeException $e) {
            self::assertSame('Image illisible.', $e->getMessage());
        }
        self::assertSame([], $this->listDirectory());
    }

    public function testDeleteOnlyRemovesVariantNames(): void
    {
        $result = $this->generator->createLandscape($this->source(ImageFileFixture::jpeg(2600, 1700)));
        mkdir($this->directory . '/autre', 0o775);
        file_put_contents($this->directory . '/autre/garde.txt', 'x');

        $this->generator->delete(['../sources/' . basename((string) glob($this->sources . '/*')[0]), 'autre', '/etc/passwd', ...$result['files']]);

        self::assertSame(['autre'], $this->listDirectory());
        self::assertCount(1, glob($this->sources . '/*') ?: []);
    }

    private function source(string $content): string
    {
        $path = $this->sources . '/' . bin2hex(random_bytes(4));
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * @return list<string>
     */
    private function listDirectory(): array
    {
        return self::sortedList(array_map(basename(...), glob($this->directory . '/*') ?: []));
    }

    /**
     * @param list<string> $files
     *
     * @return list<string>
     */
    private static function sortedList(array $files): array
    {
        sort($files);

        return $files;
    }

    private static function paintCorner(\GdImage $image, string $corner, int $color): void
    {
        $size = (int) (min(imagesx($image), imagesy($image)) / 4);
        $x = $corner[1] === 'G' ? 0 : imagesx($image) - $size;
        $y = $corner[0] === 'H' ? 0 : imagesy($image) - $size;
        imagefilledrectangle($image, $x, $y, $x + $size - 1, $y + $size - 1, $color);
    }

    private static function colorAt(\GdImage $image, int $x, int $y): string
    {
        $rgb = imagecolorat($image, $x, $y);
        [$r, $g, $b] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];

        return match (true) {
            $r > 200 && $g < 80 && $b < 80 => 'rouge',
            $g > 200 && $r < 80 && $b < 80 => 'vert',
            $b > 150 && $r < 80 => 'bleu',
            default => sprintf('autre (%d, %d, %d)', $r, $g, $b),
        };
    }
}
