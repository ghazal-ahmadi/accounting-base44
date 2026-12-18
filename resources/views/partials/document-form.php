<?php

/**
 * Shared sale / purchase invoice form.
 *
 * @var string $docType sale|purchase
 * @var list<array<string, mixed>> $parties
 * @var list<array<string, mixed>> $accounts
 * @var string $defaultTaxRate
 * @var string $today
 * @var int|null $editId
 */

$isSale = $docType === 'sale';
$title = $isSale ? 'فاکتور فروش' : 'فاکتور خرید';
$partyLabel = $isSale ? 'مشتری' : 'تأمین‌کننده';
$priceLabel = $isSale ? 'قیمت فروش' : 'قیمت خرید';
$priceField = $isSale ? 'sale_price' : 'purchase_price';
$endpoint = $isSale ? '/api/sales' : '/api/purchases';
$backUrl = $isSale ? '/app/sales' : '/app/purchases';

?>
<div class="page-head">
    <div>
        <h2><?= $editId ? 'ویرایش پیش‌نویس ' : '' ?><?= e($title) ?></h2>
        <p>اقلام را اضافه کنید؛ مبالغ و سود به‌صورت سرور محاسبه می‌شود.</p>
    </div>
    <div class="page-actions">
        <a href="<?= e($backUrl) ?>" class="btn btn-outline-secondary btn-sm">بازگشت به فهرست</a>
    </div>
</div>

<form data-document-form data-doc-type="<?= e($docType) ?>" data-endpoint="<?= e($endpoint) ?>"
      data-edit-id="<?= (int) ($editId ?? 0) ?>" data-price-field="<?= e($priceField) ?>" novalidate>
    <section class="section-card">
        <header><h3>اطلاعات فاکتور</h3></header>
        <div class="section-body">
            <div class="row g-3">
                <div class="col-12 col-md-3">
                    <label class="form-label small">شماره فاکتور</label>
                    <input type="text" class="form-control form-control-sm" name="number" value="<?= $editId ? '' : 'خودکار' ?>" readonly>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small">تاریخ فاکتور</label>
                    <input type="text" class="form-control form-control-sm" name="invoice_date" data-date-picker value="<?= e($today) ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small"><?= e($partyLabel) ?></label>
                    <select class="form-select form-select-sm" name="party_id">
                        <option value=""><?= e($partyLabel) ?> متفرقه</option>
                        <?php foreach ($parties as $party): ?>
                            <option value="<?= (int) $party['id'] ?>">
                                <?= e($party['display_name'] ?? $party['name'] ?? '') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        <a href="<?= $isSale ? '/app/customers' : '/app/suppliers' ?>?new=1">افزودن <?= e($partyLabel) ?> جدید</a>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small">روش پرداخت</label>
                    <select class="form-select form-select-sm" name="payment_method">
                        <option value="cash">نقدی</option>
                        <option value="pos">کارتخوان</option>
                        <option value="transfer">انتقال بانکی</option>
                        <option value="cheque">چک</option>
                        <option value="credit">نسیه</option>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small">حساب <?= $isSale ? 'دریافت' : 'پرداخت' ?></label>
                    <select class="form-select form-select-sm" name="cash_account_id">
                        <?php foreach ($accounts as $account): ?>
                            <option value="<?= (int) $account['id'] ?>"><?= e($account['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-8">
                    <label class="form-label small">یادداشت</label>
                    <input type="text" class="form-control form-control-sm" name="note">
                </div>
            </div>
        </div>
    </section>

    <section class="section-card">
        <header>
            <h3>اقلام فاکتور</h3>
            <div class="position-relative" style="max-width: 320px; width: 100%;">
                <input type="search" class="form-control form-control-sm" placeholder="جستجو کالا و افزودن…"
                       data-product-search autocomplete="off" aria-label="جستجوی کالا">
                <div class="product-suggest d-none" data-product-suggest></div>
            </div>
        </header>

        <div class="table-wrap">
            <table class="line-items">
                <thead>
                <tr>
                    <th>کالا</th>
                    <th class="col-qty">تعداد</th>
                    <th class="col-price"><?= e($priceLabel) ?></th>
                    <th class="col-discount">تخفیف</th>
                    <th class="col-total">جمع</th>
                    <th></th>
                </tr>
                </thead>
                <tbody data-items>
                <tr data-empty-row><td colspan="6"><div class="table-empty"><strong>کالایی اضافه نشده است</strong>از کادر جستجو کالا را پیدا و اضافه کنید.</div></td></tr>
                </tbody>
            </table>
        </div>

        <div class="section-body">
            <div class="totals-box">
                <div class="row-line"><span>جمع اقلام</span><strong data-total="subtotal">۰</strong></div>
                <div class="row-line"><span>تخفیف اقلام</span><strong data-total="item_discount">۰</strong></div>
                <div class="row-line">
                    <span>تخفیف فاکتور</span>
                    <input type="text" class="form-control form-control-sm" style="max-width:120px" name="invoice_discount" inputmode="numeric" value="0">
                </div>
                <div class="row-line">
                    <span>مالیات (٪)</span>
                    <input type="text" class="form-control form-control-sm" style="max-width:120px" name="tax_rate" inputmode="decimal" value="<?= e($defaultTaxRate ?? '0') ?>">
                </div>
                <div class="row-line">
                    <span>هزینه حمل</span>
                    <input type="text" class="form-control form-control-sm" style="max-width:120px" name="shipping" inputmode="numeric" value="0">
                </div>
                <div class="row-line grand"><span>مبلغ نهایی</span><strong data-total="grand">۰</strong></div>
                <div class="row-line">
                    <span><?= $isSale ? 'دریافت شده' : 'پرداخت شده' ?></span>
                    <input type="text" class="form-control form-control-sm" style="max-width:120px" name="paid" inputmode="numeric" value="0">
                </div>
                <div class="row-line"><span>مانده</span><strong data-total="remaining">۰</strong></div>
            </div>
        </div>
    </section>

    <div class="d-flex justify-content-end gap-2 flex-wrap">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-action="save-draft">ذخیره پیش‌نویس</button>
        <button type="submit" class="btn btn-primary btn-sm">ثبت و نهایی‌سازی</button>
    </div>
</form>
