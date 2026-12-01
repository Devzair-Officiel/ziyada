<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\Review;
use App\Entity\Shipment;
use App\Security\AdminActionCsrf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Identifiants des jetons CSRF des actions personnalisées de l'admin, figés : un identifiant modifié
 * invalide les boutons déjà affichés et doit être un choix délibéré.
 */
final class AdminActionCsrfTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string, int, string}>
     */
    public static function tokenIds(): iterable
    {
        yield 'approveReview' => [Review::class, 'approveReview', 42, 'admin_review_approve_42'];
        yield 'rejectReview' => [Review::class, 'rejectReview', 42, 'admin_review_reject_42'];
        yield 'createLabel' => [Shipment::class, 'createLabel', 7, 'admin_shipment_create_label_7'];
        yield 'syncTracking' => [Shipment::class, 'syncTracking', 7, 'admin_shipment_sync_tracking_7'];
        yield 'shipOrder' => [Order::class, 'shipOrder', 9, 'admin_order_ship_9'];
        yield 'processRefund' => [Order::class, 'processRefund', 9, 'admin_order_process_refund_9'];
        yield 'sendRefundEmail' => [Order::class, 'sendRefundEmail', 9, 'admin_order_send_refund_email_9'];
    }

    /**
     * @param class-string $entityFqcn
     */
    #[DataProvider('tokenIds')]
    public function testTokenId(string $entityFqcn, string $crudAction, int $entityId, string $expected): void
    {
        self::assertSame($expected, AdminActionCsrf::tokenId($entityFqcn, $crudAction, $entityId));
    }

    public function testTokenIdDiffersByActionAndEntity(): void
    {
        $ids = [
            AdminActionCsrf::tokenId(Review::class, 'approveReview', 1),
            AdminActionCsrf::tokenId(Review::class, 'approveReview', 2),
            AdminActionCsrf::tokenId(Review::class, 'rejectReview', 1),
            AdminActionCsrf::tokenId(Shipment::class, 'createLabel', 1),
            AdminActionCsrf::tokenId(Shipment::class, 'syncTracking', 1),
        ];

        self::assertSame($ids, array_unique($ids));
    }
}
