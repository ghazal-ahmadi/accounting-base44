<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\CashRepository;
use App\Repositories\MetricsRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SettingsRepository;
use App\Services\SaleService;
use App\Support\Csv;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\Paginator;

/**
 * Sales: list with filters, the invoice form, finalization and receipts.
 */
final class SaleController
{
    public function __construct(
        private readonly SaleRepository $sales,
        private readonly SaleService $service,
        private readonly PartyRepository $parties,
        private readonly ProductRepository $products,
        private readonly CashRepository $cash,
        private readonly SettingsRepository $settings,
        private readonly MetricsRepository $metrics
    ) {
    }

    public function page(Request $request): Response
    {
        return Response::html(View::render('app/sales', [
            'title' => 'فاکتورهای فروش',
            'active' => 'sales',
            'user' => $request->user,
            'scripts' => ['/assets/js/sales.js'],
        ], 'layouts/app'));
    }

    public function createPage(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $settings = $this->settings->get($tenantId);

        return Response::html(View::render('app/sale-form', [
            'title' => 'فاکتور فروش جدید',
            'active' => 'sales',
            'user' => $request->user,
            'scripts' => ['/assets/js/sale-form.js'],
            'customers' => $this->parties->paginate($tenantId, 'customer', '', 1, 200, false)['items'],
            'accounts' => $this->cash->accounts($tenantId, true),
            'defaultTaxRate' => (string) $settings['tax_rate'],
            'today' => Jalali::format(Jalali::today()),
        ], 'layouts/app'));
    }

    public function showPage(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $sale = $this->sales->find($tenantId, (int) ($params['id'] ?? 0));

        if ($sale === null) {
            throw new HttpException(404, 'فاکتور فروش یافت نشد.');
        }

        return Response::html(View::render('app/sale-invoice', [
            'title' => 'فاکتور ' . $sale['number'],
            'active' => 'sales',
            'user' => $request->user,
            'sale' => $sale,
            'settings' => $this->settings->get($tenantId),
            'accounts' => $this->cash->accounts($tenantId, true),
            'scripts' => ['/assets/js/sale-invoice.js'],
        ], 'layouts/app'));
    }

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = $this->filters($request);
        $page = Paginator::page($request->input('page', 1));
        $sort = Paginator::sort($request->input('sort'), ['newest', 'date_asc', 'total_desc', 'total_asc'], 'newest');
        $result = $this->sales->paginate($tenantId, $filters, $page, Paginator::PER_PAGE, $sort);

        $summary = $this->metrics->salesRange($tenantId, $filters['from'] ?: '1970-01-01', $filters['to'] ?: '2100-01-01', false);

