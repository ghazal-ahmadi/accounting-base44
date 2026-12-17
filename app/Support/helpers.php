<?php

/**
 * Global view helpers shared across every module.
 */
declare(strict_types=1);

use App\Security\Csrf;

if (!function_exists('e')) {
    /**
     * Escapes a value for safe HTML output.
     */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('csrf_token')) {
    /**
     * Returns the CSRF token bound to the current session.
     */
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('fa_number')) {
    /**
     * Formats a whole number with Persian digits and the Persian thousands
     * separator (٬). All user-facing numbers go through this helper so digit
     * rendering stays consistent across modules.
     */
    function fa_number(int|float|string $value): string
    {
        $formatted = number_format((float) $value, 0, '.', '٬');

        return strtr($formatted, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }
}
