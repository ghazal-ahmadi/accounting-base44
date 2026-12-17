<?php

/**
 * Application shell: sidebar, topbar and dashboard content.
 *
 * @var array<string, mixed> $user
 * @var int|null $usersCount
 */

$roleLabels = [
    'owner' => 'مالک کسب‌وکار',
    'admin' => 'مدیر',
    'accountant' => 'حسابدار',
    'viewer' => 'مشاهده‌گر',
];

$roleLabel = $roleLabels[$user['role']] ?? (string) $user['role'];
$currencyLabel = $user['currency_code'] === 'TOMAN' ? 'تومان' : (string) $user['currency_code'];

?>
<div class="app-shell">
    <aside class="app-sidebar">
        <div class="sidebar-brand">
            <span class="brand-mark" aria-hidden="true">ح</span>
            <div class="sidebar-brand-text">
                <strong title="<?= e($user['tenant_name']) ?>"><?= e($user['tenant_name']) ?></strong>
                <span>سامانه حسابداری</span>
            </div>
        </div>

        <nav class="sidebar-nav" aria-label="منوی اصلی">
            <a href="/app" class="nav-item active" aria-current="page">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="9" rx="1.5"></rect>
                    <rect x="14" y="3" width="7" height="5" rx="1.5"></rect>
                    <rect x="14" y="12" width="7" height="9" rx="1.5"></rect>
                    <rect x="3" y="16" width="7" height="5" rx="1.5"></rect>
                </svg>
                داشبورد
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <span class="user-avatar" aria-hidden="true"><?= e(mb_substr((string) $user['name'], 0, 1)) ?></span>
                <div>
                    <strong><?= e($user['name']) ?></strong>
                    <span><?= e($roleLabel) ?></span>
                </div>
            </div>
            <button type="button" class="btn btn-outline-light btn-sm w-100" data-action="logout">خروج از حساب</button>
            <p class="logout-error text-warning small mb-0 d-none" data-logout-error role="alert"></p>
        </div>
    </aside>

    <div class="app-main">
        <header class="app-topbar">
            <div>
                <h1 class="h5 mb-1">داشبورد</h1>
                <p class="text-secondary small mb-0">نمای کلی کسب‌وکار شما</p>
            </div>

            <div class="theme-toggle" role="group" aria-label="انتخاب پوسته">
                <button type="button" data-theme-choice="light">روشن</button>
                <button type="button" data-theme-choice="dark">تاریک</button>
                <button type="button" data-theme-choice="system">سیستم</button>
            </div>
        </header>

        <main class="app-content">
            <section class="card welcome-card">
                <div class="card-body">
                    <h2 class="h4 mb-1">خوش آمدید، <?= e($user['name']) ?></h2>
                    <p class="text-secondary mb-0">
                        پایه سامانه برای «<?= e($user['tenant_name']) ?>» آماده است.
                    </p>
                </div>
            </section>

            <div class="row g-3">
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card stat-card h-100">
                        <div class="card-body">
                            <span class="stat-label">نقش شما</span>
                            <strong class="stat-value"><?= e($roleLabel) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-xl-4">
                    <div class="card stat-card h-100">
                        <div class="card-body">
                            <span class="stat-label">واحد پول</span>
                            <strong class="stat-value"><?= e($currencyLabel) ?></strong>
                        </div>
                    </div>
                </div>

                <?php if ($usersCount !== null): ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card stat-card h-100">
                            <div class="card-body">
                                <span class="stat-label">کاربران فعال کسب‌وکار</span>
                                <strong class="stat-value"><?= e(fa_number($usersCount)) ?></strong>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <section class="card">
                <div class="card-body">
                    <h3 class="h6 mb-3">آنچه در این مرحله آماده شده است</h3>
                    <ul class="foundation-list">
                        <li>احراز هویت با Argon2id، نشست امن و محدودسازی تلاش‌های ورود</li>
                        <li>ثبت‌نام کسب‌وکار و جداسازی داده بر پایه شناسه کسب‌وکار</li>
                        <li>ساختار MVC، مسیریابی و پاسخ‌های استاندارد JSON</li>
                        <li>مهاجرت‌های پایگاه داده و داده‌های اولیه</li>
                        <li>رابط راست‌به‌چپ با پوسته روشن، تاریک و سیستم</li>
                    </ul>
                    <p class="text-secondary small mb-0">
                        ماژول‌های بعدی: کالا و انبار، فروش و خرید، دفتر روزنامه و گزارش‌ها.
                    </p>
                </div>
            </section>
        </main>
    </div>
</div>

<script src="/assets/js/shell.js" defer></script>
