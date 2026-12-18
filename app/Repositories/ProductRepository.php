<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Product catalog, categories and the inventory movement ledger.
 */
final class ProductRepository
{
    /**
     * @param array{search?:string,category_id?:int,status?:string,low?:bool} $filters
     * @return array{items:list<array<string,mixed>>,total:int}
     */
    public function paginate(int $tenantId, array $filters, int $page, int $perPage, string $sort): array
    {
        [$where, $params] = $this->buildWhere($tenantId, $filters);

        $count = Database::pdo()->prepare("SELECT COUNT(*) FROM products p WHERE {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $orderBy = match ($sort) {
            'stock' => 'p.stock ASC',
            'stock_desc' => 'p.stock DESC',
            'price' => 'p.sale_price DESC',
            'name' => 'p.name ASC',
            default => 'p.id DESC',
        };

        $statement = Database::pdo()->prepare(
            "SELECT p.*, c.name AS category_name
               FROM products p
               LEFT JOIN product_categories c ON c.id = p.category_id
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
     * @param array{search?:string,category_id?:int,status?:string,low?:bool} $filters
     * @return array{0:string,1:list<mixed>}
     */
    private function buildWhere(int $tenantId, array $filters): array
    {
        $clauses = ['p.tenant_id = ?'];
        $params = [$tenantId];

        if (($filters['search'] ?? '') !== '') {
            $clauses[] = '(p.name LIKE ? OR p.code LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }

        if (!empty($filters['category_id'])) {
            $clauses[] = 'p.category_id = ?';
            $params[] = (int) $filters['category_id'];
        }

        if (($filters['status'] ?? '') !== '') {
            $clauses[] = 'p.status = ?';
            $params[] = $filters['status'];
        }

        if (!empty($filters['low'])) {
            $clauses[] = 'p.stock <= p.min_stock';
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        $statement = Database::pdo()->prepare(
            'SELECT p.*, c.name AS category_name
               FROM products p
               LEFT JOIN product_categories c ON c.id = p.category_id
              WHERE p.tenant_id = ? AND p.id = ?
              LIMIT 1'
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Locks the product row for a stock changing transaction.
     *
     * @return array<string, mixed>
     */
    public function lock(int $tenantId, int $id): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT * FROM products WHERE tenant_id = ? AND id = ? FOR UPDATE'
        );
        $statement->execute([$tenantId, $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            throw new \App\Core\HttpException(404, 'کالای مورد نظر یافت نشد.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $tenantId, array $data): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO products
                (tenant_id, category_id, name, code, sku, barcode, description, unit,
                 purchase_price, sale_price, cost_price, stock, min_stock, max_stock, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId,
            $data['category_id'],
            $data['name'],
            $data['code'],
            $data['sku'],
            $data['barcode'],
            $data['description'],
            $data['unit'],
            $data['purchase_price'],
            $data['sale_price'],
            $data['cost_price'],
            $data['stock'],
            $data['min_stock'],
            $data['max_stock'],
            $data['status'],
        ]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $tenantId, int $id, array $data): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE products
                SET category_id = ?, name = ?, code = ?, sku = ?, barcode = ?, description = ?, unit = ?,
                    purchase_price = ?, sale_price = ?, min_stock = ?, max_stock = ?, status = ?
              WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([
            $data['category_id'],
            $data['name'],
            $data['code'],
            $data['sku'],
            $data['barcode'],
            $data['description'],
            $data['unit'],
            $data['purchase_price'],
            $data['sale_price'],
            $data['min_stock'],
            $data['max_stock'],
            $data['status'],
            $tenantId,
            $id,
        ]);
    }

    public function updateStock(int $tenantId, int $id, string $stock, string $costPrice): void
    {
        $statement = Database::pdo()->prepare(
            'UPDATE products SET stock = ?, cost_price = ? WHERE tenant_id = ? AND id = ?'
        );
        $statement->execute([$stock, $costPrice, $tenantId, $id]);
    }

    public function setPurchasePrice(int $tenantId, int $id, string $price): void
    {
        $statement = Database::pdo()->prepare('UPDATE products SET purchase_price = ? WHERE tenant_id = ? AND id = ?');
        $statement->execute([$price, $tenantId, $id]);
    }

    public function remove(int $tenantId, int $id): void
    {
        $statement = Database::pdo()->prepare('DELETE FROM products WHERE tenant_id = ? AND id = ?');
        $statement->execute([$tenantId, $id]);
    }

    public function hasMovements(int $tenantId, int $id): bool
    {
        $statement = Database::pdo()->prepare(
            'SELECT 1 FROM sale_items WHERE tenant_id = ? AND product_id = ?
             UNION SELECT 1 FROM purchase_items WHERE tenant_id = ? AND product_id = ? LIMIT 1'
        );
        $statement->execute([$tenantId, $id, $tenantId, $id]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function categories(int $tenantId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products_count
               FROM product_categories c
              WHERE c.tenant_id = ?
              ORDER BY c.name ASC'
        );
        $statement->execute([$tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createCategory(int $tenantId, string $name): int
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO product_categories (tenant_id, name) VALUES (?, ?)'
        );
        $statement->execute([$tenantId, $name]);

        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function movements(int $tenantId, int $productId, int $limit = 30): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT m.*, u.name AS user_name
               FROM inventory_movements m
               LEFT JOIN users u ON u.id = m.user_id
              WHERE m.tenant_id = ? AND m.product_id = ?
              ORDER BY m.id DESC
              LIMIT ' . max(1, min(100, $limit))
        );
        $statement->execute([$tenantId, $productId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function recordMovement(int $tenantId, array $movement): void
    {
        $statement = Database::pdo()->prepare(
            'INSERT INTO inventory_movements
                (tenant_id, product_id, warehouse_id, type, quantity, unit_cost, balance_after,
                 reference_type, reference_id, user_id, note, occurred_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId,
            $movement['product_id'],
            $movement['warehouse_id'] ?? null,
            $movement['type'],
            $movement['quantity'],
            $movement['unit_cost'] ?? '0.00',
            $movement['balance_after'],
            $movement['reference_type'] ?? null,
            $movement['reference_id'] ?? null,
            $movement['user_id'] ?? null,
            isset($movement['note']) ? mb_substr((string) $movement['note'], 0, 255) : null,
            $movement['occurred_at'],
        ]);
    }

    /**
     * Fast typeahead used by the sale and purchase forms.
     *
     * @return list<array<string, mixed>>
     */
    public function search(int $tenantId, string $query, int $limit = 12): array
    {
        $like = '%' . $query . '%';
        $statement = Database::pdo()->prepare(
            'SELECT id, name, code, sku, barcode, sale_price, purchase_price, cost_price, stock, unit
               FROM products
              WHERE tenant_id = ? AND status = ?
                AND (name LIKE ? OR code LIKE ? OR sku LIKE ? OR barcode LIKE ?)
              ORDER BY name ASC
              LIMIT ' . max(1, min(30, $limit))
        );
        $statement->execute([$tenantId, 'active', $like, $like, $like, $like]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lowStock(int $tenantId, int $limit = 6): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT id, name, stock, min_stock, unit
               FROM products
              WHERE tenant_id = ? AND status = ? AND stock <= min_stock
              ORDER BY (stock - min_stock) ASC
              LIMIT ' . max(1, min(50, $limit))
        );
        $statement->execute([$tenantId, 'active']);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array{count:int,low_count:int,stock_units:string,valuation:string}
     */
    public function inventoryStats(int $tenantId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT COUNT(*) AS count,
                    SUM(CASE WHEN stock <= min_stock THEN 1 ELSE 0 END) AS low_count,
                    COALESCE(SUM(stock), 0) AS stock_units,
                    COALESCE(SUM(stock * cost_price), 0) AS valuation
               FROM products
              WHERE tenant_id = ? AND status = ?'
        );
        $statement->execute([$tenantId, 'active']);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'count' => (int) ($row['count'] ?? 0),
            'low_count' => (int) ($row['low_count'] ?? 0),
            'stock_units' => (string) ($row['stock_units'] ?? '0'),
            'valuation' => (string) ($row['valuation'] ?? '0'),
        ];
    }

    /**
     * Inventory valuation grouped by category for the dashboard chart.
     *
     * @return list<array<string, mixed>>
     */
    public function valuationByCategory(int $tenantId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT COALESCE(c.name, \'بدون دسته‌بندی\') AS label, COALESCE(SUM(p.stock * p.cost_price), 0) AS value
               FROM products p
               LEFT JOIN product_categories c ON c.id = p.category_id
              WHERE p.tenant_id = ? AND p.status = ?
              GROUP BY label
              HAVING value > 0
              ORDER BY value DESC
              LIMIT 6'
        );
        $statement->execute([$tenantId, 'active']);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
