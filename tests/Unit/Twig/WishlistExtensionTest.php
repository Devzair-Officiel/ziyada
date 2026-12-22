<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Entity\User;
use App\Repository\WishlistRepository;
use App\Twig\WishlistExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * wishlist_product_ids() : une requête par requête HTTP, aucune pour un visiteur, et un cache vidé
 * entre deux requêtes (ResetInterface) pour que le worker FrankenPHP ne serve pas les favoris d'un
 * client à un autre.
 */
final class WishlistExtensionTest extends TestCase
{
    public function testVisitorGetsAnEmptyListWithoutQuery(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);
        $repository = $this->createMock(WishlistRepository::class);
        $repository->expects(self::never())->method('findProductIdsForCustomer');

        self::assertSame([], (new WishlistExtension($security, $repository))->getProductIds());
    }

    public function testIdsAreLoadedOncePerRequest(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new User());
        $repository = $this->createMock(WishlistRepository::class);
        $repository->expects(self::once())->method('findProductIdsForCustomer')->willReturn([3, 7]);

        $extension = new WishlistExtension($security, $repository);

        self::assertSame([3, 7], $extension->getProductIds());
        self::assertSame([3, 7], $extension->getProductIds());
    }

    public function testResetForgetsThePreviousCustomer(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturnOnConsecutiveCalls(new User(), null);
        $repository = $this->createStub(WishlistRepository::class);
        $repository->method('findProductIdsForCustomer')->willReturn([3, 7]);

        $extension = new WishlistExtension($security, $repository);
        self::assertSame([3, 7], $extension->getProductIds());

        $extension->reset();

        self::assertSame([], $extension->getProductIds(), 'Requête suivante d\'un visiteur sur le même worker.');
    }
}
