<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use App\Security\AdminActionCsrf;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Envoi de l'e-mail de remboursement réservé aux administrateurs, comme le remboursement.
 *
 * Le rôle est contrôlé avant le jeton CSRF : un opérateur reste refusé même avec un jeton valide
 * pour cette action et cette commande (jeton propre à l'action depuis la PR E2 ; avant, un jeton
 * partagé par toutes les actions de commande, que l'opérateur obtenait par « Expédier »).
 *
 * Base SQLite et dépréciation ignorée : voir AdminWebTestCase.
 */
#[IgnoreDeprecations('MenuItem::linkToCrud\\(\\)')]
final class OrderRefundEmailAccessTest extends AdminWebTestCase
{
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = $this->createUser('ROLE_USER');
    }

    public function testOperatorCannotSendRefundEmailEvenWithAValidToken(): void
    {
        $this->createShippableOrder();
        $refundedOrderId = $this->createRefundedOrder();
        $this->client->loginUser($this->createUser('ROLE_OPERATOR'));

        $this->client->request('GET', $this->url(OrderCrudController::class, 'index'));
        self::assertResponseIsSuccessful();
        $token = $this->sessionCsrfToken(AdminActionCsrf::tokenId(Order::class, 'sendRefundEmail', $refundedOrderId));
        $this->client->request('POST', $this->url(OrderCrudController::class, 'sendRefundEmail', $refundedOrderId), ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->client->getResponse()->headers->has('Location'));
        self::assertFalse($this->reloadOrder($refundedOrderId)->isRefundEmailSent());
        self::assertSame(0, $this->queuedMessageCount());
    }

    public function testAdminSendsRefundEmail(): void
    {
        $refundedOrderId = $this->createRefundedOrder();
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $token = $this->tokenFromIndexForm('sendRefundEmail', $refundedOrderId);
        $this->client->request('POST', $this->url(OrderCrudController::class, 'sendRefundEmail', $refundedOrderId), ['_token' => $token]);

        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame($this->url(OrderCrudController::class, 'detail', $refundedOrderId), $location);
        self::assertStringNotContainsStringIgnoringCase('token', $location);
        self::assertTrue($this->reloadOrder($refundedOrderId)->isRefundEmailSent());
        self::assertSame(1, $this->queuedMessageCount());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success', sprintf('Email de remboursement envoyé pour la commande #%d.', $refundedOrderId));
    }

    /**
     * Jeton CSRF lu dans le formulaire de l'action affiché sur la liste des commandes.
     */
    private function tokenFromIndexForm(string $action, int $orderId): string
    {
        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        $input = $crawler->filter(sprintf('form[method="post"][action="%s"] input[name="_token"]', $this->url(OrderCrudController::class, $action, $orderId)));
        self::assertCount(1, $input, sprintf('Formulaire « %s » sur la liste des commandes.', $action));
        $token = (string) $input->attr('value');
        self::assertNotSame('', $token);

        return $token;
    }

    /** Commande payée avec transporteur : le bouton « Expédier » s'affiche. */
    private function createShippableOrder(): void
    {
        $carrier = (new Carrier())->setName('Transporteur de test')->setPrice(490);
        $order = (new Order())
            ->setUser($this->customer)
            ->setCarrier($carrier)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation);
        $this->em->persist($carrier);
        $this->em->persist($order);
        $this->em->flush();
    }

    /** Commande remboursée dont l'e-mail de remboursement n'est pas encore parti. */
    private function createRefundedOrder(): int
    {
        $order = (new Order())
            ->setUser($this->customer)
            ->setPaymentStatus(PaymentStatus::Rembourse)
            ->setFulfillmentStatus(FulfillmentStatus::Annule);
        $this->em->persist($order);
        $this->em->flush();

        return (int) $order->getId();
    }

    /** Commande relue en base, hors cache de l'EntityManager. */
    private function reloadOrder(int $id): Order
    {
        $this->em->clear();
        $order = $this->em->find(Order::class, $id);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    private function queuedMessageCount(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(MessageCountAwareInterface::class, $transport);

        return $transport->getMessageCount();
    }
}
