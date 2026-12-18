<?php

/**
 * Sidebar navigation shared by every authenticated page.
 *
 * @var array<string, mixed> $user
 * @var string|null $active
 */

$items = [
    ['key' => 'dashboard', 'label' => 'داشبورد', 'url' => '/app', 'icon' => 'dashboard'],
    ['key' => 'products', 'label' => 'کالا و انبار', 'url' => '/app/products', 'icon' => 'package'],
    ['key' => 'sales', 'label' => 'فروش', 'url' => '/app/sales', 'icon' => 'receipt'],
    ['key' => 'purchases', 'label' => 'خرید', 'url' => '/app/purchases', 'icon' => 'cart'],
    ['key' => 'customers', 'label' => 'مشتریان', 'url' => '/app/customers', 'icon' => 'users'],
    ['key' => 'suppliers', 'label' => 'تأمین‌کنندگان', 'url' => '/app/suppliers', 'icon' => 'truck'],
    ['key' => 'expenses', 'label' => 'هزینه‌ها', 'url' => '/app/expenses', 'icon' => 'money'],
    ['key' => 'cash', 'label' => 'صندوق و بانک', 'url' => '/app/cash', 'icon' => 'wallet'],
    ['key' => 'reports', 'label' => 'گزارش‌ها', 'url' => '/app/reports', 'icon' => 'chart'],
    ['key' => 'settings', 'label' => 'تنظیمات', 'url' => '/app/settings', 'icon' => 'settings'],
];

$roleLabels = [
    'owner' => 'مالک کسب‌وکار',
    'admin' => 'مدیر',
    'accountant' => 'حسابدار',
    'viewer' => 'مشاهده‌گر',
];

$roleLabel = $roleLabels[$user['role']] ?? (string) $user['role'];
$current = $active ?? 'dashboard';

?>
<aside class="app-sidebar" id="app-sidebar">
    <div class="sidebar-brand">
        <span class="brand-mark" aria-hidden="true">ح</span>
        <div class="sidebar-brand-text">
            <strong title="<?= e($user['tenant_name']) ?>"><?= e($user['tenant_name']) ?></strong>
            <span>سامانه حسابداری</span>
        </div>
        <button type="button" class="icon-btn sidebar-toggle ms-auto" data-action="toggle-nav" aria-label="منو" aria-expanded="false">
            <?= icon('menu') ?>
        </button>
    </div>

    <nav class="sidebar-nav" aria-label="منوی اصلی">
        <?php foreach ($items as $item): ?>
            <a href="<?= e($item['url']) ?>" class="nav-item<?= $current === $item['key'] ? ' active' : '' ?>"
               <?= $current === $item['key'] ? 'aria-current="page"' : '' ?>>
                <?= icon($item['icon']) ?>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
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
