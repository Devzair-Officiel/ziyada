<?php

declare(strict_types=1);

namespace App\Asset;

use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Import map native des modules JS : associe l'URL sans version de chaque module à son URL
 * versionnée (`"/assets/js/modules/cart.js": "/assets/js/modules/cart.js?v=…"`).
 *
 * Le navigateur résout un import relatif (`import … from "../utils/fetch.js"`) en URL absolue,
 * puis la remplace par celle de la carte : les modules gardent leurs imports sans version.
 * Chaque URL vient de Packages::getUrl(), comme `asset()` : une seule URL par module.
 *
 * Couvre les dossiers des modules (modules/, utils/, pages/) ; un module ailleurs ne serait
 * pas versionné à l'import (JsModuleVersioningTest le refuse).
 */
final class JsImportMap
{
    public const MODULE_DIRS = ['modules', 'utils', 'pages'];

    public function __construct(
        private readonly Packages $packages,
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicDir,
    ) {}

    /**
     * @return array<string, string> URL sans version => URL versionnée, triées par URL
     */
    public function imports(): array
    {
        $imports = [];
        foreach ($this->modulePaths() as $relativePath) {
            $url = $this->packages->getUrl($relativePath);
            $queryStart = strpos($url, '?v=');
            if (false === $queryStart) {
                continue;
            }
            $imports[substr($url, 0, $queryStart)] = $url;
        }
        ksort($imports);

        return $imports;
    }

    public function toJson(): string
    {
        // Échappement de <, >, & et des guillemets : le JSON est écrit dans un <script>.
        return json_encode(
            ['imports' => (object) $this->imports()],
            \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return list<string> chemins relatifs à public/ (`assets/js/modules/cart.js`)
     */
    private function modulePaths(): array
    {
        $paths = [];
        foreach (self::MODULE_DIRS as $dir) {
            $root = $this->publicDir.'/assets/js/'.$dir;
            if (!is_dir($root)) {
                continue;
            }
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            /** @var \SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->isFile() && 'js' === $file->getExtension()) {
                    $paths[] = 'assets/js/'.$dir.'/'.str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
                }
            }
        }

        return $paths;
    }
}
