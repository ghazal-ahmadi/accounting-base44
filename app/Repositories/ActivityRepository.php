<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Append-only activity trail. Rows are never updated or deleted by the app.
 */
final class ActivityRepository
{
    public function log(
        int $tenantId,
        ?int $userId,
        string $action,
        string $entityType,
        ?int $entityId,
        string $description
    ): void {
        $statement = Database::pdo()->prepare(
            'INSERT INTO activity_logs (tenant_id, user_id, action, entity_type, entity_id, description)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([$tenantId, $userId, $action, $entityType, $entityId, mb_substr($description, 0, 255)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $tenantId, int $limit = 8): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT a.*, u.name AS user_name
               FROM activity_logs a
               LEFT JOIN users u ON u.id = a.user_id
              WHERE a.tenant_id = ?
              ORDER BY a.id DESC
              LIMIT ' . max(1, min(50, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, int $page, int $perPage = 20): array
    {
        $count = Database::pdo()->prepare('SELECT COUNT(*) FROM activity_logs WHERE tenant_id = ?');
        $count->execute([$tenantId]);
        $total = (int) $count->fetchColumn();

        $statement = Database::pdo()->prepare(
            'SELECT a.*, u.name AS user_name
               FROM activity_logs a
               LEFT JOIN users u ON u.id = a.user_id
              WHERE a.tenant_id = ?
              ORDER BY a.id DESC
              LIMIT ? OFFSET ?'
        );
        $statement->bindValue(1, $tenantId, PDO::PARAM_INT);
        $statement->bindValue(2, $perPage, PDO::PARAM_INT);
        $statement->bindValue(3, max(0, ($page - 1) * $perPage), PDO::PARAM_INT);
        $statement->execute();

        return ['items' => $statement->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }
}
