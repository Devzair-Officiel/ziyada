<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Entity\Order;
use App\Entity\Shipment;
use App\Entity\User;
use App\Message\SendShippedEmailMessage;
use App\MessageHandler\SendShippedEmailMessageHandler;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Ce que l'on teste :
 *  - Order introuvable → rien n'est envoyé
 *  - User sans email → rien n'est envoyé
 *  - Cas nominal → mailer appelé une fois
 *  - Expédition jointe à l'e-mail : la plus récente des expéditions utilisables (numéro de suivi
 *    renseigné), jamais une tentative d'étiquette échouée, quel que soit l'ordre de la collection
 */
class SendShippedEmailMessageHandlerTest extends TestCase
{
    private function makeUser(?string $email): User
    {
        $user = $this->createStub(User::class);
        $user->method('getEmail')->willReturn($email);
        $user->method('getFirstname')->willReturn('Marie');

        return $user;
    }

    private function makeOrder(?User $user): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getUser')->willReturn($user);
        $order->method('getOrderReference')->willReturn('CMD-20260101-XYZ');
        $order->method('getShippingAddress')->willReturn('1 rue de la Paix, 75001 Paris');
        $order->method('getCarrierNameSnapshot')->willReturn('Colissimo');

        return $order;
    }

    private function makeHandler(OrderRepository $repo, MailerInterface $mailer): SendShippedEmailMessageHandler
    {
        return new SendShippedEmailMessageHandler(
            $repo,
            $mailer,
            new NullLogger(),
            $this->createStub(EntityManagerInterface::class),
            'contact@example.com',
            'Ziyada',
        );
    }

    public function testDoesNothingWhenOrderNotFound(): void
    {
        $repo = $this->createStub(OrderRepository::class);
        $repo->method('find')->willReturn(null);

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $handler = $this->makeHandler($repo, $mailer);
        ($handler)(new SendShippedEmailMessage(999));
    }

    public function testDoesNothingWhenUserHasNoEmail(): void
    {
        $order = $this->makeOrder($this->makeUser(null));

        $repo = $this->createStub(OrderRepository::class);
        $repo->method('find')->willReturn($order);

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $handler = $this->makeHandler($repo, $mailer);
        ($handler)(new SendShippedEmailMessage(1));
    }

    public function testSendsEmailWhenOrderAndUserAreValid(): void
    {
        $order = $this->makeOrder($this->makeUser('client@example.com'));

        $repo = $this->createStub(OrderRepository::class);
        $repo->method('find')->willReturn($order);

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send');

        $handler = $this->makeHandler($repo, $mailer);
        ($handler)(new SendShippedEmailMessage(1));
    }

    /**
     * @return iterable<string, array{list<array{string|null, string}>, string|null}>
     */
    public static function shipmentsInCollectionOrder(): iterable
    {
        // [numéro de suivi ou null pour une tentative échouée, date de création], dans l'ordre de la collection
        yield 'échec puis réussite' => [[[null, '2026-12-01 10:00'], ['6A11111111111', '2026-12-01 10:05']], '6A11111111111'];
        yield 'échec puis réussite, collection dans le désordre' => [[['6A11111111111', '2026-12-01 10:05'], [null, '2026-12-01 10:00']], '6A11111111111'];
        yield 'échec après une réussite' => [[['6A11111111111', '2026-12-01 10:00'], [null, '2026-12-01 10:05']], '6A11111111111'];
        yield 'deux réussites, la plus récente' => [[['6A22222222222', '2026-12-01 11:00'], ['6A11111111111', '2026-12-01 10:00']], '6A22222222222'];
        yield 'transporteur manuel' => [[[null, '2026-12-01 10:00'], ['À renseigner', '2026-12-01 10:05']], 'À renseigner'];
        yield 'aucune expédition utilisable' => [[[null, '2026-12-01 10:00'], [null, '2026-12-01 10:05']], null];
        yield 'aucune expédition' => [[], null];
    }

    /**
     * @param list<array{string|null, string}> $shipments
     */
    #[DataProvider('shipmentsInCollectionOrder')]
    public function testEmailUsesTheLatestUsableShipment(array $shipments, ?string $expectedTrackingNumber): void
    {
        $order = (new Order())->setUser((new User())->setEmail('client@example.com'));
        foreach ($shipments as [$trackingNumber, $createdAt]) {
            $shipment = (new Shipment())->setCreatedAt(new \DateTimeImmutable($createdAt));
            if (null === $trackingNumber) {
                $shipment->setErrorMessage('Colissimo error 30000: Erreur factice');
            } else {
                $shipment->setTrackingNumber($trackingNumber)->setLabelUrl('data:application/pdf;base64,JVBERi0xLjQK');
            }
            $order->addShipments($shipment);
        }

        $repo = $this->createStub(OrderRepository::class);
        $repo->method('find')->willReturn($order);
        $sent = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->willReturnCallback(static function (RawMessage $email) use (&$sent): void {
            $sent = $email;
        });

        ($this->makeHandler($repo, $mailer))(new SendShippedEmailMessage(1));

        self::assertInstanceOf(TemplatedEmail::class, $sent);
        $shipment = $sent->getContext()['shipment'];
        self::assertSame($expectedTrackingNumber, $shipment?->getTrackingNumber());
    }
}
