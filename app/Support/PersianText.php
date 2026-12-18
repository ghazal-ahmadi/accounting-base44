<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Persian/Latin digit and character conversions shared by money and date
 * formatting.
 */
final class PersianText
{
    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    public static function digits(string $value): string
    {
        return str_replace(
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            self::PERSIAN_DIGITS,
            $value
        );
    }

    public static function toLatin(string $value): string
    {
        $value = str_replace(self::PERSIAN_DIGITS, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        $value = str_replace(self::ARABIC_DIGITS, ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        // Arabic ي/ك are frequently typed instead of the Persian forms.
        $value = str_replace(['ي', 'ك', '٫'], ['ی', 'ک', '.'], $value);

        return trim($value);
    }
}
