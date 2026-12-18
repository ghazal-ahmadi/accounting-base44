<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\MetricsRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SettingsRepository;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Financial dashboard. Every figure is aggregated from the tenant's own
 * documents — nothing here is hardcoded.
 */
final class DashboardController
{
    public function __construct(
        private readonly MetricsRepository $metrics,
        private readonly PartyRepository $parties,
        private readonly ProductRepository $products,
        private readonly ExpenseRepository $expenses,
        private readonly SaleRepository $sales,
        private readonly PurchaseRepository $purchases,
        private readonly CashRepository $cash,
        private readonly ActivityRepository $activity,
        private readonly SettingsRepository $settings
    ) {
    }

    public function page(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $data = $this->payload($tenantId);

        return Response::html(View::render('app/dashboard', $data + [
            'title' => 'داشبورد',
            'active' => 'dashboard',
            'user' => $request->user,
            'scripts' => ['/assets/js/charts.js', '/assets/js/dashboard.js'],
        ], 'layouts/app'));
    }

    public function summary(Request $request): Response
    {
        return Response::success('آمار داشبورد.', $this->payload(TenantContext::id(), true));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $tenantId, bool $json = false): array
    {
        $today = Jalali::today();
        $month = Jalali::period('month');
        $year = Jalali::period('year');
        $settings = $this->settings->get($tenantId);

        $todaySales = $this->metrics->salesRange($tenantId, $today, $today);
        $monthSales = $this->metrics->salesRange($tenantId, $month['from'], $today);
        $todayPurchases = $this->metrics->purchasesRange($tenantId, $today, $today);
        $monthPurchases = $this->metrics->purchasesRange($tenantId, $month['from'], $today);
        $todayExpenses = $this->expenses->totals($tenantId, $today, $today);
        $monthExpenses = $this->expenses->totals($tenantId, $month['from'], $today);
        $inventory = $this->products->inventoryStats($tenantId);
        $receivables = $this->parties->outstanding($tenantId, 'customer');
        $payables = $this->parties->outstanding($tenantId, 'supplier');

        $todayNet = Money::toMinor($todaySales['profit']) - Money::toMinor($todayExpenses['total']);
        $monthNet = Money::toMinor($monthSales['profit']) - Money::toMinor($monthExpenses['total']);

        $daily = $this->metrics->dailySeries($tenantId, (new \DateTimeImmutable($today))->modify('-29 days')->format('Y-m-d'), $today);
        $monthly = $this->metrics->monthlySeries($tenantId, 6);
        $unpaid = $this->unpaidCount($tenantId);

        $data = [
            'period' => $month['label'],
            'company' => $settings['legal_name'] ?? '',
            'cards' => [
                'today_sales' => Money::format($todaySales['total']),
                'month_sales' => Money::format($monthSales['total']),
                'today_profit' => Money::format($todaySales['profit']),
                'month_profit' => Money::format($monthSales['profit']),
                'today_net' => Money::format(Money::fromMinor($todayNet)),
                'month_net' => Money::format(Money::fromMinor($monthNet)),
                'today_purchases' => Money::format($todayPurchases['total']),
                'month_purchases' => Money::format($monthPurchases['total']),
                'today_expenses' => Money::format($todayExpenses['total']),
                'month_expenses' => Money::format($monthExpenses['total']),
                'today_invoices' => $todaySales['count'],
                'month_invoices' => $monthSales['count'],
                'products' => $inventory['count'],
                'low_stock' => $inventory['low_count'],
                'valuation' => Money::format($inventory['valuation']),
                'cash' => Money::format($this->cash->totalBalance($tenantId)),
                'receivables' => Money::format($receivables['total']),
                'receivables_count' => $receivables['count'],
                'payables' => Money::format($payables['total']),
                'payables_count' => $payables['count'],
            ],
            'charts' => [
                'daily' => [
                    'labels' => array_map(static fn (string $date): string => Jalali::format($date), $daily['dates']),
                    'sales' => $daily['sales'],
                    'profit' => $daily['profit'],
                    'purchases' => $daily['purchases'],
                ],
                'monthly' => [
                    'labels' => $monthly['labels'],
                    'sales' => $monthly['sales'],
                    'expenses' => $monthly['expenses'],
                ],
                'categories' => array_map(static fn (array $row): array => [
                    'label' => $row['label'],
                    'value' => (float) $row['value'],
                ], $this->products->valuationByCategory($tenantId)),
            ],
            'recent_sales' => $this->sales->recent($tenantId, 5),
            'recent_purchases' => $this->purchases->recent($tenantId, 5),
            'top_products' => $this->sales->topProducts($tenantId, $month['from'], $today, 5),
            'low_stock_items' => $this->products->lowStock($tenantId, 5),
            'receivable_items' => $this->parties->topOutstanding($tenantId, 'customer', 5),
            'activities' => $this->activity->recent($tenantId, 6),
            'notifications' => $this->notifications($inventory, $unpaid, $receivables),
            'year_label' => $year['label'],
        ];

        return $json ? $data : $data;
    }

    private function unpaidCount(int $tenantId): int
    {
        $statement = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM sales
              WHERE tenant_id = ? AND status = 'finalized' AND total - paid > 0"
        );
        $statement->execute([$tenantId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, mixed> $inventory
     * @param array<string, mixed> $receivables
     * @return list<array<string, string>>
     */
    private function notifications(array $inventory, int $unpaid, array $receivables): array
    {
        $items = [];

        if ($inventory['low_count'] > 0) {
            $items[] = [
                'tone' => 'warning',
                'title' => 'کالاهای کم‌موجود',
                'text' => sprintf('%s کالا به حداقل موجودی رسیده است.', Money::formatQuantity((string) $inventory['low_count'])),
                'url' => '/app/products?low=1',
            ];
        }

        if ($unpaid > 0) {
            $items[] = [
                'tone' => 'danger',
                'title' => 'فاکتورهای تسویه‌نشده',
                'text' => sprintf('%s فاکتور فروش مانده بدهی دارد.', Money::formatQuantity((string) $unpaid)),
                'url' => '/app/sales?payment_status=unpaid',
            ];
        }

        if ($receivables['count'] > 0) {
            $items[] = [
                'tone' => 'info',
                'title' => 'مطالبات از مشتریان',
                'text' => Money::format($receivables['total']) . ' تومان دریافت‌نشده است.',
                'url' => '/app/reports',
            ];
        }

        if ($items === []) {
            $items[] = [
                'tone' => 'success',
                'title' => 'همه چیز مرتب است',
                'text' => 'هشدار فعالی وجود ندارد.',
                'url' => '/app',
            ];
        }

        return $items;
    }
}
