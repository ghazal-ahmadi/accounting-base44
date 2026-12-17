<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\PageController;
use App\Core\Router;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\VerifyCsrfToken;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\TenantRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;

/**
 * Route table. Dependencies are wired explicitly so every controller receives
 * its collaborators instead of reaching for globals.
 */
$users = new UserRepository();
$tenants = new TenantRepository();
$attempts = new LoginAttemptRepository();

$authService = new AuthService($users, $tenants, $attempts);

$pageController = new PageController($users);
$authController = new AuthController($authService);
$dashboardController = new DashboardController($users);

$auth = new Authenticate();
$tenant = new EnsureTenant();
$csrf = new VerifyCsrfToken();

$router = new Router();

// Pages
$router->get('/', [$pageController, 'home']);
$router->get('/login', [$pageController, 'login']);
$router->get('/register', [$pageController, 'register']);
$router->get('/app', [$pageController, 'dashboard'], [$auth, $tenant]);

// Authentication API
$router->post('/api/auth/login', [$authController, 'login'], [$csrf]);
$router->post('/api/auth/register', [$authController, 'register'], [$csrf]);
$router->post('/api/auth/logout', [$authController, 'logout'], [$auth, $csrf]);
$router->get('/api/auth/me', [$authController, 'me'], [$auth]);

// Dashboard API
$router->get('/api/dashboard/summary', [$dashboardController, 'summary'], [$auth, $tenant]);

return $router;
