<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Holds the tenant of the authenticated request.
 *
 * Repositories read the tenant from here — never from request input — so a
 * caller can never point a query at another business.
 */
final class TenantContext
{
    private static ?int $tenantId = null;

    public static function set(int $tenantId): void
    {
        self::$tenantId = $tenantId;
    }

    public static function has(): bool
    {
        return self::$tenantId !== null;
    }

    public static function id(): int
    {
        if (self::$tenantId === null) {
            throw new HttpException(403, 'کسب‌وکار فعال مشخص نشده است.');
        }

        return self::$tenantId;
    }
}
