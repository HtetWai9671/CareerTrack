<?php

declare(strict_types=1);

/**
 * Router script for PHP's built-in development server.
 *
 * Real files under public/ are served as static assets. Everything else is
 * handed to the front controller so the application can return its own 404.
 *
 * Usage:
 *   php -S localhost:8000 -t public public/router.php
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (!is_string($path) || $path === '') {
    $path = '/';
}

$file = __DIR__ . $path;

if ($path !== '/' && is_file($file)) {
    return false;
}

require __DIR__ . '/index.php';
