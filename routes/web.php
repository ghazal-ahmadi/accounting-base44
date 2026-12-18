<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CashController;
use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\PageController;
use App\Controllers\PartyController;
use App\Controllers\ProductController;
use App\Controllers\PurchaseController;
use App\Controllers\ReportController;
use App\Controllers\SaleController;
use App\Controllers\SearchController;
use App\Controllers\SettingsController;
use App\Core\Router;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\VerifyCsrfToken;
use App\Repositories\ActivityRepository;
use App\Repositories\CashRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\MetricsRepository;
use App\Repositories\PartyRepository;
use App\Repositories\ProductRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SequenceRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\TenantRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CashService;
use App\Services\ExpenseService;
use App\Services\InventoryService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\WorkspaceSetupService;

/**
 * Route table. Dependencies are wired explicitly so every controller receives
 * its collaborators instead of reaching for globals.
 */
$users = new UserRepository();
$tenants = new TenantRepository();
$attempts = new LoginAttemptRepository();
$settingsRepo = new SettingsRepository();
$activityRepo = new ActivityRepository();
$cashRepo = new CashRepository();
$expenseRepo = new ExpenseRepository();
$productRepo = new ProductRepository();
$partyRepo = new PartyRepository();
$saleRepo = new SaleRepository();
$purchaseRepo = new PurchaseRepository();
$metricsRepo = new MetricsRepository();
$sequenceRepo = new SequenceRepository();

$workspaceSetup = new WorkspaceSetupService($settingsRepo, $cashRepo, $expenseRepo);
$authService = new AuthService($users, $tenants, $attempts, $workspaceSetup);
$inventoryService = new InventoryService($productRepo, $settingsRepo);
$saleService = new SaleService(
    $saleRepo, $sequenceRepo, $productRepo, $inventoryService, $partyRepo, $cashRepo, $settingsRepo, $activityRepo
);
$purchaseService = new PurchaseService(
    $purchaseRepo, $sequenceRepo, $productRepo, $inventoryService, $partyRepo, $cashRepo, $settingsRepo, $activityRepo
);
$expenseService = new ExpenseService($expenseRepo, $cashRepo, $activityRepo);
$cashService = new CashService($cashRepo, $activityRepo);

$pageController = new PageController($authService);
$authController = new AuthController($authService);
$dashboardController = new DashboardController(
    $metricsRepo, $partyRepo, $productRepo, $expenseRepo, $saleRepo, $purchaseRepo, $cashRepo, $activityRepo, $settingsRepo
);
$productController = new ProductController($productRepo, $inventoryService, $activityRepo);
$customerController = new PartyController($partyRepo, $activityRepo, 'customer');
$supplierController = new PartyController($partyRepo, $activityRepo, 'supplier');
$saleController = new SaleController($saleRepo, $saleService, $partyRepo, $productRepo, $cashRepo, $settingsRepo, $metricsRepo);
$purchaseController = new PurchaseController($purchaseRepo, $purchaseService, $partyRepo, $cashRepo, $settingsRepo, $metricsRepo);
$expenseController = new ExpenseController($expenseRepo, $expenseService, $cashRepo);
$cashController = new CashController($cashRepo, $cashService);
$reportController = new ReportController($metricsRepo, $partyRepo, $productRepo, $expenseRepo, $saleRepo, $cashRepo);
$settingsController = new SettingsController($settingsRepo, $activityRepo);
$searchController = new SearchController($productRepo, $partyRepo);

$auth = new Authenticate();
$tenant = new EnsureTenant();
$csrf = new VerifyCsrfToken();
$guard = [$auth, $tenant];

$router = new Router();

// ---------------------------------------------------------------------------
// Public pages and authentication
// ---------------------------------------------------------------------------
$router->get('/', [$pageController, 'home']);
$router->get('/login', [$pageController, 'login']);
$router->get('/register', [$pageController, 'register']);

