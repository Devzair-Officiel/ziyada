<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Shipment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Expédition utilisable (numéro de suivi) et étiquette créée (numéro de suivi et étiquette) :
 * errorMessage n'entre pas en compte, la synchronisation du suivi l'écrit aussi sur une
 * expédition valide.
 */
final class ShipmentTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null, string|null, bool, bool}>
     */
    public static function shipments(): iterable
    {
        // [numéro de suivi, étiquette, erreur, utilisable, étiquette créée]
        yield 'étiquette Colissimo' => ['6A11111111111', 'data:application/pdf;base64,JVBERi0xLjQK', null, true, true];
        yield 'étiquette Colissimo, synchronisation en erreur' => ['6A11111111111', 'data:application/pdf;base64,JVBERi0xLjQK', 'Colissimo tracking API unreachable: x', true, true];
        yield 'tentative échouée' => [null, null, 'Colissimo error 30000: Erreur factice', false, false];
        yield 'transporteur manuel' => ['À renseigner', null, null, true, false];
        yield 'numéro saisi sans étiquette' => ['6A11111111111', null, null, true, false];
        yield 'numéro vide' => ['  ', 'data:application/pdf;base64,JVBERi0xLjQK', null, false, false];
        yield 'étiquette vide' => ['6A11111111111', '', null, true, false];
    }

    #[DataProvider('shipments')]
    public function testUsableAndLabelled(?string $trackingNumber, ?string $labelUrl, ?string $error, bool $usable, bool $labelled): void
    {
        $shipment = (new Shipment())->setLabelUrl($labelUrl)->setErrorMessage($error);
        if (null !== $trackingNumber) {
            $shipment->setTrackingNumber($trackingNumber);
        }

        self::assertSame($usable, $shipment->hasTrackingNumber());
        self::assertSame($labelled, $shipment->hasLabel());
    }
}
