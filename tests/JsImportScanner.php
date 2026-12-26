<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * Relève les imports d'un fichier JS (tests seulement) : `import … from`, `export … from`,
 * `import "./x.js"` et `import("./x.js")`, guillemets simples ou doubles, sur une ou plusieurs
 * lignes. Les commentaires sont retirés avant la recherche.
 *
 * Limite assumée : un texte entre guillemets qui ressemble à un import serait relevé, et ferait
 * échouer le test plutôt que de laisser passer un module sans version.
 */
final class JsImportScanner
{
    /**
     * @return list<string> spécificateurs, dans l'ordre du fichier
     */
    public static function specifiers(string $source): array
    {
        $code = (string) preg_replace('~/\*.*?\*/~s', '', $source);
        // Commentaire de ligne, sauf « // » d'une URL (https://…).
        $code = (string) preg_replace('~(?<![:\\\\])//[^\n]*~', '', $code);

        $found = [];
        $patterns = [
            // import x from "…", import { a, b } from '…', export * from "…", import "…"
            '~(?<![\w$.])(?:import|export)\s*(?:[\w$*{}\s,]+?\s*from\s*)?(["\'])([^"\'\n]+)\1~',
            // import("…")
            '~(?<![\w$.])import\s*\(\s*(["\'])([^"\'\n]+)\1\s*\)~',
        ];
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $code, $matches, \PREG_OFFSET_CAPTURE);
            foreach ($matches[2] as [$specifier, $offset]) {
                $found[$offset] = $specifier;
            }
        }
        ksort($found);

        return array_values($found);
    }

    /**
     * Chemin relatif à public/ visé par un spécificateur, ou null pour un nom nu (`lodash`),
     * qu'aucune entrée de l'import map ne couvre.
     *
     * @param string $importer chemin relatif à public/ du fichier qui importe (`assets/js/main.js`)
     */
    public static function resolve(string $importer, string $specifier): ?string
    {
        if (str_starts_with($specifier, '/')) {
            $segments = explode('/', ltrim($specifier, '/'));
        } elseif (str_starts_with($specifier, './') || str_starts_with($specifier, '../')) {
            $segments = [...explode('/', \dirname($importer)), ...explode('/', $specifier)];
        } else {
            return null;
        }

        $path = [];
        foreach ($segments as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                array_pop($path);
                continue;
            }
            $path[] = $segment;
        }

        return implode('/', $path);
    }
}
