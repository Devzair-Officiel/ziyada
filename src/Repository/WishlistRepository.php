<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Wishlist;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Wishlist>
 */
class WishlistRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Wishlist::class);
    }

    /**
     * Identifiants des produits présents dans les favoris d'un client (une seule requête, sans hydrater).
     *
     * @return list<int>
     */
    public function findProductIdsForCustomer(User $customer): array
    {
        $ids = $this->getEntityManager()->createQuery(
            'SELECT p.id FROM App\\Entity\\Wishlist w JOIN w.products p WHERE w.customer = :customer'
        )
            ->setParameter('customer', $customer)
            ->getSingleColumnResult();

        return array_values(array_map('intval', $ids));
    }
}
