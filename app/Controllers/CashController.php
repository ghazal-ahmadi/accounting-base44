<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\CashRepository;
use App\Services\CashService;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Cash and bank accounts, their statements and transfers.
 */
final class CashController
{
    public function __construct(
        private readonly CashRepository $cash,
        private readonly CashService $service
    ) {
    }

    public function page(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $this->cash->ensureDefaultAccount($tenantId);

        return Response::html(View::render('app/cash', [
            'title' => 'صندوق و بانک',
            'active' => 'cash',
            'user' => $request->user,
            'scripts' => ['/assets/js/cash.js'],
        ], 'layouts/app'));
    }

    public function accounts(Request $request): Response
    {
        return Response::success('حساب‌ها.', [
            'items' => array_map([$this, 'present'], $this->cash->accounts(TenantContext::id())),
            'total' => Money::format($this->cash->totalBalance(TenantContext::id())),
        ]);
    }

    public function storeAccount(Request $request, array $params = []): Response
    {
        $account = $this->service->saveAccount(
            TenantContext::id(),
            $request->user['id'] ?? null,
            $request->body,
            isset($params['id']) ? (int) $params['id'] : null
        );

        return Response::success('حساب ذخیره شد.', $this->present($account), 201);
    }

    public function transactions(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $accountId = (int) ($params['id'] ?? 0);
        $account = $this->cash->findAccount($tenantId, $accountId);

        if ($account === null) {
            throw new HttpException(404, 'حساب یافت نشد.');
        }

        $from = $request->input('from') ? Jalali::toIso((string) $request->input('from')) : '1970-01-01';
        $to = $request->input('to') ? Jalali::toIso((string) $request->input('to')) : '2100-01-01';

        $items = array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'direction' => $row['direction'],
            'direction_label' => $row['direction'] === 'in' ? 'واریز' : 'برداشت',
            'amount_label' => Money::format((string) $row['amount']),
            'date_label' => Jalali::format((string) $row['occurred_at']),
            'description' => $row['description'] ?? '—',
            'user' => $row['user_name'] ?? '—',
        ], $this->cash->transactions($tenantId, $accountId, $from, $to));

        return Response::success('گردش حساب.', ['items' => $items, 'account' => $this->present($account)]);
    }

    public function transfer(Request $request): Response
    {
        $accounts = $this->service->transfer(TenantContext::id(), $request->user['id'] ?? null, $request->body);

        return Response::success('انتقال وجه انجام شد.', [
            'items' => array_map([$this, 'present'], $accounts),
            'total' => Money::format($this->cash->totalBalance(TenantContext::id())),
        ]);
    }

    public function manual(Request $request): Response
    {
        $account = $this->service->recordManual(TenantContext::id(), $request->user['id'] ?? null, $request->body);

        return Response::success('تراکنش ثبت شد.', $this->present($account), 201);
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

        $balance = (string) ($row['balance'] ?? $row['opening_balance'] ?? '0');

        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => $row['name'] ?? '',
            'type' => $row['type'] ?? 'cash',
            'type_label' => ($row['type'] ?? 'cash') === 'bank' ? 'بانک' : 'صندوق',
            'account_number' => $row['account_number'] ?? null,
            'opening_balance' => (string) ($row['opening_balance'] ?? '0'),
            'opening_balance_label' => Money::format((string) ($row['opening_balance'] ?? '0')),
            'balance' => $balance,
            'balance_label' => Money::format($balance),
            'is_active' => (int) ($row['is_active'] ?? 1),
        ];
    }
}
