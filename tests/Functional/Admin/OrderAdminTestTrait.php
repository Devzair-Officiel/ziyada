<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\OrderCrudController;
use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\Shipment;
use App\Entity\User;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Commandes de test et assertions communes aux tests des actions de commande de l'admin
 * (OrderPostActionCsrfTest, OrderShipOrderTest).
 *
 * @phpstan-require-extends AdminWebTestCase
 */
trait OrderAdminTestTrait
{
    private const NEW_TRACKING_NUMBER = '6A99999999999';
    private const PAYMENT_REFERENCE = 'pi_factice';

    /**
     * Réponse SOAP de Colissimo à une création d'étiquette réussie (numéro de suivi NEW_TRACKING_NUMBER).
     */
    private static function colissimoLabelResponse(): MockResponse
    {
        return new MockResponse(
            '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>'
            .'<ns2:generateLabelResponse xmlns:ns2="http://sls.ws.coliposte.fr"><return>'
            .'<messages><id>0</id><messageContent>OK</messageContent><type>SUCCESS</type></messages>'
            .'<labelV2Response><parcelNumber>'.self::NEW_TRACKING_NUMBER.'</parcelNumber><label>JVBERi0xLjQK</label></labelV2Response>'
            .'</return></ns2:generateLabelResponse></soap:Body></soap:Envelope>',
            ['response_headers' => ['content-type' => 'text/xml; charset=utf-8']],
        );
    }

    private function assertRedirectsToTheDetailPage(int $orderId): void
    {
        self::assertResponseStatusCodeSame(302);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertSame($this->url(OrderCrudController::class, 'detail', $orderId), $location);
        self::assertStringNotContainsStringIgnoringCase('token', $location);
    }

    private function assertFlashAfterRedirect(string $selector, string $message): void
    {
        $this->client->followRedirect();
        self::assertSame('GET', $this->client->getRequest()->getMethod());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains($selector, $message);
    }

    /**
     * Jeton lu dans le formulaire de l'action sur la fiche de la commande, comme le navigateur l'enverrait.
     */
    private function tokenFromDetailPage(string $action, int $orderId): string
    {
        $crawler = $this->client->request('GET', $this->url(OrderCrudController::class, 'detail', $orderId));
        self::assertResponseIsSuccessful();

        $input = $crawler->filter(sprintf('form[method="post"][action="%s"] input[name="_token"]', $this->url(OrderCrudController::class, $action, $orderId)));
        self::assertCount(1, $input, sprintf('Formulaire « %s » sur la fiche %d.', $action, $orderId));
        $token = (string) $input->attr('value');
        self::assertNotSame('', $token);

        return $token;
    }

    /**
     * État en base de tout ce que les 3 actions peuvent écrire, et messages en file.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        $this->em->clear();
        $state = [
            'shipments' => $this->em->getRepository(Shipment::class)->count([]),
            'queuedMessages' => $this->queuedMessageCount(),
        ];
        foreach ($this->em->getRepository(Order::class)->findBy([], ['id' => 'ASC']) as $order) {
            $state['order '.$order->getId()] = [
                $order->getPaymentStatus(),
                $order->getFulfillmentStatus(),
                $order->isRefundEmailSent(),
            ];
        }

        return $state;
    }

    private function queuedMessageCount(): int
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(MessageCountAwareInterface::class, $transport);

        return $transport->getMessageCount();
    }

    private function reloadOrder(int $id): Order
    {
        $this->em->clear();
        $order = $this->em->find(Order::class, $id);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    /** Commande payée, en préparation, livrée par Colissimo : « Expédier » et « Rembourser » s'affichent. */
    private function createPaidColissimoOrder(User $customer): int
    {
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);

        return $this->persistOrder((new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setShippingAddress("Jeanne Test\n1 rue de l'Essai\n75001 Paris")
            ->setPaymentReference(self::PAYMENT_REFERENCE)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation), $carrier);
    }

    /** Commande payée, en préparation, transporteur manuel. */
    private function createPaidManualOrder(User $customer): int
    {
        $carrier = (new Carrier())->setName('Transporteur de test')->setPrice(490);

        return $this->persistOrder((new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setPaymentReference(self::PAYMENT_REFERENCE)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Preparation), $carrier);
    }

    private function createRefundedOrder(User $customer, bool $emailSent): int
    {
        $order = (new Order())
            ->setUser($customer)
            ->setPaymentStatus(PaymentStatus::Rembourse)
            ->setFulfillmentStatus(FulfillmentStatus::Annule);
        if ($emailSent) {
            $order->markRefundEmailSent();
        }

        return $this->persistOrder($order);
    }

    private function persistOrder(Order $order, ?Carrier $carrier = null): int
    {
        if (null !== $carrier) {
            $this->em->persist($carrier);
        }
        $this->em->persist($order);
        $this->em->flush();

        return (int) $order->getId();
    }
}
