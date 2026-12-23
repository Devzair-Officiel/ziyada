<?php

declare(strict_types=1);

namespace App\Storefront;

/**
 * Image du haut de l'accueil : variantes WebP paysage et portrait, avec leurs dimensions
 * (attributs width et height du gabarit, sans décalage de mise en page).
 */
final readonly class HomeHeroImage
{
    /**
     * @param non-empty-list<array{url: string, width: int, height: int}> $landscape largeurs croissantes
     * @param non-empty-list<array{url: string, width: int, height: int}> $portrait  largeurs croissantes
     */
    public function __construct(
        public array $landscape,
        public array $portrait,
    ) {}

    public function landscapeSrcset(): string
    {
        return self::srcset($this->landscape);
    }

    public function portraitSrcset(): string
    {
        return self::srcset($this->portrait);
    }

    /**
     * Variante de repli de l'<img> (navigateur sans srcset) : la plus grande, dont les
     * dimensions donnent aussi le ratio des attributs width et height.
     *
     * @return array{url: string, width: int, height: int}
     */
    public function landscapeFallback(): array
    {
        return $this->landscape[array_key_last($this->landscape)];
    }

    /**
     * @return array{url: string, width: int, height: int}
     */
    public function portraitFallback(): array
    {
        return $this->portrait[array_key_last($this->portrait)];
    }

    /**
     * @param list<array{url: string, width: int, height: int}> $variants
     */
    private static function srcset(array $variants): string
    {
        return implode(', ', array_map(
            static fn (array $variant): string => sprintf('%s %dw', $variant['url'], $variant['width']),
            $variants,
        ));
    }
}
