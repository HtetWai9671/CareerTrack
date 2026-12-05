<?php

declare(strict_types=1);

/**
 * Front controller.
 *
 * Web requests start a session so CSRF and flash messages are available.
 * API routes under /api/ use Bearer tokens and skip session bootstrap.
 */

use App\Core\ErrorHandler;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;

require dirname(__DIR__) . '/vendor/autoload.php';

ErrorHandler::register();

$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = parse_url($requestUri, PHP_URL_PATH);
if (!is_string($requestPath) || $requestPath === '') {
    $requestPath = '/';
}

if (!str_starts_with($requestPath, '/api/')) {
    Session::start();
}

$request = Request::capture();
$router = new Router();

require dirname(__DIR__) . '/config/routes.php';
require dirname(__DIR__) . '/config/api_routes.php';

$response = $router->dispatch($request);
$response->send();
