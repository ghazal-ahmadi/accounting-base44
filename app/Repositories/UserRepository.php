<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Data access for users.
 *
 * Every method that reads tenant owned data filters by tenant id explicitly;
 * callers pass the id from TenantContext, never from request input.
 */
final class UserRepository
{
    /**
     * Loads an active user together with its tenant.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT u.id, u.tenant_id, u.name, u.email, u.role, u.status, u.last_login_at,
                    t.name AS tenant_name, t.currency_code, t.timezone
               FROM users u
               INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.id = ? AND u.status = ?
              LIMIT 1'
        );
        $statement->execute([$id, 'active']);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrate($row);
    }

    /**
     * Loads a user by email for authentication (includes the password hash).
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT u.id, u.tenant_id, u.name, u.email, u.password_hash, u.role, u.status, u.last_login_at,
                    t.name AS tenant_name, t.currency_code, t.timezone
               FROM users u
               INNER JOIN tenants t ON t.id = u.tenant_id
              WHERE u.email = ?
              LIMIT 1'
        );
        $statement->execute([$email]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->hydrate($row);
    }

    public function create(int $tenantId, string $name, string $email, string $passwordHash, string $role): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO users (tenant_id, name, email, password_hash, role, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([$tenantId, $name, $email, $passwordHash, $role, 'active']);

        return (int) Database::pdo()->lastInsertId();
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $statement = Database::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $statement->execute([$passwordHash, $id]);
    }

    public function touchLastLogin(int $id): void
    {
        $statement = Database::pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $statement->execute([$id]);
    }

    public function countByTenant(int $tenantId): int
    {
        $statement = Database::pdo()->prepare('SELECT COUNT(*) FROM users WHERE tenant_id = ? AND status = ?');
        $statement->execute([$tenantId, 'active']);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['tenant_id'] = (int) $row['tenant_id'];

        return $row;
    }
}
