<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\AuditLogController;
use App\Controllers\Admin\UserController;
use App\Middleware\AuthMiddleware;

/** @var \App\Core\Router $router */

// Öffentliche Routen
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

// Geschützte Routen mit RBAC-Prüfung
$router->get('/audit', [AuditLogController::class, 'index'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/admin/users', [UserController::class, 'index'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/users', [UserController::class, 'store'], [AuthMiddleware::class, 'can:user.manage']);