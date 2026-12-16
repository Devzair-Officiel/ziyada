<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\NetQuantityUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NetQuantityUnitTest extends TestCase
{
    /** @return iterable<string, array{NetQuantityUnit, int, string}> */
    public static function quantities(): iterable
    {
        yield 'ml' => [NetQuantityUnit::Ml, 100, '100 ml'];
        yield 'g' => [NetQuantityUnit::G, 1, '1 g'];
        yield 'gélules' => [NetQuantityUnit::Gelules, 60, '60 gélules'];
        yield 'une gélule' => [NetQuantityUnit::Gelules, 1, '1 gélule'];
        yield 'capsules' => [NetQuantityUnit::Capsules, 90, '90 capsules'];
        yield 'une capsule' => [NetQuantityUnit::Capsules, 1, '1 capsule'];
        yield 'gummies' => [NetQuantityUnit::Gummies, 30, '30 gummies'];
        yield 'un gummy' => [NetQuantityUnit::Gummies, 1, '1 gummy'];
    }

    #[DataProvider('quantities')]
    public function testFormatAgreesInNumber(NetQuantityUnit $unit, int $quantity, string $expected): void
    {
        self::assertSame($expected, $unit->format($quantity));
    }

    public function testLabels(): void
    {
        self::assertSame(
            ['ml', 'g', 'gélules', 'capsules', 'gummies'],
            array_map(static fn (NetQuantityUnit $unit): string => $unit->label(), NetQuantityUnit::cases()),
        );
    }
}
