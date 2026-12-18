<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Core\View;
use App\Repositories\ActivityRepository;
use App\Repositories\PartyRepository;
use App\Support\Csv;
use App\Support\Money;
use App\Support\Paginator;
use App\Validators\Rules;

/**
 * Customers and suppliers share one controller; the party type is injected
 * from the route table.
 */
final class PartyController
{
    public function __construct(
        private readonly PartyRepository $parties,
        private readonly ActivityRepository $activity,
        private readonly string $type
    ) {
    }

    public function page(Request $request): Response
    {
        $isCustomer = $this->type === 'customer';

        return Response::html(View::render($isCustomer ? 'app/customers' : 'app/suppliers', [
            'title' => $isCustomer ? 'مشتریان' : 'تأمین‌کنندگان',
            'active' => $isCustomer ? 'customers' : 'suppliers',
            'user' => $request->user,
            'scripts' => ['/assets/js/parties.js'],
            'partyType' => $this->type,
        ], 'layouts/app'));
    }

    public function index(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $search = trim((string) $request->input('search', ''));
        $page = Paginator::page($request->input('page', 1));
        $result = $this->parties->paginate($tenantId, $this->type, $search, $page, Paginator::PER_PAGE, true);

        return Response::success('فهرست طرف حساب‌ها.', [
            'items' => array_map([$this, 'present'], $result['items']),
            'pagination' => Paginator::meta($result['total'], $page),
            'outstanding' => $this->parties->outstanding($tenantId, $this->type),
        ]);
    }

    public function store(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $data = $this->payload($request);
        $id = $this->parties->create($tenantId, $this->type, $data);

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'create', $this->type, $id, sprintf(
            '%s «%s» ایجاد شد.',
            $this->label(),
            $this->displayName($data)
        ));

        return Response::success($this->label() . ' با موفقیت ثبت شد.', $this->present($this->parties->find($tenantId, $this->type, $id) ?? []), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);

        if ($this->parties->find($tenantId, $this->type, $id) === null) {
            throw new HttpException(404, $this->label() . ' یافت نشد.');
        }

        $data = $this->payload($request);
        $this->parties->update($tenantId, $this->type, $id, $data);

        $this->activity->log($tenantId, $request->user['id'] ?? null, 'update', $this->type, $id, sprintf(
            '%s «%s» ویرایش شد.',
            $this->label(),
            $this->displayName($data)
        ));

