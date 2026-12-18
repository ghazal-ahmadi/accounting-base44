<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Cross-module financial aggregates used by the dashboard and reports.
 */
final class MetricsRepository
{
    /**
     * @return array{total:string,profit:string,cost:string,paid:string,count:int}
     */
    public function salesRange(int $tenantId, string $from, string $to, bool $finalizedOnly = true): array
    {
        $status = $finalizedOnly ? " AND status = 'finalized'" : " AND status <> 'cancelled'";
        $statement = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(total), 0) AS total, COALESCE(SUM(profit), 0) AS profit,
                    COALESCE(SUM(cost_total), 0) AS cost, COALESCE(SUM(paid), 0) AS paid, COUNT(*) AS count
               FROM sales
              WHERE tenant_id = ? AND invoice_date BETWEEN ? AND ?{$status}"
        );
        $statement->execute([$tenantId, $from, $to]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (string) ($row['total'] ?? '0'),
            'profit' => (string) ($row['profit'] ?? '0'),
            'cost' => (string) ($row['cost'] ?? '0'),
            'paid' => (string) ($row['paid'] ?? '0'),
            'count' => (int) ($row['count'] ?? 0),
        ];
    }

    /**
     * @return array{total:string,paid:string,count:int}
     */
    public function purchasesRange(int $tenantId, string $from, string $to, bool $finalizedOnly = true): array
    {
        $status = $finalizedOnly ? " AND status = 'finalized'" : " AND status <> 'cancelled'";
        $statement = Database::pdo()->prepare(
            "SELECT COALESCE(SUM(total), 0) AS total, COALESCE(SUM(paid), 0) AS paid, COUNT(*) AS count
               FROM purchases
              WHERE tenant_id = ? AND invoice_date BETWEEN ? AND ?{$status}"
        );
        $statement->execute([$tenantId, $from, $to]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total' => (string) ($row['total'] ?? '0'),
            'paid' => (string) ($row['paid'] ?? '0'),
            'count' => (int) ($row['count'] ?? 0),
        ];
    }

    /**
     * Profit and loss statement figures for a date range.
     *
     * @return array<string, string|int>
     */
    public function profitAndLoss(int $tenantId, string $from, string $to): array
    {
        $sales = $this->salesRange($tenantId, $from, $to);
        $expenses = Database::pdo()->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE tenant_id = ? AND expense_date BETWEEN ? AND ?'
        );
        $expenses->execute([$tenantId, $from, $to]);
        $expenseTotal = (string) $expenses->fetchColumn();

        $gross = \App\Support\Money::toMinor($sales['profit']);
        $net = $gross - \App\Support\Money::toMinor($expenseTotal);

        return [
            'sales_total' => $sales['total'],
            'cogs' => $sales['cost'],
            'gross_profit' => \App\Support\Money::fromMinor($gross),
            'expenses_total' => $expenseTotal,
            'net_profit' => \App\Support\Money::fromMinor($net),
            'sales_count' => $sales['count'],
        ];
    }

    /**
     * Daily sales / purchases / expenses for a date range.
     *
     * @return array{dates:list<string>,sales:list<float>,purchases:list<float>,expenses:list<float>,profit:list<float>}
     */
    public function dailySeries(int $tenantId, string $from, string $to): array
    {
        $sales = $this->groupByDate(
            'SELECT invoice_date AS d, SUM(total) AS v, SUM(profit) AS p FROM sales
              WHERE tenant_id = ? AND status = \'finalized\' AND invoice_date BETWEEN ? AND ?
              GROUP BY invoice_date',
            [$tenantId, $from, $to]
        );
        $purchases = $this->groupByDate(
            'SELECT invoice_date AS d, SUM(total) AS v FROM purchases
              WHERE tenant_id = ? AND status = \'finalized\' AND invoice_date BETWEEN ? AND ?
              GROUP BY invoice_date',
            [$tenantId, $from, $to]
        );
        $expenses = $this->groupByDate(
            'SELECT expense_date AS d, SUM(amount) AS v FROM expenses
              WHERE tenant_id = ? AND expense_date BETWEEN ? AND ?
              GROUP BY expense_date',
            [$tenantId, $from, $to]
        );

        $dates = [];
        $cursor = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);

        while ($cursor <= $end) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        $series = ['dates' => [], 'sales' => [], 'purchases' => [], 'expenses' => [], 'profit' => []];

        foreach ($dates as $date) {
            $series['dates'][] = $date;
            $series['sales'][] = round((float) ($sales[$date]['v'] ?? 0));
            $series['profit'][] = round((float) ($sales[$date]['p'] ?? 0));
            $series['purchases'][] = round((float) ($purchases[$date]['v'] ?? 0));
            $series['expenses'][] = round((float) ($expenses[$date]['v'] ?? 0));
        }

        return $series;
    }

    /**
     * @param list<mixed> $params
     * @return array<string, array<string, string>>
     */
    private function groupByDate(string $sql, array $params): array
    {
        $statement = Database::pdo()->prepare($sql);
        $statement->execute($params);
        $rows = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[(string) $row['d']] = $row;
        }

        return $rows;
    }

    /**
     * Monthly totals for the last N Jalali months.
     *
     * @return array{labels:list<string>,sales:list<float>,expenses:list<float>}
     */
    public function monthlySeries(int $tenantId, int $months = 6): array
    {
        $labels = [];
        $sales = [];
        $expenses = [];

        $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran'));
        [$jy, $jm] = \App\Support\Jalali::toJalali((int) $now->format('Y'), (int) $now->format('n'), (int) $now->format('j'));

        for ($i = $months - 1; $i >= 0; $i--) {
            $month = $jm - $i;
            $year = $jy;

            while ($month < 1) {
                $month += 12;
                $year--;
            }

            $start = \App\Support\Jalali::toIso(sprintf('%d/%02d/01', $year, $month));
            $nextMonth = $month + 1;
            $nextYear = $year;

            if ($nextMonth > 12) {
                $nextMonth = 1;
                $nextYear++;
            }

            $endDate = (new \DateTimeImmutable(\App\Support\Jalali::toIso(sprintf('%d/%02d/01', $nextYear, $nextMonth))))
                ->modify('-1 day')->format('Y-m-d');

            $salesRow = $this->salesRange($tenantId, $start, $endDate);
            $expenseRow = Database::pdo()->prepare(
                'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE tenant_id = ? AND expense_date BETWEEN ? AND ?'
            );
            $expenseRow->execute([$tenantId, $start, $endDate]);

            $labels[] = \App\Support\Jalali::monthName($month);
            $sales[] = round((float) $salesRow['total']);
            $expenses[] = round((float) $expenseRow->fetchColumn());
        }

        return ['labels' => $labels, 'sales' => $sales, 'expenses' => $expenses];
    }

    /**
     * Receipts and payments totals in a date range.
     *
     * @return array{in:string,out:string}
     */
    public function paymentTotals(int $tenantId, string $from, string $to): array
    {
        $statement = Database::pdo()->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE 0 END), 0) AS inflow,
                COALESCE(SUM(CASE WHEN direction = 'out' THEN amount ELSE 0 END), 0) AS outflow
               FROM payments
              WHERE tenant_id = ? AND paid_at BETWEEN ? AND ?"
        );
        $statement->execute([$tenantId, $from, $to]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return ['in' => (string) ($row['inflow'] ?? '0'), 'out' => (string) ($row['outflow'] ?? '0')];
    }
}
