<?php

declare(strict_types=1);

namespace App\Tests\Integration\Routing;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * URL publiques de la fiche produit et de la FAQ (phase 0.4b) : les anciennes
 * URL « miel » ne correspondent plus à aucune route (pas de redirection).
 */
final class StorefrontRoutesTest extends KernelTestCase
{
    private RouterInterface $router;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var RouterInterface $router */
        $router = self::getContainer()->get('router');
        $this->router = $router;
    }

    public function testProductRouteGeneratesProduitsPath(): void
    {
        self::assertSame('/produits/x', $this->router->generate('app_product_by_slug', ['slug' => 'x']));
        self::assertSame('app_product_by_slug', $this->router->match('/produits/x')['_route']);
    }

    public function testFaqRouteGeneratesFaqPath(): void
    {
        self::assertSame('/faq', $this->router->generate('app_faq'));
        self::assertSame('app_faq', $this->router->match('/faq')['_route']);
    }

    #[DataProvider('unroutedPaths')]
    public function testPathMatchesNoRoute(string $path): void
    {
        $this->expectException(ResourceNotFoundException::class);

        $this->router->match($path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unroutedPaths(): iterable
    {
        yield 'ancienne fiche produit' => ['/miels/x'];
        yield 'ancienne FAQ' => ['/faq-miel'];
        yield 'liste des produits' => ['/produits'];
    }
}
