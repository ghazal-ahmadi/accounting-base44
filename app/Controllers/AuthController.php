<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Security\Auth;
use App\Services\AuthService;
use App\Validators\Validator;

/**
 * Authentication endpoints. All responses are JSON so the client never needs
 * a full page reload.
 */
final class AuthController
{
    public function __construct(private readonly AuthService $authService)
    {
    }

    public function login(Request $request): Response
    {
        $data = Validator::validate($request->body, [
            'email' => 'required|email|max:190',
            'password' => 'required|string|max:190',
        ]);

        $user = $this->authService->attempt($data['email'], $data['password'], $request->ip());

        return Response::success('خوش آمدید.', [
            'redirect' => '/app',
            'user' => $this->publicUser($user),
        ]);
    }

    public function register(Request $request): Response
    {
        $data = Validator::validate($request->body, [
            'business_name' => 'required|string|min:2|max:190',
            'name' => 'required|string|min:2|max:190',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8|max:190',
        ]);

        $user = $this->authService->register(
            $data['business_name'],
            $data['name'],
            $data['email'],
            $data['password']
        );

        return Response::success('حساب کاربری با موفقیت ایجاد شد.', [
            'redirect' => '/app',
            'user' => $this->publicUser($user),
        ]);
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        return Response::success('از حساب خود خارج شدید.', ['redirect' => '/login']);
    }

    public function me(Request $request): Response
    {
        return Response::success('اطلاعات کاربر جاری.', [
            'user' => $this->publicUser($request->user ?? Auth::user() ?? []),
        ]);
    }

    /**
     * Strips sensitive fields (password hash) from a user record.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function publicUser(array $user): array
    {
        return [
            'id' => $user['id'] ?? null,
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'role' => $user['role'] ?? null,
            'tenant' => [
                'id' => $user['tenant_id'] ?? null,
                'name' => $user['tenant_name'] ?? null,
                'currency_code' => $user['currency_code'] ?? null,
                'timezone' => $user['timezone'] ?? null,
            ],
        ];
    }
}
