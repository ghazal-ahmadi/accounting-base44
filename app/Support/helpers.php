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

if (!function_exists('icon')) {
    /**
     * Inline stroke icon set (24x24 grid, currentColor).
     */
    function icon(string $name, int $size = 18): string
    {
        $paths = [
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
            'package' => '<path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5"/><path d="M12 21v-8"/>',
            'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/>',
            'truck' => '<path d="M1 3h13v13H1z"/><path d="M14 8h4l3 3v5h-7z"/><circle cx="5.5" cy="18.5" r="1.5"/><circle cx="17.5" cy="18.5" r="1.5"/>',
            'receipt' => '<path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2Z"/><path d="M9 7h6"/><path d="M9 11h6"/><path d="M9 15h4"/>',
            'cart' => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.6 11h11L21 7H6"/>',
            'wallet' => '<path d="M20 7H5a2 2 0 0 1 0-4h13v4"/><path d="M3 5v14a2 2 0 0 0 2 2h15V7"/><path d="M16 13h3"/>',
            'chart' => '<path d="M3 3v18h18"/><path d="m7 15 3-4 3 3 4-6"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-2.9 1.2 2 2 0 1 1-4 0 1.7 1.7 0 0 0-2.9-1.2l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1A1.7 1.7 0 0 0 4.6 15a2 2 0 1 1 0-4 1.7 1.7 0 0 0 1.2-2.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1A1.7 1.7 0 0 0 11.5 4a2 2 0 1 1 4 0 1.7 1.7 0 0 0 2.9 1.2l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1A1.7 1.7 0 0 0 19.4 11a2 2 0 1 1 0 4Z"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
            'bell' => '<path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
            'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
            'plus' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            'trash' => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v5"/><path d="M14 11v5"/>',
            'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
            'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
            'print' => '<path d="M6 9V2h12v7"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M6 14h12v8H6z"/>',
            'filter' => '<path d="M3 4h18l-7 8v7l-4 2v-9Z"/>',
            'check' => '<path d="m20 6-11 11-5-5"/>',
            'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
            'alert' => '<path d="M12 3 2 21h20L12 3Z"/><path d="M12 9v6"/><path d="M12 18h.01"/>',
            'money' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 12h.01"/><path d="M18 12h.01"/>',
            'trend' => '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
            'box' => '<path d="M3 7h18v13H3z"/><path d="M3 7 6 3h12l3 4"/><path d="M12 3v18"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'menu' => '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>',
        ];

        $body = $paths[$name] ?? $paths['alert'];

        return sprintf(
            '<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">%2$s</svg>',
            $size,
            $body
        );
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

if (!function_exists('fa_money')) {
    /**
     * Formats a Toman amount with Persian digits and separators.
     */
    function fa_money(int|float|string|null $amount): string
    {
        return \App\Support\Money::format($amount);
    }
}

if (!function_exists('fa_qty')) {
    function fa_qty(int|float|string|null $quantity): string
    {
        return \App\Support\Money::formatQuantity($quantity);
    }
}

if (!function_exists('jdate')) {
    /**
     * Renders a stored Gregorian date as a Jalali date.
     */
    function jdate(?string $iso, bool $withWeekday = false): string
    {
        return \App\Support\Jalali::format($iso, $withWeekday);
    }
}

if (!function_exists('jdate_long')) {
    function jdate_long(?string $iso): string
    {
        return \App\Support\Jalali::formatLong($iso);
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