$router->post('/api/auth/login', [$authController, 'login'], [$csrf]);
$router->post('/api/auth/register', [$authController, 'register'], [$csrf]);
$router->post('/api/auth/logout', [$authController, 'logout'], [$auth, $csrf]);
$router->get('/api/auth/me', [$authController, 'me'], [$auth]);

// ---------------------------------------------------------------------------
// Application pages
// ---------------------------------------------------------------------------
$router->get('/app', [$dashboardController, 'page'], $guard);
$router->get('/app/products', [$productController, 'page'], $guard);
$router->get('/app/customers', [$customerController, 'page'], $guard);
$router->get('/app/suppliers', [$supplierController, 'page'], $guard);
$router->get('/app/sales/new', [$saleController, 'createPage'], $guard);
$router->get('/app/sales', [$saleController, 'page'], $guard);
$router->get('/app/sales/{id}', [$saleController, 'showPage'], $guard);
$router->get('/app/purchases/new', [$purchaseController, 'createPage'], $guard);
$router->get('/app/purchases', [$purchaseController, 'page'], $guard);
$router->get('/app/purchases/{id}', [$purchaseController, 'showPage'], $guard);
$router->get('/app/expenses', [$expenseController, 'page'], $guard);
$router->get('/app/cash', [$cashController, 'page'], $guard);
$router->get('/app/reports', [$reportController, 'page'], $guard);
$router->get('/app/settings', [$settingsController, 'page'], $guard);

// ---------------------------------------------------------------------------
// Dashboard
// ---------------------------------------------------------------------------
$router->get('/api/dashboard/summary', [$dashboardController, 'summary'], $guard);

// ---------------------------------------------------------------------------
// Products and categories
// ---------------------------------------------------------------------------
$router->get('/api/products/search', [$productController, 'search'], $guard);
$router->get('/api/products/export', [$productController, 'export'], $guard);
$router->get('/api/products', [$productController, 'index'], $guard);
$router->post('/api/products', [$productController, 'store'], [$auth, $tenant, $csrf]);
$router->put('/api/products/{id}', [$productController, 'update'], [$auth, $tenant, $csrf]);
$router->delete('/api/products/{id}', [$productController, 'destroy'], [$auth, $tenant, $csrf]);
$router->post('/api/products/{id}/stock', [$productController, 'stock'], [$auth, $tenant, $csrf]);
$router->get('/api/products/{id}/movements', [$productController, 'movements'], $guard);
$router->get('/api/categories', [$productController, 'categories'], $guard);
$router->post('/api/categories', [$productController, 'storeCategory'], [$auth, $tenant, $csrf]);

// ---------------------------------------------------------------------------
// Customers and suppliers
// ---------------------------------------------------------------------------
foreach (['customers' => $customerController, 'suppliers' => $supplierController] as $prefix => $controller) {
    $router->get("/api/{$prefix}/search", [$controller, 'search'], $guard);
    $router->get("/api/{$prefix}/export", [$controller, 'export'], $guard);
    $router->get("/api/{$prefix}/{id}/statement", [$controller, 'statement'], $guard);
    $router->get("/api/{$prefix}", [$controller, 'index'], $guard);
    $router->post("/api/{$prefix}", [$controller, 'store'], [$auth, $tenant, $csrf]);
    $router->put("/api/{$prefix}/{id}", [$controller, 'update'], [$auth, $tenant, $csrf]);
    $router->delete("/api/{$prefix}/{id}", [$controller, 'destroy'], [$auth, $tenant, $csrf]);
}

// ---------------------------------------------------------------------------
// Sales
// ---------------------------------------------------------------------------
$router->get('/api/sales/export', [$saleController, 'export'], $guard);
$router->get('/api/sales', [$saleController, 'index'], $guard);
$router->post('/api/sales', [$saleController, 'store'], [$auth, $tenant, $csrf]);
$router->get('/api/sales/{id}', [$saleController, 'show'], $guard);
$router->put('/api/sales/{id}', [$saleController, 'update'], [$auth, $tenant, $csrf]);
$router->post('/api/sales/{id}/finalize', [$saleController, 'finalize'], [$auth, $tenant, $csrf]);
$router->post('/api/sales/{id}/cancel', [$saleController, 'cancel'], [$auth, $tenant, $csrf]);
$router->post('/api/sales/{id}/payments', [$saleController, 'payment'], [$auth, $tenant, $csrf]);

