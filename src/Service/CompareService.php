<?php

namespace App\Service;

use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Repository\ReviewRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Gère la liste de comparaison de produits stockée en session (ajout, retrait, récupération des détails).
 */
final class CompareService
{
    /** Longueur maximale des extraits texte (ingrédients, conseils d'utilisation) du comparateur. */
    public const EXCERPT_MAX_LENGTH = 200;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $productRepo,
        private readonly ReviewRepository $reviewRepo,
    ) {}

    private function session(): SessionInterface
    {
        $session = $this->requestStack->getSession();

        if (!$session instanceof SessionInterface) {
            throw new \RuntimeException('Session non disponible.');
        }

        return $session;
    }

    public function getCompare(): array
    {
        $compare = $this->session()->get('compare', []);
        return \is_array($compare) ? $compare : [];
    }

    public function updateCompare(array $compare): void
    {
        $this->session()->set('compare', $compare);
    }

    public function addToCompare(int $productId): void
    {
        $compare = $this->getCompare();

        if (!isset($compare[$productId])) {
            $compare[$productId] = 1;
            $this->updateCompare($compare);
        }
    }

    public function removeToCompare(int $productId): void
    {
        $compare = $this->getCompare();

        if (isset($compare[$productId])) {
            unset($compare[$productId]);
            $this->updateCompare($compare);
        }
    }

    public function clearProductFromCompare(): void
    {
        $this->updateCompare([]);
    }

    /**
     * Retourne les produits en comparaison enrichis (fiche + note moyenne),
     * prêts pour un rendu Twig serveur.
     *
     * Ingrédients et conseils d'utilisation sont réduits à un extrait en texte brut
     * (aucun HTML ne sort d'ici : le gabarit les échappe sans |raw).
     *
     * @return array{products: list<array<string, mixed>>, count: int}
     */
    public function getCompareDetails(): array
    {
        $compare = $this->getCompare();
        $products = [];

        foreach (array_keys($compare) as $productId) {
            $product = $this->productRepo->find((int) $productId);

            if (!$product instanceof Product) {
                unset($compare[$productId]);
                continue;
            }

            $effectivePrice = (int) ($product->getEffectivePrice() ?? 0);

            $coverFilename = $product->getCoverFilename();
            $coverThumb    = $coverFilename !== null
                ? \pathinfo($coverFilename, \PATHINFO_FILENAME) . '-thumb.webp'
                : null;

            $products[] = [
                'id'                => $product->getId(),
                'title'             => $product->getTitle(),
                'slug'              => $product->getSlug(),
                'coverFilename'     => $coverFilename,
                'coverThumb'        => $coverThumb,
                'isOnSale'          => $product->isOnSale(),
                'soldePrice'        => $product->getSoldePrice(),
                'regularPrice'      => $product->getRegularPrice(),
                'effectivePrice'    => $effectivePrice,
                'stock'             => $product->getStock(),
                'isInStock'         => $product->isInStock(),
                'netQuantityLabel'  => $product->getNetQuantityLabel(),
                'originCountry'     => $product->getOriginCountry(),
                'ingredients'       => $this->excerpt($product->getIngredients()),
                'usageInstructions' => $this->excerpt($product->getUsageInstructions()),
                'rating'            => null,
            ];
        }

        $this->updateCompare($compare);

        // Note moyenne (avis approuvés) : une seule requête pour tous les produits comparés.
        if ($products !== []) {
            $ratings = $this->reviewRepo->findRatingSummaryForProducts(array_column($products, 'id'));
            foreach ($products as $i => $p) {
                $products[$i]['rating'] = $ratings[$p['id']] ?? null;
            }
        }

        return [
            'products' => $products,
            'count'    => \count($products),
        ];
    }

    /**
     * Extrait en texte brut d'un champ HTML de l'éditeur : balises retirées (contenu des
     * <script> et <style> compris), entités décodées, espaces réduits, coupé à
     * EXCERPT_MAX_LENGTH caractères.
     *
     * @return array{text: string, truncated: bool}|null null si le champ est vide
     */
    public function excerpt(?string $html): ?array
    {
        if ($html === null) {
            return null;
        }

        $html = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $html);
        // Fin de bloc ou saut de ligne = espace, pour ne pas coller deux mots.
        $html = (string) preg_replace('#<(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) <= self::EXCERPT_MAX_LENGTH) {
            return ['text' => $text, 'truncated' => false];
        }

        return ['text' => rtrim(mb_substr($text, 0, self::EXCERPT_MAX_LENGTH)).'…', 'truncated' => true];
    }
}
