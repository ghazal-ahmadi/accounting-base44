<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\HttpException;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\PersianText;

/**
 * Field level input rules that raise Persian messages keyed by field name so
 * the frontend can highlight the offending input.
 */
final class Rules
{
    public static function text(array $data, string $key, string $label, bool $required = false, int $max = 190): ?string
    {
        $value = str_replace(['ي', 'ك'], ['ی', 'ک'], trim((string) ($data[$key] ?? '')));

        if ($value === '') {
            if ($required) {
                throw self::fail($key, $label . ' الزامی است.');
            }

            return null;
        }

        if (mb_strlen($value) > $max) {
            throw self::fail($key, sprintf('%s نباید بیشتر از %s کاراکتر باشد.', $label, \App\Support\PersianText::digits((string) $max)));
        }

        return $value;
    }

    public static function money(array $data, string $key, string $label, bool $required = false, bool $allowNegative = false): string
    {
        $raw = (string) ($data[$key] ?? '');

        if (trim($raw) === '') {
            if ($required) {
                throw self::fail($key, $label . ' الزامی است.');
            }

            return '0.00';
        }

        $minor = Money::toMinor($raw);

        if ($minor < 0 && !$allowNegative) {
            throw self::fail($key, $label . ' نمی‌تواند منفی باشد.');
        }

        if ($required && $minor === 0) {
            throw self::fail($key, $label . ' باید بزرگ‌تر از صفر باشد.');
        }

        return Money::fromMinor($minor);
    }

    public static function quantity(array $data, string $key, string $label, bool $required = false): string
    {
        $raw = (string) ($data[$key] ?? '');

        if (trim($raw) === '') {
            if ($required) {
                throw self::fail($key, $label . ' الزامی است.');
            }

            return '0.000';
        }

        $value = (float) PersianText::toLatin($raw);

        if ($value < 0) {
            throw self::fail($key, $label . ' نمی‌تواند منفی باشد.');
        }

        if ($required && $value <= 0) {
            throw self::fail($key, $label . ' باید بزرگ‌تر از صفر باشد.');
        }

        return number_format($value, 3, '.', '');
    }

    public static function date(array $data, string $key, string $label, bool $required = false): string
    {
        $raw = trim((string) ($data[$key] ?? ''));

        if ($raw === '') {
            if ($required) {
                throw self::fail($key, $label . ' الزامی است.');
            }

            return Jalali::today();
        }

        return Jalali::toIso($raw);
    }

    public static function int(array $data, string $key, ?int $default = null): ?int
    {
        $raw = PersianText::toLatin((string) ($data[$key] ?? ''));

        if ($raw === '') {
            return $default;
        }

        return (int) $raw;
    }

    public static function oneOf(array $data, string $key, array $allowed, string $default): string
    {
        $value = (string) ($data[$key] ?? '');

        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function fail(string $field, string $message): HttpException
    {
        return new HttpException(422, $message, [$field => $message]);
    }
}
