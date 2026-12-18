<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Services\ExpenseService;
use App\Support\Csv;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\Paginator;

/**
 * Expense tracking with categories and cash side effects.
 */
final class ExpenseController
{
    public function __construct(
        private readonly ExpenseRepository $expenses,
        private readonly ExpenseService $service,
        private readonly CashRepository $cash
    ) {
    }

    public function page(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $this->expenses->ensureDefaultCategories($tenantId);

        return Response::html(View::render('app/expenses', [
            'title' => 'هزینه‌ها',
            'active' => 'expenses',
            'user' => $request->user,
            'scripts' => ['/assets/js/expenses.js'],
            'categories' => $this->expenses->categories($tenantId),
            'accounts' => $this->cash->accounts($tenantId, true),
        ], 'layouts/app'));
    }

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'from' => $request->input('from') ? Jalali::toIso((string) $request->input('from')) : null,
            'to' => $request->input('to') ? Jalali::toIso((string) $request->input('to')) : null,
            'category_id' => (int) $request->input('category_id', 0),
        ];
        $page = Paginator::page($request->input('page', 1));
        $result = $this->expenses->paginate($tenantId, $filters, $page, Paginator::PER_PAGE);
        $totals = $this->expenses->totals(
            $tenantId,
            $filters['from'] ?: '1970-01-01',
            $filters['to'] ?: '2100-01-01'
        );

        return Response::success('فهرست هزینه‌ها.', [
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'category_id' => $row['category_id'] ? (int) $row['category_id'] : null,
                'category_name' => $row['category_name'] ?? 'بدون دسته',
                'amount' => (string) $row['amount'],
                'amount_label' => Money::format((string) $row['amount']),
                'expense_date' => (string) $row['expense_date'],
                'date_label' => Jalali::format((string) $row['expense_date']),
                'method' => $row['method'],
                'account_name' => $row['account_name'] ?? '—',
                'note' => $row['note'],
            ], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
            'summary' => [
                'total' => Money::format($totals['total']),
                'count' => $totals['count'],
            ],
        ]);
    }

    public function store(Request $request): Response
    {
        $expense = $this->service->save(TenantContext::id(), $request->user['id'] ?? null, $request->body);

        return Response::success('هزینه ثبت شد.', $this->present($expense), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $expense = $this->service->save(
            TenantContext::id(),
            $request->user['id'] ?? null,
            $request->body,
            (int) ($params['id'] ?? 0)
        );

        return Response::success('هزینه به‌روزرسانی شد.', $this->present($expense));
    }

    public function destroy(Request $request, array $params): Response
    {
        $this->service->remove(TenantContext::id(), $request->user['id'] ?? null, (int) ($params['id'] ?? 0));

        return Response::success('هزینه حذف شد.');
    }

    public function categories(Request $request): Response
    {
        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'expenses_count' => (int) ($row['expenses_count'] ?? 0),
        ], $this->expenses->categories(TenantContext::id()));

        return Response::success('دسته‌های هزینه.', ['items' => $items]);
    }

    public function storeCategory(Request $request): Response
    {
        $name = trim((string) $request->input('name', ''));

        if ($name === '') {
            throw new HttpException(422, 'نام دسته الزامی است.', ['name' => 'نام دسته الزامی است.']);
        }

        $id = $this->expenses->createCategory(TenantContext::id(), mb_substr($name, 0, 120));

        return Response::success('دسته هزینه ثبت شد.', ['id' => $id, 'name' => $name], 201);
    }

    public function export(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $filters = [
            'search' => trim((string) $request->input('search', '')),
            'from' => $request->input('from') ? Jalali::toIso((string) $request->input('from')) : null,
            'to' => $request->input('to') ? Jalali::toIso((string) $request->input('to')) : null,
            'category_id' => (int) $request->input('category_id', 0),
        ];
        $result = $this->expenses->paginate($tenantId, $filters, 1, 5000);

        $rows = array_map(static fn (array $row): array => [
            $row['title'],
            $row['category_name'] ?? '',
            (string) $row['amount'],
            Jalali::format((string) $row['expense_date']),
            $row['method'],
            $row['note'] ?? '',
        ], $result['items']);

        return Response::download(Csv::filename('expenses'), Csv::build(
            ['عنوان', 'دسته', 'مبلغ', 'تاریخ', 'روش پرداخت', 'توضیحات'],
            $rows
        ));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'title' => $row['title'] ?? '',
            'category_name' => $row['category_name'] ?? null,
            'amount' => (string) ($row['amount'] ?? '0'),
            'amount_label' => Money::format((string) ($row['amount'] ?? '0')),
            'date_label' => Jalali::format((string) ($row['expense_date'] ?? '')),
        ];
    }
}