// ---------------------------------------------------------------------------
// Purchases
// ---------------------------------------------------------------------------
$router->get('/api/purchases/export', [$purchaseController, 'export'], $guard);
$router->get('/api/purchases', [$purchaseController, 'index'], $guard);
$router->post('/api/purchases', [$purchaseController, 'store'], [$auth, $tenant, $csrf]);
$router->get('/api/purchases/{id}', [$purchaseController, 'show'], $guard);
$router->put('/api/purchases/{id}', [$purchaseController, 'update'], [$auth, $tenant, $csrf]);
$router->post('/api/purchases/{id}/finalize', [$purchaseController, 'finalize'], [$auth, $tenant, $csrf]);
$router->post('/api/purchases/{id}/cancel', [$purchaseController, 'cancel'], [$auth, $tenant, $csrf]);
$router->post('/api/purchases/{id}/payments', [$purchaseController, 'payment'], [$auth, $tenant, $csrf]);

// ---------------------------------------------------------------------------
// Expenses
// ---------------------------------------------------------------------------
$router->get('/api/expenses/categories', [$expenseController, 'categories'], $guard);
$router->post('/api/expenses/categories', [$expenseController, 'storeCategory'], [$auth, $tenant, $csrf]);
$router->get('/api/expenses/export', [$expenseController, 'export'], $guard);
$router->get('/api/expenses', [$expenseController, 'index'], $guard);
$router->post('/api/expenses', [$expenseController, 'store'], [$auth, $tenant, $csrf]);
$router->put('/api/expenses/{id}', [$expenseController, 'update'], [$auth, $tenant, $csrf]);
$router->delete('/api/expenses/{id}', [$expenseController, 'destroy'], [$auth, $tenant, $csrf]);

// ---------------------------------------------------------------------------
// Cash and bank
// ---------------------------------------------------------------------------
$router->get('/api/cash/accounts', [$cashController, 'accounts'], $guard);
$router->post('/api/cash/accounts', [$cashController, 'storeAccount'], [$auth, $tenant, $csrf]);
$router->put('/api/cash/accounts/{id}', [$cashController, 'storeAccount'], [$auth, $tenant, $csrf]);
$router->get('/api/cash/accounts/{id}/transactions', [$cashController, 'transactions'], $guard);
$router->post('/api/cash/transfer', [$cashController, 'transfer'], [$auth, $tenant, $csrf]);
$router->post('/api/cash/transactions', [$cashController, 'manual'], [$auth, $tenant, $csrf]);

// ---------------------------------------------------------------------------
// Reports
// ---------------------------------------------------------------------------
$router->get('/api/reports/profit-loss', [$reportController, 'profitLoss'], $guard);
$router->get('/api/reports/sales', [$reportController, 'sales'], $guard);
$router->get('/api/reports/inventory', [$reportController, 'inventory'], $guard);
$router->get('/api/reports/receivables', [$reportController, 'receivables'], $guard);
$router->get('/api/reports/payables', [$reportController, 'payables'], $guard);
$router->get('/api/reports/expenses', [$reportController, 'expenses'], $guard);
$router->get('/api/reports/performance', [$reportController, 'performance'], $guard);
$router->get('/api/reports/cash', [$reportController, 'cash'], $guard);
$router->get('/api/reports/export/{type}', [$reportController, 'export'], $guard);

// ---------------------------------------------------------------------------
// Settings, activity and search
// ---------------------------------------------------------------------------
$router->get('/api/settings', [$settingsController, 'show'], $guard);
$router->put('/api/settings', [$settingsController, 'update'], [$auth, $tenant, $csrf]);
$router->get('/api/activity', [$settingsController, 'activity'], $guard);
$router->get('/api/search', [$searchController, 'search'], $guard);

return $router;
