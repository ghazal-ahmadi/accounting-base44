<?php

/**
 * Login form. Submits over AJAX and never reloads the page on failure.
 */

?>
<h1 class="h5 auth-title">ورود به حساب کاربری</h1>
<p class="auth-subtitle">برای ادامه، ایمیل و رمز عبور خود را وارد کنید.</p>

<form id="login-form" novalidate>
    <div class="alert alert-danger d-none" role="alert"></div>

    <div class="mb-3">
        <label for="email" class="form-label">ایمیل</label>
        <input type="email" class="form-control" id="email" name="email" dir="ltr"
               autocomplete="username" inputmode="email" required>
        <div class="invalid-feedback" data-error-for="email"></div>
    </div>

    <div class="mb-4">
        <label for="password" class="form-label">رمز عبور</label>
        <input type="password" class="form-control" id="password" name="password" dir="ltr"
               autocomplete="current-password" required>
        <div class="invalid-feedback" data-error-for="password"></div>
    </div>

    <button type="submit" class="btn btn-primary w-100" data-submit>ورود به سامانه</button>
</form>

<p class="auth-switch">حساب کاربری ندارید؟ <a href="/register">ایجاد کسب‌وکار جدید</a></p>

<script src="/assets/js/auth.js" defer></script>
