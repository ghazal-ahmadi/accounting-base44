<?php

/**
 * Application front controller.
 *
 * Every HTTP request enters here: session bootstrap, security headers,
 * routing and centralised error handling.
 */
declare(strict_types=1);

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\View;

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

date_default_timezone_set(Config::get('APP_TIMEZONE'));

ini_set('log_errors', '1');
ini_set('display_errors', Config::bool('APP_DEBUG') ? '1' : '0');

/*
 * Session bootstrap. Cookies are HttpOnly, SameSite=Lax and marked Secure
 * whenever the request arrives over HTTPS.
 */
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_name(Config::get('SESSION_NAME'));
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$request = Request::capture();

/** @var Router $router */
$router = require $root . '/routes/web.php';

try {
    $response = $router->dispatch($request);
} catch (HttpException $exception) {
    $response = $request->expectsJson()
        ? Response::error($exception->getMessage(), $exception->errors, $exception->status)
        : Response::html(
            View::render('errors/http', ['title' => 'خطا', 'message' => $exception->getMessage()], 'layouts/base'),
            $exception->status
        );
} catch (Throwable $exception) {
    error_log(sprintf(
        '[%s] %s in %s:%d',
        date('c'),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    $message = Config::bool('APP_DEBUG') ? $exception->getMessage() : 'خطای داخلی سرور رخ داد.';

    $response = $request->expectsJson()
        ? Response::error($message, [], 500)
        : Response::html(
            View::render('errors/http', ['title' => 'خطا', 'message' => $message], 'layouts/base'),
            500
        );
}

$response->send();
