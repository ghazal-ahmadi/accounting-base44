<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Expenses and their categories.
 */
final class ExpenseRepository
{
    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, array $filters, int $page, int $perPage): array
    {
        [$where, $params] = $this->buildWhere($tenantId, $filters);

        $count = Database::pdo()->prepare("SELECT COUNT(*) FROM expenses e WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $statement = Database::pdo()->prepare(
            "SELECT e.*, c.name AS category_name, a.name AS account_name
               FROM expenses e
               LEFT JOIN expense_categories c ON c.id = e.category_id
               LEFT JOIN cash_accounts a ON a.id = e.cash_account_id
              WHERE {$where}
              ORDER BY e.expense_date DESC, e.id DESC
              LIMIT ? OFFSET ?"
        );
        $index = 1;

        foreach ($params as $value) {
            $statement->bindValue($index++, $value);
        }

        $statement->bindValue($index++, $perPage, PDO::PARAM_INT);
        $statement->bindValue($index, max(0, ($page - 1) * $perPage), PDO::PARAM_INT);
        $statement->execute();

        return ['items' => $statement->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string,1:list<mixed>}
     */
    private function buildWhere(int $tenantId, array $filters): array
    {
        $clauses = ['e.tenant_id = ?'];
        $params = [$tenantId];

        if (($filters['search'] ?? '') !== '') {
            $clauses[] = '(e.title LIKE ? OR c.name LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like);
        }

        if (!empty($filters['from'])) {
            $clauses[] = 'e.expense_date >= ?';
            $params[] = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $clauses[] = 'e.expense_date <= ?';
            $params[] = $filters['to'];
        }

        if (!empty($filters['category_id'])) {
            $clauses[] = 'e.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT e.*, c.name AS category_name FROM expenses e
               LEFT JOIN expense_categories c ON c.id = e.category_id
              WHERE e.tenant_id = ? AND e.id = ? LIMIT 1'
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO expenses
                (tenant_id, title, category_id, amount, expense_date, method, cash_account_id, note, attachment_path, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId, $data['title'], $data['category_id'], $data['amount'], $data['expense_date'],
            $data['method'], $data['cash_account_id'], $data['note'], $data['attachment_path'], $data['user_id'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE expenses
                SET title = ?, category_id = ?, amount = ?, expense_date = ?, method = ?,
                    cash_account_id = ?, note = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['title'], $data['category_id'], $data['amount'], $data['expense_date'], $data['method'],
            $data['cash_account_id'], $data['note'], $tenantId, $id,
        ]);
    }

    public function remove(int $tenantId, int $id): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM expenses WHERE tenant_id = ? AND id = ?');
        $statement->execute([$tenantId, $id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function categories(int $tenantId): array
    {
        $this->ensureDefaultCategories($tenantId);

        $statement = Database::pdo()->prepare(
            'SELECT c.*, (SELECT COUNT(*) FROM expenses e WHERE e.category_id = c.id) AS expenses_count
               FROM expense_categories c WHERE c.tenant_id = ? ORDER BY c.name ASC'
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ensureDefaultCategories(int $tenantId): void
    {
        $count = Database::pdo()->prepare('SELECT COUNT(*) FROM expense_categories WHERE tenant_id = ?');
        $count->execute([$tenantId]);

        if ((int) $count->fetchColumn() > 0) {
            return;
        }

        $insert = Database::pdo()->prepare('INSERT INTO expense_categories (tenant_id, name) VALUES (?, ?)');

        foreach (['اجاره', 'حقوق و دستمزد', 'حمل و نقل', 'اینترنت', 'برق', 'آب', 'تعمیرات', 'تبلیغات', 'سایر'] as $name) {
            $insert->execute([$tenantId, $name]);
        }
    }

    public function createCategory(int $tenantId, string $name): int
    {
        $statement = Database::pdo()->prepare('INSERT INTO expense_categories (tenant_id, name) VALUES (?, ?)');
        $statement->execute([$tenantId, $name]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @return array{total:string,count:int}
     */
    public function totals(int $tenantId, string $from, string $to): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS count
               FROM expenses
              WHERE tenant_id = ? AND expense_date BETWEEN ? AND ?'
        );
        $statement->execute([$tenantId, $from, $to]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return ['total' => (string) ($row['total'] ?? '0'), 'count' => (int) ($row['count'] ?? 0)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function byCategory(int $tenantId, string $from, string $to): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT COALESCE(c.name, 'سایر') AS label, COALESCE(SUM(e.amount), 0) AS value
               FROM expenses e
               LEFT JOIN expense_categories c ON c.id = e.category_id
              WHERE e.tenant_id = ? AND e.expense_date BETWEEN ? AND ?
              GROUP BY label
              ORDER BY value DESC"
        );
        $statement->execute([$tenantId, $from, $to]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
