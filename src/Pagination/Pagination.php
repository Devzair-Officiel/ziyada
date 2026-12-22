<?php

declare(strict_types=1);

namespace App\Pagination;

/**
 * Une page d'une liste paginée : ses éléments et de quoi construire la navigation.
 *
 * Les pages sont numérotées à partir de 1. Une liste vide compte une page
 * (la page 1, vide) pour que l'adresse sans paramètre reste valide.
 *
 * @template T
 */
final readonly class Pagination
{
    /** Au-delà de ce nombre de pages, la navigation abrège avec des points de suspension. */
    private const MAX_LINKS_WITHOUT_GAP = 7;

    public int $pageCount;

    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
        if ($page < 1 || $perPage < 1 || $total < 0) {
            throw new \InvalidArgumentException('Pagination invalide : page et taille de page commencent à 1, le total est positif.');
        }

        $this->pageCount = max(1, (int) ceil($total / $perPage));
    }

    public function isOutOfRange(): bool
    {
        return $this->page > $this->pageCount;
    }

    public function hasPrevious(): bool
    {
        return $this->page > 1;
    }

    public function hasNext(): bool
    {
        return $this->page < $this->pageCount;
    }

    public function previous(): ?int
    {
        return $this->hasPrevious() ? $this->page - 1 : null;
    }

    public function next(): ?int
    {
        return $this->hasNext() ? $this->page + 1 : null;
    }

    /**
     * Numéros à afficher dans la navigation ; null marque une coupure (« … »).
     *
     * Jusqu'à 7 pages : toutes. Au-delà : la première, la dernière, la page
     * courante et ses voisines immédiates.
     *
     * @return list<int|null>
     */
    public function links(): array
    {
        if ($this->pageCount <= self::MAX_LINKS_WITHOUT_GAP) {
            return range(1, $this->pageCount);
        }

        $current = min($this->page, $this->pageCount);
        $pages = array_unique([1, $current - 1, $current, $current + 1, $this->pageCount]);
        $pages = array_filter($pages, fn (int $p): bool => $p >= 1 && $p <= $this->pageCount);
        sort($pages);

        $links = [];
        $previous = 0;
        foreach ($pages as $p) {
            if ($p - $previous === 2) {
                // Une seule page manquante : l'afficher coûte autant que « … ».
                $links[] = $p - 1;
            } elseif ($p - $previous > 2) {
                $links[] = null;
            }
            $links[] = $p;
            $previous = $p;
        }

        return $links;
    }
}
