<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\SequenceRepository;
use App\Repositories\SettingsRepository;
use App\Support\DocumentMath;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Purchases: stock intake at weighted average cost, supplier payments and the
 * audit trail.
 */
final class PurchaseService
{
    public function __construct(
        private readonly PurchaseRepository $purchases,
        private readonly SequenceRepository $sequences,
        private readonly ProductRepository $products,
        private readonly InventoryService $inventory,
        private readonly PartyRepository $parties,
        private readonly CashRepository $cash,
        private readonly SettingsRepository $settings,
        private readonly ActivityRepository $activity
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(int $tenantId, ?int $userId, array $payload, ?int $purchaseId = null): array
    {
        $items = $payload['items'] ?? [];

        if (!is_array($items) || $items === []) {
            throw new HttpException(422, 'حداقل یک قلم کالا لازم است.', ['items' => 'حداقل یک قلم کالا لازم است.']);
        }

        $settings = $this->settings->get($tenantId);
        $supplierId = !empty($payload['supplier_id']) ? (int) $payload['supplier_id'] : null;

        if ($supplierId !== null && $this->parties->find($tenantId, 'supplier', $supplierId) === null) {
            throw new HttpException(422, 'تأمین‌کننده انتخاب شده معتبر نیست.', ['supplier_id' => 'تأمین‌کننده معتبر نیست.']);
        }

        $prepared = [];

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $product = $productId > 0 ? $this->products->find($tenantId, $productId) : null;

            if ($product === null) {
                throw new HttpException(422, 'یکی از کالاهای انتخاب شده معتبر نیست.', ['items' => 'کالای نامعتبر در فاکتور.']);
            }

            $quantity = (float) Money::quantity($item['quantity'] ?? 0);

            if ($quantity <= 0) {
                throw new HttpException(422, 'تعداد هر قلم باید بزرگ‌تر از صفر باشد.', ['items' => 'تعداد نامعتبر.']);
            }

            $price = isset($item['unit_price']) && $item['unit_price'] !== ''
                ? Money::toMinor($item['unit_price'])
                : Money::toMinor((string) $product['purchase_price']);

            $prepared[] = [
                'product_id' => $productId,
                'name' => (string) $product['name'],
                'quantity' => number_format($quantity, 3, '.', ''),
                'unit_price' => Money::fromMinor($price),
                'discount' => Money::fromMinor(Money::toMinor($item['discount'] ?? 0)),
            ];
        }

        $math = DocumentMath::lines($prepared);
        $taxRate = (float) ($payload['tax_rate'] ?? 0);
        $totals = DocumentMath::totals(
            $math['subtotal'],
            $math['item_discount'],
            Money::toMinor($payload['invoice_discount'] ?? 0),
            $taxRate,
            Money::toMinor($payload['shipping'] ?? 0)
        );

        $status = ($payload['status'] ?? 'draft') === 'finalized' ? 'finalized' : 'draft';
        $cashAccountId = !empty($payload['cash_account_id']) ? (int) $payload['cash_account_id'] : null;
        $method = (string) ($payload['payment_method'] ?? 'cash');

        $purchaseId = Database::transaction(function () use (
            $tenantId, $userId, $payload, $purchaseId, $math, $totals, $taxRate, $supplierId, $settings, $method
        ): int {
            $invoiceDate = Jalali::toIso($payload['invoice_date'] ?? null);
            $paidInput = Money::toMinor($payload['paid'] ?? 0);
            $paid = max(0, min($paidInput, $totals['total']));

            $data = [
                'supplier_id' => $supplierId,
                'user_id' => $userId,
                'status' => 'draft',
                'invoice_date' => $invoiceDate,
                'subtotal' => Money::fromMinor($math['subtotal']),
                'item_discount' => Money::fromMinor($math['item_discount']),
                'invoice_discount' => Money::fromMinor($totals['invoice_discount']),
                'tax_rate' => number_format($taxRate, 2, '.', ''),
                'tax_amount' => Money::fromMinor($totals['tax']),
                'shipping' => Money::fromMinor(Money::toMinor($payload['shipping'] ?? 0)),
                'total' => Money::fromMinor($totals['total']),
                'paid' => Money::fromMinor($paid),
                'note' => isset($payload['note']) ? mb_substr((string) $payload['note'], 0, 500) : null,
            ];

            if ($purchaseId !== null) {
                $existing = $this->purchases->lock($tenantId, $purchaseId);

                if ($existing['status'] !== 'draft') {
                    throw new HttpException(422, 'فقط پیش‌نویس فاکتور خرید قابل ویرایش است.');
                }

                $number = (string) $existing['number'];
                $this->purchases->update($tenantId, $purchaseId, $data);
                $this->purchases->replaceItems($tenantId, $purchaseId, $this->persistable($math['lines']));
            } else {
                $number = $this->sequences->next($tenantId, 'purchase', 'PR');
                $data['number'] = $number;
                $purchaseId = $this->purchases->create($tenantId, $data);
                $this->purchases->replaceItems($tenantId, $purchaseId, $this->persistable($math['lines']));
            }

            $this->activity->log($tenantId, $userId, 'update', 'purchase', $purchaseId, sprintf(
                'پیش‌نویس فاکتور خرید %s ذخیره شد.',
                $number
            ));

            return $purchaseId;
        });

        if ($status === 'finalized') {
            $this->finalize($tenantId, $userId, $purchaseId, [
                'paid' => $payload['paid'] ?? 0,
                'cash_account_id' => $cashAccountId,
                'payment_method' => $method,
            ]);
        }

        return $this->purchases->find($tenantId, $purchaseId) ?? [];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return list<array<string, mixed>>
     */
    private function persistable(array $lines): array
    {
        return array_map(static fn (array $line): array => [
            'product_id' => $line['product_id'],
            'name' => $line['name'],
            'quantity' => $line['quantity'],
            'unit_price' => $line['unit_price'],
            'discount' => $line['discount'],
            'line_total' => Money::fromMinor($line['line_total_minor']),
        ], $lines);
    }

    /**
     * Adds the purchased quantities to stock using a moving average cost.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function finalize(int $tenantId, ?int $userId, int $purchaseId, array $options = []): array
    {
        Database::transaction(function () use ($tenantId, $userId, $purchaseId, $options): void {
            $purchase = $this->purchases->lock($tenantId, $purchaseId);

            if ($purchase['status'] === 'finalized') {
                return;
            }

            if ($purchase['status'] === 'cancelled') {
                throw new HttpException(422, 'فاکتور لغو شده قابل نهایی‌سازی نیست.');
            }

            foreach ($this->purchases->items($tenantId, $purchaseId) as $item) {
                $productId = (int) ($item['product_id'] ?? 0);

                if ($productId <= 0) {
                    continue;
                }

                $product = $this->products->lock($tenantId, $productId);
                $unitCost = (string) $item['unit_price'];
                $newCost = $this->inventory->weightedAverageCost(
                    (string) $product['stock'],
                    (string) $product['cost_price'],
                    (string) $item['quantity'],
                    $unitCost
                );

                $this->inventory->change($tenantId, $productId, (string) $item['quantity'], 'purchase', [
                    'user_id' => $userId,
                    'reference_type' => 'purchase',
                    'reference_id' => $purchaseId,
                    'note' => 'خرید در فاکتور ' . (string) $purchase['number'],
                    'occurred_at' => (string) $purchase['invoice_date'],
                    'unit_cost' => $unitCost,
                    'cost_price' => $newCost,
                ]);

                $this->products->setPurchasePrice($tenantId, $productId, $unitCost);
            }

            $paid = max(0, min(
                Money::toMinor($options['paid'] ?? $purchase['paid']),
                Money::toMinor((string) $purchase['total'])
            ));

            $statement = Database::pdo()->prepare(
                'UPDATE purchases SET status = ?, finalized_at = NOW(), paid = ? WHERE tenant_id = ? AND id = ?'
            );
            $statement->execute(['finalized', Money::fromMinor($paid), $tenantId, $purchaseId]);

            if ($paid > 0) {
                $this->recordSupplierPayment($tenantId, $userId, $purchase, $paid, $options);
            }

            $this->activity->log($tenantId, $userId, 'finalize', 'purchase', $purchaseId, sprintf(
                'فاکتور خرید %s نهایی شد (%s تومان).',
                (string) $purchase['number'],
                Money::format((string) $purchase['total'])
            ));
        });

        return $this->purchases->find($tenantId, $purchaseId) ?? [];
    }

    /**
     * @param array<string, mixed> $purchase
     * @param array<string, mixed> $options
     */
    private function recordSupplierPayment(int $tenantId, ?int $userId, array $purchase, int $amountMinor, array $options): void
    {
        $cashAccountId = !empty($options['cash_account_id'])
            ? (int) $options['cash_account_id']
            : $this->cash->ensureDefaultAccount($tenantId);

        $statement = Database::pdo()->prepare(
            'INSERT INTO payments
                (tenant_id, direction, party_type, party_id, method, amount, paid_at, cash_account_id,
                 reference_type, reference_id, note, user_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $tenantId,
            'out',
            'supplier',
            $purchase['supplier_id'],
            (string) ($options['payment_method'] ?? 'cash'),
            Money::fromMinor($amountMinor),
            (string) $purchase['invoice_date'],
            $cashAccountId,
            'purchase',
            (int) $purchase['id'],
            'پرداخت فاکتور خرید ' . (string) $purchase['number'],
            $userId,
        ]);

        $this->cash->record([
            'tenant_id' => $tenantId,
            'cash_account_id' => $cashAccountId,
            'direction' => 'out',
            'amount' => Money::fromMinor($amountMinor),
            'occurred_at' => (string) $purchase['invoice_date'],
            'source_type' => 'purchase',
            'source_id' => (int) $purchase['id'],
            'description' => 'پرداخت فاکتور خرید ' . (string) $purchase['number'],
            'user_id' => $userId,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function addPayment(int $tenantId, ?int $userId, int $purchaseId, array $payload): array
    {
        Database::transaction(function () use ($tenantId, $userId, $purchaseId, $payload): void {
            $purchase = $this->purchases->lock($tenantId, $purchaseId);

            if ($purchase['status'] !== 'finalized') {
                throw new HttpException(422, 'فقط برای فاکتور نهایی‌شده می‌توان پرداخت ثبت کرد.');
            }

            $amount = Money::toMinor($payload['amount'] ?? 0);
            $remaining = Money::toMinor((string) $purchase['total']) - Money::toMinor((string) $purchase['paid']);

            if ($amount <= 0) {
                throw new HttpException(422, 'مبلغ پرداخت باید بزرگ‌تر از صفر باشد.', ['amount' => 'مبلغ نامعتبر است.']);
            }

            if ($amount > $remaining) {
                throw new HttpException(422, 'مبلغ پرداخت از مانده فاکتور بیشتر است.', ['amount' => 'مبلغ بیش از مانده است.']);
            }

            $this->purchases->setPaid($tenantId, $purchaseId, Money::fromMinor(Money::toMinor((string) $purchase['paid']) + $amount));
            $this->recordSupplierPayment($tenantId, $userId, $purchase, $amount, [
                'cash_account_id' => $payload['cash_account_id'] ?? null,
                'payment_method' => $payload['method'] ?? 'cash',
            ]);
            $this->activity->log($tenantId, $userId, 'payment', 'purchase', $purchaseId, sprintf(
                'پرداخت %s تومان برای فاکتور %s.',
                Money::format(Money::fromMinor($amount)),
                (string) $purchase['number']
            ));
        });

        return $this->purchases->find($tenantId, $purchaseId) ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(int $tenantId, ?int $userId, int $purchaseId): array
    {
        Database::transaction(function () use ($tenantId, $userId, $purchaseId): void {
            $purchase = $this->purchases->lock($tenantId, $purchaseId);

            if ($purchase['status'] === 'cancelled') {
                return;
            }

            if ($purchase['status'] === 'finalized') {
                foreach ($this->purchases->items($tenantId, $purchaseId) as $item) {
                    $productId = (int) ($item['product_id'] ?? 0);

                    if ($productId <= 0) {
                        continue;
                    }

                    $this->inventory->change($tenantId, $productId, '-' . (string) $item['quantity'], 'purchase_return', [
                        'user_id' => $userId,
                        'reference_type' => 'purchase_cancel',
                        'reference_id' => $purchaseId,
                        'note' => 'برگشت کالای فاکتور خرید ' . (string) $purchase['number'],
                        'occurred_at' => Jalali::today(),
                    ]);
                }

                $paid = Money::toMinor((string) $purchase['paid']);

                if ($paid > 0) {
                    $this->cash->record([
                        'tenant_id' => $tenantId,
                        'cash_account_id' => $this->cash->ensureDefaultAccount($tenantId),
                        'direction' => 'in',
                        'amount' => Money::fromMinor($paid),
                        'occurred_at' => Jalali::today(),
                        'source_type' => 'purchase_cancel',
                        'source_id' => $purchaseId,
                        'description' => 'برگشت وجه فاکتور خرید ' . (string) $purchase['number'],
                        'user_id' => $userId,
                    ]);
                    $this->purchases->setPaid($tenantId, $purchaseId, '0.00');
                }
            }

            $this->purchases->setStatus($tenantId, $purchaseId, 'cancelled');
            $this->activity->log($tenantId, $userId, 'cancel', 'purchase', $purchaseId, sprintf(
                'فاکتور خرید %s لغو شد.',
                (string) $purchase['number']
            ));
        });

        return $this->purchases->find($tenantId, $purchaseId) ?? [];
    }
}
