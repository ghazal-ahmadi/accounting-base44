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
use App\Repositories\PurchaseRepository;
use App\Repositories\SettingsRepository;
use App\Services\PurchaseService;
use App\Support\Csv;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\Paginator;

/**
 * Purchases: list with filters, the invoice form, finalization and supplier
 * payments.
 */
final class PurchaseController
{
    public function __construct(
        private readonly PurchaseRepository $purchases,
        private readonly PurchaseService $service,
        private readonly PartyRepository $parties,
        private readonly CashRepository $cash,
        private readonly SettingsRepository $settings,
        private readonly MetricsRepository $metrics
    ) {
    }

    public function page(Request $request): Response
    {
        return Response::html(View::render('app/purchases', [
            'title' => 'فاکتورهای خرید',
            'active' => 'purchases',
            'user' => $request->user,
            'scripts' => ['/assets/js/purchases.js'],
        ], 'layouts/app'));
    }

    public function createPage(Request $request): Response
    {
        $tenantId = TenantContext::id();

        return Response::html(View::render('app/purchase-form', [
            'title' => 'فاکتور خرید جدید',
            'active' => 'purchases',
            'user' => $request->user,
            'scripts' => ['/assets/js/purchase-form.js'],
            'suppliers' => $this->parties->paginate($tenantId, 'supplier', '', 1, 200, false)['items'],
            'accounts' => $this->cash->accounts($tenantId, true),
            'today' => Jalali::format(Jalali::today()),
        ], 'layouts/app'));
    }

    public function showPage(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $purchase = $this->purchases->find($tenantId, (int) ($params['id'] ?? 0));

        if ($purchase === null) {
            throw new HttpException(404, 'فاکتور خرید یافت نشد.');
        }

        return Response::html(View::render('app/purchase-invoice', [
            'title' => 'فاکتور خرید ' . $purchase['number'],
            'active' => 'purchases',
            'user' => $request->user,
            'purchase' => $purchase,
            'settings' => $this->settings->get($tenantId),
            'accounts' => $this->cash->accounts($tenantId, true),
            'scripts' => ['/assets/js/purchase-invoice.js'],
        ], 'layouts/app'));
    }

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = $this->filters($request);
        $page = Paginator::page($request->input('page', 1));
        $sort = Paginator::sort($request->input('sort'), ['newest', 'date_asc', 'total_desc', 'total_asc'], 'newest');
        $result = $this->purchases->paginate($tenantId, $filters, $page, Paginator::PER_PAGE, $sort);

        $summary = $this->metrics->purchasesRange($tenantId, $filters['from'] ?: '1970-01-01', $filters['to'] ?: '2100-01-01', false);

        return Response::success('فهرست فاکتورهای خرید.', [
            'items' => array_map([$this, 'present'], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
            'summary' => [
                'total' => Money::format($summary['total']),
                'count' => $summary['count'],
            ],
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $purchase = $this->purchases->find($tenantId, (int) ($params['id'] ?? 0));

        if ($purchase === null) {
            throw new HttpException(404, 'فاکتور خرید یافت نشد.');
        }

        return Response::success('فاکتور خرید.', $this->detail($purchase));
    }

    public function store(Request $request): Response
    {
        $purchase = $this->service->save(TenantContext::id(), $request->user['id'] ?? null, $request->body);

        return Response::success('فاکتور خرید ثبت شد.', $this->detail($purchase), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $purchase = $this->service->save(
            TenantContext::id(),
            $request->user['id'] ?? null,
            $request->body,
            (int) ($params['id'] ?? 0)
        );

        return Response::success('پیش‌نویس فاکتور خرید به‌روزرسانی شد.', $this->detail($purchase));
    }

    public function finalize(Request $request, array $params): Response
    {
        $purchase = $this->service->finalize(
            TenantContext::id(),
            $request->user['id'] ?? null,
            (int) ($params['id'] ?? 0),
            [
                'paid' => $request->input('paid', 0),
                'cash_account_id' => $request->input('cash_account_id'),
                'payment_method' => $request->input('payment_method', 'cash'),
            ]
        );

        return Response::success('فاکتور خرید نهایی شد.', $this->detail($purchase));
    }

    public function cancel(Request $request, array $params): Response
    {
        $purchase = $this->service->cancel(TenantContext::id(), $request->user['id'] ?? null, (int) ($params['id'] ?? 0));

        return Response::success('فاکتور خرید لغو شد.', $this->detail($purchase));
    }

    public function payment(Request $request, array $params): Response
    {
        $purchase = $this->service->addPayment(
            TenantContext::id(),
            $request->user['id'] ?? null,
            (int) ($params['id'] ?? 0),
            $request->body
        );

        return Response::success('پرداخت به تأمین‌کننده ثبت شد.', $this->detail($purchase));
    }

    public function export(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = $this->filters($request);
        $result = $this->purchases->paginate($tenantId, $filters, 1, 5000, 'newest');

        $rows = array_map(static fn (array $row): array => [
            $row['number'],
            Jalali::format((string) $row['invoice_date']),
            $row['supplier_name'] ?: 'تأمین‌کننده متفرقه',
            (string) $row['items_count'],
            (string) $row['total'],
            (string) $row['paid'],
            (string) $row['remaining'],
            $row['status'] === 'finalized' ? 'نهایی' : ($row['status'] === 'cancelled' ? 'لغو شده' : 'پیش‌نویس'),
        ], $result['items']);

        return Response::download(Csv::filename('purchases'), Csv::build(
            ['شماره فاکتور', 'تاریخ', 'تأمین‌کننده', 'تعداد اقلام', 'مبلغ کل', 'پرداخت شده', 'مانده', 'وضعیت'],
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
            'supplier_id' => (int) $request->input('supplier_id', 0),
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
            'supplier_name' => $row['supplier_name'] ?: 'تأمین‌کننده متفرقه',
            'items_count' => (int) ($row['items_count'] ?? 0),
            'total' => (string) $row['total'],
            'total_label' => Money::format((string) $row['total']),
            'paid' => $paid,
            'paid_label' => Money::format($paid),
            'remaining' => $remaining,
            'remaining_label' => Money::format($remaining),
            'status' => $row['status'],
            'status_label' => match ($row['status']) {
                'finalized' => 'نهایی',
                'cancelled' => 'لغو شده',
                default => 'پیش‌نویس',
            },
            'supplier_id' => isset($row['supplier_id']) ? (int) $row['supplier_id'] : null,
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
     * @param array<string, mixed> $purchase
     * @return array<string, mixed>
     */
    private function detail(array $purchase): array
    {
        if ($purchase === []) {
            return [];
        }

        return $this->present($purchase) + [
            'note' => $purchase['note'],
            'subtotal_label' => Money::format((string) $purchase['subtotal']),
            'discount_label' => Money::format((string) $purchase['item_discount']),
            'invoice_discount_label' => Money::format((string) $purchase['invoice_discount']),
            'tax_label' => Money::format((string) $purchase['tax_amount']),
            'shipping_label' => Money::format((string) $purchase['shipping']),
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
            ], $purchase['items'] ?? []),
            'payments' => array_map(static fn (array $payment): array => [
                'id' => (int) $payment['id'],
                'amount_label' => Money::format((string) $payment['amount']),
                'date_label' => Jalali::format((string) $payment['paid_at']),
                'account' => $payment['account_name'] ?? '—',
            ], $purchase['payments'] ?? []),
        ];
    }
}
