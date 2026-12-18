<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SequenceRepository;
use App\Repositories\SettingsRepository;
use App\Support\DocumentMath;
use App\Support\Jalali;
use App\Support\Money;

/**
 * Sales business logic: totals, cost of goods sold, stock deduction, receipts
 * and the audit trail. The client only ever supplies quantities and prices.
 */
final class SaleService
{
    public function __construct(
        private readonly SaleRepository $sales,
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
     * Creates a sale (draft or finalized) or updates an existing draft.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(int $tenantId, ?int $userId, array $payload, ?int $saleId = null): array
    {
        $items = $payload['items'] ?? [];

        if (!is_array($items) || $items === []) {
            throw new HttpException(422, 'حداقل یک قلم کالا لازم است.', ['items' => 'حداقل یک قلم کالا لازم است.']);
        }

        $settings = $this->settings->get($tenantId);
        $customerId = !empty($payload['customer_id']) ? (int) $payload['customer_id'] : null;

        if ($customerId !== null && $this->parties->find($tenantId, 'customer', $customerId) === null) {
            throw new HttpException(422, 'مشتری انتخاب شده معتبر نیست.', ['customer_id' => 'مشتری انتخاب شده معتبر نیست.']);
        }

        $prepared = $this->prepareItems($tenantId, $items);
        $math = DocumentMath::lines($prepared['items']);
        $taxRate = (float) ($payload['tax_rate'] ?? $settings['tax_rate'] ?? 0);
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

        $saleId = Database::transaction(function () use (
            $tenantId, $userId, $payload, $saleId, $math, $totals, $taxRate, $status,
            $customerId, $settings, $method
        ): int {
            $invoiceDate = Jalali::toIso($payload['invoice_date'] ?? null);
            $paidInput = Money::toMinor($payload['paid'] ?? 0);
            $paid = max(0, min($paidInput, $totals['total']));

            $data = [
                'customer_id' => $customerId,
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
                'cost_total' => '0.00',
                'profit' => '0.00',
                'payment_method' => $method,
                'note' => isset($payload['note']) ? mb_substr((string) $payload['note'], 0, 500) : null,
            ];

            if ($saleId !== null) {
                $existing = $this->sales->lock($tenantId, $saleId);

                if ($existing['status'] !== 'draft') {
                    throw new HttpException(422, 'فقط پیش‌نویس فاکتور قابل ویرایش است.');
                }

                $number = (string) $existing['number'];
                $this->sales->update($tenantId, $saleId, $data);
                $this->sales->replaceItems($tenantId, $saleId, $this->persistable($math['lines']));
            } else {
                $number = $this->sequences->next($tenantId, 'sale', (string) ($settings['invoice_prefix'] ?: 'SL'));
                $data['number'] = $number;
                $saleId = $this->sales->create($tenantId, $data);
                $this->sales->replaceItems($tenantId, $saleId, $this->persistable($math['lines']));
            }

            $this->activity->log($tenantId, $userId, 'update', 'sale', $saleId, sprintf(
                'پیش‌نویس فاکتور فروش %s ذخیره شد.',
                $number
            ));

            return $saleId;
        });

        if ($status === 'finalized') {
            $this->finalize($tenantId, $userId, $saleId, [
                'paid' => $payload['paid'] ?? 0,
                'cash_account_id' => $cashAccountId,
                'payment_method' => $method,
            ]);
        }

        return $this->sales->find($tenantId, $saleId) ?? [];
    }

    /**
     * Validates item payloads against tenant owned products.
     *
     * @param list<array<string, mixed>> $items
     * @return array{items:list<array<string, mixed>>}
     */
    private function prepareItems(int $tenantId, array $items): array
    {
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
                : Money::toMinor((string) $product['sale_price']);

            $prepared[] = [
                'product_id' => $productId,
                'name' => (string) $product['name'],
                'quantity' => number_format($quantity, 3, '.', ''),
                'unit_price' => Money::fromMinor($price),
                'discount' => Money::fromMinor(Money::toMinor($item['discount'] ?? 0)),
                'unit_cost' => (string) $product['cost_price'],
            ];
        }

        return ['items' => $prepared];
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
            'unit_cost' => $line['unit_cost'],
            'line_cost' => '0.00',
        ], $lines);
    }

    /**
     * Finalizes a draft: deducts stock, stores the cost basis and records the
     * initial receipt.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function finalize(int $tenantId, ?int $userId, int $saleId, array $options = []): array
    {
        Database::transaction(function () use ($tenantId, $userId, $saleId, $options): void {
            $sale = $this->sales->lock($tenantId, $saleId);

            if ($sale['status'] === 'finalized') {
                return;
            }

            if ($sale['status'] === 'cancelled') {
                throw new HttpException(422, 'فاکتور لغو شده قابل نهایی‌سازی نیست.');
            }

            $items = $this->sales->items($tenantId, $saleId);
            $costTotal = 0;

            foreach ($items as $item) {
                $productId = (int) ($item['product_id'] ?? 0);

                if ($productId <= 0) {
                    continue;
                }

                $updated = $this->inventory->change($tenantId, $productId, '-' . (string) $item['quantity'], 'sale', [
                    'user_id' => $userId,
                    'reference_type' => 'sale',
                    'reference_id' => $saleId,
                    'note' => 'فروش در فاکتور ' . (string) $sale['number'],
                    'occurred_at' => (string) $sale['invoice_date'],
                ]);

                $lineCost = Money::mulQty(Money::toMinor((string) $updated['cost_price']), (string) $item['quantity']);
                $costTotal += $lineCost;

                $update = Database::pdo()->prepare(
                    'UPDATE sale_items SET unit_cost = ?, line_cost = ? WHERE tenant_id = ? AND id = ?'
                );
                $update->execute([
                    (string) $updated['cost_price'],
                    Money::fromMinor($lineCost),
                    $tenantId,
                    (int) $item['id'],
                ]);
            }

            $netRevenue = Money::toMinor((string) $sale['subtotal'])
                - Money::toMinor((string) $sale['item_discount'])
                - Money::toMinor((string) $sale['invoice_discount']);
            $profit = $netRevenue - $costTotal;
            $paid = max(0, min(Money::toMinor($options['paid'] ?? $sale['paid']), Money::toMinor((string) $sale['total'])));

            $statement = Database::pdo()->prepare(
                'UPDATE sales SET status = ?, finalized_at = NOW(), cost_total = ?, profit = ?, paid = ?
                  WHERE tenant_id = ? AND id = ?'
            );
            $statement->execute([
                'finalized',
                Money::fromMinor($costTotal),
                Money::fromMinor($profit),
                Money::fromMinor($paid),
                $tenantId,
                $saleId,
            ]);

            if ($paid > 0) {
                $this->recordReceipt($tenantId, $userId, $sale, $paid, $options);
            }

            $this->activity->log($tenantId, $userId, 'finalize', 'sale', $saleId, sprintf(
                'فاکتور فروش %s نهایی شد (%s تومان).',
                (string) $sale['number'],
                Money::format(Money::fromMinor(Money::toMinor((string) $sale['total'])))
            ));
        });

        return $this->sales->find($tenantId, $saleId) ?? [];
    }

    /**
     * @param array<string, mixed> $sale
     * @param array<string, mixed> $options
     */
    private function recordReceipt(int $tenantId, ?int $userId, array $sale, int $amountMinor, array $options): void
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
            'in',
            'customer',
            $sale['customer_id'],
            (string) ($options['payment_method'] ?? 'cash'),
            Money::fromMinor($amountMinor),
            (string) $sale['invoice_date'],
            $cashAccountId,
            'sale',
            (int) $sale['id'],
            'دریافت وجه فاکتور ' . (string) $sale['number'],
            $userId,
        ]);

        $this->cash->record([
            'tenant_id' => $tenantId,
            'cash_account_id' => $cashAccountId,
            'direction' => 'in',
            'amount' => Money::fromMinor($amountMinor),
            'occurred_at' => (string) $sale['invoice_date'],
            'source_type' => 'sale',
            'source_id' => (int) $sale['id'],
            'description' => 'دریافت وجه فاکتور ' . (string) $sale['number'],
            'user_id' => $userId,
        ]);
    }

    /**
     * Adds a receipt to an existing finalized sale.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function addPayment(int $tenantId, ?int $userId, int $saleId, array $payload): array
    {
        Database::transaction(function () use ($tenantId, $userId, $saleId, $payload): void {
            $sale = $this->sales->lock($tenantId, $saleId);

            if ($sale['status'] !== 'finalized') {
                throw new HttpException(422, 'فقط برای فاکتور نهایی‌شده می‌توان پرداخت ثبت کرد.');
            }

            $amount = Money::toMinor($payload['amount'] ?? 0);
            $remaining = Money::toMinor((string) $sale['total']) - Money::toMinor((string) $sale['paid']);

            if ($amount <= 0) {
                throw new HttpException(422, 'مبلغ پرداخت باید بزرگ‌تر از صفر باشد.', ['amount' => 'مبلغ نامعتبر است.']);
            }

            if ($amount > $remaining) {
                throw new HttpException(422, 'مبلغ پرداخت از مانده فاکتور بیشتر است.', ['amount' => 'مبلغ بیش از مانده است.']);
            }

            $this->sales->setPaid($tenantId, $saleId, Money::fromMinor(Money::toMinor((string) $sale['paid']) + $amount));
            $this->recordReceipt($tenantId, $userId, $sale, $amount, [
                'cash_account_id' => $payload['cash_account_id'] ?? null,
                'payment_method' => $payload['method'] ?? 'cash',
            ]);
            $this->activity->log($tenantId, $userId, 'payment', 'sale', $saleId, sprintf(
                'دریافت %s تومان برای فاکتور %s.',
                Money::format(Money::fromMinor($amount)),
                (string) $sale['number']
            ));
        });

        return $this->sales->find($tenantId, $saleId) ?? [];
    }

    /**
     * Cancels a sale. Finalized documents keep their history; stock is
     * returned and any receipt is reversed.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $tenantId, ?int $userId, int $saleId): array
    {
        Database::transaction(function () use ($tenantId, $userId, $saleId): void {
            $sale = $this->sales->lock($tenantId, $saleId);

            if ($sale['status'] === 'cancelled') {
                return;
            }

            if ($sale['status'] === 'finalized') {
                foreach ($this->sales->items($tenantId, $saleId) as $item) {
                    $productId = (int) ($item['product_id'] ?? 0);

                    if ($productId <= 0) {
                        continue;
                    }

                    $this->inventory->change($tenantId, $productId, (string) $item['quantity'], 'sale_return', [
                        'user_id' => $userId,
                        'reference_type' => 'sale_cancel',
                        'reference_id' => $saleId,
                        'note' => 'برگشت کالای فاکتور ' . (string) $sale['number'],
                        'occurred_at' => Jalali::today(),
                    ]);
                }

                $paid = Money::toMinor((string) $sale['paid']);

                if ($paid > 0) {
                    $accountId = $this->cash->ensureDefaultAccount($tenantId);
                    $this->cash->record([
                        'tenant_id' => $tenantId,
                        'cash_account_id' => $accountId,
                        'direction' => 'out',
                        'amount' => Money::fromMinor($paid),
                        'occurred_at' => Jalali::today(),
                        'source_type' => 'sale_cancel',
                        'source_id' => $saleId,
                        'description' => 'برگشت وجه فاکتور ' . (string) $sale['number'],
                        'user_id' => $userId,
                    ]);
                    $this->sales->setPaid($tenantId, $saleId, '0.00');
                }
            }

            $this->sales->setStatus($tenantId, $saleId, 'cancelled');
            $this->activity->log($tenantId, $userId, 'cancel', 'sale', $saleId, sprintf(
                'فاکتور فروش %s لغو شد.',
                (string) $sale['number']
            ));
        });

        return $this->sales->find($tenantId, $saleId) ?? [];
    }
}
