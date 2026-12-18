<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Reads runtime configuration from environment variables with safe defaults.
 */
final class Config
{
    /** @var array<string, string> */
    private const DEFAULTS = [
        'APP_NAME' => 'سامانه حسابداری',
        'APP_ENV' => 'local',
        'APP_DEBUG' => 'false',
        'APP_TIMEZONE' => 'Asia/Tehran',
        'SESSION_NAME' => 'b4_accounting',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'accounting',
        'DB_USERNAME' => 'accounting',
        'DB_PASSWORD' => '',
        'LOGIN_MAX_ATTEMPTS' => '5',
        'LOGIN_LOCKOUT_MINUTES' => '15',
        'APP_REGISTRATION_ENABLED' => 'false',
    ];

    public static function get(string $key, ?string $default = null): string
    {
        $value = getenv($key);

        if ($value !== false && $value !== '') {
            return $value;
        }

        return $default ?? self::DEFAULTS[$key] ?? '';
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = getenv($key);

        return $value === false || $value === '' ? $default : (int) $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = getenv($key);

        if ($value === false || $value === '') {
            return $default;
        }

        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
    }
}
