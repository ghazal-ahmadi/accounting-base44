<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\TenantRepository;
use App\Repositories\UserRepository;
use App\Security\Auth;

/**
 * Authentication business logic: login attempts, rate limiting and the
 * tenant bootstrap performed on registration.
 */
final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TenantRepository $tenants,
        private readonly LoginAttemptRepository $attempts,
        private readonly WorkspaceSetupService $setup
    ) {
    }

    /**
     * Public registration is closed by default; the very first account of an
     * empty installation is always allowed so the system can be set up.
     */
    public function registrationOpen(): bool
    {
        return $this->tenants->countAll() === 0 || Config::bool('APP_REGISTRATION_ENABLED');
    }

    /**
     * Authenticates a user, applying rate limiting and transparent rehashing.
     *
     * @return array<string, mixed>
     */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = mb_strtolower($email);
        $maxAttempts = Config::int('LOGIN_MAX_ATTEMPTS', 5);
        $window = Config::int('LOGIN_LOCKOUT_MINUTES', 15);

        if ($this->attempts->countRecentFailures($email, $ip, $window) >= $maxAttempts) {
            throw new HttpException(429, 'تعداد تلاش‌های ناموفق بیش از حد مجاز است. لطفاً چند دقیقه دیگر دوباره تلاش کنید.');
        }

        $user = $this->users->findByEmail($email);

        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            $this->attempts->record($email, $ip, false);

            throw new HttpException(422, 'ایمیل یا رمز عبور نادرست است.', [
                'email' => 'ایمیل یا رمز عبور نادرست است.',
            ]);
        }

        if ($user['status'] !== 'active') {
            throw new HttpException(403, 'حساب کاربری شما غیرفعال است. با مدیر کسب‌وکار تماس بگیرید.');
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_ARGON2ID)) {
            $this->users->updatePasswordHash((int) $user['id'], password_hash($password, PASSWORD_ARGON2ID));
        }

        $this->attempts->clearFailures($email);
        $this->users->touchLastLogin((int) $user['id']);
        Auth::attempt((int) $user['id']);

        return $user;
    }

    /**
     * Creates a business and its first owner user inside one transaction.
     *
     * @return array<string, mixed>
     */
    public function register(string $businessName, string $name, string $email, string $password): array
    {
        if (!$this->registrationOpen()) {
            throw new HttpException(403, 'ثبت‌نام عمومی غیرفعال است. برای ایجاد حساب با مدیر سامانه تماس بگیرید.');
        }

        $email = mb_strtolower($email);

        if ($this->users->findByEmail($email) !== null) {
            throw new HttpException(422, 'این ایمیل قبلاً ثبت شده است.', [
                'email' => 'این ایمیل قبلاً ثبت شده است.',
            ]);
        }

        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);

        $userId = Database::transaction(function () use ($businessName, $name, $email, $passwordHash): int {
            $tenantId = $this->tenants->create($businessName, 'TOMAN', Config::get('APP_TIMEZONE'));
            $this->setup->initialize($tenantId);

            return $this->users->create($tenantId, $name, $email, $passwordHash, 'owner');
        });

        Auth::attempt($userId);

        return $this->users->findActiveById($userId) ?? [];
    }
}
