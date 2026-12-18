<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\MetricsRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SaleRepository;
use App\Support\Csv;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Financial reports. Every figure is aggregated server-side over a Jalali
 * date range.
 */
final class ReportController
{
    public function __construct(
        private readonly MetricsRepository $metrics,
        private readonly PartyRepository $parties,
        private readonly ProductRepository $products,
        private readonly ExpenseRepository $expenses,
        private readonly SaleRepository $sales,
        private readonly CashRepository $cash
    ) {
    }

    public function page(Request $request): Response
    {
        return Response::html(View::render('app/reports', [
            'title' => 'گزارش‌ها',
            'active' => 'reports',
            'user' => $request->user,
            'scripts' => ['/assets/js/reports.js'],
            'today' => Jalali::format(Jalali::today()),
            'monthStart' => Jalali::format(Jalali::period('month')['from']),
        ], 'layouts/app'));
    }

    public function profitLoss(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $pl = $this->metrics->profitAndLoss(TenantContext::id(), $from, $to);

        return Response::success('صورت سود و زیان.', [
            'from' => Jalali::format($from),
            'to' => Jalali::format($to),
            'rows' => [
                ['label' => 'فروش خالص', 'value' => Money::format($pl['sales_total']), 'tone' => 'default'],
                ['label' => 'بهای تمام‌شده کالای فروش‌رفته', 'value' => Money::format($pl['cogs']), 'tone' => 'muted'],
                ['label' => 'سود ناخالص', 'value' => Money::format($pl['gross_profit']), 'tone' => 'positive'],
                ['label' => 'هزینه‌های عملیاتی', 'value' => Money::format($pl['expenses_total']), 'tone' => 'muted'],
                ['label' => 'سود خالص', 'value' => Money::format($pl['net_profit']), 'tone' => (float) $pl['net_profit'] >= 0 ? 'positive' : 'negative'],
            ],
            'invoices' => (int) $pl['sales_count'],
        ]);
    }

    public function sales(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $tenantId = TenantContext::id();
        $summary = $this->metrics->salesRange($tenantId, $from, $to);
        $series = $this->metrics->dailySeries($tenantId, $from, $to);

        return Response::success('گزارش فروش.', [
            'summary' => [
                'total' => Money::format($summary['total']),
                'count' => $summary['count'],
                'profit' => Money::format($summary['profit']),
                'average' => Money::format(Money::fromMinor(
                    $summary['count'] > 0 ? (int) round(Money::toMinor($summary['total']) / $summary['count']) : 0
                )),
            ],
            'series' => [
                'labels' => array_map(static fn (string $date): string => Jalali::format($date), $series['dates']),
                'sales' => $series['sales'],
                'profit' => $series['profit'],
            ],
            'top_products' => array_map(static fn (array $row): array => [
                'name' => $row['name'],
                'quantity' => Money::formatQuantity((string) $row['quantity']),
                'revenue' => Money::format((string) $row['revenue']),
            ], $this->sales->topProducts($tenantId, $from, $to, 8)),
        ]);
    }

    public function inventory(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $stats = $this->products->inventoryStats($tenantId);

        return Response::success('گزارش انبار.', [
            'stats' => [
                'count' => $stats['count'],
                'low_count' => $stats['low_count'],
                'valuation' => Money::format($stats['valuation']),
            ],
            'by_category' => array_map(static fn (array $row): array => [
                'label' => $row['label'],
                'value' => Money::format((string) $row['value']),
            ], $this->products->valuationByCategory($tenantId)),
            'low_stock' => array_map(static fn (array $row): array => [
                'name' => $row['name'],
                'stock' => Money::formatQuantity((string) $row['stock']),
                'min_stock' => Money::formatQuantity((string) $row['min_stock']),
                'unit' => $row['unit'],
            ], $this->products->lowStock($tenantId, 10)),
        ]);
    }

    public function receivables(Request $request): Response
    {
        return $this->outstanding('customer');
    }

    public function payables(Request $request): Response
    {
        return $this->outstanding('supplier');
    }

