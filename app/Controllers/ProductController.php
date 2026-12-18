<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\ActivityRepository;
use App\Repositories\ProductRepository;
use App\Services\InventoryService;
use App\Support\Csv;
use App\Support\Money;
use App\Support\Paginator;
use App\Validators\Rules;
use PDOException;

/**
 * Product catalog: list, create, edit, delete, stock operations and export.
 */
final class ProductController
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly InventoryService $inventory,
        private readonly ActivityRepository $activity
    ) {
    }

    public function page(Request $request): Response
    {
        return Response::html(View::render('app/products', [
            'title' => 'کالاها و انبار',
            'active' => 'products',
            'user' => $request->user,
            'categories' => $this->products->categories(TenantContext::id()),
            'scripts' => ['/assets/js/products.js'],
        ], 'layouts/app'));
    }

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'category_id' => (int) $request->input('category_id', 0),
            'status' => (string) $request->input('status', ''),
            'low' => (string) $request->input('low', '') === '1',
        ];
        $page = Paginator::page($request->input('page', 1));
        $sort = Paginator::sort($request->input('sort'), ['name', 'stock', 'stock_desc', 'price', 'newest'], 'newest');

        $result = $this->products->paginate($tenantId, $filters, $page, Paginator::PER_PAGE, $sort);

        return Response::success('فهرست کالاها.', [
            'items' => array_map([$this, 'present'], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
            'stats' => $this->products->inventoryStats($tenantId),
        ]);
    }

    public function store(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $data = $this->payload($request);

        try {
            $id = Database::transaction(function () use ($tenantId, $data, $request): int {
                $openingStock = $data['stock'];
                $data['stock'] = '0.000';
                $id = $this->products->create($tenantId, $data);

                if ((float) $openingStock > 0) {
                    $this->inventory->change($tenantId, $id, $openingStock, 'opening', [
                        'user_id' => $request->user['id'] ?? null,
                        'unit_cost' => $data['purchase_price'],
                        'cost_price' => $data['purchase_price'],
                        'note' => 'موجودی اولیه',
                        'occurred_at' => \App\Support\Jalali::today(),
                    ]);
                }

                return $id;
            });
        } catch (PDOException $exception) {
            throw $this->uniqueViolation($exception);
        }

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'create', 'product', $id, 'کالای «' . $data['name'] . '» ایجاد شد.');

        return Response::success('کالا با موفقیت ثبت شد.', $this->present($this->products->find($tenantId, $id) ?? []), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $product = $this->products->find($tenantId, $id);

        if ($product === null) {
            throw new HttpException(404, 'کالا یافت نشد.');
        }

        $data = $this->payload($request);

        try {
            $this->products->update($tenantId, $id, $data);
        } catch (PDOException $exception) {
            throw $this->uniqueViolation($exception);
        }

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'update', 'product', $id, 'کالای «' . $data['name'] . '» ویرایش شد.');

        return Response::success('کالا به‌روزرسانی شد.', $this->present($this->products->find($tenantId, $id) ?? []));
    }

    public function destroy(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $product = $this->products->find($tenantId, $id);

        if ($product === null) {
            throw new HttpException(404, 'کالا یافت نشد.');
        }

        if ($this->products->hasMovements($tenantId, $id)) {
            throw new HttpException(422, 'این کالا در فاکتورها استفاده شده است؛ برای حذف، وضعیت آن را «غیرفعال» کنید.');
        }

        $this->products->remove($tenantId, $id);
        $this->activity->log($tenantId, $request->user['id'] ?? null, 'delete', 'product', $id, 'کالای «' . $product['name'] . '» حذف شد.');

        return Response::success('کالا حذف شد.');
    }

    public function stock(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $product = $this->inventory->adjust($tenantId, $id, [
            'type' => (string) $request->input('type', 'increase'),
            'quantity' => $request->input('quantity', 0),
            'unit_cost' => $request->input('unit_cost', 0),
            'note' => Rules::text($request->body, 'note', 'توضیح', false, 255),
            'date' => $request->input('date'),
        ], $request->user['id'] ?? null);

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'stock', 'product', $id, sprintf(
            'موجودی کالای «%s» به %s %s تغییر کرد.',
            (string) $product['name'],
            Money::formatQuantity((string) $product['stock']),
            (string) $product['unit']
        ));

        return Response::success('موجودی به‌روزرسانی شد.', $this->present($this->products->find($tenantId, $id) ?? []));
    }

    public function movements(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $product = $this->products->find($tenantId, $id);

        if ($product === null) {
            throw new HttpException(404, 'کالا یافت نشد.');
        }

        $labels = [
            'opening' => 'موجودی اولیه',
            'purchase' => 'خرید',
            'sale' => 'فروش',
            'sale_return' => 'برگشت از فروش',
            'purchase_return' => 'برگشت به تأمین‌کننده',
            'increase' => 'افزایش دستی',
            'decrease' => 'کاهش دستی',
            'adjustment' => 'اصلاح موجودی',
            'transfer' => 'انتقال بین انبار',
        ];

        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'type' => $labels[$row['type']] ?? $row['type'],
            'quantity' => Money::formatQuantity((string) $row['quantity']),
            'balance_after' => Money::formatQuantity((string) $row['balance_after']),
            'unit_cost' => Money::format((string) $row['unit_cost']),
            'date' => \App\Support\Jalali::format((string) $row['occurred_at']),
            'note' => $row['note'],
            'user' => $row['user_name'],
        ], $this->products->movements($tenantId, $id));

        return Response::success('گردش انبار کالا.', ['items' => $items, 'product' => $this->present($product)]);
    }

    public function search(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $query = trim((string) $request->input('q', ''));

        if ($query === '') {
            return Response::success('نتایج جستجو.', ['items' => []]);
        }

        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'code' => $row['code'],
            'unit' => $row['unit'],
            'stock' => Money::formatQuantity((string) $row['stock']),
            'stock_raw' => (string) $row['stock'],
            'sale_price' => Money::format((string) $row['sale_price']),
            'sale_price_raw' => (string) $row['sale_price'],
            'purchase_price' => Money::format((string) $row['purchase_price']),
            'purchase_price_raw' => (string) $row['purchase_price'],
            'cost_price' => (string) $row['cost_price'],
        ], $this->products->search($tenantId, $query));

        return Response::success('نتایج جستجو.', ['items' => $items]);
    }

    public function categories(Request $request): Response
    {
        return Response::success('دسته‌بندی‌ها.', ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'products_count' => (int) ($row['products_count'] ?? 0),
        ], $this->products->categories(TenantContext::id()))]);
    }

    public function storeCategory(Request $request): Response
    {
        $name = Rules::text($request->body, 'name', 'نام دسته‌بندی', true, 120);

        try {
            $id = $this->products->createCategory(TenantContext::id(), (string) $name);
        } catch (PDOException $exception) {
            throw new HttpException(422, 'این دسته‌بندی قبلاً ثبت شده است.', ['name' => 'نام تکراری است.']);
        }

        return Response::success('دسته‌بندی ثبت شد.', ['id' => $id, 'name' => $name], 201);
    }

    public function export(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'category_id' => (int) $request->input('category_id', 0),
            'status' => (string) $request->input('status', ''),
            'low' => false,
        ];
        $result = $this->products->paginate($tenantId, $filters, 1, 5000, 'name');

        $rows = array_map(static fn (array $row): array => [
            $row['name'],
            $row['code'] ?? '',
            $row['sku'] ?? '',
            $row['barcode'] ?? '',
            $row['category_name'] ?? '',
            $row['unit'],
            (string) $row['purchase_price'],
            (string) $row['sale_price'],
            (string) $row['stock'],
            (string) $row['min_stock'],
            $row['status'] === 'active' ? 'فعال' : 'غیرفعال',
        ], $result['items']);

        $csv = Csv::build(
            ['نام کالا', 'کد کالا', 'SKU', 'بارکد', 'دسته‌بندی', 'واحد', 'قیمت خرید', 'قیمت فروش', 'موجودی', 'حداقل موجودی', 'وضعیت'],
            $rows
        );

        return Response::download(Csv::filename('products'), $csv);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        if ($row === []) {
            return [];
        }

        $stock = (float) ($row['stock'] ?? 0);
        $min = (float) ($row['min_stock'] ?? 0);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => $row['name'] ?? '',
            'code' => $row['code'] ?? null,
            'sku' => $row['sku'] ?? null,
            'barcode' => $row['barcode'] ?? null,
            'description' => $row['description'] ?? null,
            'unit' => $row['unit'] ?? 'عدد',
            'category_id' => isset($row['category_id']) ? (int) $row['category_id'] : null,
            'category_name' => $row['category_name'] ?? null,
            'purchase_price' => (string) ($row['purchase_price'] ?? '0'),
            'purchase_price_label' => Money::format((string) ($row['purchase_price'] ?? '0')),
            'sale_price' => (string) ($row['sale_price'] ?? '0'),
            'sale_price_label' => Money::format((string) ($row['sale_price'] ?? '0')),
            'cost_price' => (string) ($row['cost_price'] ?? '0'),
            'cost_price_label' => Money::format((string) ($row['cost_price'] ?? '0')),
            'stock' => (string) ($row['stock'] ?? '0'),
            'stock_label' => Money::formatQuantity((string) ($row['stock'] ?? '0')),
            'min_stock' => (string) ($row['min_stock'] ?? '0'),
            'min_stock_label' => Money::formatQuantity((string) ($row['min_stock'] ?? '0')),
            'max_stock' => (string) ($row['max_stock'] ?? '0'),
            'status' => $row['status'] ?? 'active',
            'is_low' => $stock <= $min,
            'value_label' => Money::format(Money::fromMinor(Money::mulQty(Money::toMinor((string) ($row['cost_price'] ?? '0')), (string) ($row['stock'] ?? '0')))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $body = $request->body;

        return [
            'name' => Rules::text($body, 'name', 'نام کالا', true, 190),
            'code' => Rules::text($body, 'code', 'کد کالا', false, 64),
            'sku' => Rules::text($body, 'sku', 'SKU', false, 64),
            'barcode' => Rules::text($body, 'barcode', 'بارکد', false, 64),
            'category_id' => Rules::int($body, 'category_id'),
            'description' => Rules::text($body, 'description', 'توضیحات', false, 2000),
            'unit' => Rules::text($body, 'unit', 'واحد', false, 24) ?? 'عدد',
            'purchase_price' => Rules::money($body, 'purchase_price', 'قیمت خرید'),
            'sale_price' => Rules::money($body, 'sale_price', 'قیمت فروش'),
            'cost_price' => Rules::money($body, 'purchase_price', 'قیمت خرید'),
            'stock' => Rules::quantity($body, 'stock', 'موجودی'),
            'min_stock' => Rules::quantity($body, 'min_stock', 'حداقل موجودی'),
            'max_stock' => Rules::quantity($body, 'max_stock', 'حداکثر موجودی'),
            'status' => Rules::oneOf($body, 'status', ['active', 'inactive'], 'active'),
        ];
    }

    private function uniqueViolation(PDOException $exception): HttpException
    {
        if ($exception->getCode() === '23000') {
            return new HttpException(422, 'کد کالا تکراری است؛ کد دیگری انتخاب کنید.', ['code' => 'کد کالا تکراری است.']);
        }

        return new HttpException(500, 'ذخیره کالا انجام نشد.');
    }
}
