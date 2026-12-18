<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Support\Jalali;
use App\Support\Money;
use PDO;

/**
 * Global search across products, parties and invoices.
 */
final class SearchController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly PartyRepository $parties
    ) {
    }

    public function search(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $query = trim((string) $request->input('q', ''));

        if (mb_strlen($query) < 2) {
            return Response::success('عبارت جستجو کوتاه است.', ['groups' => []]);
        }

        $like = '%' . $query . '%';
        $pdo = Database::pdo();

        $sales = $pdo->prepare(
            "SELECT s.id, s.number, s.invoice_date, s.total
               FROM sales s
              WHERE s.tenant_id = ? AND s.number LIKE ?
              ORDER BY s.id DESC LIMIT 5"
        );
        $sales->execute([$tenantId, $like]);

        $purchases = $pdo->prepare(
            "SELECT p.id, p.number, p.invoice_date, p.total
               FROM purchases p
              WHERE p.tenant_id = ? AND p.number LIKE ?
              ORDER BY p.id DESC LIMIT 5"
        );
        $purchases->execute([$tenantId, $like]);

        return Response::success('نتایج جستجو.', [
            'groups' => [
                [
                    'title' => 'کالاها',
                    'items' => array_map(static fn (array $row): array => [
                        'label' => $row['name'],
                        'hint' => trim(($row['code'] ?? '') . ' · موجودی ' . Money::formatQuantity((string) $row['stock'])),
                        'url' => '/app/products?search=' . urlencode((string) $row['name']),
                    ], $this->products->search($tenantId, $query, 5)),
                ],
                [
                    'title' => 'مشتریان',
                    'items' => array_map(static fn (array $row): array => [
                        'label' => $row['display_name'],
                        'hint' => (string) ($row['mobile'] ?? ''),
                        'url' => '/app/customers?search=' . urlencode((string) $row['display_name']),
                    ], $this->parties->search($tenantId, 'customer', $query, 4)),
                ],
                [
                    'title' => 'تأمین‌کنندگان',
                    'items' => array_map(static fn (array $row): array => [
                        'label' => $row['display_name'],
                        'hint' => (string) ($row['mobile'] ?? ''),
                        'url' => '/app/suppliers?search=' . urlencode((string) $row['display_name']),
                    ], $this->parties->search($tenantId, 'supplier', $query, 4)),
                ],
                [
                    'title' => 'فاکتورهای فروش',
                    'items' => array_map(static fn (array $row): array => [
                        'label' => (string) $row['number'],
                        'hint' => Jalali::format((string) $row['invoice_date']) . ' · ' . Money::format((string) $row['total']) . ' تومان',
                        'url' => '/app/sales/' . (int) $row['id'],
                    ], $sales->fetchAll(PDO::FETCH_ASSOC)),
                ],
                [
                    'title' => 'فاکتورهای خرید',
                    'items' => array_map(static fn (array $row): array => [
                        'label' => (string) $row['number'],
                        'hint' => Jalali::format((string) $row['invoice_date']) . ' · ' . Money::format((string) $row['total']) . ' تومان',
                        'url' => '/app/purchases/' . (int) $row['id'],
                    ], $purchases->fetchAll(PDO::FETCH_ASSOC)),
                ],
            ],
        ]);
    }
}
