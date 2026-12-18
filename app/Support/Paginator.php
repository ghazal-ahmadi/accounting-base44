<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Server-side pagination helpers shared by every list endpoint.
 */
final class Paginator
{
    public const PER_PAGE = 20;

    public static function page(mixed $raw): int
    {
        $page = (int) PersianText::toLatin((string) $raw);

        return $page < 1 ? 1 : $page;
    }

    /**
     * @return array{page:int,per_page:int,total:int,pages:int,from:int,to:int}
     */
    public static function meta(int $total, int $page, int $perPage = self::PER_PAGE): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $from = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;

        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
            'from' => $from,
            'to' => min($total, $page * $perPage),
        ];
    }

    public static function offset(int $page, int $perPage = self::PER_PAGE): int
    {
        return max(0, ($page - 1) * $perPage);
    }

    /**
     * Restricts a sort key to a whitelist so it can be interpolated safely.
     */
    public static function sort(mixed $raw, array $allowed, string $default): string
    {
        $value = (string) $raw;

        return in_array($value, $allowed, true) ? $value : $default;
    }
}
