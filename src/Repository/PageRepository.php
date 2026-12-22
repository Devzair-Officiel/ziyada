<?php

namespace App\Repository;

use App\Entity\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Page>
 */
class PageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Page::class);
    }

    /**
     * Parmi les slugs demandés, ceux qui ont une page, dans l'ordre demandé.
     *
     * @param list<string> $slugs
     *
     * @return list<string>
     */
    public function findExistingSlugs(array $slugs): array
    {
        if ($slugs === []) {
            return [];
        }

        $existing = $this->createQueryBuilder('p')
            ->select('p.slug')
            ->andWhere('p.slug IN (:slugs)')
            ->setParameter('slugs', $slugs)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_intersect($slugs, $existing));
    }
}
