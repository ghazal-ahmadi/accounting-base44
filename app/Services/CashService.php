<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Cash and bank account operations.
 */
final class CashService
{
    public function __construct(
        private readonly CashRepository $cash,
        private readonly ActivityRepository $activity
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function saveAccount(int $tenantId, ?int $userId, array $payload, ?int $accountId = null): array
    {
        $name = trim((string) ($payload['name'] ?? ''));

        if ($name === '') {
            throw new HttpException(422, 'نام حساب الزامی است.', ['name' => 'نام حساب الزامی است.']);
        }

        $type = in_array($payload['type'] ?? 'cash', ['cash', 'bank'], true) ? (string) $payload['type'] : 'cash';
        $data = [
            'name' => mb_substr($name, 0, 120),
            'type' => $type,
            'opening_balance' => Money::fromMinor(Money::toMinor($payload['opening_balance'] ?? 0)),
            'account_number' => isset($payload['account_number']) && $payload['account_number'] !== ''
                ? mb_substr((string) $payload['account_number'], 0, 64)
                : null,
            'is_active' => (int) ($payload['is_active'] ?? 1) === 1 ? 1 : 0,
        ];

        if ($accountId === null) {
            $accountId = $this->cash->createAccount($tenantId, $data);
            $this->activity->log($tenantId, $userId, 'create', 'cash_account', $accountId, 'حساب «' . $data['name'] . '» ایجاد شد.');
        } else {
            $this->cash->updateAccount($tenantId, $accountId, $data);
            $this->activity->log($tenantId, $userId, 'update', 'cash_account', $accountId, 'حساب «' . $data['name'] . '» ویرایش شد.');
        }

        return $this->cash->findAccount($tenantId, $accountId) ?? [];
    }

    /**
     * Manual deposit or withdrawal.
     *
     * @param array<string, mixed> $payload
     */
    public function recordManual(int $tenantId, ?int $userId, array $payload): array
    {
        $accountId = (int) ($payload['cash_account_id'] ?? 0);
        $amount = Money::toMinor($payload['amount'] ?? 0);
        $direction = ($payload['direction'] ?? 'in') === 'out' ? 'out' : 'in';

        if ($this->cash->findAccount($tenantId, $accountId) === null) {
            throw new HttpException(422, 'حساب انتخاب شده معتبر نیست.', ['cash_account_id' => 'حساب نامعتبر است.']);
        }

        if ($amount <= 0) {
            throw new HttpException(422, 'مبلغ باید بزرگ‌تر از صفر باشد.', ['amount' => 'مبلغ نامعتبر است.']);
        }

        Database::transaction(function () use ($tenantId, $userId, $accountId, $amount, $direction, $payload): void {
            $this->cash->record([
                'tenant_id' => $tenantId,
                'cash_account_id' => $accountId,
                'direction' => $direction,
                'amount' => Money::fromMinor($amount),
                'occurred_at' => Jalali::toIso($payload['date'] ?? null),
                'source_type' => 'manual',
                'description' => $payload['description'] ?? ($direction === 'in' ? 'واریز دستی' : 'برداشت دستی'),
                'user_id' => $userId,
            ]);

            $this->activity->log($tenantId, $userId, 'create', 'cash_transaction', $accountId, sprintf(
                '%s %s تومان ثبت شد.',
                $direction === 'in' ? 'واریز' : 'برداشت',
                Money::format(Money::fromMinor($amount))
            ));
        });

        return $this->cash->findAccount($tenantId, $accountId) ?? [];
    }

    /**
     * Transfers money between two accounts.
     *
     * @param array<string, mixed> $payload
     */
    public function transfer(int $tenantId, ?int $userId, array $payload): array
    {
        $fromId = (int) ($payload['from_account_id'] ?? 0);
        $toId = (int) ($payload['to_account_id'] ?? 0);
        $amount = Money::toMinor($payload['amount'] ?? 0);

        if ($fromId === $toId) {
            throw new HttpException(422, 'حساب مبدأ و مقصد باید متفاوت باشند.', ['to_account_id' => 'حساب مقصد نامعتبر است.']);
        }

        $from = $this->cash->findAccount($tenantId, $fromId);
        $to = $this->cash->findAccount($tenantId, $toId);

        if ($from === null || $to === null) {
            throw new HttpException(422, 'حساب انتخاب شده معتبر نیست.', ['from_account_id' => 'حساب نامعتبر است.']);
        }

        if ($amount <= 0) {
            throw new HttpException(422, 'مبلغ انتقال باید بزرگ‌تر از صفر باشد.', ['amount' => 'مبلغ نامعتبر است.']);
        }

        Database::transaction(function () use ($tenantId, $userId, $fromId, $toId, $amount, $from, $to, $payload): void {
            $date = Jalali::toIso($payload['date'] ?? null);
            $description = sprintf('انتقال وجه از %s به %s', (string) $from['name'], (string) $to['name']);

            $this->cash->record([
                'tenant_id' => $tenantId,
                'cash_account_id' => $fromId,
                'direction' => 'out',
                'amount' => Money::fromMinor($amount),
                'occurred_at' => $date,
                'source_type' => 'transfer',
                'description' => $description,
                'user_id' => $userId,
            ]);

            $this->cash->record([
                'tenant_id' => $tenantId,
                'cash_account_id' => $toId,
                'direction' => 'in',
                'amount' => Money::fromMinor($amount),
                'occurred_at' => $date,
                'source_type' => 'transfer',
                'description' => $description,
                'user_id' => $userId,
            ]);

            $this->activity->log($tenantId, $userId, 'transfer', 'cash_account', $fromId, sprintf(
                '%s (%s تومان).',
                $description,
                Money::format(Money::fromMinor($amount))
            ));
        });

        return $this->cash->accounts($tenantId);
    }
}
