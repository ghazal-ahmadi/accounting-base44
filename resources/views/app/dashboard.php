<?php

/**
 * Financial dashboard: real aggregates from the tenant's own documents.
 *
 * @var array<string, mixed> $user
 * @var array<string, mixed> $cards
 * @var array<string, mixed> $charts
 * @var list<array<string, mixed>> $recent_sales
 * @var list<array<string, mixed>> $recent_purchases
 * @var list<array<string, mixed>> $top_products
 * @var list<array<string, mixed>> $low_stock_items
 * @var list<array<string, mixed>> $receivable_items
 * @var list<array<string, mixed>> $activities
 * @var list<array<string, mixed>> $notifications
 * @var string $period
 */

$shortcuts = [
    ['label' => 'فروش جدید', 'url' => '/app/sales/new', 'icon' => 'receipt'],
    ['label' => 'خرید جدید', 'url' => '/app/purchases/new', 'icon' => 'cart'],
    ['label' => 'کالای جدید', 'url' => '/app/products?new=1', 'icon' => 'package'],
    ['label' => 'مشتری جدید', 'url' => '/app/customers?new=1', 'icon' => 'users'],
    ['label' => 'تأمین‌کننده جدید', 'url' => '/app/suppliers?new=1', 'icon' => 'truck'],
    ['label' => 'هزینه جدید', 'url' => '/app/expenses?new=1', 'icon' => 'money'],
    ['label' => 'دریافت وجه', 'url' => '/app/sales?payment_status=unpaid', 'icon' => 'wallet'],
    ['label' => 'گزارش‌ها', 'url' => '/app/reports', 'icon' => 'chart'],
];

?>
<div class="page-head">
    <div>
        <h2>خوش آمدید، <?= e($user['name']) ?></h2>
        <p>نمای مالی کسب‌وکار شما — <?= e($period) ?></p>
    </div>
    <div class="page-actions">
        <a href="/app/sales/new" class="btn btn-primary btn-sm"><?= icon('plus', 16) ?> فروش جدید</a>
        <a href="/app/purchases/new" class="btn btn-outline-secondary btn-sm"><?= icon('cart', 16) ?> خرید جدید</a>
    </div>
