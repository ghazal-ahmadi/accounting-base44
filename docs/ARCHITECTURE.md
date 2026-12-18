# معماری

## جریان یک درخواست

```
public/index.php        session، هدرهای امنیتی، مدیریت خطای مرکزی
  └── routes/web.php    جدول مسیرها + ساخت وابستگی‌ها
        └── Router      تطبیق مسیر، اجرای میدل‌ورها، فراخوانی کنترلر
              ├── Middleware  Authenticate → EnsureTenant → VerifyCsrfToken
              └── Controller  اعتبارسنجی ورودی، فراخوانی Service
                    └── Service     منطق کسب‌وکار و تراکنش
                          └── Repository  کوئری PDO با prepared statement
                                └── Response    پاسخ JSON استاندارد یا HTML
```

## لایه‌ها و مسئولیت‌ها

| لایه | مسئولیت | نمونه |
|---|---|---|
| Controller | دریافت درخواست، اعتبارسنجی ورودی، انتخاب پاسخ | `AuthController` |
| Service | منطق کسب‌وکار، تراکنش، قواعد مالی | `AuthService` |
| Repository | دسترسی به داده با PDO و prepared statement | `UserRepository` |
| Middleware | احراز هویت، تعیین tenant، CSRF | `Authenticate`, `EnsureTenant` |
| Validator | اعتبارسنجی ورودی با پیام فارسی | `Validator` |
| View | رندر HTML با escape خروجی | `resources/views` |

کنترلرها هیچ کوئری SQL ندارند و سرویس‌ها هیچ کد HTML ندارند.

## جداسازی داده (Tenant Isolation)

1. `users.tenant_id` مرجع تعلق هر کاربر به کسب‌وکار است.
2. میدل‌ور `EnsureTenant` پس از احراز هویت، `TenantContext::set()` را با `tenant_id` کاربر جاری انجام می‌دهد.
3. Repositoryها شناسه کسب‌وکار را فقط از `TenantContext::id()` می‌گیرند — هرگز از `$_GET`/`$_POST`.
4. اگر context تنظیم نشده باشد، `TenantContext::id()` استثنای ۴۰۳ می‌دهد؛ بنابراین کوئری بدون tenant ممکن نیست.

## احراز هویت

- رمز عبور با `password_hash(..., PASSWORD_ARGON2ID)` ذخیره و با `password_verify` بررسی می‌شود.
- در نشست فقط `auth_user_id` نگهداری می‌شود؛ رکورد کاربر در هر درخواست دوباره خوانده می‌شود تا غیرفعال‌سازی فوری اثر کند.
- پس از ورود موفق `session_regenerate_id(true)` اجرا می‌شود (جلوگیری از session fixation).
- تلاش‌های ناموفق در جدول `login_attempts` ثبت و بر اساس ایمیل/آی‌پی در بازه `LOGIN_LOCKOUT_MINUTES` محدود می‌شوند.
- همه درخواست‌های تغییردهنده نیازمند هدر `X-CSRF-Token` هستند.

## پاسخ‌های API

```json
{"success": true, "message": "…", "data": {}, "errors": null}
{"success": false, "message": "…", "data": null, "errors": {"email": "…"}}
```

فرانت‌اند فقط از `window.App.api` استفاده می‌کند (`public/assets/js/api.js`)، که توکن CSRF، هدرها و مدیریت خطا را یکجا انجام می‌دهد.

## پایگاه داده

- همه جدول‌ها `id`، `created_at`، `updated_at` دارند و موتور `InnoDB` با `utf8mb4_unicode_ci` هستند.
- مبالغ مالی `DECIMAL` خواهند بود؛ محاسبات مالی فقط در Serviceها و با تراکنش انجام می‌شود.
- مهاجرت‌ها فایل‌های SQL در `database/migrations` هستند و با `php bin/migrate` به‌ترتیب نام اجرا و در جدول `migrations` ثبت می‌شوند.
- حذف مستقیم اسناد مالی نهایی‌شده ممنوع است؛ ابطال و اصلاح از طریق تراکنش معکوس انجام می‌شود (در ماژول‌های بعدی).

## سیستم طراحی

- Bootstrap 5 RTL + فونت وزیرمتن، همه فایل‌ها به‌صورت محلی در `public/assets/vendor` نگهداری می‌شوند.
- رنگ‌ها و شعاع گوشه‌ها به‌صورت متغیر CSS در `public/assets/css/app.css` تعریف شده‌اند و برای پوسته تاریک بازنویسی می‌شوند.
- انتخاب پوسته (`light` / `dark` / `system`) در `localStorage` ذخیره و پیش از رندر بدنه اعمال می‌شود تا پرش رنگ رخ ندهد.

## نقاط توسعه شناخته‌شده

- نقش‌ها در `App\Security\Permissions` نگهداری می‌شوند؛ با اضافه‌شدن مدیریت نقش، به جدول‌های tenant-owned منتقل می‌شوند بدون تغییر فراخوان‌ها.
- ایمیل کاربر در کل سامانه یکتاست؛ برای چند کسب‌وکار با یک ایمیل، جدول عضویت (membership) اضافه خواهد شد.
- تقویم شمسی و قالب‌بندی مبلغ هنوز پیاده‌سازی نشده‌اند؛ هر دو باید در لایه نمایش و با helper مشترک اضافه شوند.
