# سامانه حسابداری و انبارداری (Persian Accounting SaaS)

پایه یک سامانه حسابداری و انبارداری چند‌کاربره و چند‌مستأجری (multi-tenant)، کاملاً فارسی و راست‌به‌چپ.

## وضعیت فعلی: مرحله پایه (Foundation)

این مرحله شامل موارد زیر است:

- **معماری MVC** با لایه‌های Controller / Service / Repository / Validator / Middleware / View
- **مسیریابی** با پشتیبانی از پارامتر مسیر و میدل‌ور به‌ازای هر مسیر
- **پاسخ استاندارد JSON** برای همه APIها (`success`, `message`, `data`, `errors`)
- **احراز هویت** با Argon2id، نشست امن، توکن CSRF و محدودسازی تلاش‌های ورود
- **چند‌مستأجری**: هر کاربر به یک کسب‌وکار (tenant) تعلق دارد و همه کوئری‌های داده‌ای با شناسه کسب‌وکار فیلتر می‌شوند
- **مهاجرت‌های پایگاه داده** و seed توسعه
- **سیستم طراحی RTL** بر پایه Bootstrap 5 RTL و فونت وزیرمتن، با پوسته روشن/تاریک/سیستم
- **صفحه ورود و ثبت‌نام** و پوسته برنامه (sidebar + topbar) به‌صورت کاملاً AJAX

ماژول‌های بعدی: کالا و انبار، فروش و خرید، دفتر روزنامه و گزارش‌ها.

## پیش‌نیازها

| مورد | نسخه |
|---|---|
| PHP | 8.2 یا بالاتر با افزونه‌های `pdo_mysql`، `mbstring`، `json` |
| MySQL | 8.0 یا بالاتر (MariaDB 10.6+) با `utf8mb4` |
| Composer | 2.x |

در محیط Base44 این پیش‌نیازها به‌صورت سرویس‌های Docker (PHP و MySQL) اجرا می‌شوند؛ کد از طریق bind mount زنده بارگذاری می‌شود.

## راه‌اندازی

```bash
composer install
cp .env.example .env      # مقادیر پایگاه داده و رمز seed را تنظیم کنید
php bin/migrate           # ساخت جدول‌ها
php bin/seed              # ساخت کسب‌وکار نمونه (فقط محیط توسعه)
```

سرو کردن برنامه در محیط توسعه:

```bash
php -S 0.0.0.0:3000 -t public public/router.php
```

حساب نمونه پس از اجرای `bin/seed`:

- ایمیل: مقدار `SEED_EMAIL` (پیش‌فرض `demo@example.com`)
- رمز عبور: مقدار `SEED_PASSWORD` (پیش‌فرض `Demo@12345`)

> این حساب فقط برای توسعه است و باید در محیط عملیاتی حذف یا غیرفعال شود.

## ساختار پروژه

```
app/
  Controllers/    دریافت درخواست و تولید پاسخ
  Core/           Router, Request, Response, View, Database, Config, TenantContext
  Http/Middleware/Authenticate, EnsureTenant, VerifyCsrfToken
  Repositories/   دسترسی به داده (PDO، همه کوئری‌ها scoped به tenant)
  Security/       Auth, Csrf, Permissions
  Services/       منطق کسب‌وکار (AuthService)
  Support/        helper‌های عمومی (e, csrf_token, fa_number)
  Validators/     اعتبارسنجی ورودی با پیام فارسی
bin/              migrate, seed
database/         migrations
public/           front controller، assets (CSS/JS/font)
resources/views/  layout، صفحات احراز هویت، پوسته برنامه
routes/web.php    جدول مسیرها و اتصال وابستگی‌ها
```

## قراردادهای اجباری

- مبالغ مالی همیشه `DECIMAL` هستند؛ هرگز `FLOAT`/`DOUBLE` و هرگز محاسبه مالی در فرانت‌اند.
- همه عملیات مالی/انبارداری داخل تراکنش پایگاه داده (`Database::transaction`).
- هر کوئری روی داده tenant-owned باید `tenant_id` را از `TenantContext` بگیرد، نه از ورودی کاربر.
- تاریخ‌ها در پایگاه داده میلادی ذخیره می‌شوند؛ تبدیل به شمسی در لایه نمایش انجام می‌شود.
- تمام متن‌های رابط کاربری فارسی و همه فرم‌ها بدون refresh صفحه ارسال می‌شوند.

## مستندات

- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — لایه‌ها، جریان درخواست، جداسازی داده
