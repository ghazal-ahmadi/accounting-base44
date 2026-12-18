<?php

/**
 * Shared document head: meta, styles and the theme bootstrap that prevents a
 * flash of the wrong theme.
 *
 * @var string|null $title
 */

use App\Core\Config;

?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($title ?? Config::get('APP_NAME')) ?></title>
<link rel="stylesheet" href="/assets/vendor/bootstrap.rtl.min.css">
<link rel="stylesheet" href="/assets/vendor/vazirmatn.css">
<link rel="stylesheet" href="/assets/css/app.css">
<script>
    (function () {
        try {
            var preference = localStorage.getItem('theme') || 'system';
            var dark = preference === 'dark'
                || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.setAttribute('data-bs-theme', dark ? 'dark' : 'light');
        } catch (error) {
            document.documentElement.setAttribute('data-bs-theme', 'light');
        }
    })();
</script>
