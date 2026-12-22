<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\WishlistRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Fournit la fonction Twig `wishlist_product_ids()` : identifiants des produits en favoris du client
 * connecté (liste vide pour un visiteur), pour l'état `aria-pressed` du bouton favoris des cartes.
 *
 * Une seule requête par requête HTTP, et aucune pour un visiteur. Le cache est vidé entre deux
 * requêtes (ResetInterface) : sans cela, le worker FrankenPHP servirait les favoris d'un autre client.
 */
final class WishlistExtension extends AbstractExtension implements ResetInterface
{
    /** @var list<int>|null null = pas encore chargé */
    private ?array $productIds = null;

    public function __construct(
        private readonly Security $security,
        private readonly WishlistRepository $wishlistRepository,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wishlist_product_ids', $this->getProductIds(...)),
        ];
    }

    /**
     * @return list<int>
     */
    public function getProductIds(): array
    {
        if ($this->productIds === null) {
            $user = $this->security->getUser();
            $this->productIds = $user instanceof User
                ? $this->wishlistRepository->findProductIdsForCustomer($user)
                : [];
        }

        return $this->productIds;
    }

    public function reset(): void
    {
        $this->productIds = null;
    }
}
