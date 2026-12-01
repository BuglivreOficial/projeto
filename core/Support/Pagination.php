<?php
namespace Core\Support;

use Core\Http\Request;

/**
 * Helpers to read and build paginated responses from the query string, shared by the listing endpoints.
 * The client asks for a page with "page" and "per_page"; both are clamped to a sane range so a single
 * request stays cheap.
 */
final class Pagination
{
    /** Page size used when the client does not ask for one. */
    public const DEFAULT_PER_PAGE = 20;

    /** Upper bound for the page size. */
    public const MAX_PER_PAGE = 100;

    /**
     * 1-based page asked by the client, never below 1.
     * @param Request $request Incoming request
     */
    public static function page(Request $request): int
    {
        return max(1, (int) ($request->query('page') ?? '1'));
    }

    /**
     * Page size asked by the client, clamped to the accepted range.
     * @param Request $request Incoming request
     */
    public static function perPage(Request $request): int
    {
        $requested = (int) ($request->query('per_page') ?? (string) self::DEFAULT_PER_PAGE);

        return $requested < 1 ? self::DEFAULT_PER_PAGE : min($requested, self::MAX_PER_PAGE);
    }

    /**
     * Pagination metadata for a page of results.
     * @param int $total Total number of matching records
     * @param int $page Current page
     * @param int $perPage Page size
     * @return array{total: int, page: int, per_page: int, last_page: int}
     */
    public static function meta(int $total, int $page, int $perPage): array
    {
        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * A listing ready for the response envelope: the page items plus their pagination metadata.
     * @param list<mixed> $items Items of the current page
     * @param int $total Total number of matching records
     * @param int $page Current page
     * @param int $perPage Page size
     * @return array{items: list<mixed>, meta: array{total: int, page: int, per_page: int, last_page: int}}
     */
    public static function wrap(array $items, int $total, int $page, int $perPage): array
    {
        return ['items' => $items, 'meta' => self::meta($total, $page, $perPage)];
    }
}
