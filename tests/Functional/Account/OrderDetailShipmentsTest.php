<?php

declare(strict_types=1);

namespace App\Tests\Functional\Account;

use App\Entity\Carrier;
use App\Entity\Order;
use App\Entity\Shipment;
use App\Enum\CarrierType;
use App\Enum\FulfillmentStatus;
use App\Enum\PaymentStatus;
use App\Tests\Functional\Admin\AdminWebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Page « Mes commandes » (détail) : seules les expéditions utilisables (Order::getUsableShipments())
 * sont affichées au client, jamais une tentative d'étiquette échouée.
 *
 * Base SQLite et client de AdminWebTestCase, réutilisés hors de l'admin.
 */
final class OrderDetailShipmentsTest extends AdminWebTestCase
{
    public function testFailedLabelAttemptIsHiddenFromTheCustomer(): void
    {
        $customer = $this->createUser('ROLE_USER');
        $carrier = (new Carrier())->setName('Colissimo')->setPrice(490)->setType(CarrierType::Colissimo);
        $order = (new Order())
            ->setUser($customer)
            ->setCarrier($carrier)
            ->setPaymentStatus(PaymentStatus::Paye)
            ->setFulfillmentStatus(FulfillmentStatus::Expedie);
        $order->addShipments((new Shipment())
            ->setCarrier($carrier)
            ->setCreatedAt(new \DateTimeImmutable('2026-12-01 10:00'))
            ->setErrorMessage('Colissimo error 30000: Erreur factice'));
        $order->addShipments((new Shipment())
            ->setCarrier($carrier)
            ->setCreatedAt(new \DateTimeImmutable('2026-12-01 10:05'))
            ->setShippedAt(new \DateTimeImmutable('2026-12-01 10:05'))
            ->setTrackingNumber('6A11111111111')
            ->setLabelUrl('data:application/pdf;base64,JVBERi0xLjQK'));
        $this->em->persist($carrier);
        $this->em->persist($order);
        $this->em->flush();

        $this->client->loginUser($customer);
        $crawler = $this->client->request('GET', '/account/order/'.$order->getId());

        self::assertResponseIsSuccessful();
        $panels = $crawler->filter('.nide-account__panel-title')->reduce(static fn (Crawler $title): bool => str_contains($title->text(), 'Expédition'));
        self::assertCount(1, $panels, 'Une seule expédition affichée.');
        self::assertSelectorTextContains('.nide-account__tracking-row', '6A11111111111');
    }
}