        return Response::success('فهرست فاکتورهای فروش.', [
            'items' => array_map([$this, 'present'], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
            'summary' => [
                'total' => Money::format($summary['total']),
                'count' => $summary['count'],
                'profit' => Money::format($summary['profit']),
            ],
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $sale = $this->sales->find($tenantId, (int) ($params['id'] ?? 0));

        if ($sale === null) {
            throw new HttpException(404, 'فاکتور فروش یافت نشد.');
        }

        return Response::success('فاکتور فروش.', $this->detail($sale));
    }

    public function store(Request $request): Response
    {
        $sale = $this->service->save(TenantContext::id(), $request->user['id'] ?? null, $request->body);

        return Response::success('فاکتور فروش ثبت شد.', $this->detail($sale), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $sale = $this->service->save(
            TenantContext::id(),
            $request->user['id'] ?? null,
            $request->body,
            (int) ($params['id'] ?? 0)
        );

        return Response::success('پیش‌نویس فاکتور به‌روزرسانی شد.', $this->detail($sale));
    }

    public function finalize(Request $request, array $params): Response
    {
        $sale = $this->service->finalize(
            TenantContext::id(),
            $request->user['id'] ?? null,
            (int) ($params['id'] ?? 0),
            [
                'paid' => $request->input('paid', 0),
                'cash_account_id' => $request->input('cash_account_id'),
                'payment_method' => $request->input('payment_method', 'cash'),
            ]
        );

        return Response::success('فاکتور نهایی شد.', $this->detail($sale));
    }

    public function cancel(Request $request, array $params): Response
    {
        $sale = $this->service->cancel(TenantContext::id(), $request->user['id'] ?? null, (int) ($params['id'] ?? 0));

        return Response::success('فاکتور لغو شد.', $this->detail($sale));
    }

    public function payment(Request $request, array $params): Response
    {
        $sale = $this->service->addPayment(
            TenantContext::id(),
            $request->user['id'] ?? null,
            (int) ($params['id'] ?? 0),
            $request->body
        );

        return Response::success('پرداخت ثبت شد.', $this->detail($sale));
    }

    public function export(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = $this->filters($request);
        $result = $this->sales->paginate($tenantId, $filters, 1, 5000, 'newest');

        $rows = array_map(static fn (array $row): array => [
            $row['number'],
            Jalali::format((string) $row['invoice_date']),
            $row['customer_name'] ?: 'مشتری متفرقه',
            (string) $row['items_count'],
            (string) $row['total'],
            (string) $row['paid'],
            (string) $row['remaining'],
            (string) $row['profit'],
            $row['status'] === 'finalized' ? 'نهایی' : ($row['status'] === 'cancelled' ? 'لغو شده' : 'پیش‌نویس'),
        ], $result['items']);

        return Response::download(Csv::filename('sales'), Csv::build(
            ['شماره فاکتور', 'تاریخ', 'مشتری', 'تعداد اقلام', 'مبلغ کل', 'پرداخت شده', 'مانده', 'سود', 'وضعیت'],
            $rows
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->input('search', '')),
            'from' => $request->input('from') ? Jalali::toIso((string) $request->input('from')) : null,
            'to' => $request->input('to') ? Jalali::toIso((string) $request->input('to')) : null,
            'status' => (string) $request->input('status', ''),
            'payment_status' => (string) $request->input('payment_status', ''),
            'customer_id' => (int) $request->input('customer_id', 0),
        ];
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

        $remaining = (string) ($row['remaining'] ?? '0');
        $paid = (string) ($row['paid'] ?? '0');
        $paymentStatus = (float) $remaining <= 0 ? 'paid' : ((float) $paid > 0 ? 'partial' : 'unpaid');

        return [
            'id' => (int) $row['id'],
            'number' => $row['number'],
            'invoice_date' => (string) $row['invoice_date'],
            'date_label' => Jalali::format((string) $row['invoice_date']),
            'customer_name' => $row['customer_name'] ?: 'مشتری متفرقه',
            'items_count' => (int) ($row['items_count'] ?? 0),
            'total' => (string) $row['total'],
            'total_label' => Money::format((string) $row['total']),
            'paid' => $paid,
            'paid_label' => Money::format($paid),
            'remaining' => $remaining,
            'remaining_label' => Money::format($remaining),
            'profit_label' => Money::format((string) ($row['profit'] ?? '0')),
            'status' => $row['status'],
            'status_label' => match ($row['status']) {
                'finalized' => 'نهایی',
                'cancelled' => 'لغو شده',
                default => 'پیش‌نویس',
            },
            'customer_id' => isset($row['customer_id']) ? (int) $row['customer_id'] : null,
            'tax_rate' => (string) ($row['tax_rate'] ?? '0'),
            'shipping' => (string) ($row['shipping'] ?? '0'),
            'invoice_discount' => (string) ($row['invoice_discount'] ?? '0'),
            'item_discount' => (string) ($row['item_discount'] ?? '0'),
            'subtotal' => (string) ($row['subtotal'] ?? '0'),
            'payment_status' => $paymentStatus,
            'payment_status_label' => match ($paymentStatus) {
                'paid' => 'تسویه شده',
                'partial' => 'پرداخت جزئی',
                default => 'پرداخت نشده',
            },
        ];
    }

    /**
     * @param array<string, mixed> $sale
     * @return array<string, mixed>
     */
    private function detail(array $sale): array
    {
        if ($sale === []) {
            return [];
        }

        return $this->present($sale) + [
            'note' => $sale['note'],
            'payment_method' => $sale['payment_method'],
            'subtotal_label' => Money::format((string) $sale['subtotal']),
            'discount_label' => Money::format((string) $sale['item_discount']),
            'invoice_discount_label' => Money::format((string) $sale['invoice_discount']),
            'tax_label' => Money::format((string) $sale['tax_amount']),
            'shipping_label' => Money::format((string) $sale['shipping']),
            'cost_label' => Money::format((string) $sale['cost_total']),
            'items' => array_map(static fn (array $item): array => [
                'id' => (int) $item['id'],
                'product_id' => isset($item['product_id']) ? (int) $item['product_id'] : null,
                'name' => $item['name'],
                'quantity' => (string) $item['quantity'],
                'quantity_label' => Money::formatQuantity((string) $item['quantity']),
                'unit_price' => (string) $item['unit_price'],
                'unit_price_label' => Money::format((string) $item['unit_price']),
                'discount' => (string) $item['discount'],
                'discount_label' => Money::format((string) $item['discount']),
                'line_total_label' => Money::format((string) $item['line_total']),
            ], $sale['items'] ?? []),
            'payments' => array_map(static fn (array $payment): array => [
                'id' => (int) $payment['id'],
                'amount_label' => Money::format((string) $payment['amount']),
                'date_label' => Jalali::format((string) $payment['paid_at']),
                'account' => $payment['account_name'] ?? '—',
            ], $sale['payments'] ?? []),
        ];
    }
}
