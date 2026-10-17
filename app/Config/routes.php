<?php
declare(strict_types=1);

use App\Controllers\Admin\UserController;
use App\Controllers\AuditLogController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Middleware\AuthMiddleware;

/** @var \App\Core\Router $router */

// Öffentliche Routen (Login)
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

// Geschützte Startseite (Dashboard)
$router->get('/', [DashboardController::class, 'index'], [AuthMiddleware::class]);

// Geschützte Routen mit granularer RBAC-Prüfung (Meilenstein 1)
$router->get('/audit', [AuditLogController::class, 'index'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/admin/users', [UserController::class, 'index'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/users', [UserController::class, 'store'], [AuthMiddleware::class, 'can:user.manage']);