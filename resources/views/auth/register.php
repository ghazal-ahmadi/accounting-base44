<?php

/**
 * Registration form: creates a business (tenant) and its owner account.
 */

?>
<h1 class="h5 auth-title">ایجاد کسب‌وکار</h1>
<p class="auth-subtitle">با ثبت‌نام، یک فضای کاری مستقل برای کسب‌وکار شما ساخته می‌شود.</p>

<form id="register-form" novalidate>
    <div class="alert alert-danger d-none" role="alert"></div>

    <div class="mb-3">
        <label for="business_name" class="form-label">نام کسب‌وکار</label>
        <input type="text" class="form-control" id="business_name" name="business_name" required>
        <div class="invalid-feedback" data-error-for="business_name"></div>
    </div>

    <div class="mb-3">
        <label for="name" class="form-label">نام و نام خانوادگی</label>
        <input type="text" class="form-control" id="name" name="name" autocomplete="name" required>
        <div class="invalid-feedback" data-error-for="name"></div>
    </div>

    <div class="mb-3">
        <label for="email" class="form-label">ایمیل</label>
        <input type="email" class="form-control" id="email" name="email" dir="ltr"
               autocomplete="username" inputmode="email" required>
        <div class="invalid-feedback" data-error-for="email"></div>
    </div>

    <div class="mb-4">
        <label for="password" class="form-label">رمز عبور</label>
        <input type="password" class="form-control" id="password" name="password" dir="ltr"
               autocomplete="new-password" minlength="8" required>
        <div class="form-text">حداقل ۸ کاراکتر.</div>
        <div class="invalid-feedback" data-error-for="password"></div>
    </div>

    <button type="submit" class="btn btn-primary w-100" data-submit>ایجاد حساب</button>
</form>

<p class="auth-switch">حساب دارید؟ <a href="/login">ورود به سامانه</a></p>

<script src="/assets/js/auth.js" defer></script>
