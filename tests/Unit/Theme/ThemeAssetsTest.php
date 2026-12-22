<?php

declare(strict_types=1);

namespace App\Tests\Unit\Theme;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Socle du thème : polices hébergées sur le site, aucune police tierce dans les gabarits de mise en page.
 */
final class ThemeAssetsTest extends TestCase
{
    private const PROJECT_DIR = __DIR__ . '/../../..';
    private const THEME_CSS = self::PROJECT_DIR . '/public/assets/css/theme.css';

    public function testEveryUrlInThemeCssPointsToAnExistingFile(): void
    {
        preg_match_all("/url\\('([^']+)'\\)/", $this->read(self::THEME_CSS), $matches);

        self::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $url) {
            self::assertFileExists(\dirname(self::THEME_CSS) . '/' . $url, sprintf('theme.css cite %s, fichier absent.', $url));
        }
    }

    public function testThemeCssDeclaresExactlyTheSixFontFaces(): void
    {
        preg_match_all('/@font-face\s*\{([^}]*)\}/', $this->read(self::THEME_CSS), $blocks);

        $faces = [];
        foreach ($blocks[1] as $block) {
            self::assertMatchesRegularExpression('/font-display:\s*swap;/', $block);
            self::assertMatchesRegularExpression("/src:\\s*url\\('\\.\\.\\/fonts\\/[a-z0-9-]+\\.woff2'\\) format\\('woff2'\\);/", $block);
            preg_match("/font-family:\\s*'([^']+)';/", $block, $family);
            preg_match('/font-weight:\s*(\d+);/', $block, $weight);
            $faces[] = $family[1] . ' ' . $weight[1];
        }

        self::assertSame(
            ['Josefin Sans 300', 'Josefin Sans 400', 'Josefin Sans 600', 'Jost 400', 'Jost 500', 'Jost 600'],
            $faces
        );
        self::assertFileExists(self::PROJECT_DIR . '/public/assets/fonts/OFL.txt');
    }

    public function testPreloadedFontsAreDeclaredInThemeCss(): void
    {
        $theme = $this->read(self::THEME_CSS);
        preg_match_all('#href="/assets/fonts/([a-z0-9-]+\.woff2)"#', $this->read(self::PROJECT_DIR . '/templates/components/_font_preload.html.twig'), $matches);

        self::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $file) {
            self::assertStringContainsString("url('../fonts/" . $file . "')", $theme, sprintf('%s est préchargé mais non déclaré dans theme.css.', $file));
        }
    }

    #[DataProvider('layoutProvider')]
    public function testLayoutLoadsThemeCssAfterLegacyStylesheetsWithoutThirdPartyFonts(string $layout): void
    {
        $html = $this->read(self::PROJECT_DIR . '/templates/' . $layout);

        self::assertStringNotContainsString('fonts.googleapis.com', $html);
        self::assertStringNotContainsString('fonts.gstatic.com', $html);
        self::assertStringContainsString("{% include 'components/_font_preload.html.twig' %}", $html);

        $theme = strpos($html, '/assets/css/theme.css');
        self::assertNotFalse($theme, $layout . ' ne charge pas theme.css.');
        self::assertGreaterThan(strpos($html, '/assets/css/style.refactor.css'), $theme);
        self::assertGreaterThan(strpos($html, '/assets/css/responsive.css'), $theme);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function layoutProvider(): iterable
    {
        yield 'base' => ['base.html.twig'];
        yield 'checkout' => ['checkout.html.twig'];
    }

    private function read(string $path): string
    {
        $content = file_get_contents($path);
        self::assertIsString($content, sprintf('Lecture impossible : %s', $path));

        return $content;
    }
}
