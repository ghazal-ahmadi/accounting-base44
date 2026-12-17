<?php

/**
 * Router for PHP's built-in development server.
 *
 * Serves static assets from /public directly and forwards every other
 * request to the front controller.
 */
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
