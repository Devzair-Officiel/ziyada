<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Envoi de l'e-mail de remboursement réservé aux administrateurs, comme le remboursement.
 *
 * Toutes les actions de commande partagent le même jeton CSRF : un opérateur en obtient un
 * valide par son propre lien « Expédier ». Le jeton seul ne suffit donc pas à fermer l'action.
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

        $token = $this->tokenFromIndexLink('shipOrder');
        $this->client->request('GET', $this->url(OrderCrudController::class, 'sendRefundEmail', $refundedOrderId).'?'.http_build_query(['token' => $token]));

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reloadOrder($refundedOrderId)->isRefundEmailSent());
        self::assertSame(0, $this->queuedMessageCount());
    }

    public function testAdminSendsRefundEmail(): void
    {
        $refundedOrderId = $this->createRefundedOrder();
        $this->client->loginUser($this->createUser('ROLE_ADMIN'));

        $token = $this->tokenFromIndexLink('sendRefundEmail');
        $this->client->request('GET', $this->url(OrderCrudController::class, 'sendRefundEmail', $refundedOrderId).'?'.http_build_query(['token' => $token]));

        self::assertResponseStatusCodeSame(302);
        self::assertSame(
            parse_url($this->url(OrderCrudController::class, 'detail', $refundedOrderId), \PHP_URL_PATH),
            parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_PATH),
        );
        self::assertTrue($this->reloadOrder($refundedOrderId)->isRefundEmailSent());
        self::assertSame(1, $this->queuedMessageCount());

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-success', sprintf('Email de remboursement envoyé pour la commande #%d.', $refundedOrderId));
    }

    /**
     * Jeton CSRF lu dans le lien d'action affiché à l'utilisateur connecté sur la liste des commandes.
     */
    private function tokenFromIndexLink(string $action): string
    {
        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'index'));
        self::assertResponseIsSuccessful();

        $link = $crawler->filter(sprintf('a.action-%s', $action));
        self::assertCount(1, $link, sprintf('Lien « %s » sur la liste des commandes.', $action));
        parse_str((string) parse_url((string) $link->attr('href'), \PHP_URL_QUERY), $query);
        self::assertIsString($query['token'] ?? null);

        return $query['token'];
    }

    /** Commande payée avec transporteur : le lien « Expédier » s'affiche. */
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