    private function outstanding(string $type): Response
    {
        $tenantId = TenantContext::id();
        $totals = $this->parties->outstanding($tenantId, $type);

        return Response::success('مانده حساب‌ها.', [
            'total' => Money::format($totals['total']),
            'count' => $totals['count'],
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => $row['display_name'],
                'balance' => Money::format((string) $row['balance']),
            ], $this->parties->topOutstanding($tenantId, $type, 20)),
        ]);
    }

    public function expenses(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $tenantId = TenantContext::id();
        $totals = $this->expenses->totals($tenantId, $from, $to);

        return Response::success('گزارش هزینه‌ها.', [
            'total' => Money::format($totals['total']),
            'count' => $totals['count'],
            'by_category' => array_map(static fn (array $row): array => [
                'label' => $row['label'],
                'value' => Money::format((string) $row['value']),
            ], $this->expenses->byCategory($tenantId, $from, $to)),
        ]);
    }

    public function performance(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $tenantId = TenantContext::id();
        $series = $this->metrics->dailySeries($tenantId, $from, $to);

        return Response::success('عملکرد روزانه.', [
            'series' => [
                'labels' => array_map(static fn (string $date): string => Jalali::format($date), $series['dates']),
                'sales' => $series['sales'],
                'purchases' => $series['purchases'],
                'expenses' => $series['expenses'],
            ],
        ]);
    }

    public function cash(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $accounts = $this->cash->accounts($tenantId);

        return Response::success('گزارش صندوق و بانک.', [
            'total' => Money::format($this->cash->totalBalance($tenantId)),
            'items' => array_map(static fn (array $row): array => [
                'name' => $row['name'],
                'type_label' => $row['type'] === 'bank' ? 'بانک' : 'صندوق',
                'balance' => Money::format((string) $row['balance']),
            ], $accounts),
        ]);
    }

    public function export(Request $request, array $params): Response
    {
        [$from, $to] = $this->range($request);
        $tenantId = TenantContext::id();
        $type = (string) ($params['type'] ?? 'sales');

        if ($type === 'inventory') {
            $result = $this->products->paginate($tenantId, ['status' => 'active'], 1, 5000, 'name');
            $rows = array_map(static fn (array $row): array => [
                $row['name'], $row['code'] ?? '', (string) $row['stock'], (string) $row['cost_price'],
                Money::fromMinor(Money::mulQty(Money::toMinor((string) $row['cost_price']), (string) $row['stock'])),
            ], $result['items']);

            return Response::download(Csv::filename('inventory-report'), Csv::build(
                ['کالا', 'کد', 'موجودی', 'بهای واحد', 'ارزش موجودی'],
                $rows
            ));
        }

        if ($type === 'profit-loss') {
            $pl = $this->metrics->profitAndLoss($tenantId, $from, $to);

            return Response::download(Csv::filename('profit-loss'), Csv::build(
                ['شرح', 'مبلغ'],
                [
                    ['فروش خالص', $pl['sales_total']],
                    ['بهای تمام‌شده', $pl['cogs']],
                    ['سود ناخالص', $pl['gross_profit']],
                    ['هزینه‌های عملیاتی', $pl['expenses_total']],
                    ['سود خالص', $pl['net_profit']],
                ]
            ));
        }

        $result = $this->sales->paginate($tenantId, ['from' => $from, 'to' => $to], 1, 5000, 'newest');
        $rows = array_map(static fn (array $row): array => [
            $row['number'], Jalali::format((string) $row['invoice_date']), $row['customer_name'] ?: 'متفرقه',
            (string) $row['total'], (string) $row['paid'], (string) $row['profit'],
        ], $result['items']);

        return Response::download(Csv::filename('sales-report'), Csv::build(
            ['شماره', 'تاریخ', 'مشتری', 'مبلغ', 'پرداخت', 'سود'],
            $rows
        ));
    }

    /**
     * @return array{0:string,1:string}
     */
    private function range(Request $request): array
    {
        $from = $request->input('from');
        $to = $request->input('to');

        if ($from === null && $to === null) {
            $period = Jalali::period('month');

            return [$period['from'], Jalali::today()];
        }

        return [
            Jalali::toIso($from !== null && $from !== '' ? (string) $from : Jalali::period('month')['from']),
            Jalali::toIso($to !== null && $to !== '' ? (string) $to : null),
        ];
    }
}
