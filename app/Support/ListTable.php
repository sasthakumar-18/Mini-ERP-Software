<?php

namespace App\Support;

class ListTable
{
    /**
     * @var list<int>
     */
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    public const DEFAULT_PER_PAGE = 25;

    public static function perPage(mixed $perPage): int
    {
        $perPage = (int) $perPage;

        return in_array($perPage, self::PER_PAGE_OPTIONS, true)
            ? $perPage
            : self::DEFAULT_PER_PAGE;
    }

    /**
     * @param  list<string>  $columns
     */
    public static function sort(mixed $sort, array $columns, string $default): string
    {
        return is_string($sort) && in_array($sort, $columns, true) ? $sort : $default;
    }

    public static function direction(mixed $direction, string $default = 'desc'): string
    {
        return $direction === 'asc' || $direction === 'desc' ? $direction : $default;
    }
}
