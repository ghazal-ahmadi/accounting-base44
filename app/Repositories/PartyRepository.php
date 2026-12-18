<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Customers and suppliers. Both live in their own tables but share the same
 * access pattern, so the table is resolved from the party type.
 */
final class PartyRepository
{
    private const TABLES = ['customer' => 'customers', 'supplier' => 'suppliers'];

    public function table(string $type): string
    {
        if (!isset(self::TABLES[$type])) {
            throw new \App\Core\HttpException(422, 'نوع طرف حساب نامعتبر است.');
        }

        return self::TABLES[$type];
    }

    /**
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, string $type, string $search, int $page, int $perPage, bool $withBalance): array
    {
        $table = $this->table($type);
        $where = 'tenant_id = ?';
        $params = [$tenantId];

        if ($search !== '') {
            $like = '%' . $search . '%';
            $where .= $type === 'customer'
                ? ' AND (first_name LIKE ? OR last_name LIKE ? OR mobile LIKE ? OR phone LIKE ?)'
                : ' AND (name LIKE ? OR contact_name LIKE ? OR mobile LIKE ? OR phone LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }

        $count = Database::pdo()->prepare("SELECT COUNT(*) FROM {$table} WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $nameExpr = $type === 'customer'
            ? "CONCAT_WS(' ', first_name, last_name)"
            : 'name';
        $balanceExpr = $this->balanceExpression($type);

        $statement = Database::pdo()->prepare(
            "SELECT p.*, {$nameExpr} AS display_name, {$balanceExpr} AS balance
               FROM {$table} p
              WHERE {$where}
              ORDER BY p.id DESC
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

    private function balanceExpression(string $type): string
    {
        if ($type === 'customer') {
            return "(SELECT COALESCE(SUM(s.total - s.paid), 0) FROM sales s
                      WHERE s.customer_id = p.id AND s.status = 'finalized') + p.opening_balance";
        }

        return "(SELECT COALESCE(SUM(pu.total - pu.paid), 0) FROM purchases pu
                  WHERE pu.supplier_id = p.id AND pu.status = 'finalized') + p.opening_balance";
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, string $type, int $id): ?array
    {
        $table = $this->table($type);
        $nameExpr = $type === 'customer' ? "CONCAT_WS(' ', first_name, last_name)" : 'name';
        $statement = Database::pdo()->prepare(
            "SELECT p.*, {$nameExpr} AS display_name, {$this->balanceExpression($type)} AS balance
               FROM {$table} p
              WHERE p.tenant_id = ? AND p.id = ?
              LIMIT 1"
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, string $type, array $data): int
    {
        $table = $this->table($type);

        if ($type === 'customer') {
            $statement = Database::pdo()->prepare(
                'INSERT INTO customers
                    (tenant_id, first_name, last_name, mobile, phone, email, national_id, address, postal_code, note, opening_balance)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $tenantId, $data['first_name'], $data['last_name'], $data['mobile'], $data['phone'],
                $data['email'], $data['national_id'], $data['address'], $data['postal_code'],
                $data['note'], $data['opening_balance'],
            ]);
        } else {
            $statement = Database::pdo()->prepare(
                'INSERT INTO suppliers
                    (tenant_id, name, contact_name, mobile, phone, email, national_id, address, note, opening_balance)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $tenantId, $data['name'], $data['contact_name'], $data['mobile'], $data['phone'],
                $data['email'], $data['national_id'], $data['address'], $data['note'], $data['opening_balance'],
            ]);
        }

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, string $type, int $id, array $data): void
    {
        $table = $this->table($type);

        if ($type === 'customer') {
            $statement = Database::pdo()->prepare(
                'UPDATE customers
                    SET first_name = ?, last_name = ?, mobile = ?, phone = ?, email = ?, national_id = ?,
                        address = ?, postal_code = ?, note = ?, opening_balance = ?, status = ?
                  WHERE tenant_id = ? AND id = ?'
            );
            $statement->execute([
                $data['first_name'], $data['last_name'], $data['mobile'], $data['phone'], $data['email'],
                $data['national_id'], $data['address'], $data['postal_code'], $data['note'],
                $data['opening_balance'], $data['status'], $tenantId, $id,
            ]);

            return;
        }

        $statement = Database::pdo()->prepare(
            'UPDATE suppliers
                SET name = ?, contact_name = ?, mobile = ?, phone = ?, email = ?, national_id = ?,
                    address = ?, note = ?, opening_balance = ?, status = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['name'], $data['contact_name'], $data['mobile'], $data['phone'], $data['email'],
            $data['national_id'], $data['address'], $data['note'], $data['opening_balance'],
            $data['status'], $tenantId, $id,
        ]);
    }

    public function remove(int $tenantId, string $type, int $id): void
    {
        $table = $this->table($type);
        $statement = Database::pdo()->prepare("DELETE FROM {$table} WHERE tenant_id = ? AND id = ?");
        $statement->execute([$tenantId, $id]);
    }

    public function hasDocuments(int $tenantId, string $type, int $id): bool
    {
        $sql = $type === 'customer'
            ? 'SELECT 1 FROM sales WHERE tenant_id = ? AND customer_id = ? LIMIT 1'
            : 'SELECT 1 FROM purchases WHERE tenant_id = ? AND supplier_id = ? LIMIT 1';
        $statement = Database::pdo()->prepare($sql);
        $statement->execute([$tenantId, $id]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Account statement: documents and payments in date order with a running
     * balance.
     *
     * @return array{party:array<string,mixed>,entries:list<array<string,mixed>>,balance:string}
     */
    public function statement(int $tenantId, string $type, int $id): array
    {
        $party = $this->find($tenantId, $type, $id);

        if ($party === null) {
            throw new \App\Core\HttpException(404, 'طرف حساب یافت نشد.');
        }

        if ($type === 'customer') {
            $statement = Database::pdo()->prepare(
                'SELECT id, number, invoice_date, total, paid, status, \'sale\' AS entry_type
                   FROM sales WHERE tenant_id = ? AND customer_id = ? AND status <> \'cancelled\''
            );
        } else {
            $statement = Database::pdo()->prepare(
                'SELECT id, number, invoice_date, total, paid, status, \'purchase\' AS entry_type
                   FROM purchases WHERE tenant_id = ? AND supplier_id = ? AND status <> \'cancelled\''
            );
        }

        $statement->execute([$tenantId, $id]);
        $entries = $statement->fetchAll(PDO::FETCH_ASSOC);

        $payments = Database::pdo()->prepare(
            'SELECT id, paid_at AS invoice_date, amount AS total, amount AS paid, method, note, \'payment\' AS entry_type
               FROM payments
              WHERE tenant_id = ? AND party_type = ? AND party_id = ?'
        );
        $payments->execute([$tenantId, $type, $id]);

        foreach ($payments->fetchAll(PDO::FETCH_ASSOC) as $payment) {
            $entries[] = $payment;
        }

        usort($entries, static fn (array $a, array $b): int => [$a['invoice_date'], $a['id']] <=> [$b['invoice_date'], $b['id']]);

        $running = \App\Support\Money::toMinor((string) $party['opening_balance']);
        $rows = [];

        foreach ($entries as $entry) {
            if ($entry['entry_type'] === 'payment') {
                $running -= \App\Support\Money::toMinor((string) $entry['total']);
                $rows[] = $entry + ['debit' => '0', 'credit' => (string) $entry['total'], 'running' => \App\Support\Money::fromMinor($running)];
                continue;
            }

            $running += \App\Support\Money::toMinor((string) $entry['total']);
            $rows[] = $entry + ['debit' => (string) $entry['total'], 'credit' => '0', 'running' => \App\Support\Money::fromMinor($running)];
        }

        return [
            'party' => $party,
            'entries' => $rows,
            'balance' => \App\Support\Money::fromMinor($running),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(int $tenantId, string $type, string $query, int $limit = 10): array
    {
        $table = $this->table($type);
        $like = '%' . $query . '%';
        $nameExpr = $type === 'customer' ? "CONCAT_WS(' ', first_name, last_name)" : 'name';
        $statement = Database::pdo()->prepare(
            "SELECT id, {$nameExpr} AS display_name, mobile, phone
               FROM {$table}
              WHERE tenant_id = ? AND ({$nameExpr} LIKE ? OR mobile LIKE ? OR phone LIKE ?)
              ORDER BY id DESC
              LIMIT " . max(1, min(30, $limit))
        );
        $statement->execute([$tenantId, $like, $like, $like]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Receivable (customers) or payable (suppliers) totals.
     *
     * @return array{total:string,count:int}
     */
    public function outstanding(int $tenantId, string $type): array
    {
        if ($type === 'customer') {
            $sql = "SELECT COALESCE(SUM(balance), 0) AS total, COUNT(*) AS count FROM (
                        SELECT (SELECT COALESCE(SUM(s.total - s.paid), 0) FROM sales s
                                 WHERE s.customer_id = c.id AND s.status = 'finalized') + c.opening_balance AS balance
                          FROM customers c WHERE c.tenant_id = ?
                    ) t WHERE balance > 0";
        } else {
            $sql = "SELECT COALESCE(SUM(balance), 0) AS total, COUNT(*) AS count FROM (
                        SELECT (SELECT COALESCE(SUM(pu.total - pu.paid), 0) FROM purchases pu
                                 WHERE pu.supplier_id = s.id AND pu.status = 'finalized') + s.opening_balance AS balance
                          FROM suppliers s WHERE s.tenant_id = ?
                    ) t WHERE balance > 0";
        }

        $statement = Database::pdo()->prepare($sql);
        $statement->execute([$tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return ['total' => (string) ($row['total'] ?? '0'), 'count' => (int) ($row['count'] ?? 0)];
    }

    /**
     * Top parties by outstanding balance for the dashboard.
     *
     * @return list<array<string, mixed>>
     */
    public function topOutstanding(int $tenantId, string $type, int $limit = 5): array
    {
        $table = $this->table($type);
        $nameExpr = $type === 'customer' ? "CONCAT_WS(' ', first_name, last_name)" : 'name';
        $statement = Database::pdo()->prepare(
            "SELECT * FROM (
                SELECT p.id, {$nameExpr} AS display_name, {$this->balanceExpression($type)} AS balance
                  FROM {$table} p
                 WHERE p.tenant_id = ?
             ) t
             WHERE balance > 0
             ORDER BY balance DESC
             LIMIT " . max(1, min(20, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
