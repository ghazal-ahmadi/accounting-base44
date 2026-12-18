<?php

/**
 * Product list with server-side filtering and modal CRUD.
 *
 * @var array<string, mixed> $user
 * @var list<array<string, mixed>> $categories
 */

$search = (string) ($_GET['search'] ?? '');
$low = (string) ($_GET['low'] ?? '') === '1';

?>
<div class="page-head">
    <div>
        <h2>کالاها و انبار</h2>
        <p>مدیریت کالاها، قیمت‌ها و موجودی انبار</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-action="open-categories">
            <?= icon('box', 16) ?> دسته‌بندی‌ها
        </button>
        <a class="btn btn-outline-secondary btn-sm" href="/api/products/export<?= $search !== '' ? '?search=' . urlencode($search) : '' ?>">
            <?= icon('download', 16) ?> خروجی اکسل
        </a>
        <button type="button" class="btn btn-primary btn-sm" data-action="new-product">
            <?= icon('plus', 16) ?> کالای جدید
        </button>
    </div>
</div>

<section class="stat-grid" id="product-stats">
    <div class="stat-card">
        <div class="stat-head"><span>تعداد کالا</span></div>
        <strong class="stat-value" data-stat="count">—</strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>ارزش موجودی</span></div>
        <strong class="stat-value" data-stat="valuation">—</strong>
        <span class="stat-hint">بر پایه بهای میانگین</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>کالاهای کم‌موجود</span></div>
        <strong class="stat-value tone-warning" data-stat="low">—</strong>
    </div>
</section>

<section class="section-card">
    <header>
        <div class="filter-bar w-100">
            <input type="search" class="form-control form-control-sm search-field" placeholder="جستجو نام، کد، بارکد…"
                   value="<?= e($search) ?>" data-filter="search" aria-label="جستجوی کالا">
            <select class="form-select form-select-sm" data-filter="category_id" aria-label="دسته‌بندی">
                <option value="">همه دسته‌ها</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" data-filter="status" aria-label="وضعیت">
                <option value="">همه وضعیت‌ها</option>
                <option value="active">فعال</option>
                <option value="inactive">غیرفعال</option>
            </select>
            <select class="form-select form-select-sm" data-filter="sort" aria-label="ترتیب">
                <option value="newest">جدیدترین</option>
                <option value="name">نام (الفبا)</option>
                <option value="stock">کم‌ترین موجودی</option>
                <option value="stock_desc">بیشترین موجودی</option>
                <option value="price">گران‌ترین</option>
            </select>
            <label class="form-check form-check-inline mb-0 small">
                <input class="form-check-input" type="checkbox" data-filter="low" <?= $low ? 'checked' : '' ?>>
                فقط کم‌موجودها
            </label>
        </div>
    </header>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>کالا</th>
                <th>دسته</th>
                <th>قیمت خرید</th>
                <th>قیمت فروش</th>
                <th>موجودی</th>
                <th>ارزش موجودی</th>
                <th>وضعیت</th>
                <th></th>
            </tr>
            </thead>
            <tbody data-rows>
            <tr><td colspan="8"><div class="table-empty">در حال بارگذاری…</div></td></tr>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between align-items-center gap-2 p-3" data-pagination></div>
</section>

<!-- Product form -->
<div class="modal fade" id="product-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form data-product-form novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" data-modal-title>کالای جدید</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="row g-3">
                        <div class="col-12 col-md-8">
                            <label class="form-label small">نام کالا</label>
                            <input type="text" class="form-control form-control-sm" name="name" required>
                            <div class="invalid-feedback" data-error-for="name"></div>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small">دسته‌بندی</label>
                            <select class="form-select form-select-sm" name="category_id">
                                <option value="">بدون دسته</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small">کد کالا</label>
                            <input type="text" class="form-control form-control-sm" name="code">
                            <div class="invalid-feedback" data-error-for="code"></div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small">SKU</label>
                            <input type="text" class="form-control form-control-sm" name="sku">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small">بارکد</label>
                            <input type="text" class="form-control form-control-sm" name="barcode">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">واحد</label>
                            <input type="text" class="form-control form-control-sm" name="unit" value="عدد">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">قیمت خرید (تومان)</label>
                            <input type="text" class="form-control form-control-sm" name="purchase_price" inputmode="numeric" value="0">
                            <div class="invalid-feedback" data-error-for="purchase_price"></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">قیمت فروش (تومان)</label>
                            <input type="text" class="form-control form-control-sm" name="sale_price" inputmode="numeric" value="0">
                            <div class="invalid-feedback" data-error-for="sale_price"></div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">موجودی اولیه</label>
                            <input type="text" class="form-control form-control-sm" name="stock" inputmode="numeric" value="0">
                            <div class="form-text">فقط هنگام ایجاد کالا اعمال می‌شود.</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">حداقل موجودی</label>
                            <input type="text" class="form-control form-control-sm" name="min_stock" inputmode="numeric" value="0">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">حداکثر موجودی</label>
                            <input type="text" class="form-control form-control-sm" name="max_stock" inputmode="numeric" value="0">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">وضعیت</label>
                            <select class="form-select form-select-sm" name="status">
                                <option value="active">فعال</option>
                                <option value="inactive">غیرفعال</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label small">توضیحات</label>
                            <textarea class="form-control form-control-sm" name="description" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary btn-sm">ذخیره کالا</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Stock adjustment -->
<div class="modal fade" id="stock-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form data-stock-form novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">اصلاح موجودی</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <p class="small text-secondary" data-stock-caption></p>
                    <div class="mb-3">
                        <label class="form-label small">نوع عملیات</label>
                        <select class="form-select form-select-sm" name="type">
                            <option value="increase">افزایش موجودی</option>
                            <option value="decrease">کاهش موجودی</option>
                            <option value="adjustment">ثبت موجودی واقعی</option>
                            <option value="opening">موجودی اولیه</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">مقدار</label>
                        <input type="text" class="form-control form-control-sm" name="quantity" inputmode="numeric" required>
                        <div class="invalid-feedback" data-error-for="quantity"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">بهای واحد (اختیاری)</label>
                        <input type="text" class="form-control form-control-sm" name="unit_cost" inputmode="numeric" placeholder="تومان">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">تاریخ</label>
                        <input type="text" class="form-control form-control-sm" name="date" data-date-picker>
                    </div>
                    <div>
                        <label class="form-label small">توضیح</label>
                        <input type="text" class="form-control form-control-sm" name="note">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">انصراف</button>
                    <button type="submit" class="btn btn-primary btn-sm">ثبت گردش</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Stock history -->
<div class="modal fade" id="movements-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">گردش انبار <span data-movements-title></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>تاریخ</th>
                            <th>نوع</th>
                            <th>مقدار</th>
                            <th>موجودی پس از</th>
                            <th>بهای واحد</th>
                            <th>کاربر</th>
                        </tr>
                        </thead>
                        <tbody data-movements-rows></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Categories -->
<div class="modal fade" id="categories-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">دسته‌بندی کالاها</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="بستن"></button>
            </div>
            <div class="modal-body">
                <form class="d-flex gap-2 mb-3" data-category-form>
                    <input type="text" class="form-control form-control-sm" name="name" placeholder="نام دسته جدید" required>
                    <button type="submit" class="btn btn-primary btn-sm">افزودن</button>
                </form>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead><tr><th>نام</th><th>تعداد کالا</th></tr></thead>
                        <tbody data-categories-rows></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
