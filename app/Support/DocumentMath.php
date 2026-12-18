<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Line and document arithmetic shared by sales and purchases.
 *
 * Everything works on integer minor units; the caller converts the result to
 * decimal strings for storage.
 */
final class DocumentMath
{
    /**
     * @param list<array<string, mixed>> $items
     * @return array{lines:list<array<string,mixed>>,subtotal:int,item_discount:int}
     */
    public static function lines(array $items): array
    {
        $lines = [];
        $subtotal = 0;
        $itemDiscount = 0;

        foreach ($items as $item) {
            $quantity = Money::quantity($item['quantity'] ?? 0);
            $price = Money::toMinor($item['unit_price'] ?? 0);
            $discount = Money::toMinor($item['discount'] ?? 0);
            $gross = Money::mulQty($price, $quantity);

            if ($discount > $gross) {
                $discount = $gross;
            }

            $lineTotal = $gross - $discount;
            $subtotal += $gross;
            $itemDiscount += $discount;

            $lines[] = $item + [
                'quantity' => $quantity,
                'price_minor' => $price,
                'discount_minor' => $discount,
                'line_total_minor' => $lineTotal,
            ];
        }

        return ['lines' => $lines, 'subtotal' => $subtotal, 'item_discount' => $itemDiscount];
    }

    /**
     * @return array{invoice_discount:int,taxable:int,tax:int,total:int}
     */
    public static function totals(int $subtotal, int $itemDiscount, int $invoiceDiscount, float $taxRate, int $shipping): array
    {
        $net = $subtotal - $itemDiscount;

        if ($invoiceDiscount > $net) {
            $invoiceDiscount = max(0, $net);
        }

        $taxable = $net - $invoiceDiscount;
        $tax = Money::percent($taxable, $taxRate);

        return [
            'invoice_discount' => $invoiceDiscount,
            'taxable' => $taxable,
            'tax' => $tax,
            'total' => $taxable + $tax + $shipping,
        ];
    }
}
