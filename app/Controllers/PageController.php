<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Security\Auth;
use App\Services\AuthService;

/**
 * Public pages: landing redirect, login and first-run registration.
 */
final class PageController
{
    public function __construct(private readonly AuthService $auth)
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

        if (!$this->auth->registrationOpen()) {
            return Response::redirect('/login');
        }

        return Response::html(
            \App\Core\View::render('auth/register', ['title' => 'ایجاد کسب‌وکار'], 'layouts/guest')
        );
    }
}
