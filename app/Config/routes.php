<?php
declare(strict_types=1);

use App\Controllers\Admin\SlaProfileController;
use App\Controllers\Admin\UserController;
use App\Controllers\Api\CollisionController;
use App\Controllers\AuditLogController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\TicketController;
use App\Middleware\AuthMiddleware;

/** @var \App\Core\Router $router */

// Öffentliche Routen (Login)
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);

// Geschützte Startseite (Dashboard)
$router->get('/', [DashboardController::class, 'index'], [AuthMiddleware::class]);

// Ticketing-Kern & Kollaboration (Meilenstein 2 & 3)
$router->get('/tickets', [TicketController::class, 'index'], [AuthMiddleware::class]);
$router->get('/tickets/create-incident', [TicketController::class, 'createIncident'], [AuthMiddleware::class, 'can:ticket.create']);
$router->post('/tickets/incident', [TicketController::class, 'storeIncident'], [AuthMiddleware::class, 'can:ticket.create']);
$router->get('/tickets/create-request', [TicketController::class, 'createRequest'], [AuthMiddleware::class, 'can:ticket.create']);
$router->post('/tickets/request', [TicketController::class, 'storeRequest'], [AuthMiddleware::class, 'can:ticket.create']);
$router->get('/tickets/{id}', [TicketController::class, 'show'], [AuthMiddleware::class]);
$router->post('/tickets/{id}/status', [TicketController::class, 'changeStatus'], [AuthMiddleware::class]);
$router->post('/tickets/{id}/assign', [TicketController::class, 'assign'], [AuthMiddleware::class, 'can:ticket.assign']);
$router->post('/tickets/{id}/priority', [TicketController::class, 'overridePriority'], [AuthMiddleware::class, 'can:sla.override']);
$router->post('/tickets/{id}/subtasks/{subtaskId}/toggle', [TicketController::class, 'toggleSubtask'], [AuthMiddleware::class, 'can:ticket.work']);
$router->post('/tickets/{id}/comments', [TicketController::class, 'addComment'], [AuthMiddleware::class]);
$router->get('/tickets/{id}/attachments/{attachmentId}', [TicketController::class, 'downloadAttachment'], [AuthMiddleware::class]);

// Asynchrone API-Endpunkte (Fetch API / JSON-Envelope)
$router->post('/api/tickets/{id}/heartbeat', [CollisionController::class, 'heartbeat'], [AuthMiddleware::class]);
$router->get('/api/tickets/{id}/heartbeat', [CollisionController::class, 'heartbeat'], [AuthMiddleware::class]);

// Governance, SLA-Konfiguration & Administration (Meilenstein 1 & 3)
$router->get('/audit', [AuditLogController::class, 'index'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/admin/sla', [SlaProfileController::class, 'index'], [AuthMiddleware::class]);
$router->post('/admin/sla/profiles', [SlaProfileController::class, 'updateProfile'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/holidays', [SlaProfileController::class, 'storeHoliday'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/admin/users', [UserController::class, 'index'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/users', [UserController::class, 'store'], [AuthMiddleware::class, 'can:user.manage']);