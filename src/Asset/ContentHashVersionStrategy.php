<?php

declare(strict_types=1);

namespace App\Asset;

use Symfony\Component\Asset\VersionStrategy\VersionStrategyInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Version des fichiers JS par empreinte de leur contenu : `asset('assets/js/x.js')` donne
 * `/assets/js/x.js?v=<empreinte>`.
 *
 * Le Caddyfile sert /assets/js/* en cache immuable d'un an : l'empreinte change l'URL dès que
 * le contenu change, sans numéro à tenir à la main. Seuls les fichiers `.js` existants sous
 * `public/assets/js/` sont versionnés ; tout autre chemin est rendu tel quel.
 *
 * Avec ou sans « / » initial, le même fichier a la même empreinte : `asset()` et l'import map
 * (JsImportMap) écrivent ainsi la même URL, et un module n'est jamais chargé deux fois.
 *
 * Mode worker : le service vit d'une requête à l'autre. L'empreinte est gardée en mémoire avec
 * la date, la taille et l'inode du fichier, relus à chaque appel après avoir vidé le cache stat
 * de PHP pour ce fichier : un fichier modifié change d'empreinte sans redémarrage. Limite : une
 * réécriture sur place dans la même seconde, à taille égale, garderait l'ancienne empreinte
 * jusqu'au redémarrage du worker (sans effet en production, où les fichiers ne changent pas).
 */
final class ContentHashVersionStrategy implements VersionStrategyInterface
{
    private const PREFIX = 'assets/js/';
    private const HASH_LENGTH = 16;

    /** @var array<string, array{stat: string, hash: string}> */
    private array $hashes = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/public')]
        private readonly string $publicDir,
    ) {}

    public function getVersion(string $path): string
    {
        $relativePath = self::jsPath($path);

        return null === $relativePath ? '' : ($this->hash($relativePath) ?? '');
    }

    public function applyVersion(string $path): string
    {
        $version = $this->getVersion($path);

        return '' === $version ? $path : $path.'?v='.$version;
    }

    /**
     * Chemin relatif à public/ (`assets/js/…`) d'un fichier JS versionnable, ou null.
     */
    public static function jsPath(string $path): ?string
    {
        $relativePath = ltrim($path, '/');

        if (!str_starts_with($relativePath, self::PREFIX) || !str_ends_with($relativePath, '.js')) {
            return null;
        }
        // Pas de requête ni d'ancre déjà présentes, pas de remontée hors du dossier.
        if (strpbrk($relativePath, "?#\\") !== false || \in_array('..', explode('/', $relativePath), true)) {
            return null;
        }

        return $relativePath;
    }

    private function hash(string $relativePath): ?string
    {
        $file = $this->publicDir.'/'.$relativePath;

        clearstatcache(true, $file);
        if (!is_file($file)) {
            unset($this->hashes[$relativePath]);

            return null;
        }

        $stat = stat($file);
        if (false === $stat) {
            return null;
        }
        $signature = $stat['mtime'].':'.$stat['ctime'].':'.$stat['size'].':'.$stat['ino'];

        $known = $this->hashes[$relativePath] ?? null;
        if (null !== $known && $known['stat'] === $signature) {
            return $known['hash'];
        }

        $hash = hash_file('xxh128', $file);
        if (false === $hash) {
            return null;
        }
        $hash = substr($hash, 0, self::HASH_LENGTH);
        $this->hashes[$relativePath] = ['stat' => $signature, 'hash' => $hash];

        return $hash;
    }
}
