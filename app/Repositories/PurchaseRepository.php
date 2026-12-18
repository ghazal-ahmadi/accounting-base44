<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Purchase documents and their lines.
 */
final class PurchaseRepository
{
    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, array $filters, int $page, int $perPage, string $sort): array
    {
        [$where, $params] = $this->buildWhere($tenantId, $filters);

        $count = Database::pdo()->prepare("SELECT COUNT(*) FROM purchases p WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $orderBy = match ($sort) {
            'date_asc' => 'p.invoice_date ASC, p.id ASC',
            'total_desc' => 'p.total DESC',
            'total_asc' => 'p.total ASC',
            default => 'p.invoice_date DESC, p.id DESC',
        };

        $statement = Database::pdo()->prepare(
            "SELECT p.*, s.name AS supplier_name,
                    (SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id = p.id) AS items_count,
                    (p.total - p.paid) AS remaining
               FROM purchases p
               LEFT JOIN suppliers s ON s.id = p.supplier_id
              WHERE {$where}
              ORDER BY {$orderBy}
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
        $clauses = ['p.tenant_id = ?'];
        $params = [$tenantId];

        if (($filters['search'] ?? '') !== '') {
            $clauses[] = '(p.number LIKE ? OR s.name LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like);
        }

        if (!empty($filters['from'])) {
            $clauses[] = 'p.invoice_date >= ?';
            $params[] = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $clauses[] = 'p.invoice_date <= ?';
            $params[] = $filters['to'];
        }

        if (!empty($filters['status'])) {
            $clauses[] = 'p.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['supplier_id'])) {
            $clauses[] = 'p.supplier_id = ?';
            $params[] = (int) $filters['supplier_id'];
        }

        $paymentStatus = (string) ($filters['payment_status'] ?? '');

        if ($paymentStatus === 'paid') {
            $clauses[] = 'p.total - p.paid <= 0';
        } elseif ($paymentStatus === 'partial') {
            $clauses[] = 'p.paid > 0 AND p.total - p.paid > 0';
        } elseif ($paymentStatus === 'unpaid') {
            $clauses[] = 'p.paid <= 0';
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            "SELECT p.*, s.name AS supplier_name, s.mobile AS supplier_mobile,
                    s.address AS supplier_address, u.name AS user_name,
                    (p.total - p.paid) AS remaining
               FROM purchases p
               LEFT JOIN suppliers s ON s.id = p.supplier_id
               LEFT JOIN users u ON u.id = p.user_id
              WHERE p.tenant_id = ? AND p.id = ?
              LIMIT 1"
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $items = Database::pdo()->prepare(
            'SELECT * FROM purchase_items WHERE tenant_id = ? AND purchase_id = ? ORDER BY id ASC'
        );
        $items->execute([$tenantId, $id]);
        $row['items'] = $items->fetchAll(PDO::FETCH_ASSOC);

        $payments = Database::pdo()->prepare(
            'SELECT p.*, a.name AS account_name FROM payments p
               LEFT JOIN cash_accounts a ON a.id = p.cash_account_id
              WHERE p.tenant_id = ? AND p.reference_type = ? AND p.reference_id = ?
              ORDER BY p.id ASC'
        );
        $payments->execute([$tenantId, 'purchase', $id]);
        $row['payments'] = $payments->fetchAll(PDO::FETCH_ASSOC);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function lock(int $tenantId, int $id): array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM purchases WHERE tenant_id = ? AND id = ? FOR UPDATE');
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \App\Core\HttpException(404, 'فاکتور خرید یافت نشد.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO purchases
                (tenant_id, number, supplier_id, user_id, status, invoice_date, subtotal, item_discount,
                 invoice_discount, tax_rate, tax_amount, shipping, total, paid, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId, $data['number'], $data['supplier_id'], $data['user_id'], $data['status'],
            $data['invoice_date'], $data['subtotal'], $data['item_discount'], $data['invoice_discount'],
            $data['tax_rate'], $data['tax_amount'], $data['shipping'], $data['total'], $data['paid'],
            $data['note'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE purchases
                SET supplier_id = ?, invoice_date = ?, subtotal = ?, item_discount = ?, invoice_discount = ?,
                    tax_rate = ?, tax_amount = ?, shipping = ?, total = ?, paid = ?, note = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['supplier_id'], $data['invoice_date'], $data['subtotal'], $data['item_discount'],
            $data['invoice_discount'], $data['tax_rate'], $data['tax_amount'], $data['shipping'],
            $data['total'], $data['paid'], $data['note'], $tenantId, $id,
        ]);
    }

    public function replaceItems(int $tenantId, int $purchaseId, array $items): void
    {
        $delete = Database::pdo()->prepare('DELETE FROM purchase_items WHERE tenant_id = ? AND purchase_id = ?');
        $delete->execute([$tenantId, $purchaseId]);

        $insert = Database::pdo()->prepare(
            'INSERT INTO purchase_items
                (tenant_id, purchase_id, product_id, name, quantity, unit_price, discount, line_total)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($items as $item) {
            $insert->execute([
                $tenantId, $purchaseId, $item['product_id'], $item['name'], $item['quantity'],
                $item['unit_price'], $item['discount'], $item['line_total'],
            ]);
        }
    }

    public function setStatus(int $tenantId, int $id, string $status): void
    {
        $column = match ($status) {
            'finalized' => ', finalized_at = NOW()',
            'cancelled' => ', cancelled_at = NOW()',
            default => '',
        };
        $statement = Database::pdo()->prepare("UPDATE purchases SET status = ?{$column} WHERE tenant_id = ? AND id = ?");
        $statement->execute([$status, $tenantId, $id]);
    }

    public function setPaid(int $tenantId, int $id, string $paid): void
    {
        $statement = Database::pdo()->prepare('UPDATE purchases SET paid = ? WHERE tenant_id = ? AND id = ?');
        $statement->execute([$paid, $tenantId, $id]);
    }

    public function remove(int $tenantId, int $id): void
    {
        $statement = Database::pdo()->prepare("DELETE FROM purchases WHERE tenant_id = ? AND id = ? AND status = 'draft'");
        $statement->execute([$tenantId, $id]);
    }

    public function items(int $tenantId, int $purchaseId): array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM purchase_items WHERE tenant_id = ? AND purchase_id = ?');
        $statement->execute([$tenantId, $purchaseId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $tenantId, int $limit = 5): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT p.id, p.number, p.invoice_date, p.total, p.status, s.name AS supplier_name
               FROM purchases p
               LEFT JOIN suppliers s ON s.id = p.supplier_id
              WHERE p.tenant_id = ?
              ORDER BY p.id DESC
              LIMIT " . max(1, min(20, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
