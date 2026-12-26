<?php

declare(strict_types=1);

namespace App\Tests\Integration\Asset;

use App\Asset\ContentHashVersionStrategy;
use App\Asset\JsImportMap;
use App\Tests\JsImportScanner;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Asset\Packages;

/**
 * Garde-fou du cache immuable de /assets/js/* (Caddyfile) : aucun module JS ne doit être chargé
 * sans version, sinon un navigateur garde l'ancien fichier après un déploiement.
 *
 * - chaque import des fichiers de public/assets/js vise un fichier présent dans l'import map, avec
 *   l'URL exacte de asset() (une seule URL par module : sinon il serait exécuté deux fois) ;
 * - aucun gabarit n'écrit une URL /assets/js/ en dur ni n'ajoute une version à la main ;
 * - les JS de l'admin (addJsFile, rendus par asset() dans EasyAdmin) sont versionnables.
 */
final class JsModuleVersioningTest extends KernelTestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->projectDir = (string) self::getContainer()->getParameter('kernel.project_dir');
    }

    public function testEveryImportIsInTheImportMapWithTheAssetUrl(): void
    {
        /** @var JsImportMap $importMap */
        $importMap = self::getContainer()->get(JsImportMap::class);
        $imports = $importMap->imports();
        $packages = $this->packages();

        $errors = [];
        $count = 0;
        foreach ($this->jsFiles() as $importer) {
            foreach (JsImportScanner::specifiers((string) file_get_contents($this->projectDir.'/public/'.$importer)) as $specifier) {
                ++$count;
                $target = JsImportScanner::resolve($importer, $specifier);
                if (null === $target) {
                    $errors[] = "{$importer} : « {$specifier} » est un nom nu, sans entrée dans l'import map.";
                    continue;
                }
                if (!is_file($this->projectDir.'/public/'.$target)) {
                    $errors[] = "{$importer} : « {$specifier} » vise un fichier absent ({$target}).";
                    continue;
                }
                $mapped = $imports['/'.$target] ?? null;
                if (null === $mapped) {
                    $errors[] = "{$importer} : « {$specifier} » ({$target}) est importé sans version : absent de l'import map.";
                    continue;
                }
                if ($mapped !== $packages->getUrl($target) || !str_contains($mapped, '?v='.$this->hash($target))) {
                    $errors[] = "{$importer} : « {$specifier} » : l'import map donne {$mapped}, asset() donne {$packages->getUrl($target)}.";
                }
            }
        }

        self::assertSame([], $errors);
        self::assertGreaterThanOrEqual(30, $count, 'Relevé des imports : trop peu d\'imports trouvés.');
    }

    public function testOneUrlPerModuleWithOrWithoutLeadingSlash(): void
    {
        /** @var JsImportMap $importMap */
        $importMap = self::getContainer()->get(JsImportMap::class);
        $packages = $this->packages();

        $imports = $importMap->imports();
        self::assertNotSame([], $imports);
        self::assertArrayHasKey('/assets/js/modules/cart.js', $imports);

        foreach ($imports as $key => $url) {
            $relative = ltrim($key, '/');
            self::assertSame($url, $packages->getUrl($relative), $key);
            self::assertSame($url, $packages->getUrl('/'.$relative), $key);
            self::assertSame($key.'?v='.$this->hash($relative), $url);
        }

        // Le JSON est sûr dans un <script> et se relit à l'identique.
        $json = $importMap->toJson();
        self::assertStringNotContainsString('<', $json);
        self::assertSame(['imports' => $imports], json_decode($json, true, 512, \JSON_THROW_ON_ERROR));
    }

    public function testTemplatesNeverHardcodeAJsUrlOrAManualVersion(): void
    {
        $errors = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->projectDir.'/templates', \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            if ('twig' !== $file->getExtension()) {
                continue;
            }
            $name = substr($file->getPathname(), \strlen($this->projectDir) + 1);
            $source = (string) file_get_contents($file->getPathname());

            if (preg_match_all('~(?:src|href)\s*=\s*["\']/assets/js/[^"\']*~', $source, $matches)) {
                foreach ($matches[0] as $match) {
                    $errors[] = "{$name} : URL en dur, sans version ({$match}) : passer par asset().";
                }
            }
            if (preg_match_all('~asset\(\s*["\']/?assets/js/[^"\']*["\']\s*\)\s*\}\}\s*\?~', $source, $matches)) {
                foreach ($matches[0] as $match) {
                    $errors[] = "{$name} : version ajoutée à la main ({$match}).";
                }
            }
        }

        self::assertSame([], $errors);
    }

    public function testAdminJsFilesAreVersioned(): void
    {
        $packages = $this->packages();
        $errors = [];
        $found = 0;
        foreach (['src/Controller/Admin', 'src/Controller'] as $dir) {
            foreach (glob($this->projectDir.'/'.$dir.'/*.php') ?: [] as $file) {
                preg_match_all('~addJsFile\(\s*["\']([^"\']+)["\']~', (string) file_get_contents($file), $matches);
                foreach ($matches[1] as $path) {
                    if (preg_match('~^https?://~', $path)) {
                        continue;
                    }
                    ++$found;
                    if (null === ContentHashVersionStrategy::jsPath($path) || !str_contains($packages->getUrl($path), '?v='.$this->hash(ltrim($path, '/')))) {
                        $errors[] = basename($file)." : {$path} n'est pas versionné.";
                    }
                }
            }
        }

        self::assertSame([], $errors);
        self::assertGreaterThanOrEqual(2, $found);
    }

    private function packages(): Packages
    {
        /** @var Packages $packages */
        $packages = self::getContainer()->get('assets.packages');

        return $packages;
    }

    private function hash(string $relativePath): string
    {
        return substr((string) hash_file('xxh128', $this->projectDir.'/public/'.$relativePath), 0, 16);
    }

    /**
     * @return list<string> fichiers JS du site (hors bibliothèques minifiées), relatifs à public/
     */
    private function jsFiles(): array
    {
        $root = $this->projectDir.'/public/assets/js';
        $paths = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->isFile() && 'js' === $file->getExtension() && !str_ends_with($file->getFilename(), '.min.js')) {
                $paths[] = 'assets/js/'.substr($file->getPathname(), \strlen($root) + 1);
            }
        }
        sort($paths);

        return $paths;
    }
}
