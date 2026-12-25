<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Image;

use App\Service\Image\JpegOrientationReader;
use App\Tests\ImageFileFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Drapeau d'orientation EXIF lu en PHP pur (l'extension exif n'est pas dans l'image Docker),
 * 1 (« à l'endroit ») pour tout fichier sans drapeau lisible.
 */
final class JpegOrientationReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ziyada-exif-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o775, true);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    /** @return iterable<string, array{int, bool}> */
    public static function orientations(): iterable
    {
        foreach (range(1, 8) as $orientation) {
            yield $orientation . ' MM' => [$orientation, false];
            yield $orientation . ' II' => [$orientation, true];
        }
    }

    #[DataProvider('orientations')]
    public function testReadsTheFlagInBothByteOrders(int $orientation, bool $littleEndian): void
    {
        $path = $this->write(ImageFileFixture::withOrientation(ImageFileFixture::jpeg(40, 20), $orientation, $littleEndian));

        self::assertSame($orientation, (new JpegOrientationReader())->read($path));
    }

    public function testJpegWithoutExifIsUpright(): void
    {
        self::assertSame(1, (new JpegOrientationReader())->read($this->write(ImageFileFixture::jpeg(40, 20))));
    }

    public function testUnreadableOrForeignFilesAreUpright(): void
    {
        $reader = new JpegOrientationReader();

        self::assertSame(1, $reader->read($this->write(ImageFileFixture::png(40, 20))));
        self::assertSame(1, $reader->read($this->write('<svg xmlns="http://www.w3.org/2000/svg"/>')));
        self::assertSame(1, $reader->read($this->write("\xFF\xD8\xFF\xE1\x00")), 'Segment tronqué.');
        self::assertSame(1, $reader->read($this->write(ImageFileFixture::withOrientation(ImageFileFixture::jpeg(40, 20), 42))), 'Valeur hors 1 à 8.');
        self::assertSame(1, $reader->read($this->directory . '/absent.jpg'));
    }

    public function testQuarterTurnsSwapAxes(): void
    {
        self::assertSame(
            [1 => false, 2 => false, 3 => false, 4 => false, 5 => true, 6 => true, 7 => true, 8 => true],
            array_combine(range(1, 8), array_map(JpegOrientationReader::swapsAxes(...), range(1, 8))),
        );
    }

    private function write(string $content): string
    {
        $path = $this->directory . '/' . bin2hex(random_bytes(4));
        file_put_contents($path, $content);

        return $path;
    }
}
