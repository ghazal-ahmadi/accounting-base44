<?php

/**
 * Printable sale invoice.
 *
 * @var array<string, mixed> $user
 * @var array<string, mixed> $sale
 * @var array<string, mixed> $settings
 * @var list<array<string, mixed>> $accounts
 */

$statusTone = match ($sale['status']) {
    'finalized' => 'is-success',
    'cancelled' => 'is-danger',
    default => 'is-warning',
};
$statusLabel = match ($sale['status']) {
    'finalized' => 'نهایی',
    'cancelled' => 'لغو شده',
    default => 'پیش‌نویس',
};
$remaining = (float) $sale['total'] - (float) $sale['paid'];

?>
<div class="page-head no-print">
    <div>
        <h2>فاکتور فروش <?= e($sale['number']) ?></h2>
        <p><?= e(jdate($sale['invoice_date'])) ?> · <?= e($sale['customer_name'] ?: 'مشتری متفرقه') ?></p>
    </div>
    <div class="page-actions">
        <a href="/app/sales" class="btn btn-outline-secondary btn-sm">بازگشت</a>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-action="print"><?= icon('print', 16) ?> چاپ</button>
        <?php if ($sale['status'] === 'finalized' && $remaining > 0): ?>
            <button type="button" class="btn btn-primary btn-sm" data-action="pay"><?= icon('wallet', 16) ?> ثبت دریافت</button>
        <?php endif; ?>
        <?php if ($sale['status'] !== 'cancelled'): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" data-action="cancel">لغو فاکتور</button>
        <?php endif; ?>
    </div>
</div>

<article class="invoice-sheet">
    <div class="invoice-head">
        <div>
            <div class="company-name"><?= e($settings['legal_name'] ?? $user['tenant_name']) ?></div>
            <div class="muted"><?= e($settings['address'] ?? '') ?></div>
            <div class="muted">تلفن: <span dir="ltr"><?= e($settings['phone'] ?? '—') ?></span></div>
        </div>
        <div class="text-end">
            <div class="company-name">فاکتور فروش</div>
            <div class="muted">شماره: <?= e($sale['number']) ?></div>
            <div class="muted">تاریخ: <?= e(jdate($sale['invoice_date'])) ?></div>
            <div class="mt-1"><span class="badge-soft <?= $statusTone ?>"><?= e($statusLabel) ?></span></div>
        </div>
    </div>

    <div class="invoice-meta">
        <div><span>خریدار</span><strong><?= e($sale['customer_name'] ?: 'مشتری متفرقه') ?></strong></div>
        <div><span>موبایل</span><strong dir="ltr"><?= e($sale['customer_mobile'] ?? '—') ?></strong></div>
        <div><span>روش پرداخت</span><strong><?= e(match ($sale['payment_method']) {
            'cash' => 'نقدی', 'pos' => 'کارتخوان', 'transfer' => 'انتقال بانکی',
            'cheque' => 'چک', 'credit' => 'نسیه', 'mixed' => 'ترکیبی', default => $sale['payment_method'],
        }) ?></strong></div>
        <div><span>کاربر ثبت‌کننده</span><strong><?= e($sale['user_name'] ?? '—') ?></strong></div>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>#</th>
                <th>کالا</th>
                <th>تعداد</th>
                <th>قیمت واحد</th>
                <th>تخفیف</th>
                <th>جمع</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($sale['items'] as $index => $item): ?>
                <tr>
                    <td class="num"><?= e(fa_number($index + 1)) ?></td>
                    <td><?= e($item['name']) ?></td>
                    <td class="num"><?= e(fa_qty($item['quantity'])) ?></td>
                    <td class="num"><?= e(fa_money($item['unit_price'])) ?></td>
                    <td class="num"><?= e(fa_money($item['discount'])) ?></td>
                    <td class="num"><?= e(fa_money($item['line_total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="invoice-totals">
        <div><span>جمع اقلام</span><strong><?= e(fa_money($sale['subtotal'])) ?></strong></div>
        <div><span>تخفیف اقلام</span><strong><?= e(fa_money($sale['item_discount'])) ?></strong></div>
        <div><span>تخفیف فاکتور</span><strong><?= e(fa_money($sale['invoice_discount'])) ?></strong></div>
        <div><span>مالیات (<?= e(fa_number((int) $sale['tax_rate'])) ?>٪)</span><strong><?= e(fa_money($sale['tax_amount'])) ?></strong></div>
        <div><span>هزینه حمل</span><strong><?= e(fa_money($sale['shipping'])) ?></strong></div>
        <div class="grand"><span>مبلغ نهایی</span><strong><?= e(fa_money($sale['total'])) ?> تومان</strong></div>
        <div><span>پرداخت شده</span><strong><?= e(fa_money($sale['paid'])) ?></strong></div>
        <div><span>مانده</span><strong><?= e(fa_money($remaining)) ?></strong></div>
    </div>

    <?php if (!empty($sale['payments'])): ?>
        <h3 class="h6 mt-4">پرداخت‌های ثبت‌شده</h3>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>تاریخ</th><th>مبلغ</th><th>حساب</th></tr></thead>
                <tbody>
                <?php foreach ($sale['payments'] as $payment): ?>
                    <tr>
                        <td class="num"><?= e(jdate($payment['paid_at'])) ?></td>
                        <td class="num"><?= e(fa_money($payment['amount'])) ?></td>
                        <td><?= e($payment['account_name'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if (!empty($sale['note'])): ?>
        <p class="mt-3 small text-secondary">یادداشت: <?= e($sale['note']) ?></p>
    <?php endif; ?>

    <div class="invoice-foot">
        <div><?= e($settings['invoice_footer'] ?? 'از خرید شما سپاسگزاریم.') ?></div>
        <div class="signature-box">مهر و امضا</div>
    </div>
</article>

<div class="modal fade" id="payment-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form data-payment-form novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">ثبت دریافت وجه</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary">مانده فاکتور: <?= e(fa_money($remaining)) ?> تومان</p>
                    <div class="mb-3">
                        <label class="form-label small">مبلغ (تومان)</label>
                        <input type="text" class="form-control form-control-sm" name="amount" inputmode="numeric"
                               value="<?= e((string) max(0, $remaining)) ?>" required>
                        <div class="invalid-feedback" data-error-for="amount"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">روش پرداخت</label>
                        <select class="form-select form-select-sm" name="method">
                            <option value="cash">نقدی</option>
                            <option value="pos">کارتخوان</option>
                            <option value="transfer">انتقال بانکی</option>
                            <option value="cheque">چک</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small">حساب دریافت‌کننده</label>
                        <select class="form-select form-select-sm" name="cash_account_id">
                            <?php foreach ($accounts as $account): ?>
                                <option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary btn-sm">ثبت پرداخت</button>
                </div>
            </form>
        </div>
    </div>
</div>
