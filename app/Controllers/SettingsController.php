<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\ActivityRepository;
use App\Repositories\SettingsRepository;
use App\Support\Jalali;
use App\Support\Money;
use App\Support\Paginator;
use App\Validators\Rules;

/**
 * Company profile, financial defaults and the audit trail.
 */
final class SettingsController
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ActivityRepository $activity
    ) {
    }

    public function page(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $settings = $this->settings->get($tenantId);

        return Response::html(View::render('app/settings', [
            'title' => 'تنظیمات',
            'active' => 'settings',
            'user' => $request->user,
            'settings' => $settings,
            'logs' => $this->activity->recent($tenantId, 12),
            'scripts' => ['/assets/js/settings.js'],
        ], 'layouts/app'));
    }

    public function show(Request $request): Response
    {
        return Response::success('تنظیمات.', $this->present($this->settings->get(TenantContext::id())));
    }

    public function update(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $body = $request->body;

        $data = [
            'legal_name' => Rules::text($body, 'legal_name', 'نام شرکت', true, 190),
            'phone' => Rules::text($body, 'phone', 'تلفن', false, 32),
            'address' => Rules::text($body, 'address', 'آدرس', false, 255),
            'tax_rate' => number_format((float) \App\Support\PersianText::toLatin((string) ($body['tax_rate'] ?? 0)), 2, '.', ''),
            'invoice_prefix' => Rules::text($body, 'invoice_prefix', 'پیش‌شماره فاکتور', false, 16) ?? 'SL',
            'invoice_footer' => Rules::text($body, 'invoice_footer', 'متن پایین فاکتور', false, 255),
            'allow_negative_stock' => (int) ($body['allow_negative_stock'] ?? 0) === 1 ? 1 : 0,
            'registration_enabled' => (int) ($body['registration_enabled'] ?? 0) === 1 ? 1 : 0,
            'logo_path' => null,
        ];

        if ((float) $data['tax_rate'] < 0 || (float) $data['tax_rate'] > 100) {
            throw new \App\Core\HttpException(422, 'نرخ مالیات باید بین ۰ تا ۱۰۰ باشد.', ['tax_rate' => 'نرخ نامعتبر است.']);
        }

        $existing = $this->settings->get($tenantId);
        $data['logo_path'] = $existing['logo_path'] ?? null;
        $this->settings->update($tenantId, $data);

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'settings', 'company_settings', $tenantId, 'تنظیمات کسب‌وکار به‌روزرسانی شد.');

        return Response::success('تنظیمات ذخیره شد.', $this->present($this->settings->get($tenantId)));
    }

    public function activity(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $page = Paginator::page($request->input('page', 1));
        $result = $this->activity->paginate($tenantId, $page);

        return Response::success('گزارش فعالیت‌ها.', [
            'items' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'action' => $row['action'],
                'entity_type' => $row['entity_type'],
                'description' => $row['description'],
                'user' => $row['user_name'] ?? 'سیستم',
                'date' => Jalali::format((string) $row['created_at']) . ' ' . substr((string) $row['created_at'], 11, 5),
            ], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        return [
            'company_name' => $row['legal_name'] ?? $row['company_name'] ?? '',
            'phone' => $row['phone'] ?? '',
            'address' => $row['address'] ?? '',
            'tax_rate' => (string) ($row['tax_rate'] ?? '0'),
            'invoice_prefix' => $row['invoice_prefix'] ?? 'SL',
            'invoice_footer' => $row['invoice_footer'] ?? '',
            'allow_negative_stock' => (int) ($row['allow_negative_stock'] ?? 0),
            'registration_enabled' => (int) ($row['registration_enabled'] ?? 0),
            'currency_label' => 'تومان',
            'calendar_label' => 'شمسی',
            'timezone' => $row['timezone'] ?? 'Asia/Tehran',
        ];
    }
}
