<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\ProductRepository;
use App\Repository\ReviewRepository;
use App\Service\CompareService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Extraits texte du comparateur : HTML de l'éditeur réduit à du texte brut, tronqué.
 */
final class CompareServiceExcerptTest extends TestCase
{
    private CompareService $service;

    protected function setUp(): void
    {
        $this->service = new CompareService(
            new RequestStack(),
            $this->createStub(ProductRepository::class),
            $this->createStub(ReviewRepository::class),
        );
    }

    /** @return iterable<string, array{?string, ?array{text: string, truncated: bool}}> */
    public static function excerpts(): iterable
    {
        yield 'null' => [null, null];
        yield 'balisage vide de Trix' => ['<div><br></div>', null];
        yield 'blocs séparés par une espace' => ['<div>Nigelle</div><div>Huile</div>', ['text' => 'Nigelle Huile', 'truncated' => false]];
        yield 'script et style retirés avec leur contenu' => ['A<script>alert(1)</script><style>p{}</style>B', ['text' => 'A B', 'truncated' => false]];
        yield 'entités décodées (échappées par Twig)' => ['Huile &amp; nigelle &lt;b&gt;', ['text' => 'Huile & nigelle <b>', 'truncated' => false]];
        yield '200 caractères : pas de troncature' => [str_repeat('a', 200), ['text' => str_repeat('a', 200), 'truncated' => false]];
        yield '201 caractères : troncature' => [str_repeat('é', 201), ['text' => str_repeat('é', 200).'…', 'truncated' => true]];
    }

    /** @param ?array{text: string, truncated: bool} $expected */
    #[DataProvider('excerpts')]
    public function testExcerpt(?string $html, ?array $expected): void
    {
        self::assertSame($expected, $this->service->excerpt($html));
    }
}
