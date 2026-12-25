<?php

declare(strict_types=1);

namespace App\Tests\Unit\Storefront;

use App\Repository\CategoryRepository;
use App\Repository\PageRepository;
use App\Repository\SettingRepository;
use App\Storefront\HomeHeroImageLocator;
use App\Storefront\StorefrontGlobalsProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * Image du haut de l'accueil : décrite par le Setting (lu par les globals du storefront, sans
 * accès disque), URL à clé aléatoire, hauteurs déduites de la plus grande variante.
 */
final class HomeHeroImageLocatorTest extends TestCase
{
    private const KEY = '0123456789abcdef';
    private const PORTRAIT_KEY = 'fedcba9876543210';

    public function testSettingGivesSrcsetsAndDimensions(): void
    {
        $image = $this->locator(self::setting())->find();

        self::assertNotNull($image);
        $prefix = '/assets/images/home/accueil-' . self::KEY;
        self::assertSame(
            "{$prefix}-960.webp 960w, {$prefix}-1280.webp 1280w, {$prefix}-1920.webp 1920w, {$prefix}-2560.webp 2560w",
            $image->landscapeSrcset(),
        );
        $portrait = '/assets/images/home/accueil-portrait-' . self::PORTRAIT_KEY;
        self::assertSame("{$portrait}-720.webp 720w, {$portrait}-1080.webp 1080w", $image->portraitSrcset());
        self::assertSame(['url' => "{$prefix}-2560.webp", 'width' => 2560, 'height' => 1707], $image->landscapeFallback());
        self::assertSame(['url' => "{$portrait}-1080.webp", 'width' => 1080, 'height' => 1920], $image->portraitFallback());
        self::assertSame(
            [[960, 640], [1280, 854], [1920, 1280], [2560, 1707]],
            array_map(static fn (array $variant): array => [$variant['width'], $variant['height']], $image->landscape),
        );
    }

    public function testOtherProportionsKeepTheirRatio(): void
    {
        $image = $this->locator(self::setting(height: 1280))->find();

        self::assertNotNull($image);
        self::assertSame([[960, 480], [1280, 640], [1920, 960], [2560, 1280]], array_map(
            static fn (array $variant): array => [$variant['width'], $variant['height']],
            $image->landscape,
        ));
    }

    public function testNoSettingMeansNoImage(): void
    {
        self::assertNull($this->locator(null)->find());
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function incompleteSettings(): iterable
    {
        yield 'sans image' => [self::setting(key: null, portraitKey: null, width: null, height: null)];
        yield 'sans portrait' => [self::setting(portraitKey: null)];
        yield 'clé invalide' => [self::setting(key: '../../etc/passwd')];
        yield 'clé de portrait invalide' => [self::setting(portraitKey: 'ABCDEF0123456789')];
        yield 'largeur nulle' => [self::setting(width: 0)];
        yield 'hauteur absente' => [self::setting(height: null)];
    }

    /**
     * @param array<string, mixed> $setting
     */
    #[DataProvider('incompleteSettings')]
    public function testIncompleteOrInvalidSettingMeansNoImage(array $setting): void
    {
        self::assertNull($this->locator($setting)->find());
    }

    /**
     * @return array<string, mixed>
     */
    private static function setting(?string $key = self::KEY, ?string $portraitKey = self::PORTRAIT_KEY, ?int $width = 2560, ?int $height = 1707): array
    {
        return [
            'id' => 1,
            'website_name' => 'Ziyada',
            'home_hero_image_key' => $key,
            'home_hero_image_width' => $width,
            'home_hero_image_height' => $height,
            'home_hero_portrait_key' => $portraitKey,
        ];
    }

    /**
     * @param array<string, mixed>|null $setting
     */
    private function locator(?array $setting): HomeHeroImageLocator
    {
        $settings = $this->createStub(SettingRepository::class);
        $settings->method('findOneForLayout')->willReturn($setting);
        $pages = $this->createStub(PageRepository::class);
        $pages->method('findExistingSlugs')->willReturn([]);
        $categories = $this->createStub(CategoryRepository::class);
        $categories->method('findForLayout')->willReturn([]);

        return new HomeHeroImageLocator(new StorefrontGlobalsProvider($settings, $pages, $categories, new TagAwareAdapter(new ArrayAdapter())));
    }
}
