<?php

/**
 * Document layout for guest pages (login, registration).
 *
 * @var string $content
 * @var string|null $title
 */

use App\Core\Config;

?>
<!doctype html>
<html lang="fa" dir="rtl" data-bs-theme="light">
<head>
    <?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="auth-body">
<main class="auth-shell">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark" aria-hidden="true">ح</span>
            <div>
                <strong><?= e(Config::get('APP_NAME')) ?></strong>
                <span>حسابداری و انبارداری</span>
            </div>
        </div>

        <?= $content ?>
    </div>
    <p class="auth-footer">نسخه پایه — احراز هویت، جداسازی داده و رابط راست‌به‌چپ</p>
</main>
<?php require __DIR__ . '/../partials/scripts.php'; ?>
</body>
</html>