</div>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-head"><span>فروش امروز</span><span class="stat-icon"><?= icon('trend', 16) ?></span></div>
        <strong class="stat-value"><?= e($cards['today_sales']) ?></strong>
        <span class="stat-hint"><?= e(fa_number($cards['today_invoices'])) ?> فاکتور</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>فروش <?= e($period) ?></span><span class="stat-icon"><?= icon('receipt', 16) ?></span></div>
        <strong class="stat-value"><?= e($cards['month_sales']) ?></strong>
        <span class="stat-hint"><?= e(fa_number($cards['month_invoices'])) ?> فاکتور</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>سود ناخالص امروز</span></div>
        <strong class="stat-value tone-positive"><?= e($cards['today_profit']) ?></strong>
        <span class="stat-hint">فروش منهای بهای تمام‌شده</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>سود خالص امروز</span></div>
        <strong class="stat-value tone-positive"><?= e($cards['today_net']) ?></strong>
        <span class="stat-hint">پس از کسر هزینه‌ها</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>سود ناخالص <?= e($period) ?></span></div>
        <strong class="stat-value"><?= e($cards['month_profit']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>سود خالص <?= e($period) ?></span></div>
        <strong class="stat-value"><?= e($cards['month_net']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>خرید امروز</span></div>
        <strong class="stat-value"><?= e($cards['today_purchases']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>خرید <?= e($period) ?></span></div>
        <strong class="stat-value"><?= e($cards['month_purchases']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>هزینه امروز</span></div>
        <strong class="stat-value tone-warning"><?= e($cards['today_expenses']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>هزینه <?= e($period) ?></span></div>
        <strong class="stat-value tone-warning"><?= e($cards['month_expenses']) ?></strong>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>موجودی نقدی</span></div>
        <strong class="stat-value"><?= e($cards['cash']) ?></strong>
        <span class="stat-hint">صندوق و حساب‌های بانکی</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>ارزش موجودی انبار</span></div>
        <strong class="stat-value"><?= e($cards['valuation']) ?></strong>
        <span class="stat-hint"><?= e(fa_number($cards['products'])) ?> کالا</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>مطالبات از مشتریان</span></div>
        <strong class="stat-value"><?= e($cards['receivables']) ?></strong>
        <span class="stat-hint"><?= e(fa_number($cards['receivables_count'])) ?> مشتری بدهکار</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>بدهی به تأمین‌کنندگان</span></div>
        <strong class="stat-value"><?= e($cards['payables']) ?></strong>
        <span class="stat-hint"><?= e(fa_number($cards['payables_count'])) ?> تأمین‌کننده</span>
    </div>
    <div class="stat-card">
        <div class="stat-head"><span>کالاهای کم‌موجود</span></div>
        <strong class="stat-value tone-warning"><?= e(fa_number($cards['low_stock'])) ?></strong>
        <span class="stat-hint">نیازمند تأمین مجدد</span>
    </div>
</section>

<section class="section-card">
    <header>
        <h3>دسترسی سریع</h3>
    </header>
    <div class="section-body">
        <div class="shortcut-grid">
            <?php foreach ($shortcuts as $shortcut): ?>
                <a class="shortcut" href="<?= e($shortcut['url']) ?>">
                    <?= icon($shortcut['icon'], 20) ?>
                    <span><?= e($shortcut['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="grid-2">
    <section class="section-card">
        <header>
            <h3>روند فروش ۳۰ روز اخیر</h3>
            <span class="badge-soft"><?= e($period) ?></span>
        </header>
        <div class="section-body">
            <div class="chart-box" id="chart-daily"></div>
            <div class="chart-legend">
                <span data-series="sales">فروش</span>
                <span data-series="profit">سود</span>
            </div>
        </div>
    </section>

    <section class="section-card">
        <header>
            <h3>مقایسه فروش و هزینه (۶ ماه)</h3>
        </header>
        <div class="section-body">
            <div class="chart-box" id="chart-monthly"></div>
            <div class="chart-legend">
                <span data-series="sales">فروش</span>
                <span data-series="expenses">هزینه</span>
            </div>
        </div>
    </section>
</div>

<div class="grid-2">
    <section class="section-card">
        <header>
            <h3>آخرین فاکتورهای فروش</h3>
            <a href="/app/sales">همه فاکتورها</a>
        </header>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>شماره</th>
                    <th>تاریخ</th>
                    <th>مشتری</th>
                    <th>مبلغ</th>
                    <th>وضعیت</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($recent_sales === []): ?>
                    <tr><td colspan="5"><div class="table-empty"><strong>هنوز فروشی ثبت نشده است</strong>اولین فاکتور فروش را ثبت کنید.</div></td></tr>
                <?php endif; ?>
                <?php foreach ($recent_sales as $sale): ?>
                    <tr>
                        <td><a href="/app/sales/<?= (int) $sale['id'] ?>"><?= e($sale['number']) ?></a></td>
                        <td class="num"><?= e(jdate($sale['invoice_date'])) ?></td>
                        <td><?= e($sale['customer_name'] ?: 'مشتری متفرقه') ?></td>
                        <td class="num"><?= e(fa_money($sale['total'])) ?></td>
                        <td>
                            <?php
                            $saleTone = match ($sale['status']) {
                                'finalized' => 'success',
                                'cancelled' => 'danger',
                                default => 'warning',
                            };
                            $saleLabel = match ($sale['status']) {
                                'finalized' => 'نهایی',
                                'cancelled' => 'لغو شده',
                                default => 'پیش‌نویس',
                            };
                            ?>
                            <span class="badge-soft is-<?= $saleTone ?>"><?= e($saleLabel) ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="section-card">
        <header>
            <h3>آخرین فاکتورهای خرید</h3>
            <a href="/app/purchases">همه خریدها</a>
        </header>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>شماره</th>
                    <th>تاریخ</th>
                    <th>تأمین‌کننده</th>
                    <th>مبلغ</th>
                </tr>
                </thead>
                <tbody>
                <?php if ($recent_purchases === []): ?>
                    <tr><td colspan="4"><div class="table-empty"><strong>هنوز خریدی ثبت نشده است</strong>اولین فاکتور خرید را ثبت کنید.</div></td></tr>
                <?php endif; ?>
                <?php foreach ($recent_purchases as $purchase): ?>
                    <tr>
                        <td><a href="/app/purchases/<?= (int) $purchase['id'] ?>"><?= e($purchase['number']) ?></a></td>
                        <td class="num"><?= e(jdate($purchase['invoice_date'])) ?></td>
                        <td><?= e($purchase['supplier_name'] ?: 'تأمین‌کننده متفرقه') ?></td>
                        <td class="num"><?= e(fa_money($purchase['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="grid-3">
    <section class="section-card">
        <header><h3>پرفروش‌ترین کالاها</h3></header>
        <div class="section-body">
            <?php if ($top_products === []): ?>
                <p class="text-secondary small mb-0">در این بازه فروشی ثبت نشده است.</p>
            <?php endif; ?>
            <?php foreach ($top_products as $product): ?>
                <div class="report-row">
                    <span><?= e($product['name']) ?></span>
                    <strong class="num"><?= e(fa_money($product['revenue'])) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-card">
        <header>
            <h3>کالاهای کم‌موجود</h3>
            <a href="/app/products?low=1">مدیریت</a>
        </header>
        <div class="section-body">
            <?php if ($low_stock_items === []): ?>
                <p class="text-secondary small mb-0">موجودی همه کالاها بالای حد هشدار است.</p>
            <?php endif; ?>
            <?php foreach ($low_stock_items as $item): ?>
                <div class="report-row">
                    <span><?= e($item['name']) ?></span>
                    <span class="badge-soft is-warning"><?= e(fa_qty($item['stock'])) ?> <?= e($item['unit']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-card">
        <header><h3>بیشترین مانده مطالبات</h3></header>
        <div class="section-body">
            <?php if ($receivable_items === []): ?>
                <p class="text-secondary small mb-0">همه مشتریان تسویه هستند.</p>
            <?php endif; ?>
            <?php foreach ($receivable_items as $item): ?>
                <div class="report-row">
                    <span><?= e($item['display_name']) ?></span>
                    <strong class="num tone-warning"><?= e(fa_money($item['balance'])) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<div class="grid-2" id="notifications">
    <section class="section-card">
        <header><h3>هشدارها و اعلان‌ها</h3></header>
        <div class="section-body d-flex flex-column gap-2">
            <?php foreach ($notifications as $notice): ?>
                <a class="notice is-<?= e($notice['tone']) ?> text-decoration-none" href="<?= e($notice['url']) ?>">
                    <span><?= icon($notice['tone'] === 'success' ? 'check' : 'alert', 18) ?></span>
                    <span>
                        <strong class="d-block"><?= e($notice['title']) ?></strong>
                        <?= e($notice['text']) ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="section-card">
        <header>
            <h3>فعالیت‌های اخیر</h3>
            <a href="/app/settings#activity">گزارش کامل</a>
        </header>
        <div class="section-body">
            <?php if ($activities === []): ?>
                <p class="text-secondary small mb-0">فعالیتی ثبت نشده است.</p>
            <?php endif; ?>
            <div class="timeline">
                <?php foreach ($activities as $activity): ?>
                    <div class="timeline-item">
                        <span class="dot" aria-hidden="true"></span>
                        <div>
                            <strong><?= e($activity['description']) ?></strong>
                            <span><?= e($activity['user_name'] ?? 'سیستم') ?> · <?= e(jdate($activity['created_at'])) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
</div>

<script type="application/json" id="dashboard-charts">
    <?= json_encode($charts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
</script>
