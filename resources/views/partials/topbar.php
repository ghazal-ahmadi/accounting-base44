<?php

/**
 * Top navigation: title, breadcrumb, global search, theme switch, user menu.
 *
 * @var array<string, mixed> $user
 * @var string|null $title
 * @var string|null $active
 */

$crumbs = [
    'dashboard' => 'داشبورد',
    'products' => 'کالا و انبار',
    'sales' => 'فروش',
    'purchases' => 'خرید',
    'customers' => 'مشتریان',
    'suppliers' => 'تأمین‌کنندگان',
    'expenses' => 'هزینه‌ها',
    'cash' => 'صندوق و بانک',
    'reports' => 'گزارش‌ها',
    'settings' => 'تنظیمات',
];

$section = $crumbs[$active ?? 'dashboard'] ?? 'داشبورد';
$heading = $title ?? $section;

?>
<header class="app-topbar">
    <div>
        <div class="breadcrumb-bar">
            <a href="/app">خانه</a>
            <span>/</span>
            <span><?= e($section) ?></span>
        </div>
        <h1 class="h5 mb-0 mt-1"><?= e($heading) ?></h1>
    </div>

    <div class="topbar-tools">
        <div class="global-search" data-global-search>
            <?= icon('search', 16) ?>
            <input type="search" class="form-control form-control-sm" placeholder="جستجو در کالاها، فاکتورها و طرف حساب‌ها…"
                   aria-label="جستجوی سراسری" data-search-input>
            <div class="search-panel d-none" data-search-panel></div>
        </div>

        <a href="/app#notifications" class="icon-btn" title="هشدارها" aria-label="هشدارها">
            <?= icon('bell') ?>
        </a>

        <div class="theme-toggle" role="group" aria-label="انتخاب پوسته">
            <button type="button" data-theme-choice="light">روشن</button>
            <button type="button" data-theme-choice="dark">تاریک</button>
            <button type="button" data-theme-choice="system">سیستم</button>
        </div>

        <div class="dropdown">
            <button class="icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="حساب کاربری">
                <?= icon('user') ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2">
                    <strong class="d-block small"><?= e($user['name']) ?></strong>
                    <span class="text-secondary small"><?= e($user['email']) ?></span>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item small" href="/app/settings">تنظیمات کسب‌وکار</a></li>
                <li><button class="dropdown-item small text-danger" type="button" data-action="logout">خروج</button></li>
            </ul>
        </div>
    </div>
</header>
