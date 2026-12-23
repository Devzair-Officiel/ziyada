<?php

declare(strict_types=1);

namespace App\Tests\Unit\Storefront;

use App\Storefront\HomeHeroImageLocator;
use App\Tests\HomeHeroImageFixture;
use PHPUnit\Framework\TestCase;

/**
 * Image du haut de l'accueil : présente seulement si les 6 variantes WebP sont déposées,
 * dimensions lues dans les fichiers, disque lu une seule fois par instance (worker).
 */
final class HomeHeroImageLocatorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ziyada-home-hero-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        HomeHeroImageFixture::remove($this->directory);
    }

    public function testCompleteSetGivesSrcsetsAndDimensions(): void
    {
        HomeHeroImageFixture::install($this->directory);

        $image = (new HomeHeroImageLocator($this->directory))->find();

        self::assertNotNull($image);
        self::assertSame(
            '/assets/images/home/accueil-960.webp 960w, /assets/images/home/accueil-1280.webp 1280w, /assets/images/home/accueil-1920.webp 1920w, /assets/images/home/accueil-2560.webp 2560w',
            $image->landscapeSrcset(),
        );
        self::assertSame(
            '/assets/images/home/accueil-portrait-720.webp 720w, /assets/images/home/accueil-portrait-1080.webp 1080w',
            $image->portraitSrcset(),
        );
        self::assertSame(['url' => '/assets/images/home/accueil-2560.webp', 'width' => 2560, 'height' => 1707], $image->landscapeFallback());
        self::assertSame(['url' => '/assets/images/home/accueil-portrait-1080.webp', 'width' => 1080, 'height' => 1920], $image->portraitFallback());
    }

    public function testMissingDirectoryMeansNoImage(): void
    {
        self::assertNull((new HomeHeroImageLocator($this->directory))->find());
    }

    public function testIncompleteSetMeansNoImage(): void
    {
        foreach (array_keys(HomeHeroImageFixture::FILES) as $missing) {
            HomeHeroImageFixture::install($this->directory, [$missing]);

            self::assertNull((new HomeHeroImageLocator($this->directory))->find(), $missing);
        }
    }

    public function testFileThatIsNotAWebpImageMeansNoImage(): void
    {
        HomeHeroImageFixture::install($this->directory, ['accueil-1280.webp']);
        file_put_contents($this->directory . '/accueil-1280.webp', 'pas une image');

        self::assertNull((new HomeHeroImageLocator($this->directory))->find());

        $png = imagecreatetruecolor(1280, 853);
        imagepng($png, $this->directory . '/accueil-1280.webp');

        self::assertNull((new HomeHeroImageLocator($this->directory))->find(), 'PNG renommé en .webp.');
    }

    public function testDiskIsReadOncePerInstance(): void
    {
        $locator = new HomeHeroImageLocator($this->directory);
        self::assertNull($locator->find());

        HomeHeroImageFixture::install($this->directory);

        self::assertNull($locator->find(), 'Résultat gardé : un dépôt demande de redémarrer le worker.');
        self::assertNotNull((new HomeHeroImageLocator($this->directory))->find());
    }
}
