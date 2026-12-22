<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pagination;

use App\Pagination\Pagination;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaginationTest extends TestCase
{
    public function testPageCountRoundsUpAndAnEmptyListHasOnePage(): void
    {
        self::assertSame(1, (new Pagination([], 1, 16, 0))->pageCount);
        self::assertSame(1, (new Pagination([], 1, 16, 16))->pageCount);
        self::assertSame(2, (new Pagination([], 1, 16, 17))->pageCount);
        self::assertSame(3, (new Pagination([], 1, 16, 33))->pageCount);
    }

    public function testNeighbours(): void
    {
        $first = new Pagination([], 1, 16, 40);
        self::assertFalse($first->hasPrevious());
        self::assertNull($first->previous());
        self::assertTrue($first->hasNext());
        self::assertSame(2, $first->next());

        $last = new Pagination([], 3, 16, 40);
        self::assertSame(2, $last->previous());
        self::assertFalse($last->hasNext());
        self::assertNull($last->next());
    }

    public function testOutOfRange(): void
    {
        self::assertFalse((new Pagination([], 1, 16, 0))->isOutOfRange());
        self::assertFalse((new Pagination([], 2, 16, 17))->isOutOfRange());
        self::assertTrue((new Pagination([], 3, 16, 17))->isOutOfRange());
        self::assertTrue((new Pagination([], 2, 16, 0))->isOutOfRange());
    }

    /**
     * @return iterable<string, array{int, int, list<int|null>}>
     */
    public static function linkCases(): iterable
    {
        yield 'une page' => [1, 1, [1]];
        yield 'sept pages : toutes' => [7, 4, [1, 2, 3, 4, 5, 6, 7]];
        yield 'début' => [10, 1, [1, 2, null, 10]];
        yield 'page 3 : la page 2 plutôt que « … »' => [10, 3, [1, 2, 3, 4, null, 10]];
        yield 'milieu' => [10, 5, [1, null, 4, 5, 6, null, 10]];
        yield 'avant-dernière' => [10, 9, [1, null, 8, 9, 10]];
        yield 'fin' => [10, 10, [1, null, 9, 10]];
    }

    /**
     * @param list<int|null> $expected
     */
    #[DataProvider('linkCases')]
    public function testLinks(int $pageCount, int $page, array $expected): void
    {
        self::assertSame($expected, (new Pagination([], $page, 1, $pageCount))->links());
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'page 0' => [0, 16, 0];
        yield 'taille 0' => [1, 0, 0];
        yield 'total négatif' => [1, 16, -1];
    }

    #[DataProvider('invalidArguments')]
    public function testRejectsInvalidArguments(int $page, int $perPage, int $total): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Pagination([], $page, $perPage, $total);
    }
}
