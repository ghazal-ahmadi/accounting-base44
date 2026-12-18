<?php

/**
 * Shared customer / supplier page.
 *
 * @var string $partyType
 * @var string $entityLabel
 * @var string $search
 */

$isCustomer = $partyType === 'customer';

?>
<div class="page-head">
    <div>
        <h2><?= e($entityLabel) ?></h2>
        <p><?= $isCustomer ? 'مدیریت مشتریان، مانده حساب و صورت‌حساب' : 'مدیریت تأمین‌کنندگان، بدهی و صورت‌حساب' ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline-secondary btn-sm" href="/api/<?= e($partyType === 'customer' ? 'customers' : 'suppliers') ?>/export<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>">
            <?= icon('download', 16) ?> خروجی اکسل
        </a>
        <button type="button" class="btn btn-primary btn-sm" data-action="new-party">
            <?= icon('plus', 16) ?> <?= e($entityLabel) ?> جدید
        </button>
    </div>
</div>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-head"><span>تعداد <?= e($entityLabel) ?></span></div>
        <strong class="stat-value" data-stat="count">—</strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span><?= $isCustomer ? 'کل مطالبات' : 'کل بدهی‌ها' ?></span></div>
        <strong class="stat-value tone-warning" data-stat="outstanding">—</strong>
        <span class="stat-hint"><?= $isCustomer ? 'مانده بدهی مشتریان' : 'مانده پرداخت‌نشده به تأمین‌کنندگان' ?></span>
    </div>
</section>

<section class="section-card">
    <header>
        <div class="filter-bar w-100">
            <input type="search" class="form-control form-control-sm search-field" data-filter="search"
                   placeholder="جستجو نام یا شماره تماس…" value="<?= e($search) ?>" aria-label="جستجو">
        </div>
    </header>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>نام</th>
                <th>موبایل</th>
                <th>تلفن</th>
                <th><?= $isCustomer ? 'مانده بدهی' : 'مانده بدهی ما' ?></th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody data-rows>
            <tr><td colspan="6"><div class="table-empty">در حال بارگذاری…</div></td></tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between align-items-center gap-2 p-3" data-pagination></div>
</section>

<div class="modal fade" id="party-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form data-party-form novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" data-modal-title></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="row g-3">
                        <?php if ($isCustomer): ?>
                            <div class="col-6">
                                <label class="form-label small">نام</label>
                                <input type="text" class="form-control form-control-sm" name="first_name" required>
                                <div class="invalid-feedback" data-error-for="first_name"></div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">نام خانوادگی</label>
                                <input type="text" class="form-control form-control-sm" name="last_name">
                            </div>
                        <?php else: ?>
                            <div class="col-6">
                                <label class="form-label small">نام تأمین‌کننده</label>
                                <input type="text" class="form-control form-control-sm" name="name" required>
                                <div class="invalid-feedback" data-error-for="name"></div>
                            </div>
                            <div class="col-6">
                                <label class="form-label small">شخص رابط</label>
                                <input type="text" class="form-control form-control-sm" name="contact_name">
                            </div>
                        <?php endif; ?>

                        <div class="col-6">
                            <label class="form-label small">موبایل</label>
                            <input type="text" class="form-control form-control-sm" name="mobile" inputmode="tel" dir="ltr">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">تلفن</label>
                            <input type="text" class="form-control form-control-sm" name="phone" inputmode="tel" dir="ltr">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">ایمیل</label>
                            <input type="text" class="form-control form-control-sm" name="email" dir="ltr">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">کد ملی</label>
                            <input type="text" class="form-control form-control-sm" name="national_id" dir="ltr">
                        </div>
                        <?php if ($isCustomer): ?>
                            <div class="col-6">
                                <label class="form-label small">کد پستی</label>
                                <input type="text" class="form-control form-control-sm" name="postal_code" dir="ltr">
                            </div>
                        <?php endif; ?>
                        <div class="col-6">
                            <label class="form-label small">مانده اولیه (تومان)</label>
                            <input type="text" class="form-control form-control-sm" name="opening_balance" inputmode="numeric" value="0">
                            <div class="invalid-feedback" data-error-for="opening_balance"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small">آدرس</label>
                            <input type="text" class="form-control form-control-sm" name="address">
                        </div>
                        <div class="col-12">
                            <label class="form-label small">یادداشت</label>
                            <input type="text" class="form-control form-control-sm" name="note">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">وضعیت</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary btn-sm">ذخیره</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="statement-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">صورت‌حساب <span data-statement-title></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between mb-3">
                    <span class="text-secondary small">مانده حساب</span>
                    <strong data-statement-balance>—</strong>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>تاریخ</th>
                            <th>سند</th>
                            <th>بدهکار</th>
                            <th>بستانکار</th>
                            <th>مانده</th>
                        </tr>
                        </thead>
                        <tbody data-statement-rows></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
