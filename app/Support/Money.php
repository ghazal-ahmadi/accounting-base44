<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Exact money arithmetic.
 *
 * Amounts are held as integer minor units (1 Toman = 100 minor units) so no
 * calculation ever touches a float. Database values are always written as
 * decimal strings produced by fromMinor().
 */
final class Money
{
    private const QTY_SCALE = 1000;

    public static function toMinor(int|float|string|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        if (is_int($amount)) {
            return $amount * 100;
        }

        $normalized = PersianText::toLatin((string) $amount);
        $normalized = str_replace([',', '٬', '،', ' ', 'تومان', 'ریال'], '', $normalized);

        if ($normalized === '' || !is_numeric($normalized)) {
            return 0;
        }

        return (int) round((float) $normalized * 100);
    }

    public static function fromMinor(int $minor): string
    {
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return sprintf('%s%d.%02d', $sign, intdiv($minor, 100), $minor % 100);
    }

    public static function add(int $a, int $b): int
    {
        return $a + $b;
    }

    public static function sub(int $a, int $b): int
    {
        return $a - $b;
    }

    /**
     * Multiplies a unit price by a quantity with three decimals.
     */
    public static function mulQty(int $priceMinor, int|float|string $quantity): int
    {
        $scaled = (int) round((float) PersianText::toLatin((string) $quantity) * self::QTY_SCALE);

        return (int) round($priceMinor * $scaled / self::QTY_SCALE);
    }

    /**
     * Applies a percentage rate (e.g. 9 for 9%) to an amount.
     */
    public static function percent(int $amountMinor, float|string $rate): int
    {
        return (int) round($amountMinor * (float) PersianText::toLatin((string) $rate) / 100);
    }

    /**
     * Normalises a quantity coming from the client to a 3 decimal string.
     */
    public static function quantity(int|float|string|null $quantity): string
    {
        $value = (float) PersianText::toLatin((string) $quantity);

        return number_format($value, 3, '.', '');
    }

    public static function formatQuantity(int|float|string|null $quantity): string
    {
        $value = (float) PersianText::toLatin((string) $quantity);
        $decimals = fmod($value, 1.0) === 0.0 ? 0 : 2;

        return PersianText::digits(number_format($value, $decimals, '.', '٬'));
    }

    /**
     * Formats a decimal amount for display in Persian digits.
     */
    public static function format(int|float|string|null $amount): string
    {
        $minor = is_string($amount) ? self::toMinor($amount) : self::toMinor((string) $amount);
        $whole = intdiv(abs($minor), 100);
        $fraction = abs($minor) % 100;
        $formatted = number_format($whole, 0, '.', '٬');

        if ($fraction > 0) {
            $formatted .= '.' . str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);
        }

        return PersianText::digits(($minor < 0 ? '−' : '') . $formatted);
    }
}