        return Response::success($this->label() . ' به‌روزرسانی شد.', $this->present($this->parties->find($tenantId, $this->type, $id) ?? []));
    }

    public function destroy(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $party = $this->parties->find($tenantId, $this->type, $id);

        if ($party === null) {
            throw new HttpException(404, $this->label() . ' یافت نشد.');
        }

        if ($this->parties->hasDocuments($tenantId, $this->type, $id)) {
            throw new HttpException(422, 'برای این طرف حساب فاکتور ثبت شده است؛ امکان حذف وجود ندارد.');
        }

        $this->parties->remove($tenantId, $this->type, $id);
        $this->activity->log($tenantId, $request->user['id'] ?? null, 'delete', $this->type, $id, sprintf(
            '%s «%s» حذف شد.',
            $this->label(),
            (string) $party['display_name']
        ));

        return Response::success($this->label() . ' حذف شد.');
    }

    public function statement(Request $request, array $params): Response
    {
        $tenantId = TenantContext::id();
        $id = (int) ($params['id'] ?? 0);
        $statement = $this->parties->statement($tenantId, $this->type, $id);

        return Response::success('صورت‌حساب.', [
            'party' => $this->present($statement['party']),
            'balance' => Money::format($statement['balance']),
            'entries' => array_map(static fn (array $entry): array => [
                'type' => $entry['entry_type'],
                'number' => $entry['number'] ?? '—',
                'date' => \App\Support\Jalali::format((string) $entry['invoice_date']),
                'debit' => Money::format((string) $entry['debit']),
                'credit' => Money::format((string) $entry['credit']),
                'running' => Money::format((string) $entry['running']),
                'status' => $entry['status'] ?? '',
            ], $statement['entries']),
        ]);
    }

    public function search(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $query = trim((string) $request->input('q', ''));

        if ($query === '') {
            return Response::success('نتایج.', ['items' => []]);
        }

        return Response::success('نتایج.', ['items' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['display_name'],
            'mobile' => $row['mobile'],
        ], $this->parties->search($tenantId, $this->type, $query))]);
    }

    public function export(Request $request): Response
    {
        $tenantId = TenantContext::id();
        $search = trim((string) $request->input('search', ''));
        $result = $this->parties->paginate($tenantId, $this->type, $search, 1, 5000, true);

        $isCustomer = $this->type === 'customer';
        $headers = $isCustomer
            ? ['نام', 'نام خانوادگی', 'موبایل', 'تلفن', 'ایمیل', 'کد ملی', 'آدرس', 'مانده حساب']
            : ['نام تأمین‌کننده', 'شخص رابط', 'موبایل', 'تلفن', 'ایمیل', 'کد ملی', 'آدرس', 'مانده حساب'];

        $rows = array_map(static fn (array $row): array => $isCustomer
            ? [$row['first_name'], $row['last_name'] ?? '', $row['mobile'] ?? '', $row['phone'] ?? '', $row['email'] ?? '', $row['national_id'] ?? '', $row['address'] ?? '', (string) $row['balance']]
            : [$row['name'], $row['contact_name'] ?? '', $row['mobile'] ?? '', $row['phone'] ?? '', $row['email'] ?? '', $row['national_id'] ?? '', $row['address'] ?? '', (string) $row['balance']],
            $result['items']);

        return Response::download(Csv::filename($this->type), Csv::build($headers, $rows));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row): array
    {
        if ($row === []) {
            return [];
        }

        $balance = (string) ($row['balance'] ?? $row['opening_balance'] ?? '0');

        return [
            'id' => (int) ($row['id'] ?? 0),
            'display_name' => $row['display_name'] ?? $row['name'] ?? '',
            'first_name' => $row['first_name'] ?? null,
            'last_name' => $row['last_name'] ?? null,
            'name' => $row['name'] ?? null,
            'contact_name' => $row['contact_name'] ?? null,
            'mobile' => $row['mobile'] ?? null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'national_id' => $row['national_id'] ?? null,
            'address' => $row['address'] ?? null,
            'postal_code' => $row['postal_code'] ?? null,
            'note' => $row['note'] ?? null,
            'opening_balance' => (string) ($row['opening_balance'] ?? '0'),
            'balance' => $balance,
            'balance_label' => Money::format($balance),
            'status' => $row['status'] ?? 'active',
            'created_at' => \App\Support\Jalali::format((string) ($row['created_at'] ?? '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $body = $request->body;

        if ($this->type === 'customer') {
            return [
                'first_name' => Rules::text($body, 'first_name', 'نام', true, 120),
                'last_name' => Rules::text($body, 'last_name', 'نام خانوادگی', false, 120),
                'mobile' => Rules::text($body, 'mobile', 'موبایل', false, 32),
                'phone' => Rules::text($body, 'phone', 'تلفن', false, 32),
                'email' => Rules::text($body, 'email', 'ایمیل', false, 190),
                'national_id' => Rules::text($body, 'national_id', 'کد ملی', false, 32),
                'address' => Rules::text($body, 'address', 'آدرس', false, 255),
                'postal_code' => Rules::text($body, 'postal_code', 'کد پستی', false, 24),
                'note' => Rules::text($body, 'note', 'یادداشت', false, 255),
                'opening_balance' => Rules::money($body, 'opening_balance', 'مانده اولیه'),
                'status' => Rules::oneOf($body, 'status', ['active', 'inactive'], 'active'),
            ];
        }

        return [
            'name' => Rules::text($body, 'name', 'نام تأمین‌کننده', true, 190),
            'contact_name' => Rules::text($body, 'contact_name', 'شخص رابط', false, 120),
            'mobile' => Rules::text($body, 'mobile', 'موبایل', false, 32),
            'phone' => Rules::text($body, 'phone', 'تلفن', false, 32),
            'email' => Rules::text($body, 'email', 'ایمیل', false, 190),
            'national_id' => Rules::text($body, 'national_id', 'کد ملی', false, 32),
            'address' => Rules::text($body, 'address', 'آدرس', false, 255),
            'note' => Rules::text($body, 'note', 'یادداشت', false, 255),
            'opening_balance' => Rules::money($body, 'opening_balance', 'مانده اولیه'),
            'status' => Rules::oneOf($body, 'status', ['active', 'inactive'], 'active'),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function displayName(array $data): string
    {
        return $this->type === 'customer'
            ? trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''))
            : (string) ($data['name'] ?? '');
    }

    private function label(): string
    {
        return $this->type === 'customer' ? 'مشتری' : 'تأمین‌کننده';
    }
}
