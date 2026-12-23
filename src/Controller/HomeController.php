<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProductRepository;
use App\Seo\SeoResolver;
use App\Storefront\HomeHeroImageLocator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Page d'accueil : le catalogue complet, paginé comme les catégories. La page 1 porte en plus
 * le haut de page (image plein écran si elle est déposée), les rappels et « À propos ».
 */
final class HomeController extends AbstractController
{
    public function __construct(
        private ProductRepository $product,
        private HomeHeroImageLocator $heroImage,
    ) {}

    /**
     * Page 1 sans paramètre, pages suivantes en ?page=N.
     *
     * ?page=1 redirige (301) vers l'adresse sans paramètre, pour une seule URL
     * par page. Un numéro invalide (0, négatif, non entier) ou au-delà de la
     * dernière page répond 404.
     */
    #[Route('/', name: 'app_home')]
    public function index(
        SeoResolver $seoResolver,
        Request $request,
        #[MapQueryParameter(options: ['min_range' => 1])]
        ?int $page = null,
    ): Response {
        if ($page === 1) {
            $query = $request->query->all();
            unset($query['page']);

            return $this->redirectToRoute('app_home', $query, Response::HTTP_MOVED_PERMANENTLY);
        }

        $pagination = $this->product->findCatalogPage($page ?? 1);

        if ($pagination->isOutOfRange()) {
            throw $this->createNotFoundException('Cette page du catalogue n\'existe pas');
        }

        return $this->render('home/index.html.twig', [
            'pagination' => $pagination,
            'hero_image' => $pagination->page === 1 ? $this->heroImage->find() : null,
            'seo'        => $seoResolver->forHome($request, $pagination->page),
        ]);
    }
}
