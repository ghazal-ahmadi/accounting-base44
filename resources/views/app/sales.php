<?php

/**
 * Sales invoice list with server-side filters.
 *
 * @var array<string, mixed> $user
 */

$params = $_GET;

?>
<div class="page-head">
    <div>
        <h2>فاکتورهای فروش</h2>
        <p>مدیریت فاکتورها، دریافت وجه و سود هر فروش</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline-secondary btn-sm" href="/api/sales/export<?= $params !== [] ? '?' . http_build_query($params) : '' ?>">
            <?= icon('download', 16) ?> خروجی اکسل
        </a>
        <a class="btn btn-primary btn-sm" href="/app/sales/new"><?= icon('plus', 16) ?> فاکتور فروش جدید</a>
    </div>
</div>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-head"><span>تعداد فاکتور</span></div>
        <strong class="stat-value" data-stat="count">—</strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>جمع مبلغ</span></div>
        <strong class="stat-value" data-stat="total">—</strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>سود</span></div>
        <strong class="stat-value tone-positive" data-stat="profit">—</strong>
    </div>
</section>

<section class="section-card">
    <header>
        <div class="filter-bar w-100">
            <input type="search" class="form-control form-control-sm search-field" data-filter="search"
                   placeholder="شماره فاکتور یا نام مشتری…" aria-label="جستجو">
            <input type="text" class="form-control form-control-sm" data-filter="from" data-date-picker placeholder="از تاریخ" aria-label="از تاریخ">
            <input type="text" class="form-control form-control-sm" data-filter="to" data-date-picker placeholder="تا تاریخ" aria-label="تا تاریخ">
            <select class="form-select form-select-sm" data-filter="status" aria-label="وضعیت فاکتور">
                <option value="">همه وضعیت‌ها</option>
                <option value="finalized">نهایی</option>
                <option value="draft">پیش‌نویس</option>
                <option value="cancelled">لغو شده</option>
            </select>
            <select class="form-select form-select-sm" data-filter="payment_status" aria-label="وضعیت پرداخت">
                <option value="">همه پرداخت‌ها</option>
                <option value="paid">تسویه شده</option>
                <option value="partial">پرداخت جزئی</option>
                <option value="unpaid">پرداخت نشده</option>
            </select>
            <select class="form-select form-select-sm" data-filter="sort" aria-label="ترتیب">
                <option value="newest">جدیدترین</option>
                <option value="date_asc">قدیمی‌ترین</option>
                <option value="total_desc">بیشترین مبلغ</option>
                <option value="total_asc">کمترین مبلغ</option>
            </select>
        </div>
    </header>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>شماره</th>
                <th>تاریخ</th>
                <th>مشتری</th>
                <th>اقلام</th>
                <th>مبلغ کل</th>
                <th>پرداخت</th>
                <th>مانده</th>
                <th>سود</th>
                <th>پرداخت</th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody data-rows>
            <tr><td colspan="11"><div class="table-empty">در حال بارگذاری…</div></td></tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between align-items-center gap-2 p-3" data-pagination></div>
</section>

<div class="modal fade" id="payment-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form data-payment-form novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">ثبت دریافت وجه</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <p class="small text-secondary" data-payment-caption></p>
                    <div class="mb-3">
                        <label class="form-label small">مبلغ (تومان)</label>
                        <input type="text" class="form-control form-control-sm" name="amount" inputmode="numeric" required>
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
                        <select class="form-select form-select-sm" name="cash_account_id" data-accounts></select>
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
