<?php

declare(strict_types=1);

namespace App\Tests\Unit\Storefront;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Textes provisoires de la maquette, écrits entre crochets (« [Accroche à écrire] »).
 *
 * Ils sont remplacés en phase 2.4. Le test du groupe « pre-launch » échoue tant
 * qu'il en reste un dans un gabarit public (tout templates/ sauf admin/) : il
 * est exclu de la suite par défaut (phpunit.dist.xml) et doit passer avant la
 * mise en ligne (docs/PLAN.md, phase 7). Lancement :
 *
 *     composer test -- --group pre-launch
 */
final class StorefrontPlaceholderTest extends TestCase
{
    private const TEMPLATES_DIR = __DIR__ . '/../../../templates';

    /** Attributs dont la valeur est lue ou entendue par le visiteur. */
    private const VISIBLE_ATTRIBUTES = 'alt|title|aria-label|placeholder|content|value';

    #[Group('pre-launch')]
    public function testNoBracketedPlaceholderRemainsInPublicTemplates(): void
    {
        $root = realpath(self::TEMPLATES_DIR);
        self::assertIsString($root);

        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), \strlen($root) + 1);
            if (str_ends_with($relative, '.twig') && !str_starts_with($relative, 'admin/')) {
                $files[$relative] = $file->getPathname();
            }
        }
        ksort($files);
        self::assertNotEmpty($files);

        $found = [];
        foreach ($files as $relative => $path) {
            foreach (self::placeholdersIn((string) file_get_contents($path)) as $placeholder) {
                $found[] = sprintf('%s : %s', $relative, $placeholder);
            }
        }

        self::assertSame([], $found, "Textes provisoires entre crochets à remplacer avant la mise en ligne :\n" . implode("\n", $found));
    }

    /**
     * Le détecteur lui-même tourne dans la suite par défaut : le test
     * « pre-launch » ne peut pas devenir muet sans que la CI le voie.
     */
    public function testDetectorFindsVisibleBracketsAndIgnoresCode(): void
    {
        $template = <<<'TWIG'
            {# [commentaire Twig] #}
            {% set items = values[0] %}
            <p class="lead">[Accroche à écrire]</p>
            <img src="/a.webp" alt="[Description de la photo]">
            <input name="quantity[]" type="number">
            <p>{{ product.title }} {{ list[1] }}</p>
            <script>const a = [1, 2]; const b = ["x"];</script>
            <style>input[type="text"] { color: red; }</style>
            <p>Lien [x] trop court pour un texte provisoire.</p>
            TWIG;

        self::assertSame(['[Accroche à écrire]', '[Description de la photo]'], self::placeholdersIn($template));
    }

    /**
     * Crochets visibles : hors Twig, scripts, styles et noms de balises ;
     * le texte et les attributs affichés comptent.
     *
     * @return list<string>
     */
    private static function placeholdersIn(string $template): array
    {
        $text = preg_replace(['/\{#.*?#\}/s', '/\{%.*?%\}/s', '/\{\{.*?\}\}/s', '#<script\b.*?</script>#is', '#<style\b.*?</style>#is'], ' ', $template) ?? '';

        preg_match_all('/\s(?:' . self::VISIBLE_ATTRIBUTES . ')\s*=\s*("[^"]*"|\'[^\']*\')/i', $text, $attributes);
        $visible = preg_replace('/<[^>]*>/', ' ', $text) . ' ' . implode(' ', $attributes[1]);

        preg_match_all('/\[[^\]\n]{2,}\]/u', $visible, $matches);

        return $matches[0];
    }
}
