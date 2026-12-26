<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Repository\ReviewRepository;
use App\Twig\ProductRatingExtension;
use PHPUnit\Framework\TestCase;

/**
 * product_rating() : une requête pour toutes les notes par requête HTTP, et un cache vidé entre
 * deux requêtes (ResetInterface) pour que le worker FrankenPHP suive la base.
 */
final class ProductRatingExtensionTest extends TestCase
{
    public function testRatingsAreLoadedOncePerRequest(): void
    {
        $repository = $this->createMock(ReviewRepository::class);
        $repository->expects(self::once())->method('findRatingSummaryForProducts')->with([])
            ->willReturn([3 => ['average' => 4.5, 'count' => 2]]);

        $extension = new ProductRatingExtension($repository);

        self::assertSame(['average' => 4.5, 'count' => 2], $extension->getProductRating(3));
        self::assertSame(['average' => 0.0, 'count' => 0], $extension->getProductRating(7), 'Produit sans avis approuvé.');
        self::assertSame(['average' => 4.5, 'count' => 2], $extension->getProductRating(3));
    }

    public function testResetReloadsTheRatingsOnTheNextRequest(): void
    {
        $repository = $this->createMock(ReviewRepository::class);
        $repository->expects(self::exactly(2))->method('findRatingSummaryForProducts')
            ->willReturnOnConsecutiveCalls(
                [3 => ['average' => 4.0, 'count' => 1]],
                [3 => ['average' => 3.0, 'count' => 2]],
            );

        $extension = new ProductRatingExtension($repository);
        self::assertSame(['average' => 4.0, 'count' => 1], $extension->getProductRating(3));

        $extension->reset();

        self::assertSame(['average' => 3.0, 'count' => 2], $extension->getProductRating(3), 'Requête suivante sur le même worker.');
    }
}
