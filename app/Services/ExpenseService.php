<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Expense entry with its cash side effect kept in sync.
 */
final class ExpenseService
{
    public function __construct(
        private readonly ExpenseRepository $expenses,
        private readonly CashRepository $cash,
        private readonly ActivityRepository $activity
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(int $tenantId, ?int $userId, array $payload, ?int $expenseId = null): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $amount = Money::toMinor($payload['amount'] ?? 0);

        if ($title === '') {
            throw new HttpException(422, 'عنوان هزینه الزامی است.', ['title' => 'عنوان هزینه الزامی است.']);
        }

        if ($amount <= 0) {
            throw new HttpException(422, 'مبلغ هزینه باید بزرگ‌تر از صفر باشد.', ['amount' => 'مبلغ نامعتبر است.']);
        }

        $categoryId = !empty($payload['category_id']) ? (int) $payload['category_id'] : null;
        $method = (string) ($payload['method'] ?? 'cash');
        $accountId = !empty($payload['cash_account_id']) ? (int) $payload['cash_account_id'] : null;

        if ($accountId === null && $method !== 'credit') {
            $accountId = $this->cash->ensureDefaultAccount($tenantId);
        }

        $data = [
            'title' => mb_substr($title, 0, 190),
            'category_id' => $categoryId,
            'amount' => Money::fromMinor($amount),
            'expense_date' => Jalali::toIso($payload['date'] ?? null),
            'method' => $method,
            'cash_account_id' => $accountId,
            'note' => isset($payload['note']) ? mb_substr((string) $payload['note'], 0, 255) : null,
            'attachment_path' => $payload['attachment_path'] ?? null,
            'user_id' => $userId,
        ];

        return Database::transaction(function () use ($tenantId, $userId, $expenseId, $data, $accountId, $amount): array {
            if ($expenseId !== null) {
                $existing = $this->expenses->find($tenantId, $expenseId);

                if ($existing === null) {
                    throw new HttpException(404, 'هزینه یافت نشد.');
                }

                $this->expenses->update($tenantId, $expenseId, $data);
                $delete = Database::pdo()->prepare(
                    "DELETE FROM cash_transactions WHERE tenant_id = ? AND source_type = 'expense' AND source_id = ?"
                );
                $delete->execute([$tenantId, $expenseId]);
                $action = 'update';
            } else {
                $expenseId = $this->expenses->create($tenantId, $data);
                $action = 'create';
            }

            if ($accountId !== null) {
                $this->cash->record([
                    'tenant_id' => $tenantId,
                    'cash_account_id' => $accountId,
                    'direction' => 'out',
                    'amount' => Money::fromMinor($amount),
                    'occurred_at' => $data['expense_date'],
                    'source_type' => 'expense',
                    'source_id' => $expenseId,
                    'description' => 'هزینه: ' . $data['title'],
                    'user_id' => $userId,
                ]);
            }

            $this->activity->log($tenantId, $userId, $action, 'expense', $expenseId, sprintf(
                'هزینه «%s» به مبلغ %s تومان ثبت شد.',
                $data['title'],
                Money::format(Money::fromMinor($amount))
            ));

            return $this->expenses->find($tenantId, $expenseId) ?? [];
        });
    }

    public function remove(int $tenantId, ?int $userId, int $expenseId): void
    {
        Database::transaction(function () use ($tenantId, $userId, $expenseId): void {
            $expense = $this->expenses->find($tenantId, $expenseId);

            if ($expense === null) {
                throw new HttpException(404, 'هزینه یافت نشد.');
            }

            $delete = Database::pdo()->prepare(
                "DELETE FROM cash_transactions WHERE tenant_id = ? AND source_type = 'expense' AND source_id = ?"
            );
            $delete->execute([$tenantId, $expenseId]);

            $this->expenses->remove($tenantId, $expenseId);
            $this->activity->log($tenantId, $userId, 'delete', 'expense', $expenseId, sprintf(
                'هزینه «%s» حذف شد.',
                (string) $expense['title']
            ));
        });
    }
}
