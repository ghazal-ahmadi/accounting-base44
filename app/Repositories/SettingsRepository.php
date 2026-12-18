<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Company profile and financial preferences of a tenant.
 */
final class SettingsRepository
{
    /**
     * Returns the settings row, creating defaults on first access.
     *
     * @return array<string, mixed>
     */
    public function get(int $tenantId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT s.*, t.name AS company_name, t.slug, t.created_at AS tenant_created_at
               FROM company_settings s
               INNER JOIN tenants t ON t.id = s.tenant_id
              WHERE s.tenant_id = ?
              LIMIT 1'
        );
        $statement->execute([$tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $this->ensureDefaults($tenantId);
            $statement->execute([$tenantId]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
        }

        return $row === false ? [] : $row;
    }

    public function ensureDefaults(int $tenantId): void
    {
        $statement = Database::pdo()->prepare(
            'INSERT IGNORE INTO company_settings (tenant_id, legal_name, currency_code, calendar, timezone)
             SELECT id, name, currency_code, \'PERSIAN\', timezone FROM tenants WHERE id = ?'
        );
        $statement->execute([$tenantId]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE company_settings
                SET legal_name = :legal_name,
                    phone = :phone,
                    address = :address,
                    tax_rate = :tax_rate,
                    invoice_prefix = :invoice_prefix,
                    invoice_footer = :invoice_footer,
                    allow_negative_stock = :allow_negative_stock,
                    registration_enabled = :registration_enabled,
                    logo_path = :logo_path
              WHERE tenant_id = :tenant_id'
        );
        $statement->execute($data + ['tenant_id' => $tenantId]);
    }

    public function updateLogo(int $tenantId, ?string $path): void
    {
        $statement = Database::pdo()->prepare('UPDATE company_settings SET logo_path = ? WHERE tenant_id = ?');
        $statement->execute([$path, $tenantId]);
    }
}
