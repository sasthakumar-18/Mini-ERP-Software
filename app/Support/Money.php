<?php

namespace App\Support;

class Money
{
    public static function formatPaise(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $absolute = abs($paise);

        return $sign.'₹'.number_format(intdiv($absolute, 100)).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function paiseToRupeeInput(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $absolute = abs($paise);

        return $sign.intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function rupeesToPaise(string $rupees): ?int
    {
        $value = trim($rupees);

        if (! preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
