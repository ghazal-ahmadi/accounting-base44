<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Role based permission map.
 *
 * Kept in code for the foundation; when role management ships, the map is
 * replaced by tenant owned roles and permissions tables without touching the
 * callers, which only ever ask `Permissions::allows()`.
 */
final class Permissions
{
    private const MAP = [
        'owner' => ['*'],
        'admin' => ['dashboard.view', 'user.view', 'user.manage', 'report.view'],
        'accountant' => ['dashboard.view', 'report.view'],
        'viewer' => ['dashboard.view'],
    ];

    public static function allows(string $role, string $ability): bool
    {
        $abilities = self::MAP[$role] ?? [];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }
}
