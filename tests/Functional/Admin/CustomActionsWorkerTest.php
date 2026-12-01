<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\InvoiceCrudController;
use App\Controller\Admin\OrderCrudController;
use App\Controller\Admin\ReviewCrudController;
use App\Controller\Admin\ShipmentCrudController;
use App\Entity\Product;
use App\Entity\Review;
use App\Enum\ReviewStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;

/**
 * Actions personnalisées de l'admin en mode worker (FrankenPHP).
 *
 * EasyAdmin 4.29.17 garde d'une requête à l'autre un indicateur de son AdminRouterSubscriber :
 * après une première page d'admin, une URL legacy (/admin?crudAction=…) n'a plus de contexte
 * et tombe sur DashboardController::index (500). Le client garde ici le même noyau entre les
 * requêtes (disableReboot), comme un worker ; les actions doivent passer par leurs routes
 * #[AdminRoute].
 *
 * Base SQLite et dépréciation ignorée : voir AdminWebTestCase.
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)')]
final class CustomActionsWorkerTest extends AdminWebTestCase
{
    private const UNKNOWN_ID = 999999;

    /**
     * Actions et seule méthode HTTP acceptée par leur route. Les actions en POST sont protégées par
     * un jeton CSRF propre à l'action et à l'entité (voir AdminPostActionCsrfTest et OrderPostActionCsrfTest).
     *
     * @return iterable<string, array{class-string, string, string}>
     */
    public static function customActions(): iterable
    {
        yield 'downloadPdf' => [InvoiceCrudController::class, 'downloadPdf', 'GET'];
        yield 'processRefund' => [OrderCrudController::class, 'processRefund', 'POST'];
        yield 'sendRefundEmail' => [OrderCrudController::class, 'sendRefundEmail', 'POST'];
        yield 'shipOrder' => [OrderCrudController::class, 'shipOrder', 'POST'];
        yield 'approveReview' => [ReviewCrudController::class, 'approveReview', 'POST'];
        yield 'rejectReview' => [ReviewCrudController::class, 'rejectReview', 'POST'];
        yield 'createLabel' => [ShipmentCrudController::class, 'createLabel', 'POST'];
        yield 'downloadLabel' => [ShipmentCrudController::class, 'downloadLabel', 'GET'];
        yield 'syncTracking' => [ShipmentCrudController::class, 'syncTracking', 'POST'];
    }

    /**
     * Après une page d'admin, chaque action reçoit son contexte EasyAdmin : une entité
     * inexistante donne la page 404 d'EasyAdmin, et non une 500 (contexte absent). Pour les
     * actions en POST, la 404 passe avant le contrôle du jeton (absent ici).
     */
    public function testEachActionKeepsItsAdminContextAfterAnAdminPage(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $this->client->request('GET', $this->url(ReviewCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        foreach (self::customActions() as $name => [$controller, $action, $method]) {
            $this->client->request($method, $this->url($controller, $action, self::UNKNOWN_ID));
            self::assertResponseStatusCodeSame(404, sprintf('Action %s après une page d\'admin.', $name));
        }
    }

    /**
     * Les routes des actions refusent l'autre méthode : POST pour les actions en GET, GET pour les
     * actions en POST.
     */
    #[DataProvider('customActions')]
    public function testActionRouteRejectsTheOtherMethod(string $controller, string $action, string $method): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $this->client->request('GET' === $method ? 'POST' : 'GET', $this->url($controller, $action, self::UNKNOWN_ID));

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * Cas réel : le formulaire « Approuver » de la liste est soumis avec son jeton, l'avis est
     * approuvé en base et l'admin revient à la liste des avis.
     */
    public function testApproveReviewAfterAnAdminPage(): void
    {
        $user = $this->createUser('ROLE_ADMIN');
        $product = (new Product())
            ->setTitle('Produit de test')
            ->setSlug('produit-de-test')
            ->setDescription('Description de test.')
            ->setRegularPrice(1290)
            ->setStock(10);
        $review = (new Review())
            ->setProduct($product)
            ->setUser($user)
            ->setRating(4)
            ->setComment('Avis de test')
            ->setStatus(ReviewStatus::Pending);
        $this->em->persist($product);
        $this->em->persist($review);
        $this->em->flush();
        $reviewId = $review->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', $this->url(ReviewCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        $approveUrl = $this->url(ReviewCrudController::class, 'approveReview', $reviewId);
        $token = $crawler->filter(sprintf('form[method="post"][action="%s"] input[name="_token"]', $approveUrl))->attr('value');
        self::assertIsString($token);
        $this->client->request('POST', $approveUrl, ['_token' => $token]);
        self::assertResponseRedirects($this->url(ReviewCrudController::class, 'index'));

        $this->em->clear();
        self::assertSame(ReviewStatus::Approved, $this->em->find(Review::class, $reviewId)?->getStatus());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success', 'L\'avis a été approuvé.');
    }
}
