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
     * @return iterable<string, array{class-string, string}>
     */
    public static function customActions(): iterable
    {
        yield 'downloadPdf' => [InvoiceCrudController::class, 'downloadPdf'];
        yield 'processRefund' => [OrderCrudController::class, 'processRefund'];
        yield 'sendRefundEmail' => [OrderCrudController::class, 'sendRefundEmail'];
        yield 'shipOrder' => [OrderCrudController::class, 'shipOrder'];
        yield 'approveReview' => [ReviewCrudController::class, 'approveReview'];
        yield 'rejectReview' => [ReviewCrudController::class, 'rejectReview'];
        yield 'createLabel' => [ShipmentCrudController::class, 'createLabel'];
        yield 'downloadLabel' => [ShipmentCrudController::class, 'downloadLabel'];
        yield 'syncTracking' => [ShipmentCrudController::class, 'syncTracking'];
    }

    /**
     * Après une page d'admin, chaque action reçoit son contexte EasyAdmin : une entité
     * inexistante donne la page 404 d'EasyAdmin, et non une 500 (contexte absent).
     */
    public function testEachActionKeepsItsAdminContextAfterAnAdminPage(): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $this->client->request('GET', $this->url(ReviewCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        foreach (self::customActions() as $name => [$controller, $action]) {
            $this->client->request('GET', $this->url($controller, $action, self::UNKNOWN_ID));
            self::assertResponseStatusCodeSame(404, sprintf('Action %s après une page d\'admin.', $name));
        }
    }

    /**
     * Les routes des actions n'acceptent que GET, comme l'URL legacy avant elles.
     */
    #[DataProvider('customActions')]
    public function testActionRouteRejectsPost(string $controller, string $action): void
    {
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $this->client->request('POST', $this->url($controller, $action, self::UNKNOWN_ID));

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * Cas réel : l'avis est approuvé en base et l'admin revient à la liste des avis.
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

        $this->client->request('GET', $this->url(ReviewCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', $this->url(ReviewCrudController::class, 'approveReview', $reviewId));
        self::assertResponseRedirects($this->url(ReviewCrudController::class, 'index'));

        $this->em->clear();
        self::assertSame(ReviewStatus::Approved, $this->em->find(Review::class, $reviewId)?->getStatus());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success', 'L\'avis a été approuvé.');
    }
}
