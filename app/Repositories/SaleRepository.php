<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Sales documents and their lines.
 */
final class SaleRepository
{
    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, array $filters, int $page, int $perPage, string $sort): array
    {
        [$where, $params] = $this->buildWhere($tenantId, $filters);

        $count = Database::pdo()->prepare("SELECT COUNT(*) FROM sales s WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $orderBy = match ($sort) {
            'date_asc' => 's.invoice_date ASC, s.id ASC',
            'total_desc' => 's.total DESC',
            'total_asc' => 's.total ASC',
            default => 's.invoice_date DESC, s.id DESC',
        };

        $statement = Database::pdo()->prepare(
            "SELECT s.*, CONCAT_WS(' ', c.first_name, c.last_name) AS customer_name,
                    (SELECT COUNT(*) FROM sale_items i WHERE i.sale_id = s.id) AS items_count,
                    (s.total - s.paid) AS remaining
               FROM sales s
               LEFT JOIN customers c ON c.id = s.customer_id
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
        $clauses = ['s.tenant_id = ?'];
        $params = [$tenantId];

        if (($filters['search'] ?? '') !== '') {
            $clauses[] = "(s.number LIKE ? OR CONCAT_WS(' ', c.first_name, c.last_name) LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like);
        }

        if (!empty($filters['from'])) {
            $clauses[] = 's.invoice_date >= ?';
            $params[] = $filters['from'];
        }

        if (!empty($filters['to'])) {
            $clauses[] = 's.invoice_date <= ?';
            $params[] = $filters['to'];
        }

        if (!empty($filters['status'])) {
            $clauses[] = 's.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['customer_id'])) {
            $clauses[] = 's.customer_id = ?';
            $params[] = (int) $filters['customer_id'];
        }

        $paymentStatus = (string) ($filters['payment_status'] ?? '');

        if ($paymentStatus === 'paid') {
            $clauses[] = 's.total - s.paid <= 0';
        } elseif ($paymentStatus === 'partial') {
            $clauses[] = 's.paid > 0 AND s.total - s.paid > 0';
        } elseif ($paymentStatus === 'unpaid') {
            $clauses[] = 's.paid <= 0';
        }

        if (!empty($filters['min_total'])) {
            $clauses[] = 's.total >= ?';
            $params[] = $filters['min_total'];
        }

        if (!empty($filters['max_total'])) {
            $clauses[] = 's.total <= ?';
            $params[] = $filters['max_total'];
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            "SELECT s.*, CONCAT_WS(' ', c.first_name, c.last_name) AS customer_name,
                    c.mobile AS customer_mobile, c.address AS customer_address,
                    c.phone AS customer_phone, u.name AS user_name,
                    (s.total - s.paid) AS remaining
               FROM sales s
               LEFT JOIN customers c ON c.id = s.customer_id
               LEFT JOIN users u ON u.id = s.user_id
              WHERE s.tenant_id = ? AND s.id = ?
              LIMIT 1"
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $items = Database::pdo()->prepare(
            'SELECT * FROM sale_items WHERE tenant_id = ? AND sale_id = ? ORDER BY id ASC'
        );
        $items->execute([$tenantId, $id]);
        $row['items'] = $items->fetchAll(PDO::FETCH_ASSOC);

        $payments = Database::pdo()->prepare(
            'SELECT p.*, a.name AS account_name FROM payments p
               LEFT JOIN cash_accounts a ON a.id = p.cash_account_id
              WHERE p.tenant_id = ? AND p.reference_type = ? AND p.reference_id = ?
              ORDER BY p.id ASC'
        );
        $payments->execute([$tenantId, 'sale', $id]);
        $row['payments'] = $payments->fetchAll(PDO::FETCH_ASSOC);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function lock(int $tenantId, int $id): array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM sales WHERE tenant_id = ? AND id = ? FOR UPDATE');
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \App\Core\HttpException(404, 'فاکتور فروش یافت نشد.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO sales
                (tenant_id, number, customer_id, user_id, status, invoice_date, subtotal, item_discount,
                 invoice_discount, tax_rate, tax_amount, shipping, total, paid, cost_total, profit,
                 payment_method, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId, $data['number'], $data['customer_id'], $data['user_id'], $data['status'],
            $data['invoice_date'], $data['subtotal'], $data['item_discount'], $data['invoice_discount'],
            $data['tax_rate'], $data['tax_amount'], $data['shipping'], $data['total'], $data['paid'],
            $data['cost_total'], $data['profit'], $data['payment_method'], $data['note'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE sales
                SET customer_id = ?, invoice_date = ?, subtotal = ?, item_discount = ?, invoice_discount = ?,
                    tax_rate = ?, tax_amount = ?, shipping = ?, total = ?, paid = ?, cost_total = ?,
                    profit = ?, payment_method = ?, note = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['customer_id'], $data['invoice_date'], $data['subtotal'], $data['item_discount'],
            $data['invoice_discount'], $data['tax_rate'], $data['tax_amount'], $data['shipping'],
            $data['total'], $data['paid'], $data['cost_total'], $data['profit'],
            $data['payment_method'], $data['note'], $tenantId, $id,
        ]);
    }

    public function replaceItems(int $tenantId, int $saleId, array $items): void
    {
        $delete = Database::pdo()->prepare('DELETE FROM sale_items WHERE tenant_id = ? AND sale_id = ?');
        $delete->execute([$tenantId, $saleId]);

        $insert = Database::pdo()->prepare(
            'INSERT INTO sale_items
                (tenant_id, sale_id, product_id, name, quantity, unit_price, discount, line_total, unit_cost, line_cost)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($items as $item) {
            $insert->execute([
                $tenantId, $saleId, $item['product_id'], $item['name'], $item['quantity'],
                $item['unit_price'], $item['discount'], $item['line_total'], $item['unit_cost'], $item['line_cost'],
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
        $statement = Database::pdo()->prepare("UPDATE sales SET status = ?{$column} WHERE tenant_id = ? AND id = ?");
        $statement->execute([$status, $tenantId, $id]);
    }

    public function setPaid(int $tenantId, int $id, string $paid): void
    {
        $statement = Database::pdo()->prepare('UPDATE sales SET paid = ? WHERE tenant_id = ? AND id = ?');
        $statement->execute([$paid, $tenantId, $id]);
    }

    public function remove(int $tenantId, int $id): void
    {
        $statement = Database::pdo()->prepare("DELETE FROM sales WHERE tenant_id = ? AND id = ? AND status = 'draft'");
        $statement->execute([$tenantId, $id]);
    }

    public function items(int $tenantId, int $saleId): array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM sale_items WHERE tenant_id = ? AND sale_id = ?');
        $statement->execute([$tenantId, $saleId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $tenantId, int $limit = 5): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT s.id, s.number, s.invoice_date, s.total, s.status,
                    CONCAT_WS(' ', c.first_name, c.last_name) AS customer_name
               FROM sales s
               LEFT JOIN customers c ON c.id = s.customer_id
              WHERE s.tenant_id = ?
              ORDER BY s.id DESC
              LIMIT " . max(1, min(20, $limit))
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Best selling products by revenue inside a date range.
     *
     * @return list<array<string, mixed>>
     */
    public function topProducts(int $tenantId, string $from, string $to, int $limit = 5): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT i.name, SUM(i.quantity) AS quantity, SUM(i.line_total) AS revenue
               FROM sale_items i
               INNER JOIN sales s ON s.id = i.sale_id
              WHERE s.tenant_id = ? AND s.status = 'finalized' AND s.invoice_date BETWEEN ? AND ?
              GROUP BY i.name
              ORDER BY revenue DESC
              LIMIT " . max(1, min(20, $limit))
        );
        $statement->execute([$tenantId, $from, $to]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
