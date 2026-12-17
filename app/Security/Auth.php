<?php

declare(strict_types=1);

namespace App\Security;

use App\Repositories\UserRepository;

/**
 * Session based authentication state.
 *
 * Only the user id lives in the session; the user record is reloaded on every
 * request so a deactivated account loses access immediately.
 */
final class Auth
{
    private const SESSION_KEY = 'auth_user_id';

    /** @var array<string, mixed>|null */
    private static ?array $user = null;

    private static bool $resolved = false;

    public static function attempt(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = $userId;
        $_SESSION['last_activity'] = time();

        self::$user = null;
        self::$resolved = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();

        self::$user = null;
        self::$resolved = false;
    }

    public static function id(): ?int
    {
        $id = $_SESSION[self::SESSION_KEY] ?? null;

        return is_int($id) ? $id : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }

        self::$resolved = true;
        $id = self::id();

        if ($id === null) {
            return self::$user = null;
        }

        return self::$user = (new UserRepository())->findActiveById($id);
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }
}
