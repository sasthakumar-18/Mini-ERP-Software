<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class DateRangePreset
{
    public const TODAY = 'today';

    public const THIS_WEEK = 'this_week';

    public const THIS_MONTH = 'this_month';

    public const PREVIOUS_MONTH = 'previous_month';

    public const CUSTOM = 'custom';

    public const ALL = 'all';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return [
            self::TODAY,
            self::THIS_WEEK,
            self::THIS_MONTH,
            self::PREVIOUS_MONTH,
            self::CUSTOM,
        ];
    }

    /**
     * @return list<string>
     */
    public static function optionalValues(): array
    {
        return [self::ALL, ...self::values()];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::TODAY => 'Today',
            self::THIS_WEEK => 'This Week',
            self::THIS_MONTH => 'This Month',
            self::PREVIOUS_MONTH => 'Previous Month',
            self::CUSTOM => 'Custom',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function optionalLabels(): array
    {
        return [self::ALL => 'All dates', ...self::labels()];
    }

    /**
     * @return array{range: string, from_date: string, to_date: string}
     */
    public static function resolve(?string $range, ?string $fromDate, ?string $toDate, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $range = in_array($range, self::values(), true) ? $range : null;

        if ($range === null) {
            $range = ($fromDate || $toDate) ? self::CUSTOM : self::THIS_MONTH;
        }

        if ($range !== self::CUSTOM) {
            [$fromDate, $toDate] = self::datesFor($range, $now);
        }

        return [
            'range' => $range,
            'from_date' => $fromDate ?: $now->startOfMonth()->toDateString(),
            'to_date' => $toDate ?: $now->endOfMonth()->toDateString(),
        ];
    }

    /**
     * @return array{range: string, from_date: string|null, to_date: string|null}
     */
    public static function resolveOptional(?string $range, ?string $fromDate, ?string $toDate, ?CarbonImmutable $now = null): array
    {
        if (($range === null || $range === '' || $range === self::ALL) && ! $fromDate && ! $toDate) {
            return [
                'range' => self::ALL,
                'from_date' => null,
                'to_date' => null,
            ];
        }

        return self::resolve($range === self::ALL ? self::CUSTOM : $range, $fromDate, $toDate, $now);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function datesFor(string $range, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return match ($range) {
            self::TODAY => [$now->toDateString(), $now->toDateString()],
            self::THIS_WEEK => [
                $now->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                $now->endOfWeek(CarbonImmutable::SUNDAY)->toDateString(),
            ],
            self::PREVIOUS_MONTH => [
                $now->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $now->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            default => [
                $now->startOfMonth()->toDateString(),
                $now->endOfMonth()->toDateString(),
            ],
        };
    }

    public static function labelFor(string $range): string
    {
        return self::labels()[$range] ?? self::labels()[self::THIS_MONTH];
    }

    public static function displayRange(?string $fromDate, ?string $toDate): string
    {
        if (! $fromDate || ! $toDate) {
            return 'All dates';
        }

        return CarbonImmutable::parse($fromDate)->format('d/m/Y').' - '.CarbonImmutable::parse($toDate)->format('d/m/Y');
    }
}
