<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Cash and bank accounts with their movement ledger.
 */
final class CashRepository
{
    /**
     * Accounts with their current balance.
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(int $tenantId, bool $onlyActive = false): array
    {
        $sql = "SELECT a.*,
                       a.opening_balance
                       + COALESCE((SELECT SUM(t.amount) FROM cash_transactions t
                                    WHERE t.cash_account_id = a.id AND t.direction = 'in'), 0)
                       - COALESCE((SELECT SUM(t.amount) FROM cash_transactions t
                                    WHERE t.cash_account_id = a.id AND t.direction = 'out'), 0) AS balance
                  FROM cash_accounts a
                 WHERE a.tenant_id = ?";

        if ($onlyActive) {
            $sql .= ' AND a.is_active = 1';
        }

        $sql .= ' ORDER BY a.type ASC, a.id ASC';

        $statement = Database::pdo()->prepare($sql);
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAccount(int $tenantId, int $id): ?array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM cash_accounts WHERE tenant_id = ? AND id = ? LIMIT 1');
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function createAccount(int $tenantId, array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO cash_accounts (tenant_id, name, type, opening_balance, account_number, is_active)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId, $data['name'], $data['type'], $data['opening_balance'],
            $data['account_number'], $data['is_active'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateAccount(int $tenantId, int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE cash_accounts SET name = ?, type = ?, opening_balance = ?, account_number = ?, is_active = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['name'], $data['type'], $data['opening_balance'], $data['account_number'],
            $data['is_active'], $tenantId, $id,
        ]);
    }

    public function ensureDefaultAccount(int $tenantId): int
    {
        $statement = Database::pdo()->prepare('SELECT id FROM cash_accounts WHERE tenant_id = ? ORDER BY id ASC LIMIT 1');
        $statement->execute([$tenantId]);
        $id = $statement->fetchColumn();

        if ($id !== false) {
            return (int) $id;
        }

        return $this->createAccount($tenantId, [
            'name' => 'صندوق فروشگاه',
            'type' => 'cash',
            'opening_balance' => '0.00',
            'account_number' => null,
            'is_active' => 1,
        ]);
    }

    public function record(array $transaction): void
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO cash_transactions
                (tenant_id, cash_account_id, direction, amount, occurred_at, source_type, source_id, description, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $transaction['tenant_id'],
            $transaction['cash_account_id'],
            $transaction['direction'],
            $transaction['amount'],
            $transaction['occurred_at'],
            $transaction['source_type'] ?? null,
            $transaction['source_id'] ?? null,
            isset($transaction['description']) ? mb_substr((string) $transaction['description'], 0, 255) : null,
            $transaction['user_id'] ?? null,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function transactions(int $tenantId, int $accountId, string $from, string $to, int $limit = 100): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT t.*, u.name AS user_name
               FROM cash_transactions t
               LEFT JOIN users u ON u.id = t.user_id
              WHERE t.tenant_id = ? AND t.cash_account_id = ? AND t.occurred_at BETWEEN ? AND ?
              ORDER BY t.occurred_at DESC, t.id DESC
              LIMIT ' . max(1, min(200, $limit))
        );
        $statement->execute([$tenantId, $accountId, $from, $to]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentTransactions(int $tenantId, int $limit = 6): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT t.*, a.name AS account_name
               FROM cash_transactions t
               INNER JOIN cash_accounts a ON a.id = t.cash_account_id
              WHERE t.tenant_id = ?
              ORDER BY t.id DESC
              LIMIT ' . max(1, min(30, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Total balance across all active accounts.
     */
    public function totalBalance(int $tenantId): string
    {
        $statement = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(balance), 0) FROM (
                SELECT a.opening_balance
                       + COALESCE((SELECT SUM(t.amount) FROM cash_transactions t
                                    WHERE t.cash_account_id = a.id AND t.direction = 'in'), 0)
                       - COALESCE((SELECT SUM(t.amount) FROM cash_transactions t
                                    WHERE t.cash_account_id = a.id AND t.direction = 'out'), 0) AS balance
                  FROM cash_accounts a
                 WHERE a.tenant_id = ? AND a.is_active = 1
             ) t"
        );
        $statement->execute([$tenantId]);

        return (string) $statement->fetchColumn();
    }
}
