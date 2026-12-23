<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use App\Pagination\Pagination;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    /** Nombre de produits par page du catalogue (catégories et accueil). */
    public const CATALOG_PAGE_SIZE = 16;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Charge un produit par son slug avec ses médias, catégories et produits liés.
     * Remplace findOneBy(['slug' => $slug]) pour éviter les N+1 en Twig.
     */
    public function findOneBySlugWithRelations(string $slug): ?Product
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.medias', 'm')->addSelect('m')
            ->leftJoin('p.categories', 'c')->addSelect('c')
            ->leftJoin('p.relatedProducts', 'rp')->addSelect('rp')
            ->leftJoin('rp.medias', 'rpm')->addSelect('rpm')
            ->where('p.slug = :slug')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Une page des produits d'une catégorie, médias pré-chargés.
     *
     * Seuls les produits disponibles (isAvailable) sont listés et comptés, comme
     * sur l'accueil ; un produit en rupture de stock reste listé.
     *
     * Ordre stable par id : une page donnée montre toujours les mêmes produits,
     * sans doublon ni oubli d'une page à l'autre. Hors limites, la page est
     * renvoyée vide sans charger de produits (le contrôleur répond 404).
     *
     * @return Pagination<Product>
     */
    public function findCategoryPage(Category $category, int $page, int $perPage = self::CATALOG_PAGE_SIZE): Pagination
    {
        $qb = $this->createQueryBuilder('p')
            ->innerJoin('p.categories', 'c')
            ->leftJoin('p.medias', 'm')->addSelect('m')
            ->where('c = :category')
            ->andWhere('p.isAvailable = true')
            ->setParameter('category', $category);

        return $this->paginate($qb, $page, $perPage);
    }

    /**
     * Une page du catalogue complet (accueil), médias pré-chargés.
     *
     * Seuls les produits disponibles (isAvailable) sont listés, comme sur
     * l'accueil avant la pagination ; même filtre, même ordre et mêmes règles
     * que findCategoryPage.
     *
     * @return Pagination<Product>
     */
    public function findCatalogPage(int $page, int $perPage = self::CATALOG_PAGE_SIZE): Pagination
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.medias', 'm')->addSelect('m')
            ->where('p.isAvailable = true');

        return $this->paginate($qb, $page, $perPage);
    }

    /**
     * Pagine une requête de produits par id croissant.
     *
     * @return Pagination<Product>
     */
    private function paginate(QueryBuilder $qb, int $page, int $perPage): Pagination
    {
        $query = $qb
            ->orderBy('p.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        // fetchJoinCollection : la limite porte sur les produits, pas sur les lignes produit × média.
        $paginator = new Paginator($query, fetchJoinCollection: true);
        $total = \count($paginator);

        $emptyPage = new Pagination([], $page, $perPage, $total);
        if ($emptyPage->isOutOfRange()) {
            return $emptyPage;
        }

        /** @var list<Product> $items */
        $items = iterator_to_array($paginator, false);

        return new Pagination($items, $page, $perPage, $total);
    }

    /**
     * Best sellers avec médias pré-chargés.
     * Remplace findBy(['isBestSeller' => true]) sans eager loading.
     */
    public function findBestSellersWithMedias(): array
    {
        return $this->findFeaturedWithMedias('isBestSeller');
    }

    /**
     * Charge les produits filtrés par un flag booléen (isBestSeller, isNewArrival, isAvailable…)
     * avec leurs médias en une seule requête.
     *
     * @param 'isBestSeller'|'isNewArrival'|'isAvailable'|'isFeatured'|'isSpecialOffer' $flag
     */
    public function findFeaturedWithMedias(string $flag, string $order = 'DESC'): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.medias', 'm')->addSelect('m')
            ->where("p.{$flag} = true")
            ->orderBy('p.id', $order === 'ASC' ? 'ASC' : 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche textuelle sur titre et description.
     * Méthode manquante appelée dans ProductController::searchProduct().
     */
    public function search(?string $term, int $limit = 50): array
    {
        if ($term === null || trim($term) === '') {
            return [];
        }

        $safeTerm = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        // 1) ids limités SANS fetch-join : combiner setMaxResults avec un join
        //    de collection tronque en lignes SQL, pas en entités (galeries
        //    incomplètes, moins de produits que demandé).
        $ids = $this->createQueryBuilder('p')
            ->select('p.id')
            ->where('p.title LIKE :term OR p.description LIKE :term')
            ->andWhere('p.isAvailable = true')
            ->setParameter('term', '%' . $safeTerm . '%')
            ->orderBy('p.title', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        if ($ids === []) {
            return [];
        }

        // 2) hydratation complète avec médias sur les ids retenus
        return $this->createQueryBuilder('p')
            ->leftJoin('p.medias', 'm')->addSelect('m')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('p.title', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
