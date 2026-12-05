<?php

declare(strict_types=1);

use App\Controllers\ApplicationController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DemoFormController;
use App\Controllers\HomeController;
use App\Controllers\InterviewController;
use App\Controllers\NoteController;
use App\Core\Router;

/**
 * Application route table.
 *
 * @var Router $router
 */

$router->get('/', [HomeController::class, 'index']);

$router->get('/register', [AuthController::class, 'showRegister']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/dashboard', [DashboardController::class, 'index']);

$router->get('/applications', [ApplicationController::class, 'index']);
$router->get('/applications/create', [ApplicationController::class, 'create']);
$router->post('/applications', [ApplicationController::class, 'store']);
$router->get('/applications/{id}', [ApplicationController::class, 'show']);
$router->get('/applications/{id}/edit', [ApplicationController::class, 'edit']);
$router->post('/applications/{id}', [ApplicationController::class, 'update']);
$router->get('/applications/{id}/delete', [ApplicationController::class, 'confirmDelete']);
$router->post('/applications/{id}/delete', [ApplicationController::class, 'destroy']);

$router->get('/applications/{id}/interviews/create', [InterviewController::class, 'create']);
$router->post('/applications/{id}/interviews', [InterviewController::class, 'store']);
$router->get('/applications/{id}/notes/create', [NoteController::class, 'create']);
$router->post('/applications/{id}/notes', [NoteController::class, 'store']);

$router->get('/interviews', [InterviewController::class, 'index']);
$router->get('/interviews/{id}', [InterviewController::class, 'show']);
$router->get('/interviews/{id}/edit', [InterviewController::class, 'edit']);
$router->post('/interviews/{id}', [InterviewController::class, 'update']);
$router->get('/interviews/{id}/delete', [InterviewController::class, 'confirmDelete']);
$router->post('/interviews/{id}/delete', [InterviewController::class, 'destroy']);

$router->get('/notes/{id}/edit', [NoteController::class, 'edit']);
$router->post('/notes/{id}', [NoteController::class, 'update']);
$router->get('/notes/{id}/delete', [NoteController::class, 'confirmDelete']);
$router->post('/notes/{id}/delete', [NoteController::class, 'destroy']);

$router->get('/demo/form', [DemoFormController::class, 'show']);
$router->post('/demo/form', [DemoFormController::class, 'store']);
