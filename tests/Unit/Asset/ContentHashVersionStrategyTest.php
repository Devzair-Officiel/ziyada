<?php

declare(strict_types=1);

namespace App\Tests\Unit\Asset;

use App\Asset\ContentHashVersionStrategy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Version par empreinte des fichiers de public/assets/js/ : même URL avec ou sans « / » initial,
 * nouvelle empreinte quand le fichier change (même instance, comme un worker), rien sur les autres
 * chemins.
 *
 * Dossier public/ temporaire à nom aléatoire, supprimé en tearDown().
 */
final class ContentHashVersionStrategyTest extends TestCase
{
    private string $publicDir;
    private ContentHashVersionStrategy $strategy;

    protected function setUp(): void
    {
        $this->publicDir = sys_get_temp_dir().'/ziyada-jsver-'.bin2hex(random_bytes(6));
        mkdir($this->publicDir.'/assets/js/modules', 0o777, true);
        mkdir($this->publicDir.'/assets/css', 0o777, true);
        file_put_contents($this->publicDir.'/assets/js/modules/cart.js', 'export const a = 1;');
        file_put_contents($this->publicDir.'/assets/js/main.min.js', 'console.log(1);');
        file_put_contents($this->publicDir.'/assets/css/theme.css', 'body{}');

        $this->strategy = new ContentHashVersionStrategy($this->publicDir);
    }

    protected function tearDown(): void
    {
        foreach (['assets/js/modules/cart.js', 'assets/js/main.min.js', 'assets/css/theme.css'] as $file) {
            if (is_file($this->publicDir.'/'.$file)) {
                unlink($this->publicDir.'/'.$file);
            }
        }
        foreach (['assets/js/modules', 'assets/js', 'assets/css', 'assets', ''] as $dir) {
            if (is_dir($this->publicDir.'/'.$dir)) {
                rmdir($this->publicDir.'/'.$dir);
            }
        }
    }

    public function testVersionIsTheContentHash(): void
    {
        $expected = substr(hash('xxh128', 'export const a = 1;'), 0, 16);

        self::assertSame($expected, $this->strategy->getVersion('assets/js/modules/cart.js'));
        self::assertSame('assets/js/modules/cart.js?v='.$expected, $this->strategy->applyVersion('assets/js/modules/cart.js'));
        self::assertSame('assets/js/main.min.js?v='.substr(hash('xxh128', 'console.log(1);'), 0, 16), $this->strategy->applyVersion('assets/js/main.min.js'));
    }

    public function testSameVersionWithOrWithoutLeadingSlash(): void
    {
        $withoutSlash = $this->strategy->getVersion('assets/js/modules/cart.js');

        self::assertNotSame('', $withoutSlash);
        self::assertSame($withoutSlash, $this->strategy->getVersion('/assets/js/modules/cart.js'));
        self::assertSame('/assets/js/modules/cart.js?v='.$withoutSlash, $this->strategy->applyVersion('/assets/js/modules/cart.js'));
    }

    public function testNewHashWhenTheFileChangesInTheSameInstance(): void
    {
        $before = $this->strategy->getVersion('assets/js/modules/cart.js');

        // Contenu de même taille, date d'une autre seconde : seule la relecture de stat() le voit.
        file_put_contents($this->publicDir.'/assets/js/modules/cart.js', 'export const b = 2;');
        touch($this->publicDir.'/assets/js/modules/cart.js', time() + 5);

        $after = $this->strategy->getVersion('assets/js/modules/cart.js');
        self::assertSame(substr(hash('xxh128', 'export const b = 2;'), 0, 16), $after);
        self::assertNotSame($before, $after);

        // Fichier supprimé : plus de version.
        unlink($this->publicDir.'/assets/js/modules/cart.js');
        self::assertSame('assets/js/modules/cart.js', $this->strategy->applyVersion('assets/js/modules/cart.js'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unversionedPaths(): iterable
    {
        yield 'CSS' => ['assets/css/theme.css'];
        yield 'image' => ['assets/images/placeholder.png'];
        yield 'favicon' => ['favicon/favicon.svg'];
        yield 'JS absent' => ['assets/js/absent.js'];
        yield 'version déjà présente' => ['assets/js/modules/cart.js?v=3'];
        yield 'ancre' => ['assets/js/modules/cart.js#x'];
        yield 'remontée' => ['assets/js/../css/theme.css'];
        yield 'remontée en .js' => ['assets/js/modules/../modules/cart.js'];
        yield 'hors de assets/js' => ['js/modules/cart.js'];
        yield 'dossier seul' => ['assets/js/modules'];
    }

    #[DataProvider('unversionedPaths')]
    public function testOtherPathsAreLeftAlone(string $path): void
    {
        self::assertSame('', $this->strategy->getVersion($path));
        self::assertSame($path, $this->strategy->applyVersion($path));
    }
}
