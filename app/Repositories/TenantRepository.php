<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Data access for tenants (businesses).
 */
final class TenantRepository
{
    public function create(string $name, string $currencyCode, string $timezone): int
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'INSERT INTO tenants (name, slug, currency_code, timezone) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$name, $this->uniqueSlug(), $currencyCode, $timezone]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT id, name, slug, currency_code, timezone FROM tenants WHERE id = ? LIMIT 1'
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];

        return $row;
    }

    public function countAll(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM tenants')->fetchColumn();
    }

    private function uniqueSlug(): string
    {
        $statement = Database::pdo()->prepare('SELECT 1 FROM tenants WHERE slug = ? LIMIT 1');

        do {
            $slug = 'biz-' . bin2hex(random_bytes(6));
            $statement->execute([$slug]);
        } while ($statement->fetchColumn() !== false);

        return $slug;
    }
}
