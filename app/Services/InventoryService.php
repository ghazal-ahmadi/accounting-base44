<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\ProductRepository;
use App\Repositories\SettingsRepository;
use App\Support\Jalali;
use App\Support\Money;

/**
 * The only place where product stock changes.
 *
 * Every change locks the product row, validates the resulting balance and
 * writes an inventory movement, so the ledger and the running balance can
 * never disagree.
 */
final class InventoryService
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly SettingsRepository $settings
    ) {
    }

    /**
     * Applies a signed quantity change and records the movement.
     *
     * @param array<string, mixed> $context type, reference_type, reference_id, user_id, note, unit_cost, occurred_at, cost_price
     * @return array<string, mixed> updated product row
     */
    public function change(int $tenantId, int $productId, string $signedQuantity, string $type, array $context = []): array
    {
        $product = $this->products->lock($tenantId, $productId);
        $delta = (float) $signedQuantity;
        $newStock = (float) $product['stock'] + $delta;
        $allowNegative = (int) ($this->settings->get($tenantId)['allow_negative_stock'] ?? 0) === 1;

        if ($newStock < -0.0005 && !$allowNegative) {
            throw new HttpException(422, sprintf(
                'موجودی «%s» کافی نیست. موجودی فعلی: %s %s.',
                (string) $product['name'],
                Money::formatQuantity((string) $product['stock']),
                (string) $product['unit']
            ), ['items' => 'موجودی یکی از کالاها کافی نیست.']);
        }

        $stock = max(0.0, round($newStock, 3));
        $costPrice = isset($context['cost_price']) ? (string) $context['cost_price'] : (string) $product['cost_price'];

        $this->products->updateStock($tenantId, $productId, number_format($stock, 3, '.', ''), $costPrice);
        $this->products->recordMovement($tenantId, [
            'product_id' => $productId,
            'type' => $type,
            'quantity' => number_format($delta, 3, '.', ''),
            'unit_cost' => $context['unit_cost'] ?? $product['cost_price'],
            'balance_after' => number_format($stock, 3, '.', ''),
            'reference_type' => $context['reference_type'] ?? null,
            'reference_id' => $context['reference_id'] ?? null,
            'user_id' => $context['user_id'] ?? null,
            'note' => $context['note'] ?? null,
            'occurred_at' => $context['occurred_at'] ?? Jalali::today(),
        ]);

        return $product + ['stock' => number_format($stock, 3, '.', ''), 'cost_price' => $costPrice];
    }

    /**
     * Manual stock operation from the product screen.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function adjust(int $tenantId, int $productId, array $payload, ?int $userId): array
    {
        $type = (string) ($payload['type'] ?? 'increase');
        $product = $this->products->lock($tenantId, $productId);
        $current = (float) $product['stock'];
        $quantity = (float) Money::quantity($payload['quantity'] ?? 0);
        $unitCost = Money::toMinor($payload['unit_cost'] ?? 0);

        if (!in_array($type, ['opening', 'increase', 'decrease', 'adjustment'], true)) {
            throw new HttpException(422, 'نوع عملیات انبار نامعتبر است.');
        }

        if ($type !== 'adjustment' && $quantity <= 0) {
            throw new HttpException(422, 'مقدار باید بزرگ‌تر از صفر باشد.', ['quantity' => 'مقدار باید بزرگ‌تر از صفر باشد.']);
        }

        $delta = match ($type) {
            'decrease' => -$quantity,
            'adjustment' => round($quantity - $current, 3),
            default => $quantity,
        };

        $costPrice = (string) $product['cost_price'];

        if ($unitCost > 0 && ($type === 'opening' || $type === 'increase')) {
            $costPrice = Money::fromMinor($unitCost);
        }

        return Database::transaction(function () use ($tenantId, $productId, $delta, $type, $payload, $userId, $costPrice, $unitCost): array {
            return $this->change($tenantId, $productId, number_format($delta, 3, '.', ''), $type, [
                'user_id' => $userId,
                'note' => $payload['note'] ?? null,
                'unit_cost' => Money::fromMinor($unitCost),
                'cost_price' => $costPrice,
                'occurred_at' => Jalali::toIso($payload['date'] ?? null),
            ]);
        });
    }

    /**
     * Recalculates the moving average cost after a purchase line.
     */
    public function weightedAverageCost(string $currentStock, string $currentCost, string $incomingQuantity, string $incomingCost): string
    {
        $stock = (float) $currentStock;
        $incoming = (float) $incomingQuantity;

        if ($stock <= 0 || $incoming <= 0) {
            return $incoming > 0 ? $incomingCost : $currentCost;
        }

        $existingValue = Money::mulQty(Money::toMinor($currentCost), $stock);
        $incomingValue = Money::mulQty(Money::toMinor($incomingCost), $incoming);
        $totalQuantity = $stock + $incoming;

        return Money::fromMinor((int) round(($existingValue + $incomingValue) / $totalQuantity));
    }
}
