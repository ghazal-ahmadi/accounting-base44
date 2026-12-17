<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\TenantContext;
use App\Security\Auth;
use App\Security\Permissions;
use App\Repositories\UserRepository;

/**
 * Serves the application shell pages.
 */
final class PageController
{
    public function __construct(private readonly UserRepository $users)
    {
    }

    public function home(Request $request): Response
    {
        return Response::redirect(Auth::check() ? '/app' : '/login');
    }

    public function login(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect('/app');
        }

        return Response::html(
            \App\Core\View::render('auth/login', ['title' => 'ورود به سامانه'], 'layouts/guest')
        );
    }

    public function register(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect('/app');
        }

        return Response::html(
            \App\Core\View::render('auth/register', ['title' => 'ایجاد کسب‌وکار'], 'layouts/guest')
        );
    }

    public function dashboard(Request $request): Response
    {
        $user = Auth::user();

        if ($user === null) {
            return Response::redirect('/login');
        }

        $usersCount = Permissions::allows((string) $user['role'], 'user.view')
            ? $this->users->countByTenant(TenantContext::id())
            : null;

        return Response::html(
            \App\Core\View::render('app/dashboard', [
                'title' => 'داشبورد',
                'user' => $user,
                'usersCount' => $usersCount,
            ], 'layouts/base')
        );
    }
}
