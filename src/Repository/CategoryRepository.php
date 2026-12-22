<?php

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Catégories du menu et du pied de page, par ordre de création (scalaires uniquement).
     *
     * @return list<array{title: string, slug: string}>
     */
    public function findForLayout(): array
    {
        return $this->createQueryBuilder('c')
            ->select('c.title AS title, c.slug AS slug')
            ->orderBy('c.createdAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getArrayResult();
    }
}
