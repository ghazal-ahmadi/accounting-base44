<?php

/**
 * Document layout for authenticated application pages.
 *
 * @var string $content
 * @var string|null $title
 * @var string|null $active
 * @var array<string, mixed>|null $user
 * @var list<string>|null $scripts
 */

?>
<!doctype html>
<html lang="fa" dir="rtl" data-bs-theme="light">
<head>
    <?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="app-body">
<div class="app-shell">
    <?php require __DIR__ . '/../partials/sidebar.php'; ?>

    <div class="app-main">
        <?php require __DIR__ . '/../partials/topbar.php'; ?>

        <main class="app-content">
            <?= $content ?>
        </main>
    </div>
</div>
<?php require __DIR__ . '/../partials/scripts.php'; ?>
<?php foreach ($scripts ?? [] as $script): ?>
    <script src="<?= e($script) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
