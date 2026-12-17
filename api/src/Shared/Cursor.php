<?php

namespace App\Shared;

/** Keyset pagination: nextCursor is the id to pass as "before" for the next page. */
final class Cursor
{
    public const int NO_CURSOR = \PHP_INT_MAX;

    /**
     * Builds a page from rows fetched with limit + 1, ordered by id descending.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array{items: list<array<string, mixed>>, nextCursor: int|null}
     */
    public static function page(array $rows, int $limit): array
    {
        if (\count($rows) <= $limit) {
            return ['items' => $rows, 'nextCursor' => null];
        }
        $page = \array_slice($rows, 0, $limit);

        return ['items' => $page, 'nextCursor' => $page[$limit - 1]['id']];
    }

    public static function limit(?string $limit): int
    {
        return null === $limit || '' === $limit ? 20 : max(1, min((int) $limit, 50));
    }

    public static function before(?string $before): int
    {
        return null === $before || '' === $before ? self::NO_CURSOR : (int) $before;
    }
}
