<?php

/**
 * Document layout for authenticated application pages.
 *
 * @var string $content
 * @var string|null $title
 */

?>
<!doctype html>
<html lang="fa" dir="rtl" data-bs-theme="light">
<head>
    <?php require __DIR__ . '/../partials/head.php'; ?>
</head>
<body class="app-body">
<?= $content ?>
<?php require __DIR__ . '/../partials/scripts.php'; ?>
</body>
</html>
