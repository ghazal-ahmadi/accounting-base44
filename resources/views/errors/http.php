<?php

/**
 * Generic HTTP error page.
 *
 * @var string $message
 */

?>
<div class="app-shell app-shell--plain">
    <main class="error-panel">
        <span class="brand-mark" aria-hidden="true">ح</span>
        <h1 class="h5 mt-3"><?= e($message) ?></h1>
        <a href="/" class="btn btn-primary mt-2">بازگشت به سامانه</a>
    </main>
</div>
