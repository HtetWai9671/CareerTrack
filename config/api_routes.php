<?php

declare(strict_types=1);

use App\Controllers\Api\ApplicationController as ApiApplicationController;
use App\Controllers\Api\AuthController as ApiAuthController;
use App\Core\Router;

/**
 * Versioned JSON API routes.
 *
 * @var Router $router
 */

$router->post('/api/v1/auth/token', [ApiAuthController::class, 'issueToken']);
$router->delete('/api/v1/auth/token', [ApiAuthController::class, 'revokeToken']);

$router->get('/api/v1/applications', [ApiApplicationController::class, 'index']);
$router->post('/api/v1/applications', [ApiApplicationController::class, 'store']);
$router->get('/api/v1/applications/{id}', [ApiApplicationController::class, 'show']);
$router->put('/api/v1/applications/{id}', [ApiApplicationController::class, 'update']);
$router->patch('/api/v1/applications/{id}', [ApiApplicationController::class, 'patch']);
$router->delete('/api/v1/applications/{id}', [ApiApplicationController::class, 'destroy']);
