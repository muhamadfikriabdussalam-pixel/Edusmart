<?php

declare(strict_types=1);

namespace EduSmart\helpers;

/**
 * Pagination normalization per Document 03 Section 03.18 (default 20, max 100).
 */
final class Pagination
{
    /**
     * @return array{page: int, limit: int, offset: int}
     */
    public static function parse(Request $request, int $defaultLimit = 20, int $maxLimit = 100): array
    {
        $pageRaw = $request->queryParam('page', 1);
        $limitRaw = $request->queryParam('limit', $defaultLimit);

        $page = is_numeric($pageRaw) ? (int) $pageRaw : 1;
        $limit = is_numeric($limitRaw) ? (int) $limitRaw : $defaultLimit;

        if ($page < 1) {
            $page = 1;
        }
        if ($limit < 1) {
            $limit = $defaultLimit;
        }
        if ($limit > $maxLimit) {
            $limit = $maxLimit;
        }

        return [
            'page' => $page,
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ];
    }

    /**
     * @return array{page: int, limit: int, total: int, total_pages: int}
     */
    public static function meta(int $page, int $limit, int $total): array
    {
        $totalPages = $total > 0 ? (int) ceil($total / $limit) : 0;
        return [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'total_pages' => $totalPages,
        ];
    }
}
