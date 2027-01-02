<?php
declare(strict_types=1);

use App\Controllers\Admin\AccessGovernanceController;
use App\Controllers\Admin\CategoryController;
use App\Controllers\Admin\CmdbApiKeyController;
use App\Controllers\Admin\CmdbTemplateController;
use App\Controllers\Admin\CsatController;
use App\Controllers\Admin\CustomGroupController;
use App\Controllers\Admin\DeploymentTypeController;
use App\Controllers\Admin\ExternalCmdbController;
use App\Controllers\Admin\GdprController;
use App\Controllers\Admin\OidcSecurityController;
use App\Controllers\Admin\RoleController;
use App\Controllers\Admin\RoutingRuleController;
use App\Controllers\Admin\ScimAdminController;
use App\Controllers\Admin\IncidentIntakeAreaController;
use App\Controllers\Admin\ServiceCenterController;
use App\Controllers\Admin\SlaProfileController;
use App\Controllers\Admin\SystemSettingsController;
use App\Controllers\Admin\TemplateController;
use App\Controllers\Admin\UserController;
use App\Controllers\Admin\VulnerabilityAdminController;
use App\Controllers\Api\CategoryApiController;
use App\Controllers\Api\ChangeApiController;
use App\Controllers\Api\CiTopologyApiController;
use App\Controllers\Api\CmdbDiscoveryApiController;
use App\Controllers\Api\CollisionController;
use App\Controllers\Api\DeflectionController;
use App\Controllers\Api\ExternalCmdbApiController;
use App\Controllers\Api\KpiController;
use App\Controllers\Api\ScimApiController;
use App\Controllers\Api\TemplateApiController;
use App\Controllers\Api\TicketApiController;
use App\Controllers\Api\VulnerabilityApiController;
use App\Controllers\AppearanceController;
use App\Controllers\AuditLogController;
use App\Controllers\AuthController;
use App\Controllers\ChangeController;
use App\Controllers\Api\LocationApiController;
use App\Controllers\CmdbController;
use App\Controllers\LocationController;
use App\Controllers\ContractController;
use App\Controllers\DashboardController;
use App\Controllers\DataManagementController;
use App\Controllers\Api\DataManagementApiController;
use App\Controllers\DocumentationController;
use App\Controllers\FeedbackController;
use App\Controllers\KnowledgeBaseController;
use App\Controllers\LicenseController;
use App\Controllers\LocaleController;
use App\Controllers\MajorIncidentController;
use App\Controllers\OrderController;
use App\Controllers\PasswordResetController;
use App\Controllers\ProfileController;
use App\Controllers\ProfileMfaController;
use App\Controllers\ReportController;
use App\Controllers\SacmController;
use App\Controllers\TicketController;
use App\Controllers\VulnerabilityController;
use App\Middleware\AuthMiddleware;

/** @var \App\Core\Router $router */

// Öffentliche Routen (Login, Kennwortreset, Corporate-Design-CSS F-062 & Sprachsteuerung F-074)
$router->post('/locale', [LocaleController::class, 'switchLocale']);
$router->get('/i18n/{locale}.js', [LocaleController::class, 'serveJsCatalog']);
$router->get('/appearance/custom-scheme.css', [AppearanceController::class, 'serveCustomSchemeCss']);
$router->get('/assets/css/custom-scheme.css', [AppearanceController::class, 'serveCustomSchemeCss']);
$router->get('/appearance/brand-logo-light', [AppearanceController::class, 'serveBrandLogoLight']);
$router->get('/appearance/brand-logo-dark', [AppearanceController::class, 'serveBrandLogoDark']);
$router->get('/appearance/favicon', [AppearanceController::class, 'serveFavicon']);
$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/demo/login', [AuthController::class, 'demoLogin']);
$router->post('/demo/switch-role', [AuthController::class, 'switchDemoRole'], [AuthMiddleware::class]);
$router->post('/api/demo/reset', [\App\Controllers\Api\DemoApiController::class, 'reset']);
$router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
$router->get('/auth/mfa', [AuthController::class, 'showMfaChallenge']);
$router->post('/auth/mfa', [AuthController::class, 'verifyMfaChallenge']);
$router->get('/auth/oidc/redirect', [AuthController::class, 'oidcRedirect']);
$router->get('/auth/oidc/callback', [AuthController::class, 'oidcCallback']);
$router->get('/password-reset', [PasswordResetController::class, 'showForgotPassword']);
$router->post('/password-reset', [PasswordResetController::class, 'sendForgotPassword']);
$router->get('/password-reset/{token}', [PasswordResetController::class, 'showResetPassword']);
$router->post('/password-reset/{token}', [PasswordResetController::class, 'submitResetPassword']);

// Geschützte Startseite (Dashboard) & Eigenes Profil
$router->get('/', [DashboardController::class, 'index'], [AuthMiddleware::class]);
$router->get('/profile', [ProfileController::class, 'show'], [AuthMiddleware::class]);
$router->post('/profile/password', [ProfileController::class, 'updatePassword'], [AuthMiddleware::class]);
$router->post('/profile/location', [ProfileController::class, 'updateLocation'], [AuthMiddleware::class]);

// Eigenständige, modulunabhängige Standortverwaltung (F-126)
$router->get('/locations', [LocationController::class, 'index'], [AuthMiddleware::class, 'can:location.view,location.manage']);
$router->post('/locations', [LocationController::class, 'store'], [AuthMiddleware::class, 'can:location.manage']);
$router->post('/locations/{id}', [LocationController::class, 'update'], [AuthMiddleware::class, 'can:location.manage']);
$router->post('/locations/{id}/toggle', [LocationController::class, 'toggle'], [AuthMiddleware::class, 'can:location.manage']);
$router->post('/locations/{id}/delete', [LocationController::class, 'delete'], [AuthMiddleware::class, 'can:location.manage']);
$router->get('/api/locations/active', [LocationApiController::class, 'active'], [AuthMiddleware::class]);
$router->get('/profile/mfa', [ProfileMfaController::class, 'index'], [AuthMiddleware::class, 'can:user.self_mfa']);
$router->post('/profile/mfa/enable', [ProfileMfaController::class, 'enable'], [AuthMiddleware::class, 'can:user.self_mfa']);
$router->post('/profile/mfa/disable', [ProfileMfaController::class, 'disable'], [AuthMiddleware::class, 'can:user.self_mfa']);
$router->post('/profile/mfa/recovery-codes', [ProfileMfaController::class, 'regenerateRecoveryCodes'], [AuthMiddleware::class, 'can:user.self_mfa']);
$router->get('/profile/notifications', [\App\Controllers\ProfileNotificationController::class, 'index'], [AuthMiddleware::class, 'can:user.notifications.manage']);
$router->post('/profile/notifications', [\App\Controllers\ProfileNotificationController::class, 'save'], [AuthMiddleware::class, 'can:user.notifications.manage']);
$router->get('/profile/deputies', [\App\Controllers\ProfileDeputyController::class, 'index'], [AuthMiddleware::class, 'can:user.deputies.manage']);
$router->post('/profile/deputies', [\App\Controllers\ProfileDeputyController::class, 'store'], [AuthMiddleware::class, 'can:user.deputies.manage']);
$router->post('/profile/deputies/{id}/toggle', [\App\Controllers\ProfileDeputyController::class, 'toggle'], [AuthMiddleware::class, 'can:user.deputies.manage']);
$router->post('/profile/deputies/{id}/delete', [\App\Controllers\ProfileDeputyController::class, 'delete'], [AuthMiddleware::class, 'can:user.deputies.manage']);

// Feature F-040: Topbar-Ergonomie – Benutzerdefinierte Schnellzugriffe & Globale Suche
$router->get('/api/search/global', [\App\Controllers\GlobalSearchController::class, 'search'], [AuthMiddleware::class, 'can:search.global']);
$router->get('/api/quick-links', [\App\Controllers\UserQuickLinkController::class, 'index'], [AuthMiddleware::class, 'can:user.quick_links.manage']);
$router->post('/api/quick-links', [\App\Controllers\UserQuickLinkController::class, 'store'], [AuthMiddleware::class, 'can:user.quick_links.manage']);
$router->post('/api/quick-links/{id}/update', [\App\Controllers\UserQuickLinkController::class, 'update'], [AuthMiddleware::class, 'can:user.quick_links.manage']);
$router->post('/api/quick-links/{id}/delete', [\App\Controllers\UserQuickLinkController::class, 'destroy'], [AuthMiddleware::class, 'can:user.quick_links.manage']);
$router->post('/api/quick-links/reorder', [\App\Controllers\UserQuickLinkController::class, 'reorder'], [AuthMiddleware::class, 'can:user.quick_links.manage']);

// Feature F-076: Persönliche UI-Präferenzen (Tabellen-Spaltenauswahl & -reihenfolge)
$router->post('/api/ui-preferences/tables/{tableKey}', [\App\Controllers\Api\UserUiPreferenceApiController::class, 'saveTable'], [AuthMiddleware::class]);
$router->post('/api/ui-preferences/tables/{tableKey}/reset', [\App\Controllers\Api\UserUiPreferenceApiController::class, 'resetTable'], [AuthMiddleware::class]);

// Universelle Auftrags- & Antragsverwaltung (F-019), abschaltbar über Modul „self_service_orders“ (F-054)
$router->get('/orders', [OrderController::class, 'index'], [AuthMiddleware::class, 'module:self_service_orders']);

// Ticketing-Kern & Kollaboration (Meilenstein 2 & 3)
$router->get('/tickets', [TicketController::class, 'index'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/bulk', [TicketController::class, 'bulkAction'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->get('/tickets/create-incident', [TicketController::class, 'createIncident'], [AuthMiddleware::class, 'can:ticket.create', 'module:ticketing']);
$router->post('/tickets/incident', [TicketController::class, 'storeIncident'], [AuthMiddleware::class, 'can:ticket.create', 'module:ticketing']);
$router->get('/tickets/create-request', [TicketController::class, 'createRequest'], [AuthMiddleware::class, 'can:ticket.create', 'module:ticketing']);
$router->post('/tickets/request', [TicketController::class, 'storeRequest'], [AuthMiddleware::class, 'can:ticket.create', 'module:ticketing']);
// Legacy-Weiterleitung für alte Ticket-Change-URL (F-071)
$router->get('/tickets/create-change', [ChangeController::class, 'redirectLegacyCreate'], [AuthMiddleware::class, 'module:change_management']);

// Eigenständiges Change Management (F-018 / F-071 – unabhängig von Ticketing)
$router->get('/changes', [ChangeController::class, 'index'], [AuthMiddleware::class, 'can:change.view,change.create', 'module:change_management']);
$router->get('/changes/calendar', [ChangeController::class, 'calendar'], [AuthMiddleware::class, 'can:change.view,change.create', 'module:change_management']);
$router->get('/changes/create', [ChangeController::class, 'create'], [AuthMiddleware::class, 'can:change.create', 'module:change_management']);
$router->post('/changes', [ChangeController::class, 'store'], [AuthMiddleware::class, 'can:change.create', 'module:change_management']);
$router->get('/changes/{id}/edit', [ChangeController::class, 'edit'], [AuthMiddleware::class, 'can:change.edit,change.manage,change.create', 'module:change_management']);
$router->post('/changes/{id}/edit', [ChangeController::class, 'update'], [AuthMiddleware::class, 'can:change.edit,change.manage,change.create', 'module:change_management']);
$router->get('/changes/{id}', [ChangeController::class, 'show'], [AuthMiddleware::class, 'module:change_management']);
$router->post('/changes/{id}/phase', [ChangeController::class, 'advancePhase'], [AuthMiddleware::class, 'can:change.implement,change.manage', 'module:change_management']);
$router->post('/changes/{id}/assign', [ChangeController::class, 'assign'], [AuthMiddleware::class, 'can:change.edit,change.manage', 'module:change_management']);
$router->post('/changes/{id}/approvals/decide', [ChangeController::class, 'decideApproval'], [AuthMiddleware::class, 'module:change_management']);
$router->post('/changes/{id}/comments', [ChangeController::class, 'addComment'], [AuthMiddleware::class, 'can:change.view,change.create,change.edit', 'module:change_management']);
$router->post('/changes/{id}/attachments', [ChangeController::class, 'uploadAttachment'], [AuthMiddleware::class, 'can:change.edit,change.create,change.implement', 'module:change_management']);
$router->get('/changes/{id}/attachments/{attachmentId}', [ChangeController::class, 'downloadAttachment'], [AuthMiddleware::class, 'can:change.view,change.create', 'module:change_management']);
$router->post('/changes/{id}/subtasks', [ChangeController::class, 'addSubtask'], [AuthMiddleware::class, 'can:change.edit,change.implement,change.manage', 'module:change_management']);
$router->post('/changes/{id}/subtasks/{subtaskId}/toggle', [ChangeController::class, 'toggleSubtask'], [AuthMiddleware::class, 'can:change.edit,change.implement,change.manage', 'module:change_management']);
$router->post('/changes/{id}/subtasks/{subtaskId}/delete', [ChangeController::class, 'deleteSubtask'], [AuthMiddleware::class, 'can:change.edit,change.manage', 'module:change_management']);
$router->post('/changes/{id}/emails/send', [ChangeController::class, 'sendEmail'], [AuthMiddleware::class, 'can:change.edit,change.implement,change.manage', 'module:change_management']);
$router->post('/changes/{id}/tickets/link', [ChangeController::class, 'linkTicket'], [AuthMiddleware::class, 'can:change.edit,change.manage', 'module:change_management']);
$router->post('/changes/{id}/tickets/unlink', [ChangeController::class, 'unlinkTicket'], [AuthMiddleware::class, 'can:change.edit,change.manage', 'module:change_management']);
$router->get('/api/changes/conflicts', [ChangeApiController::class, 'conflicts'], [AuthMiddleware::class, 'can:change.view,change.create', 'module:change_management']);
$router->get('/api/change-templates/{id}', [ChangeApiController::class, 'templateDetail'], [AuthMiddleware::class, 'can:change.view,change.create,change.manage', 'module:change_management']);

// Eigenständige Change-Vorlagen-Verwaltung (F-071)
$router->get('/admin/change-templates', [\App\Controllers\Admin\ChangeTemplateController::class, 'index'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->get('/admin/change-templates/create', [\App\Controllers\Admin\ChangeTemplateController::class, 'create'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->post('/admin/change-templates', [\App\Controllers\Admin\ChangeTemplateController::class, 'store'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->get('/admin/change-templates/{id}/edit', [\App\Controllers\Admin\ChangeTemplateController::class, 'edit'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->post('/admin/change-templates/{id}', [\App\Controllers\Admin\ChangeTemplateController::class, 'update'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->post('/admin/change-templates/{id}/toggle', [\App\Controllers\Admin\ChangeTemplateController::class, 'toggle'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->post('/admin/change-templates/{id}/delete', [\App\Controllers\Admin\ChangeTemplateController::class, 'delete'], [AuthMiddleware::class, 'can:change.manage', 'module:change_management']);
$router->get('/tickets/ref/{number}', [TicketController::class, 'resolveByNumber'], [AuthMiddleware::class, 'module:ticketing']);
$router->get('/tickets/{id}', [TicketController::class, 'show'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/status', [TicketController::class, 'changeStatus'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/follow-up', [TicketController::class, 'saveFollowUp'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/follow-up/resolve', [TicketController::class, 'resolveFollowUp'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/auto-close-exempt', [TicketController::class, 'toggleAutoCloseExempt'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/assign', [TicketController::class, 'assign'], [AuthMiddleware::class, 'can:ticket.assign', 'module:ticketing']);
$router->post('/tickets/{id}/priority', [TicketController::class, 'overridePriority'], [AuthMiddleware::class, 'can:sla.override', 'module:ticketing']);
$router->post('/tickets/{id}/transfer-center', [TicketController::class, 'transferCenter'], [AuthMiddleware::class, 'can:ticket.transfer_center', 'module:ticketing']);
$router->post('/tickets/{id}/reclassify', [TicketController::class, 'reclassify'], [AuthMiddleware::class, 'can:ticket.reclassify', 'module:ticketing']);
$router->post('/tickets/{id}/reclassify-and-declare-major', [TicketController::class, 'reclassifyAndDeclareMajor'], [AuthMiddleware::class, 'can:ticket.reclassify', 'can:major_incident.declare', 'module:ticketing', 'module:major_incidents']);
$router->post('/tickets/{id}/reclassify-and-problem', [TicketController::class, 'reclassifyAndProblem'], [AuthMiddleware::class, 'can:ticket.reclassify', 'module:ticketing', 'module:problem_management']);
$router->post('/tickets/{id}/subtasks/{subtaskId}/toggle', [TicketController::class, 'toggleSubtask'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/comments', [TicketController::class, 'addComment'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/co-requesters', [TicketController::class, 'addCoRequester'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/co-requesters/{targetUserId}/remove', [TicketController::class, 'removeCoRequester'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/primary-requester', [TicketController::class, 'changePrimaryRequester'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/email', [TicketController::class, 'sendEmail'], [AuthMiddleware::class, 'can:ticket.email.send', 'module:ticketing']);
$router->get('/tickets/{id}/attachments/{attachmentId}', [TicketController::class, 'downloadAttachment'], [AuthMiddleware::class, 'module:ticketing']);

// Meilenstein 4 & F-077: Approvals, Ad-hoc-Genehmigungen, Zuarbeiten & Master-Child Linking
$router->post('/tickets/{id}/collaborations', [TicketController::class, 'addCollaboration'], [AuthMiddleware::class, 'can:ticket.collaborate', 'module:ticketing']);
$router->post('/tickets/{id}/collaborations/{collaborationId}/complete', [TicketController::class, 'completeCollaboration'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/collaborations/{collaborationId}/remove', [TicketController::class, 'removeCollaboration'], [AuthMiddleware::class, 'can:ticket.collaborate', 'module:ticketing']);
$router->post('/tickets/{id}/approvals/request', [TicketController::class, 'requestApproval'], [AuthMiddleware::class, 'can:ticket.approval.request', 'module:ticketing']);
$router->post('/tickets/{id}/approvals/{approvalId}/cancel', [TicketController::class, 'cancelApproval'], [AuthMiddleware::class, 'can:ticket.approval.request', 'module:ticketing']);
$router->post('/tickets/{id}/approvals/decide', [TicketController::class, 'decideApproval'], [AuthMiddleware::class, 'module:ticketing']);
$router->post('/tickets/{id}/link-master', [TicketController::class, 'linkMaster'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/assets/link', [TicketController::class, 'linkAsset'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:cmdb']);
$router->post('/tickets/{id}/assets/{ciId}/unlink', [TicketController::class, 'unlinkAsset'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:cmdb']);
$router->post('/tickets/{id}/apply-workaround', [TicketController::class, 'applyWorkaround'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->post('/tickets/{id}/link-problem', [TicketController::class, 'linkProblem'], [AuthMiddleware::class, 'can:problem.link_incident', 'module:problem_management']);
$router->post('/tickets/{id}/unlink-problem', [TicketController::class, 'unlinkProblem'], [AuthMiddleware::class, 'can:problem.link_incident', 'module:problem_management']);
$router->post('/tickets/{id}/declare-major', [MajorIncidentController::class, 'declareMajor'], [AuthMiddleware::class, 'can:major_incident.declare', 'module:major_incidents']);

// Feature F-031: Problem Management & Ursachenanalyse (RCA)
$router->get('/problems', [\App\Controllers\ProblemController::class, 'index'], [AuthMiddleware::class, 'can:problem.view', 'module:problem_management']);
$router->get('/problems/create', [\App\Controllers\ProblemController::class, 'create'], [AuthMiddleware::class, 'can:problem.create', 'module:problem_management']);
$router->post('/problems', [\App\Controllers\ProblemController::class, 'store'], [AuthMiddleware::class, 'can:problem.create', 'module:problem_management']);
$router->get('/problems/{id}', [\App\Controllers\ProblemController::class, 'show'], [AuthMiddleware::class, 'can:problem.view', 'module:problem_management']);
$router->post('/problems/{id}/rca', [\App\Controllers\ProblemController::class, 'updateRca'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/status', [\App\Controllers\ProblemController::class, 'updateStatus'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/broadcast-workaround', [\App\Controllers\ProblemController::class, 'broadcastWorkaround'], [AuthMiddleware::class, 'can:problem.broadcast', 'module:problem_management']);
$router->post('/problems/{id}/resolve', [\App\Controllers\ProblemController::class, 'resolve'], [AuthMiddleware::class, 'can:problem.close', 'module:problem_management']);
$router->post('/problems/{id}/close', [\App\Controllers\ProblemController::class, 'close'], [AuthMiddleware::class, 'can:problem.close', 'module:problem_management']);
$router->post('/problems/{id}/link-incident', [\App\Controllers\ProblemController::class, 'linkIncident'], [AuthMiddleware::class, 'can:problem.link_incident', 'module:problem_management']);
$router->post('/problems/{id}/unlink-incident/{incidentId}', [\App\Controllers\ProblemController::class, 'unlinkIncident'], [AuthMiddleware::class, 'can:problem.link_incident', 'module:problem_management']);
$router->post('/problems/{id}/link-asset', [\App\Controllers\ProblemController::class, 'linkAsset'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/unlink-asset/{assetId}', [\App\Controllers\ProblemController::class, 'unlinkAsset'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/publish-kedb', [\App\Controllers\ProblemController::class, 'publishKedb'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/create-change', [\App\Controllers\ProblemController::class, 'createChange'], [AuthMiddleware::class, 'can:problem.edit', 'module:problem_management']);
$router->post('/problems/{id}/delete', [\App\Controllers\ProblemController::class, 'delete'], [AuthMiddleware::class, 'can:problem.delete', 'module:problem_management']);
$router->get('/api/problems/search', [\App\Controllers\Api\ProblemApiController::class, 'search'], [AuthMiddleware::class, 'can:problem.view', 'module:problem_management']);
$router->get('/api/problems/search-incidents', [\App\Controllers\Api\ProblemApiController::class, 'searchIncidents'], [AuthMiddleware::class, 'can:problem.view', 'module:problem_management']);

// Feature F-033: Major Incident Management (MIM) & Live-War-Room
$router->get('/major-incidents', [MajorIncidentController::class, 'index'], [AuthMiddleware::class, 'module:major_incidents']);
$router->get('/major-incidents/{id}/war-room', [MajorIncidentController::class, 'warRoom'], [AuthMiddleware::class, 'module:major_incidents']);
$router->post('/major-incidents/{id}/timeline', [MajorIncidentController::class, 'addTimeline'], [AuthMiddleware::class, 'module:major_incidents']);
$router->post('/major-incidents/{id}/timeline/{entryId}/pin', [MajorIncidentController::class, 'togglePin'], [AuthMiddleware::class, 'can:major_incident.manage', 'module:major_incidents']);
$router->post('/major-incidents/{id}/broadcast', [MajorIncidentController::class, 'broadcast'], [AuthMiddleware::class, 'can:major_incident.broadcast', 'module:major_incidents']);
$router->post('/major-incidents/{id}/status', [MajorIncidentController::class, 'updateStatus'], [AuthMiddleware::class, 'can:major_incident.manage', 'module:major_incidents']);
$router->post('/major-incidents/{id}/responders', [MajorIncidentController::class, 'addResponder'], [AuthMiddleware::class, 'can:major_incident.manage', 'module:major_incidents']);
$router->post('/major-incidents/{id}/responders/{userId}/delete', [MajorIncidentController::class, 'removeResponder'], [AuthMiddleware::class, 'can:major_incident.manage', 'module:major_incidents']);
$router->get('/major-incidents/{id}/pir', [MajorIncidentController::class, 'pir'], [AuthMiddleware::class, 'can:major_incident.view', 'module:major_incidents']);
$router->post('/major-incidents/{id}/pir', [MajorIncidentController::class, 'savePir'], [AuthMiddleware::class, 'can:major_incident.close', 'module:major_incidents']);
$router->get('/api/major-incidents/{id}/timeline', [\App\Controllers\Api\MajorIncidentApiController::class, 'timeline'], [AuthMiddleware::class, 'module:major_incidents']);
$router->post('/api/major-incidents/{id}/timeline', [\App\Controllers\Api\MajorIncidentApiController::class, 'addTimelineEntry'], [AuthMiddleware::class, 'module:major_incidents']);

// Feature F-032: Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros
$router->get('/admin/canned-responses', [\App\Controllers\Admin\CannedResponseAdminController::class, 'index'], [AuthMiddleware::class, 'can:canned_response.view,canned_response.manage', 'module:canned_responses_macros']);
$router->post('/admin/canned-responses', [\App\Controllers\Admin\CannedResponseAdminController::class, 'store'], [AuthMiddleware::class, 'can:canned_response.manage', 'module:canned_responses_macros']);
$router->post('/admin/canned-responses/{id}', [\App\Controllers\Admin\CannedResponseAdminController::class, 'update'], [AuthMiddleware::class, 'can:canned_response.manage', 'module:canned_responses_macros']);
$router->post('/admin/canned-responses/{id}/toggle', [\App\Controllers\Admin\CannedResponseAdminController::class, 'toggle'], [AuthMiddleware::class, 'can:canned_response.manage', 'module:canned_responses_macros']);
$router->post('/admin/canned-responses/{id}/delete', [\App\Controllers\Admin\CannedResponseAdminController::class, 'delete'], [AuthMiddleware::class, 'can:canned_response.manage', 'module:canned_responses_macros']);

$router->get('/admin/macros', [\App\Controllers\Admin\MacroAdminController::class, 'index'], [AuthMiddleware::class, 'can:macro.view,macro.manage', 'module:canned_responses_macros']);
$router->post('/admin/macros', [\App\Controllers\Admin\MacroAdminController::class, 'store'], [AuthMiddleware::class, 'can:macro.manage', 'module:canned_responses_macros']);
$router->post('/admin/macros/{id}', [\App\Controllers\Admin\MacroAdminController::class, 'update'], [AuthMiddleware::class, 'can:macro.manage', 'module:canned_responses_macros']);
$router->post('/admin/macros/{id}/toggle', [\App\Controllers\Admin\MacroAdminController::class, 'toggle'], [AuthMiddleware::class, 'can:macro.manage', 'module:canned_responses_macros']);
$router->post('/admin/macros/{id}/delete', [\App\Controllers\Admin\MacroAdminController::class, 'delete'], [AuthMiddleware::class, 'can:macro.manage', 'module:canned_responses_macros']);

$router->get('/api/canned-responses', [\App\Controllers\Api\MacroApiController::class, 'listCannedResponses'], [AuthMiddleware::class, 'can:canned_response.use,canned_response.view,canned_response.manage,ticket.work', 'module:canned_responses_macros']);
$router->get('/api/macros', [\App\Controllers\Api\MacroApiController::class, 'listMacros'], [AuthMiddleware::class, 'can:macro.use,macro.view,macro.manage,ticket.work', 'module:canned_responses_macros']);
$router->post('/api/tickets/{id}/apply-macro', [\App\Controllers\Api\MacroApiController::class, 'applyMacro'], [AuthMiddleware::class, 'can:macro.use,macro.manage,ticket.work', 'module:canned_responses_macros']);
$router->post('/tickets/{id}/apply-macro', [\App\Controllers\Api\MacroApiController::class, 'applyMacro'], [AuthMiddleware::class, 'can:macro.use,macro.manage,ticket.work', 'module:canned_responses_macros']);

// Meilenstein 4: CMDB & Configuration Items
$router->get('/cmdb', [CmdbController::class, 'index'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.manage', 'module:cmdb']);
$router->post('/cmdb', [CmdbController::class, 'store'], [AuthMiddleware::class, 'can:cmdb.manage,ticket.work', 'module:cmdb']);
$router->get('/cmdb/number-preview', [CmdbController::class, 'numberPreview'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.manage,ticket.work', 'module:cmdb']);

// F-043: Service Configuration Management (SACM) – Spezifische Routen vor Wildcard /cmdb/{id}
$router->get('/cmdb/baselines', [SacmController::class, 'baselines'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.baseline_manage', 'module:cmdb']);
$router->post('/cmdb/baselines', [SacmController::class, 'createBaseline'], [AuthMiddleware::class, 'can:cmdb.baseline_manage', 'module:cmdb']);
$router->get('/cmdb/baselines/{id}', [SacmController::class, 'showBaseline'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.baseline_manage', 'module:cmdb']);
$router->get('/cmdb/baselines/{id}/diff', [SacmController::class, 'diffBaseline'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.baseline_manage', 'module:cmdb']);
$router->post('/cmdb/baselines/{id}/approve', [SacmController::class, 'approveBaseline'], [AuthMiddleware::class, 'can:cmdb.baseline_manage', 'module:cmdb']);
$router->get('/cmdb/drifts', [SacmController::class, 'drifts'], [AuthMiddleware::class, 'can:cmdb.drift_view,cmdb.drift_manage', 'module:cmdb']);
$router->post('/cmdb/drifts/{id}/resolve', [SacmController::class, 'resolveDrift'], [AuthMiddleware::class, 'can:cmdb.drift_manage', 'module:cmdb']);
$router->get('/cmdb/health', [SacmController::class, 'health'], [AuthMiddleware::class, 'can:cmdb.view,cmdb.policy_manage', 'module:cmdb']);
$router->post('/cmdb/health/run', [SacmController::class, 'runHealthAudit'], [AuthMiddleware::class, 'can:cmdb.policy_manage', 'module:cmdb']);
$router->post('/cmdb/health/rules', [SacmController::class, 'storePolicyRule'], [AuthMiddleware::class, 'can:cmdb.policy_manage', 'module:cmdb']);
$router->post('/cmdb/health/rules/{ruleId}', [SacmController::class, 'updatePolicyRule'], [AuthMiddleware::class, 'can:cmdb.policy_manage', 'module:cmdb']);
$router->post('/cmdb/health/rules/{ruleId}/toggle', [SacmController::class, 'togglePolicyRule'], [AuthMiddleware::class, 'can:cmdb.policy_manage', 'module:cmdb']);
$router->post('/cmdb/health/rules/{ruleId}/delete', [SacmController::class, 'deletePolicyRule'], [AuthMiddleware::class, 'can:cmdb.policy_manage', 'module:cmdb']);
$router->get('/cmdb/{id}/topology', [SacmController::class, 'topology'], [AuthMiddleware::class, 'can:cmdb.topology_view', 'module:cmdb']);
$router->post('/cmdb/changes/{id}/apply-attributes', [SacmController::class, 'applyChangeAttributes'], [AuthMiddleware::class, 'can:change.edit', 'module:change_management', 'module:cmdb']);

// F-043 API: Topologie & Blast-Radius
$router->get('/api/v1/cmdb/{id}/topology', [CiTopologyApiController::class, 'graph'], [AuthMiddleware::class, 'can:cmdb.topology_view', 'module:cmdb']);
$router->get('/api/v1/cmdb/{id}/blast-radius', [CiTopologyApiController::class, 'blastRadius'], [AuthMiddleware::class, 'can:cmdb.topology_view', 'module:cmdb']);

// F-010: Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery)
$router->get('/admin/cmdb/{id}/label', [CmdbController::class, 'showLabel'], [AuthMiddleware::class, 'can:cmdb.view', 'module:cmdb']);
$router->get('/cmdb/{id}/label', [CmdbController::class, 'showLabel'], [AuthMiddleware::class, 'can:cmdb.view', 'module:cmdb']);
$router->get('/cmdb/scan/{assetTag}', [CmdbController::class, 'mobileScan'], [AuthMiddleware::class, 'can:cmdb.view', 'module:cmdb']);

// F-010: CMDB Discovery API-Keys Verwaltung
$router->get('/admin/cmdb/api-keys', [CmdbApiKeyController::class, 'index'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/api-keys', [CmdbApiKeyController::class, 'store'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/api-keys/{id}/toggle', [CmdbApiKeyController::class, 'toggle'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/api-keys/{id}/delete', [CmdbApiKeyController::class, 'delete'], [AuthMiddleware::class, 'can:cmdb.manage']);

// CMDB Attribut-Vorlagen & Gerätetypen (Standard + benutzerdefiniert, F-107, F-109)
$router->get('/admin/cmdb/templates', [CmdbTemplateController::class, 'index'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->get('/admin/cmdb/templates/create', [CmdbTemplateController::class, 'create'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/templates', [CmdbTemplateController::class, 'store'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/templates/{type}/delete', [CmdbTemplateController::class, 'delete'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->get('/admin/cmdb/templates/{type}', [CmdbTemplateController::class, 'edit'], [AuthMiddleware::class, 'can:cmdb.manage']);
$router->post('/admin/cmdb/templates/{type}', [CmdbTemplateController::class, 'update'], [AuthMiddleware::class, 'can:cmdb.manage']);

// F-010 API: Authentifizierte REST-Schnittstelle für externe Scanner (Lansweeper, Intune, OCS)
$router->post('/api/v1/cmdb/ingest', [CmdbDiscoveryApiController::class, 'ingest'], ['module:cmdb']);

// F-015: CMDB Options & Attributes API für dynamische Formulare
$router->get('/api/cmdb/options', [CmdbController::class, 'options'], [AuthMiddleware::class, 'can:cmdb.view,ticket.create,ticket.work', 'module:cmdb']);
$router->get('/api/cmdb/{id}/attributes', [CmdbController::class, 'attributes'], [AuthMiddleware::class, 'can:cmdb.view,ticket.work,ticket.create', 'module:cmdb']);

// F-108: Download des abhängigkeitsfreien Linux-SBOM-Generators (muss vor Wildcard /cmdb/{id} stehen)
$router->get('/cmdb/sbom/linux-script', [CmdbController::class, 'downloadLinuxSbomScript'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);

// CI-Detailansichten & Modifikationen (Wildcard /cmdb/{id} muss nach allen spezifischen /cmdb/* Routen stehen)
$router->get('/cmdb/{id}/edit', [CmdbController::class, 'edit'], [AuthMiddleware::class, 'can:cmdb.manage,ticket.work', 'module:cmdb']);
$router->post('/cmdb/{id}', [CmdbController::class, 'update'], [AuthMiddleware::class, 'can:cmdb.manage,ticket.work', 'module:cmdb']);
$router->post('/cmdb/{id}/status', [CmdbController::class, 'updateStatus'], [AuthMiddleware::class, 'can:cmdb.manage,ticket.work', 'module:cmdb']);
$router->post('/cmdb/{id}/assign-user', [CmdbController::class, 'assignUser'], [AuthMiddleware::class, 'can:cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/unassign-user', [CmdbController::class, 'unassignUser'], [AuthMiddleware::class, 'can:cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/relationships', [CmdbController::class, 'addRelationship'], [AuthMiddleware::class, 'can:cmdb.manage,ticket.work', 'module:cmdb']);
$router->post('/cmdb/{id}/dispose', [CmdbController::class, 'dispose'], [AuthMiddleware::class, 'can:asset.dispose', 'module:contract_and_license_management']);
$router->post('/cmdb/{id}/security-classification', [CmdbController::class, 'updateSecurityClassification'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/access-control', [CmdbController::class, 'updateAccessControl'], [AuthMiddleware::class, 'can:cmdb.manage,irm.admin,irm.entitlements.manage,irm.ci.manage_entitlements', 'module:cmdb']);
$router->post('/cmdb/{id}/sbom/upload', [CmdbController::class, 'uploadSbom'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/sbom/documents/delete', [CmdbController::class, 'deleteSbomDocument'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/sbom/osv-sync', [CmdbController::class, 'syncCiOsv'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage,vulnerability.triage,vulnerability.settings.manage', 'module:cmdb', 'module:vulnerability_management']);
$router->post('/cmdb/{id}/components', [CmdbController::class, 'addSoftwareComponent'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);
$router->post('/cmdb/{id}/components/{componentId}/delete', [CmdbController::class, 'deleteSoftwareComponent'], [AuthMiddleware::class, 'can:cmdb.sbom.manage,cmdb.manage', 'module:cmdb']);
$router->get('/cmdb/{id}', [CmdbController::class, 'show'], [AuthMiddleware::class, 'module:cmdb']);

// Meilenstein 4: Wissensdatenbank (Knowledge Base & Handbücher)
$router->get('/kb', [KnowledgeBaseController::class, 'index'], [AuthMiddleware::class, 'module:knowledge_base']);
$router->get('/kb/manual/user', [KnowledgeBaseController::class, 'userManual'], [AuthMiddleware::class]);
$router->get('/kb/manual/admin', [KnowledgeBaseController::class, 'adminManual'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/knowledge-base', [KnowledgeBaseController::class, 'index'], [AuthMiddleware::class, 'module:knowledge_base']);
$router->post('/kb', [KnowledgeBaseController::class, 'store'], [AuthMiddleware::class, 'can:kb.manage,ticket.work', 'module:knowledge_base']);
$router->get('/kb/{id}/edit', [KnowledgeBaseController::class, 'edit'], [AuthMiddleware::class, 'can:kb.manage,ticket.work', 'module:knowledge_base']);
$router->post('/kb/{id}/edit', [KnowledgeBaseController::class, 'update'], [AuthMiddleware::class, 'can:kb.manage,ticket.work', 'module:knowledge_base']);
$router->post('/kb/{id}/delete', [KnowledgeBaseController::class, 'delete'], [AuthMiddleware::class, 'can:kb.manage,ticket.work', 'module:knowledge_base']);
$router->get('/kb/{id}', [KnowledgeBaseController::class, 'show'], [AuthMiddleware::class, 'module:knowledge_base']);
$router->post('/kb/{id}/helpful', [KnowledgeBaseController::class, 'helpful'], [AuthMiddleware::class, 'module:knowledge_base']);

// F-037: Einheitliches, rollenbasiertes Dokumentations-Center & Handbücher
$router->get('/documentation', [DocumentationController::class, 'index'], [AuthMiddleware::class]);
$router->get('/documentation/admin', [DocumentationController::class, 'admin'], [AuthMiddleware::class]);
$router->get('/documentation/user', [DocumentationController::class, 'user'], [AuthMiddleware::class]);

// Meilenstein 5: Enterprise Reporting, KPI & DSGVO
$router->get('/reports', [ReportController::class, 'index'], [AuthMiddleware::class, 'can:report.view,audit.view', 'module:reporting_csat']);
$router->get('/reports/export', [ReportController::class, 'export'], [AuthMiddleware::class, 'can:report.export,audit.view', 'module:reporting_csat']);
$router->get('/revisor', [AuditLogController::class, 'revisor'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/revisor/export', [AuditLogController::class, 'exportCsv'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/admin/gdpr', [GdprController::class, 'index'], [AuthMiddleware::class, 'can:gdpr.execute,system.settings']);
$router->post('/admin/gdpr/run', [GdprController::class, 'run'], [AuthMiddleware::class, 'can:gdpr.execute,system.settings']);

// Asynchrone API-Endpunkte (Fetch API / JSON-Envelope)
$router->post('/api/tickets/{id}/heartbeat', [CollisionController::class, 'heartbeat'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing']);
$router->get('/api/deflection', [DeflectionController::class, 'suggest'], [AuthMiddleware::class]);
$router->get('/api/kpi', [KpiController::class, 'getMetrics'], [AuthMiddleware::class, 'can:report.view,audit.view', 'module:reporting_csat']);

// Governance, SLA-Konfiguration & Administration (Meilenstein 1 & 3)
$router->get('/audit', [AuditLogController::class, 'index'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/audit/export', [AuditLogController::class, 'exportCsv'], [AuthMiddleware::class, 'can:audit.view']);
$router->get('/admin/sla', [SlaProfileController::class, 'index'], [AuthMiddleware::class, 'can:system.settings,sla.override']);
$router->post('/admin/sla/matrix', [SlaProfileController::class, 'updatePriorityMatrix'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/matrix/reset', [SlaProfileController::class, 'resetPriorityMatrix'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/profiles', [SlaProfileController::class, 'updateProfile'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/holidays', [SlaProfileController::class, 'storeHoliday'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/holidays/update', [SlaProfileController::class, 'updateHoliday'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/holidays/delete', [SlaProfileController::class, 'deleteHoliday'], [AuthMiddleware::class, 'can:system.settings']);

// Ticket-Routing & Dispatching-Regeln (Option C)
$router->get('/admin/routing', [RoutingRuleController::class, 'index'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/routing/rules', [RoutingRuleController::class, 'store'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/routing/rules/update', [RoutingRuleController::class, 'update'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/routing/rules/delete', [RoutingRuleController::class, 'delete'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/routing/rules/toggle', [RoutingRuleController::class, 'toggle'], [AuthMiddleware::class, 'can:system.settings']);

// Legacy-Weiterleitung für /admin/sla/routing-rules
$router->post('/admin/sla/routing-rules', [RoutingRuleController::class, 'store'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/routing-rules/update', [RoutingRuleController::class, 'update'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/routing-rules/delete', [RoutingRuleController::class, 'delete'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/sla/routing-rules/toggle', [RoutingRuleController::class, 'toggle'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/admin/users', [UserController::class, 'index'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/users', [UserController::class, 'store'], [AuthMiddleware::class, 'can:user.manage']);
$router->get('/admin/users/{id}/edit', [UserController::class, 'edit'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/users/{id}/edit', [UserController::class, 'update'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/users/{id}/toggle-active', [UserController::class, 'toggleActive'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/users/{id}/send-password-reset', [UserController::class, 'sendPasswordResetMail'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/users/{id}/reset-failed-logins', [UserController::class, 'resetFailedLogins'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/users/{id}/reset-mfa', [OidcSecurityController::class, 'resetUserMfa'], [AuthMiddleware::class, 'can:auth_security.manage']);

// F-007: OIDC Single Sign-On & MFA-Richtlinien
$router->get('/admin/security/sso', [OidcSecurityController::class, 'index'], [AuthMiddleware::class, 'can:auth_security.view']);
$router->post('/admin/security/sso', [OidcSecurityController::class, 'save'], [AuthMiddleware::class, 'can:auth_security.manage']);
$router->post('/api/security/sso/test', [OidcSecurityController::class, 'testConnection'], [AuthMiddleware::class, 'can:auth_security.manage']);

// F-132: Zugriffs- & Organisations-Governance-Übersicht (rein lesend, Revisor-kompatibel) & eigenständige Gruppenverwaltung
$router->get('/admin/access-overview', [AccessGovernanceController::class, 'index'], [AuthMiddleware::class, 'can:user.view,service_center.manage,irm.positions.manage,audit.view,system.settings']);
$router->get('/admin/groups', [CustomGroupController::class, 'index'], [AuthMiddleware::class, 'can:service_center.manage,user.view,audit.view']);
$router->post('/admin/groups', [CustomGroupController::class, 'store'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/groups/{id}', [CustomGroupController::class, 'update'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/groups/{id}/delete', [CustomGroupController::class, 'delete'], [AuthMiddleware::class, 'can:service_center.manage']);

// F-004, F-042 & F-097: Rollen- & Berechtigungsverwaltung sowie dynamisches 4-Augen-Prinzip
$router->get('/admin/roles', [RoleController::class, 'index'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/roles', [RoleController::class, 'store'], [AuthMiddleware::class, 'can:role.manage']);
$router->get('/admin/roles/dual-control', [RoleController::class, 'dualControlSettings'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/roles/dual-control', [RoleController::class, 'updateDualControlSettings'], [AuthMiddleware::class, 'can:role.manage']);
$router->post('/admin/roles/{id}', [RoleController::class, 'update'], [AuthMiddleware::class, 'can:role.manage']);
$router->get('/admin/roles/{id}/permissions', [RoleController::class, 'editPermissions'], [AuthMiddleware::class, 'can:user.view']);
$router->post('/admin/roles/{id}/permissions', [RoleController::class, 'updatePermissions'], [AuthMiddleware::class, 'can:role.manage']);
$router->post('/admin/roles/{id}/users', [RoleController::class, 'assignUsers'], [AuthMiddleware::class, 'can:user.manage']);
$router->post('/admin/roles/{id}/delete', [RoleController::class, 'delete'], [AuthMiddleware::class, 'can:role.manage']);
$router->post('/admin/roles/permission-grants/{id}/approve', [RoleController::class, 'approvePermissionGrant'], [AuthMiddleware::class, 'can:role.manage']);
$router->post('/admin/roles/permission-grants/{id}/reject', [RoleController::class, 'rejectPermissionGrant'], [AuthMiddleware::class, 'can:role.manage']);

// F-003: LDAP/LDAPS-Integration
$router->get('/admin/ldap', [\App\Controllers\Admin\LdapController::class, 'index'], [AuthMiddleware::class, 'can:ldap.view']);
$router->post('/admin/ldap', [\App\Controllers\Admin\LdapController::class, 'save'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->post('/admin/ldap/mappings', [\App\Controllers\Admin\LdapController::class, 'saveMapping'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->post('/admin/ldap/mappings/{id}/delete', [\App\Controllers\Admin\LdapController::class, 'deleteMapping'], [AuthMiddleware::class, 'can:ldap.manage']);

// F-003 API: Asynchrone LDAP-Diagnose & Sofort-Sync
$router->post('/api/ldap/test-connection', [\App\Controllers\Api\LdapApiController::class, 'testConnection'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->post('/api/ldap/test-bind', [\App\Controllers\Api\LdapApiController::class, 'testBind'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->post('/api/ldap/test-query', [\App\Controllers\Api\LdapApiController::class, 'testQuery'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->get('/api/ldap/browse-groups', [\App\Controllers\Api\LdapApiController::class, 'browseGroups'], [AuthMiddleware::class, 'can:ldap.manage']);
$router->post('/api/ldap/sync-now', [\App\Controllers\Api\LdapApiController::class, 'syncNow'], [AuthMiddleware::class, 'can:ldap.sync']);

// F-001: Ticket- & Katalog-Vorlagen WebGUI
$router->get('/admin/templates', [TemplateController::class, 'index'], [AuthMiddleware::class, 'can:template.view']);
$router->get('/admin/templates/create', [TemplateController::class, 'create'], [AuthMiddleware::class, 'can:template.manage']);
$router->post('/admin/templates', [TemplateController::class, 'store'], [AuthMiddleware::class, 'can:template.manage']);
$router->get('/admin/templates/{id}/edit', [TemplateController::class, 'edit'], [AuthMiddleware::class, 'can:template.manage']);
$router->post('/admin/templates/{id}', [TemplateController::class, 'update'], [AuthMiddleware::class, 'can:template.manage']);
$router->post('/admin/templates/{id}/toggle', [TemplateController::class, 'toggle'], [AuthMiddleware::class, 'can:template.manage']);
$router->post('/admin/templates/{id}/delete', [TemplateController::class, 'delete'], [AuthMiddleware::class, 'can:template.manage']);

// F-001 API: Asynchrones Nachladen von Vorlagendaten
$router->get('/api/templates/{id}', [TemplateApiController::class, 'show'], [AuthMiddleware::class]);

// F-018: Verwaltbare Ausbringungstypen für das Change Management
$router->get('/admin/change-deployment-types', [DeploymentTypeController::class, 'index'], [AuthMiddleware::class, 'can:template.view,change.manage']);
$router->post('/admin/change-deployment-types', [DeploymentTypeController::class, 'store'], [AuthMiddleware::class, 'can:template.manage,change.manage']);
$router->post('/admin/change-deployment-types/{id}', [DeploymentTypeController::class, 'update'], [AuthMiddleware::class, 'can:template.manage,change.manage']);
$router->post('/admin/change-deployment-types/{id}/toggle', [DeploymentTypeController::class, 'toggle'], [AuthMiddleware::class, 'can:template.manage,change.manage']);

// F-044: Zentrales Kategorien-Management & n:m Service-Center-Zuordnung
$router->get('/admin/categories', [CategoryController::class, 'index'], [AuthMiddleware::class, 'can:category.view']);
$router->get('/admin/categories/create', [CategoryController::class, 'create'], [AuthMiddleware::class, 'can:category.manage']);
$router->post('/admin/categories', [CategoryController::class, 'store'], [AuthMiddleware::class, 'can:category.manage']);
$router->get('/admin/categories/{id}/edit', [CategoryController::class, 'edit'], [AuthMiddleware::class, 'can:category.manage']);
$router->post('/admin/categories/{id}', [CategoryController::class, 'update'], [AuthMiddleware::class, 'can:category.manage']);
$router->post('/admin/categories/{id}/toggle', [CategoryController::class, 'toggle'], [AuthMiddleware::class, 'can:category.manage']);
$router->post('/admin/categories/{id}/delete', [CategoryController::class, 'delete'], [AuthMiddleware::class, 'can:category.manage']);

// F-044 API: Kategorien für Service-Center / Scopes
$router->get('/api/categories', [CategoryApiController::class, 'index'], [AuthMiddleware::class]);

// F-045: Bidirektionaler externer CMDB-Connector & i-doit-Integration
$router->get('/admin/cmdb/external', [ExternalCmdbController::class, 'index'], [AuthMiddleware::class, 'can:cmdb.external.manage,cmdb.external.sync']);
$router->get('/admin/cmdb/external/create', [ExternalCmdbController::class, 'create'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external', [ExternalCmdbController::class, 'store'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->get('/admin/cmdb/external/{id}/edit', [ExternalCmdbController::class, 'edit'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external/{id}', [ExternalCmdbController::class, 'update'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external/{id}/toggle', [ExternalCmdbController::class, 'toggle'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external/{id}/delete', [ExternalCmdbController::class, 'delete'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external/{id}/test', [ExternalCmdbController::class, 'testConnection'], [AuthMiddleware::class, 'can:cmdb.external.manage']);
$router->post('/admin/cmdb/external/{id}/sync-now', [ExternalCmdbController::class, 'syncNow'], [AuthMiddleware::class, 'can:cmdb.external.sync']);
$router->get('/admin/cmdb/external/conflicts', [ExternalCmdbController::class, 'conflicts'], [AuthMiddleware::class, 'can:cmdb.external.resolve_conflicts']);
$router->post('/admin/cmdb/external/conflicts/{id}/resolve', [ExternalCmdbController::class, 'resolveConflict'], [AuthMiddleware::class, 'can:cmdb.external.resolve_conflicts']);

// F-045 API: Externer CMDB Webhook
$router->post('/api/cmdb/external/webhook', [ExternalCmdbApiController::class, 'webhook'], ['module:cmdb']);

// F-127: Admin-konfigurierbare Störungs-Einstiegsbereiche (Stufe 1)
$router->get('/admin/incident-intake-areas', [IncidentIntakeAreaController::class, 'index'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/incident-intake-areas', [IncidentIntakeAreaController::class, 'store'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/incident-intake-areas/{id}', [IncidentIntakeAreaController::class, 'update'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/incident-intake-areas/{id}/toggle', [IncidentIntakeAreaController::class, 'toggle'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/incident-intake-areas/{id}/delete', [IncidentIntakeAreaController::class, 'delete'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);

// F-002: Multi-Service-Center (ESM) Administration & Agent-Zuweisung
$router->get('/admin/service-centers', [ServiceCenterController::class, 'index'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers', [ServiceCenterController::class, 'store'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/{id}', [ServiceCenterController::class, 'update'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/{id}/agents', [ServiceCenterController::class, 'assignAgents'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/{id}/decommission', [ServiceCenterController::class, 'decommission'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/{id}/reactivate', [ServiceCenterController::class, 'reactivate'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/groups', [CustomGroupController::class, 'store'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/groups/{id}', [CustomGroupController::class, 'update'], [AuthMiddleware::class, 'can:service_center.manage']);
$router->post('/admin/service-centers/groups/{id}/delete', [CustomGroupController::class, 'delete'], [AuthMiddleware::class, 'can:service_center.manage']);

// F-002 API: Asynchrone Ticket-Übergabe an anderes Service-Center (Transfer)
$router->post('/api/tickets/{id}/transfer-center', [TicketApiController::class, 'transferCenter'], [AuthMiddleware::class, 'can:ticket.transfer_center', 'module:ticketing']);

// F-005: Multi-Account & MS Graph E-Mail-Integration
$router->get('/admin/mail-accounts', [\App\Controllers\Admin\MailAccountController::class, 'index'], [AuthMiddleware::class, 'can:mail_account.view']);
$router->get('/admin/mail-accounts/create', [\App\Controllers\Admin\MailAccountController::class, 'create'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/admin/mail-accounts', [\App\Controllers\Admin\MailAccountController::class, 'store'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->get('/admin/mail-accounts/{id}/edit', [\App\Controllers\Admin\MailAccountController::class, 'edit'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/admin/mail-accounts/{id}', [\App\Controllers\Admin\MailAccountController::class, 'update'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/admin/mail-accounts/{id}/toggle', [\App\Controllers\Admin\MailAccountController::class, 'toggle'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/admin/mail-accounts/{id}/delete', [\App\Controllers\Admin\MailAccountController::class, 'delete'], [AuthMiddleware::class, 'can:mail_account.manage']);

// F-005 API: Asynchrone Graph-Diagnose & Sofort-Ingest
$router->post('/api/admin/mail-accounts/test-connection', [\App\Controllers\Api\MailAccountApiController::class, 'testConnection'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/api/admin/mail-accounts/{id}/send-test', [\App\Controllers\Api\MailAccountApiController::class, 'sendTest'], [AuthMiddleware::class, 'can:mail_account.manage']);
$router->post('/api/admin/mail-accounts/{id}/poll-now', [\App\Controllers\Api\MailAccountApiController::class, 'pollNow'], [AuthMiddleware::class, 'can:mail_account.manage']);

// F-006: Zentrale Mail-Administration & Service-Center-Postfachverwaltung
$router->get('/admin/mail', [\App\Controllers\Admin\MailAdministrationController::class, 'index'], [AuthMiddleware::class, 'can:mail.manage,mail_account.view,mail_account.manage,mail_monitor.view']);
$router->get('/admin/mail/center-profiles', [\App\Controllers\Admin\MailAdministrationController::class, 'centerProfiles'], [AuthMiddleware::class, 'can:mail.manage']);
$router->get('/admin/mail/center-profiles/{id}/edit', [\App\Controllers\Admin\MailAdministrationController::class, 'editCenterProfile'], [AuthMiddleware::class, 'can:mail.manage']);
$router->post('/admin/mail/center-profiles/{id}', [\App\Controllers\Admin\MailAdministrationController::class, 'saveCenterProfile'], [AuthMiddleware::class, 'can:mail.manage']);
$router->get('/admin/mail/settings', [\App\Controllers\Admin\MailAdministrationController::class, 'settings'], [AuthMiddleware::class, 'can:mail.manage']);
$router->post('/admin/mail/settings', [\App\Controllers\Admin\MailAdministrationController::class, 'saveSettings'], [AuthMiddleware::class, 'can:mail.manage']);
$router->get('/api/admin/mail/settings/check-sender-mailbox', [\App\Controllers\Admin\MailAdministrationController::class, 'checkSenderMailbox'], [AuthMiddleware::class, 'can:mail.manage']);
$router->get('/admin/mail/templates/{key}/edit', [\App\Controllers\Admin\MailAdministrationController::class, 'editTemplate'], [AuthMiddleware::class, 'can:mail.manage,mail_account.view,mail_monitor.view']);
$router->post('/admin/mail/templates/{key}', [\App\Controllers\Admin\MailAdministrationController::class, 'saveTemplate'], [AuthMiddleware::class, 'can:mail.manage']);
$router->post('/admin/mail/templates/{key}/reset', [\App\Controllers\Admin\MailAdministrationController::class, 'resetTemplate'], [AuthMiddleware::class, 'can:mail.manage']);

// F-006: Mail-Monitor WebGUI
$router->get('/admin/mail/monitor', [\App\Controllers\Admin\MailMonitorController::class, 'index'], [AuthMiddleware::class, 'can:mail_monitor.view']);

// F-006 API: Mail-Monitor Aktionen (Queue Retry, Cancel, Ingest Reprocess)
$router->post('/api/admin/mail/queue/{id}/retry', [\App\Controllers\Api\MailMonitorApiController::class, 'retryQueue'], [AuthMiddleware::class, 'can:mail_queue.manage']);
$router->post('/api/admin/mail/queue/retry-failed', [\App\Controllers\Api\MailMonitorApiController::class, 'retryFailedBatch'], [AuthMiddleware::class, 'can:mail_queue.manage']);
$router->post('/api/admin/mail/queue/{id}/cancel', [\App\Controllers\Api\MailMonitorApiController::class, 'cancelQueue'], [AuthMiddleware::class, 'can:mail_queue.manage']);
$router->post('/api/admin/mail/ingest/{id}/reprocess', [\App\Controllers\Api\MailMonitorApiController::class, 'reprocessIngest'], [AuthMiddleware::class, 'can:mail_queue.manage']);
$router->post('/api/admin/mail/ingest/{id}/discard', [\App\Controllers\Api\MailMonitorApiController::class, 'discardIngest'], [AuthMiddleware::class, 'can:mail_queue.manage']);

// F-009: Service-Status-Page, Wartungsfenster & Incident-Broadcast-Banner
$router->get('/status', [\App\Controllers\StatusPageController::class, 'index'], ['module:status_page']);
$router->post('/status/subscribe', [\App\Controllers\StatusPageController::class, 'subscribe'], ['module:status_page']);

$router->get('/admin/services', [\App\Controllers\Admin\StatusController::class, 'index'], [AuthMiddleware::class, 'can:service_status.view', 'module:status_page']);
$router->post('/admin/services', [\App\Controllers\Admin\StatusController::class, 'storeService'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/{id}', [\App\Controllers\Admin\StatusController::class, 'updateService'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/{id}/delete', [\App\Controllers\Admin\StatusController::class, 'deleteService'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/broadcast', [\App\Controllers\Admin\StatusController::class, 'storeBroadcast'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/broadcast/{id}', [\App\Controllers\Admin\StatusController::class, 'updateBroadcast'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/broadcast/{id}/resolve', [\App\Controllers\Admin\StatusController::class, 'resolveBroadcast'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/broadcast/{id}/delete', [\App\Controllers\Admin\StatusController::class, 'deleteBroadcast'], [AuthMiddleware::class, 'can:service_status.manage', 'module:status_page']);
$router->post('/admin/services/broadcast/{id}/link-ticket', [\App\Controllers\Admin\StatusController::class, 'linkTicket'], [AuthMiddleware::class, 'can:ticket.work', 'module:status_page']);

// F-009 API: Asynchrone Broadcast-Aktionen & Deflection
$router->post('/api/broadcasts/{id}/subscribe', [\App\Controllers\Api\StatusApiController::class, 'subscribe'], ['module:status_page']);
$router->get('/api/broadcasts/active', [\App\Controllers\Api\StatusApiController::class, 'activeBanners'], ['module:status_page']);
$router->post('/api/tickets/{id}/link-broadcast', [\App\Controllers\Api\StatusApiController::class, 'linkTicket'], [AuthMiddleware::class, 'can:ticket.work', 'module:status_page']);

// F-011: Webhook- & Event-Automation-Engine
$router->get('/admin/webhooks', [\App\Controllers\Admin\WebhookController::class, 'index'], [AuthMiddleware::class, 'can:webhook.view']);
$router->post('/admin/webhooks', [\App\Controllers\Admin\WebhookController::class, 'store'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/{id}', [\App\Controllers\Admin\WebhookController::class, 'update'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/{id}/toggle', [\App\Controllers\Admin\WebhookController::class, 'toggle'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/{id}/delete', [\App\Controllers\Admin\WebhookController::class, 'delete'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/{id}/test', [\App\Controllers\Admin\WebhookController::class, 'test'], [AuthMiddleware::class, 'can:webhook.manage']);

// F-011: Inbound-Monitoring-API-Tokens & Queue Actions
$router->post('/admin/webhooks/tokens', [\App\Controllers\Admin\WebhookController::class, 'storeToken'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/tokens/{id}/toggle', [\App\Controllers\Admin\WebhookController::class, 'toggleToken'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/tokens/{id}/delete', [\App\Controllers\Admin\WebhookController::class, 'deleteToken'], [AuthMiddleware::class, 'can:webhook.manage']);
$router->post('/admin/webhooks/queue/{id}/retry', [\App\Controllers\Admin\WebhookController::class, 'retryQueue'], [AuthMiddleware::class, 'can:webhook.manage']);

// F-011 API: Inbound Monitoring Alert REST-Trigger (Zabbix, Checkmk, Prometheus, Grafana)
$router->post('/api/v1/inbound/monitoring-alert', [\App\Controllers\Api\MonitoringAlertApiController::class, 'handle'], ['module:ticketing']);

// F-012 & F-027: Intelligenter Melder-Einstieg, Ticket-Deflection & Modularer KI-Core
$router->get('/admin/llm', [\App\Controllers\Admin\LlmController::class, 'index'], [AuthMiddleware::class, 'can:llm_config.view,llm_config.manage,system.settings']);
$router->post('/admin/llm', [\App\Controllers\Admin\LlmController::class, 'update'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);
$router->post('/admin/llm/task', [\App\Controllers\Admin\LlmController::class, 'updateTask'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);
$router->post('/admin/llm/task/reset-prompt', [\App\Controllers\Admin\LlmController::class, 'resetTaskPrompt'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);
$router->get('/admin/settings/ai', [\App\Controllers\Admin\LlmController::class, 'index'], [AuthMiddleware::class, 'can:llm_config.view,llm_config.manage,system.settings']);
$router->get('/api/smart-search', [\App\Controllers\Api\SmartSearchApiController::class, 'search'], [AuthMiddleware::class]);
$router->post('/api/deflection/track', [DeflectionController::class, 'track'], [AuthMiddleware::class]);
$router->post('/api/admin/llm/test-connection', [\App\Controllers\Api\LlmApiController::class, 'testConnection'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);
$router->get('/api/admin/llm/models', [\App\Controllers\Api\LlmApiController::class, 'listModels'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);
$router->post('/api/admin/llm/test-task', [\App\Controllers\Api\LlmApiController::class, 'testTask'], [AuthMiddleware::class, 'can:llm_config.manage,system.settings']);

// F-028: Aufgabenspezifische KI-Assistenten in ITSM-Fachbereichen
$router->post('/api/tickets/{id}/ai/suggest-reply', [\App\Controllers\Api\TicketAiApiController::class, 'suggestReply'], [AuthMiddleware::class, 'can:ticket.email.send', 'module:ticketing', 'module:ai_assistant']);
$router->post('/api/tickets/{id}/ai/summarize', [\App\Controllers\Api\TicketAiApiController::class, 'summarize'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:ai_assistant']);
$router->post('/api/tickets/{id}/ai/triage', [\App\Controllers\Api\TicketAiApiController::class, 'suggestTriage'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:ai_assistant']);
$router->post('/api/tickets/{id}/ai/apply-triage', [\App\Controllers\Api\TicketAiApiController::class, 'applyTriage'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:ai_assistant']);
$router->post('/api/tickets/{id}/ai/generate-kb-draft', [\App\Controllers\Api\TicketAiApiController::class, 'generateKbDraft'], [AuthMiddleware::class, 'can:ticket.work', 'module:ticketing', 'module:ai_assistant']);

// F-008: Customer Satisfaction (CSAT) & Service-Feedback-Loop
$router->get('/feedback/{token}', [FeedbackController::class, 'show'], ['module:reporting_csat']);
$router->post('/feedback/{token}', [FeedbackController::class, 'submit'], ['module:reporting_csat']);

$router->get('/admin/csat', [CsatController::class, 'index'], [AuthMiddleware::class, 'can:csat.view', 'module:reporting_csat']);
$router->get('/admin/csat/settings', [CsatController::class, 'settings'], [AuthMiddleware::class, 'can:system.settings', 'module:reporting_csat']);
$router->post('/admin/csat/settings', [CsatController::class, 'saveSettings'], [AuthMiddleware::class, 'can:system.settings', 'module:reporting_csat']);

// F-014, F-099 & F-128: Systemeinstellungen (Plattform & Oberfläche / Systembetrieb & Technik inkl. System-Logs), Ticket-Statusübergänge & Legacy-Weiche
$router->get('/admin/settings', [SystemSettingsController::class, 'index'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage,system.modules.manage,system.logs.view']);
$router->get('/admin/settings/platform', [SystemSettingsController::class, 'platform'], [AuthMiddleware::class, 'can:system.settings,system.modules.manage']);
$router->get('/admin/settings/system', [SystemSettingsController::class, 'system'], [AuthMiddleware::class, 'can:system.settings,system.logs.view']);
$router->get('/admin/settings/system/logs/download', [\App\Controllers\Admin\SystemLogController::class, 'download'], [AuthMiddleware::class, 'can:system.logs.view']);
$router->post('/admin/settings/system/logs/rotate', [\App\Controllers\Admin\SystemLogController::class, 'rotate'], [AuthMiddleware::class, 'can:system.logs.view', 'can:system.settings']);
$router->get('/api/admin/logs/files', [\App\Controllers\Api\SystemLogApiController::class, 'files'], [AuthMiddleware::class, 'can:system.logs.view']);
$router->get('/api/admin/logs/entries', [\App\Controllers\Api\SystemLogApiController::class, 'entries'], [AuthMiddleware::class, 'can:system.logs.view']);
$router->get('/api/admin/logs/tail', [\App\Controllers\Api\SystemLogApiController::class, 'tail'], [AuthMiddleware::class, 'can:system.logs.view']);
$router->post('/api/admin/system/update-check', [\App\Controllers\Api\SystemUpdateApiController::class, 'check'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/admin/transitions', [SystemSettingsController::class, 'transitions'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->get('/admin/modules', function() { \App\Core\Response::redirect('/admin/settings/platform?tab=modules'); }, [AuthMiddleware::class, 'can:system.settings,system.modules.manage']);
$router->get('/admin/settings/modules', function() { \App\Core\Response::redirect('/admin/settings/platform?tab=modules'); }, [AuthMiddleware::class, 'can:system.settings,system.modules.manage']);
$router->get('/admin/settings/documentation', [SystemSettingsController::class, 'documentation'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/admin/documentation', [SystemSettingsController::class, 'documentation'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings', [SystemSettingsController::class, 'saveCsat'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/csat', [SystemSettingsController::class, 'saveCsat'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/ssl', [SystemSettingsController::class, 'saveCertificate'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/ssl/delete', [SystemSettingsController::class, 'deleteCertificate'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/https', [SystemSettingsController::class, 'saveHttpsEnforcement'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/maintenance', [SystemSettingsController::class, 'toggleMaintenance'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/modules/request', [SystemSettingsController::class, 'requestModuleChange'], [AuthMiddleware::class, 'can:system.settings,system.modules.manage']);
$router->post('/admin/settings/modules/review', [SystemSettingsController::class, 'reviewModuleChange'], [AuthMiddleware::class, 'can:system.settings,system.modules.manage']);
$router->post('/admin/settings/dashboard', [SystemSettingsController::class, 'saveDashboardWidgets'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/documentation/visibility', [SystemSettingsController::class, 'saveDocumentationVisibility'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/transitions', [SystemSettingsController::class, 'saveTransitions'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/settings/transitions/reset', [SystemSettingsController::class, 'resetTransitions'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/settings/transitions/auto-close', [SystemSettingsController::class, 'saveAutoClose'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/settings/transitions/follow-up', [SystemSettingsController::class, 'saveFollowUp'], [AuthMiddleware::class, 'can:system.settings', 'module:ticketing']);
$router->post('/admin/settings/procurement-pdf', [SystemSettingsController::class, 'saveProcurementPdf'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/appearance', [SystemSettingsController::class, 'saveAppearance'], [AuthMiddleware::class, 'can:system.settings']);
$router->get('/admin/settings/appearance/export', [SystemSettingsController::class, 'exportAppearanceJson'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/branding', [SystemSettingsController::class, 'saveBranding'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/admin/settings/localization', [SystemSettingsController::class, 'saveLocalization'], [AuthMiddleware::class, 'can:system.settings']);

// F-058 / F-103: Organisatorische Stellen in den Systemeinstellungen (Fallback bei deaktiviertem IRM-Modul)
$router->get('/admin/settings/positions', [\App\Controllers\Irm\PositionController::class, 'index'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage,irm.audit.view']);
$router->post('/admin/settings/positions', [\App\Controllers\Irm\PositionController::class, 'store'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/mover', [\App\Controllers\Irm\PositionController::class, 'moveUser'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/leaver', [\App\Controllers\Irm\PositionController::class, 'processLeaver'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->get('/admin/settings/positions/{id}', [\App\Controllers\Irm\PositionController::class, 'show'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage,irm.audit.view']);
$router->post('/admin/settings/positions/{id}', [\App\Controllers\Irm\PositionController::class, 'update'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/{id}/delete', [\App\Controllers\Irm\PositionController::class, 'delete'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/{id}/assign', [\App\Controllers\Irm\PositionController::class, 'assignUser'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/{id}/mover', [\App\Controllers\Irm\PositionController::class, 'moveUser'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/{id}/end-assignment', [\App\Controllers\Irm\PositionController::class, 'endAssignment'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);
$router->post('/admin/settings/positions/{id}/leaver', [\App\Controllers\Irm\PositionController::class, 'processLeaver'], [AuthMiddleware::class, 'can:system.settings,irm.positions.manage']);

// Wartungsmodus & Ruhe-/Drain-Prüfung API
$router->get('/api/admin/maintenance/status', [\App\Controllers\Api\MaintenanceModeApiController::class, 'status'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/api/admin/maintenance/enable', [\App\Controllers\Api\MaintenanceModeApiController::class, 'enable'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/api/admin/maintenance/schedule', [\App\Controllers\Api\MaintenanceModeApiController::class, 'updateSchedule'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/api/admin/maintenance/disable', [\App\Controllers\Api\MaintenanceModeApiController::class, 'disable'], [AuthMiddleware::class, 'can:system.settings']);
$router->post('/api/admin/maintenance/recover-stale-queues', [\App\Controllers\Api\MaintenanceModeApiController::class, 'recoverStaleQueues'], [AuthMiddleware::class, 'can:system.settings']);

// F-016: Externe Unternehmens-Datenbanken & Live-Migrationsassistent
$router->post('/api/admin/database/test-connection', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'testConnection'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/start-migration', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'startMigration'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/migrate-schema', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'migrateSchema'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/transfer-chunk', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'transferChunk'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/finalize', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'finalize'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/cancel', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'cancel'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->get('/api/admin/database/status', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'status'], [AuthMiddleware::class, 'can:admin.database.manage']);
// F-030: RDBMS-Privilegientrennung, Rollenmodell-Assistent & Audit-Härtungsprüfung
$router->post('/api/admin/database/generate-grants', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'generateGrants'], [AuthMiddleware::class, 'can:admin.database.manage']);
$router->post('/api/admin/database/verify-hardening', [\App\Controllers\Api\DatabaseMigrationApiController::class, 'verifyHardening'], [AuthMiddleware::class, 'can:admin.database.manage']);

// ============================================================================
// Feature 014 / F-103: Identity & Rights Management (IRM / IGA)
// ============================================================================
$router->get('/irm/positions', [\App\Controllers\Irm\PositionController::class, 'index'], [AuthMiddleware::class, 'can:irm.positions.manage,irm.audit.view,system.settings']);
$router->post('/irm/positions', [\App\Controllers\Irm\PositionController::class, 'store'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/mover', [\App\Controllers\Irm\PositionController::class, 'moveUser'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/leaver', [\App\Controllers\Irm\PositionController::class, 'processLeaver'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->get('/irm/positions/{id}', [\App\Controllers\Irm\PositionController::class, 'show'], [AuthMiddleware::class, 'can:irm.positions.manage,irm.audit.view,system.settings']);
$router->post('/irm/positions/{id}', [\App\Controllers\Irm\PositionController::class, 'update'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/delete', [\App\Controllers\Irm\PositionController::class, 'delete'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/assign', [\App\Controllers\Irm\PositionController::class, 'assignUser'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/mover', [\App\Controllers\Irm\PositionController::class, 'moveUser'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/end-assignment', [\App\Controllers\Irm\PositionController::class, 'endAssignment'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/leaver', [\App\Controllers\Irm\PositionController::class, 'processLeaver'], [AuthMiddleware::class, 'can:irm.positions.manage,system.settings']);
$router->post('/irm/positions/{id}/sync-entitlements', [\App\Controllers\Irm\PositionController::class, 'syncEntitlements'], [AuthMiddleware::class, 'can:irm.positions.manage', 'module:irm']);

$router->get('/irm/entitlements', [\App\Controllers\Irm\EntitlementController::class, 'index'], [AuthMiddleware::class, 'can:irm.ci.manage_entitlements,irm.audit.view', 'module:irm']);
$router->get('/irm/entitlements/connectors', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'index'], [AuthMiddleware::class, 'can:irm.admin,irm.entitlements.manage,irm.ci.manage_entitlements,webhook.manage,irm.audit.view', 'module:irm']);
$router->post('/irm/entitlements/connectors', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'store'], [AuthMiddleware::class, 'can:irm.admin,webhook.manage', 'module:irm']);
$router->post('/irm/entitlements/connectors/sync-serviceanker-catalog', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'syncServiceAnkerCatalog'], [AuthMiddleware::class, 'can:irm.admin,irm.entitlements.manage', 'module:irm']);
$router->post('/irm/entitlements/connectors/{id}', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'update'], [AuthMiddleware::class, 'can:irm.admin,webhook.manage', 'module:irm']);
$router->post('/irm/entitlements/connectors/{id}/toggle', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'toggle'], [AuthMiddleware::class, 'can:irm.admin,webhook.manage', 'module:irm']);
$router->post('/irm/entitlements/connectors/{id}/test', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'test'], [AuthMiddleware::class, 'can:irm.admin,webhook.manage', 'module:irm']);
$router->post('/irm/entitlements/connectors/{id}/delete', [\App\Controllers\Irm\ProvisioningConnectorController::class, 'delete'], [AuthMiddleware::class, 'can:irm.admin,webhook.manage', 'module:irm']);
$router->post('/irm/entitlements', [\App\Controllers\Irm\EntitlementController::class, 'store'], [AuthMiddleware::class, 'can:irm.entitlements.manage', 'module:irm']);
$router->post('/irm/entitlements/{id}', [\App\Controllers\Irm\EntitlementController::class, 'update'], [AuthMiddleware::class, 'can:irm.entitlements.manage', 'module:irm']);

$router->get('/irm/request', [\App\Controllers\Irm\AccessRequestController::class, 'index'], [AuthMiddleware::class, 'can:irm.catalog.request', 'module:irm']);
$router->get('/irm/request/recipient-entitlements', [\App\Controllers\Irm\AccessRequestController::class, 'recipientEntitlements'], [AuthMiddleware::class, 'can:irm.catalog.request', 'module:irm']);
$router->post('/irm/request', [\App\Controllers\Irm\AccessRequestController::class, 'store'], [AuthMiddleware::class, 'can:irm.catalog.request', 'module:irm']);
$router->get('/irm/my-access', [\App\Controllers\Irm\AccessRequestController::class, 'myAccess'], [AuthMiddleware::class, 'module:irm']);
$router->get('/irm/team-access', [\App\Controllers\Irm\AccessRequestController::class, 'teamAccess'], [AuthMiddleware::class, 'can:irm.team.view_rights,irm.requests.approve_supervisor,irm.audit.view', 'module:irm']);

$router->get('/irm/certification', [\App\Controllers\Irm\CertificationController::class, 'index'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification', [\App\Controllers\Irm\CertificationController::class, 'store'], [AuthMiddleware::class, 'can:irm.certification.review', 'module:irm']);
$router->get('/irm/certification/schedules/export', [\App\Controllers\Irm\CertificationController::class, 'exportSchedulesCsv'], [AuthMiddleware::class, 'can:irm.reports.export,irm.audit.view,irm.admin,irm.entitlements.manage,irm.ci.manage_entitlements', 'module:irm']);
$router->post('/irm/certification/schedules/settings', [\App\Controllers\Irm\CertificationController::class, 'saveScheduleSettings'], [AuthMiddleware::class, 'can:irm.admin', 'module:irm']);
$router->post('/irm/certification/schedules/{ciId}', [\App\Controllers\Irm\CertificationController::class, 'saveSchedule'], [AuthMiddleware::class, 'can:irm.admin,irm.entitlements.manage,irm.ci.manage_entitlements', 'module:irm']);
$router->post('/irm/certification/schedules/{ciId}/start', [\App\Controllers\Irm\CertificationController::class, 'startScheduledCampaign'], [AuthMiddleware::class, 'can:irm.certification.review,irm.admin', 'module:irm']);
$router->get('/irm/certification/{id}', [\App\Controllers\Irm\CertificationController::class, 'show'], [AuthMiddleware::class, 'module:irm']);
$router->get('/irm/certification/{id}/export', [\App\Controllers\Irm\CertificationController::class, 'exportCsv'], [AuthMiddleware::class, 'can:irm.reports.export,irm.audit.view', 'module:irm']);
$router->post('/irm/certification/{id}/decide', [\App\Controllers\Irm\CertificationController::class, 'decide'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/bulk-decide', [\App\Controllers\Irm\CertificationController::class, 'bulkDecide'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/regularize', [\App\Controllers\Irm\CertificationController::class, 'regularize'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/capture-soll', [\App\Controllers\Irm\CertificationController::class, 'captureSoll'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/add-entitlement', [\App\Controllers\Irm\CertificationController::class, 'addEntitlement'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/confirm-zero-soll', [\App\Controllers\Irm\CertificationController::class, 'confirmZeroSoll'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/complete', [\App\Controllers\Irm\CertificationController::class, 'completeSollSoll'], [AuthMiddleware::class, 'module:irm']);
$router->post('/irm/certification/{id}/advance-phase', [\App\Controllers\Irm\CertificationController::class, 'advancePhase'], [AuthMiddleware::class, 'module:irm']);

$router->get('/irm/actual-entitlements', [\App\Controllers\Irm\TargetSystemImportController::class, 'index'], [AuthMiddleware::class, 'can:irm.target_systems.import,irm.audit.view', 'module:irm']);
$router->post('/irm/actual-entitlements/upload', [\App\Controllers\Irm\TargetSystemImportController::class, 'storeSnapshot'], [AuthMiddleware::class, 'can:irm.target_systems.import', 'module:irm']);
$router->post('/irm/actual-entitlements/live-serviceanker', [\App\Controllers\Irm\TargetSystemImportController::class, 'storeServiceAnkerLiveSnapshot'], [AuthMiddleware::class, 'can:irm.target_systems.import,irm.admin', 'module:irm']);
$router->get('/irm/actual-entitlements/templates', [\App\Controllers\Irm\TargetSystemImportController::class, 'templates'], [AuthMiddleware::class, 'can:irm.target_systems.import,irm.audit.view', 'module:irm']);
$router->post('/irm/actual-entitlements/templates', [\App\Controllers\Irm\TargetSystemImportController::class, 'storeTemplate'], [AuthMiddleware::class, 'can:irm.target_systems.import', 'module:irm']);
$router->post('/irm/actual-entitlements/templates/{id}', [\App\Controllers\Irm\TargetSystemImportController::class, 'updateTemplate'], [AuthMiddleware::class, 'can:irm.target_systems.import', 'module:irm']);
$router->post('/irm/actual-entitlements/templates/{id}/delete', [\App\Controllers\Irm\TargetSystemImportController::class, 'deleteTemplate'], [AuthMiddleware::class, 'can:irm.target_systems.import', 'module:irm']);
$router->get('/irm/actual-entitlements/{id}', [\App\Controllers\Irm\TargetSystemImportController::class, 'showSnapshot'], [AuthMiddleware::class, 'can:irm.target_systems.import,irm.audit.view', 'module:irm']);
$router->post('/irm/actual-entitlements/{id}/delete', [\App\Controllers\Irm\TargetSystemImportController::class, 'deleteSnapshot'], [AuthMiddleware::class, 'can:irm.target_systems.import', 'module:irm']);

$router->get('/irm/queue', [\App\Controllers\Irm\ProvisioningQueueController::class, 'index'], [AuthMiddleware::class, 'can:irm.fulfillment.process,irm.audit.view', 'module:irm']);
$router->post('/irm/queue/{id}/retry', [\App\Controllers\Irm\ProvisioningQueueController::class, 'retry'], [AuthMiddleware::class, 'can:irm.fulfillment.process', 'module:irm']);
$router->post('/irm/queue/{id}/convert-manual', [\App\Controllers\Irm\ProvisioningQueueController::class, 'convertToManual'], [AuthMiddleware::class, 'can:irm.fulfillment.process', 'module:irm']);
$router->post('/irm/queue/{id}/reset-stuck', [\App\Controllers\Irm\ProvisioningQueueController::class, 'resetStuck'], [AuthMiddleware::class, 'can:irm.fulfillment.process', 'module:irm']);
$router->post('/irm/queue/run-batch', [\App\Controllers\Irm\ProvisioningQueueController::class, 'runBatch'], [AuthMiddleware::class, 'can:irm.fulfillment.process', 'module:irm']);

// F-017, F-134 & F-136: Konfigurierbares Import- & Export-Modul (Datenverwaltung, Zielobjekt-Policies, Quick-UX & Datenpakete)
$dataImportPerms = 'can:' . implode(',', \App\Enums\ImportExportDomain::allImportPermissions());
$dataExportPerms = 'can:' . implode(',', \App\Enums\ImportExportDomain::allExportPermissions());
$dataDomainAnyPerms = 'can:' . implode(',', \App\Enums\ImportExportDomain::allDomainPermissions());
$dataSamplePerms = 'can:' . implode(',', array_merge(\App\Enums\ImportExportDomain::allImportPermissions(), ['data.templates.manage']));
$dataApiPerms = 'can:' . implode(',', array_merge(\App\Enums\ImportExportDomain::allDomainPermissions(), ['data.templates.manage', 'data.policies.manage']));

$router->get('/data', [DataManagementController::class, 'index'], [AuthMiddleware::class]);
$router->get('/data/templates/import', [DataManagementController::class, 'importTemplates'], [AuthMiddleware::class, 'can:data.templates.manage']);
$router->get('/data/templates/export', [DataManagementController::class, 'exportTemplates'], [AuthMiddleware::class, 'can:data.templates.manage']);
$router->get('/data/templates/create', [DataManagementController::class, 'createTemplate'], [AuthMiddleware::class, 'can:data.templates.manage']);
$router->get('/data/templates/{id}/edit', [DataManagementController::class, 'editTemplate'], [AuthMiddleware::class, 'can:data.templates.manage']);
$router->post('/data/templates', [DataManagementController::class, 'saveTemplate'], [AuthMiddleware::class, 'can:data.templates.manage']);
$router->post('/data/templates/{id}/delete', [DataManagementController::class, 'deleteTemplate'], [AuthMiddleware::class, 'can:data.templates.manage']);

$router->get('/data/sample', [DataManagementController::class, 'downloadSample'], [AuthMiddleware::class, $dataSamplePerms]);

$router->get('/data/import', [DataManagementController::class, 'importWizard'], [AuthMiddleware::class, $dataImportPerms]);
$router->post('/data/import/preview', [DataManagementController::class, 'previewImport'], [AuthMiddleware::class, $dataImportPerms]);
$router->post('/data/import/quick-inspect', [DataManagementController::class, 'quickInspectImport'], [AuthMiddleware::class, $dataImportPerms]);
$router->post('/data/import/quick-preview', [DataManagementController::class, 'quickPreviewImport'], [AuthMiddleware::class, $dataImportPerms]);
$router->post('/data/import/execute', [DataManagementController::class, 'executeImport'], [AuthMiddleware::class, $dataImportPerms]);

$router->get('/data/export', [DataManagementController::class, 'exportIndex'], [AuthMiddleware::class, $dataExportPerms]);
$router->post('/data/export/download', [DataManagementController::class, 'downloadExport'], [AuthMiddleware::class, $dataExportPerms]);
$router->post('/data/export/quick-download', [DataManagementController::class, 'quickDownloadExport'], [AuthMiddleware::class, $dataExportPerms]);

$router->get('/data/packages', [DataManagementController::class, 'packagesIndex'], [AuthMiddleware::class, $dataDomainAnyPerms]);
$router->post('/data/packages/export', [DataManagementController::class, 'exportPackage'], [AuthMiddleware::class, $dataExportPerms]);
$router->get('/data/packages/sample', [DataManagementController::class, 'downloadSamplePackage'], [AuthMiddleware::class, $dataDomainAnyPerms]);
$router->post('/data/packages/preview', [DataManagementController::class, 'previewPackage'], [AuthMiddleware::class, $dataImportPerms]);
$router->post('/data/packages/execute', [DataManagementController::class, 'executePackage'], [AuthMiddleware::class, $dataImportPerms]);

$router->get('/data/history', [DataManagementController::class, 'history'], [AuthMiddleware::class, 'can:data.history.view']);
$router->get('/data/history/{id}/source', [DataManagementController::class, 'downloadSourceFile'], [AuthMiddleware::class, 'can:data.history.view']);
$router->get('/data/history/{id}/errors', [DataManagementController::class, 'downloadErrorFile'], [AuthMiddleware::class, 'can:data.history.view']);

$router->get('/data/permissions', [DataManagementController::class, 'permissions'], [AuthMiddleware::class, 'can:data.policies.manage,data.history.view']);
$router->post('/data/permissions', [DataManagementController::class, 'savePermissions'], [AuthMiddleware::class, 'can:data.policies.manage']);
$router->post('/data/permissions/reset', [DataManagementController::class, 'resetPermissions'], [AuthMiddleware::class, 'can:data.policies.manage']);

// API-Endpunkte für dynamische Schemata, Filter & Vorlagen
$router->get('/api/data/fields', [DataManagementApiController::class, 'fields'], [AuthMiddleware::class, $dataApiPerms]);
$router->get('/api/data/entities', [DataManagementApiController::class, 'entities'], [AuthMiddleware::class, $dataApiPerms]);
$router->get('/api/data/template-meta', [DataManagementApiController::class, 'templateMeta'], [AuthMiddleware::class, $dataApiPerms]);

// F-035 & F-110: IT-Vertragsmanagement, Vertragsdokumente, Contract Health & Software-Lizenz-Compliance (SAM)
$router->get('/contracts', [ContractController::class, 'index'], [AuthMiddleware::class, 'can:contract.view', 'module:contract_and_license_management']);
$router->get('/contracts/create', [ContractController::class, 'create'], [AuthMiddleware::class, 'can:contract.create', 'module:contract_and_license_management']);
$router->post('/contracts', [ContractController::class, 'store'], [AuthMiddleware::class, 'can:contract.create', 'module:contract_and_license_management']);
$router->get('/contracts/health', [ContractController::class, 'health'], [AuthMiddleware::class, 'can:contract.view', 'module:contract_and_license_management']);
$router->post('/contracts/health/run', [ContractController::class, 'runHealthAudit'], [AuthMiddleware::class, 'can:contract.policy_manage', 'module:contract_and_license_management']);
$router->post('/contracts/health/rules', [ContractController::class, 'storePolicyRule'], [AuthMiddleware::class, 'can:contract.policy_manage', 'module:contract_and_license_management']);
$router->post('/contracts/health/rules/{ruleId}', [ContractController::class, 'updatePolicyRule'], [AuthMiddleware::class, 'can:contract.policy_manage', 'module:contract_and_license_management']);
$router->post('/contracts/health/rules/{ruleId}/toggle', [ContractController::class, 'togglePolicyRule'], [AuthMiddleware::class, 'can:contract.policy_manage', 'module:contract_and_license_management']);
$router->post('/contracts/health/rules/{ruleId}/delete', [ContractController::class, 'deletePolicyRule'], [AuthMiddleware::class, 'can:contract.policy_manage', 'module:contract_and_license_management']);
$router->get('/contracts/{id}', [ContractController::class, 'show'], [AuthMiddleware::class, 'can:contract.view', 'module:contract_and_license_management']);
$router->get('/contracts/{id}/edit', [ContractController::class, 'edit'], [AuthMiddleware::class, 'can:contract.edit', 'module:contract_and_license_management']);
$router->post('/contracts/{id}', [ContractController::class, 'update'], [AuthMiddleware::class, 'can:contract.edit', 'module:contract_and_license_management']);
$router->post('/contracts/{id}/delete', [ContractController::class, 'delete'], [AuthMiddleware::class, 'can:contract.delete', 'module:contract_and_license_management']);
$router->post('/contracts/{id}/link-ci', [ContractController::class, 'linkAsset'], [AuthMiddleware::class, 'can:contract.edit', 'module:contract_and_license_management']);
$router->post('/contracts/{id}/unlink-ci', [ContractController::class, 'unlinkAsset'], [AuthMiddleware::class, 'can:contract.edit', 'module:contract_and_license_management']);
$router->post('/contracts/{id}/attachments', [ContractController::class, 'uploadAttachment'], [AuthMiddleware::class, 'can:contract.edit', 'module:contract_and_license_management']);
$router->get('/contracts/{id}/attachments/{attachmentId}/download', [ContractController::class, 'downloadAttachment'], [AuthMiddleware::class, 'can:contract.view', 'module:contract_and_license_management']);
$router->post('/contracts/{id}/attachments/{attachmentId}/delete', [ContractController::class, 'deleteAttachment'], [AuthMiddleware::class, 'can:contract.manage,contract.delete', 'module:contract_and_license_management']);

$router->get('/licenses', [LicenseController::class, 'index'], [AuthMiddleware::class, 'can:license.view', 'module:contract_and_license_management']);
$router->get('/licenses/create', [LicenseController::class, 'create'], [AuthMiddleware::class, 'can:license.manage', 'module:contract_and_license_management']);
$router->post('/licenses', [LicenseController::class, 'store'], [AuthMiddleware::class, 'can:license.manage', 'module:contract_and_license_management']);
$router->get('/licenses/{id}', [LicenseController::class, 'show'], [AuthMiddleware::class, 'can:license.view', 'module:contract_and_license_management']);
$router->get('/licenses/{id}/edit', [LicenseController::class, 'edit'], [AuthMiddleware::class, 'can:license.manage', 'module:contract_and_license_management']);
$router->post('/licenses/{id}', [LicenseController::class, 'update'], [AuthMiddleware::class, 'can:license.manage', 'module:contract_and_license_management']);
$router->post('/licenses/{id}/delete', [LicenseController::class, 'delete'], [AuthMiddleware::class, 'can:license.manage', 'module:contract_and_license_management']);
$router->post('/licenses/{id}/assign', [LicenseController::class, 'assign'], [AuthMiddleware::class, 'can:license.assign', 'module:contract_and_license_management']);
$router->post('/licenses/{id}/unassign', [LicenseController::class, 'unassign'], [AuthMiddleware::class, 'can:license.assign', 'module:contract_and_license_management']);

// F-034: SCIM 2.0 Enterprise Identity Provisioning Admin WebGUI
$router->get('/admin/scim', [ScimAdminController::class, 'index'], [AuthMiddleware::class, 'can:scim.view']);
$router->post('/admin/scim/tokens', [ScimAdminController::class, 'createToken'], [AuthMiddleware::class, 'can:scim.manage']);
$router->post('/admin/scim/tokens/{id}/revoke', [ScimAdminController::class, 'revokeToken'], [AuthMiddleware::class, 'can:scim.manage']);
$router->post('/admin/scim/mappings', [ScimAdminController::class, 'saveMapping'], [AuthMiddleware::class, 'can:scim.manage']);
$router->post('/admin/scim/mappings/{id}/delete', [ScimAdminController::class, 'deleteMapping'], [AuthMiddleware::class, 'can:scim.manage']);

// F-034: SCIM 2.0 REST API (RFC 7643 / RFC 7644)
$router->get('/api/scim/v2/ServiceProviderConfig', [ScimApiController::class, 'serviceProviderConfig']);
$router->get('/api/scim/v2/Schemas', [ScimApiController::class, 'schemas']);
$router->get('/api/scim/v2/Schemas/{id}', [ScimApiController::class, 'schema']);
$router->get('/api/scim/v2/ResourceTypes', [ScimApiController::class, 'resourceTypes']);
$router->get('/api/scim/v2/ResourceTypes/{id}', [ScimApiController::class, 'resourceType']);
$router->get('/api/scim/v2/Users', [ScimApiController::class, 'listUsers']);
$router->post('/api/scim/v2/Users', [ScimApiController::class, 'createUser']);
$router->get('/api/scim/v2/Users/{id}', [ScimApiController::class, 'getUser']);
$router->put('/api/scim/v2/Users/{id}', [ScimApiController::class, 'updateUser']);
$router->patch('/api/scim/v2/Users/{id}', [ScimApiController::class, 'patchUser']);
$router->delete('/api/scim/v2/Users/{id}', [ScimApiController::class, 'deleteUser']);
$router->get('/api/scim/v2/Groups', [ScimApiController::class, 'listGroups']);
$router->get('/api/scim/v2/Groups/{id}', [ScimApiController::class, 'getGroup']);

// ============================================================================
// F-046: Anwendungsbeschaffung & Software-Onboarding (App Procurement)
// ============================================================================
$router->get('/app-procurement', [\App\Controllers\AppProcurementController::class, 'index'], [AuthMiddleware::class, 'module:app_procurement']);
$router->get('/app-procurement/create', [\App\Controllers\AppProcurementController::class, 'create'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement']);
$router->post('/app-procurement', [\App\Controllers\AppProcurementController::class, 'store'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement']);

// F-053: Procurement-SLA- & Prozessmanagement-Reporting (muss VOR /app-procurement/{id} stehen)
$router->get('/app-procurement/reporting', [\App\Controllers\ProcurementReportingController::class, 'index'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);
$router->get('/app-procurement/reporting/blueprint/{id}', [\App\Controllers\ProcurementReportingController::class, 'showBlueprint'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);
$router->get('/app-procurement/reporting/export', [\App\Controllers\ProcurementReportingController::class, 'exportCsv'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);
$router->get('/procurement/reporting', [\App\Controllers\ProcurementReportingController::class, 'index'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);
$router->get('/procurement/reporting/blueprint/{id}', [\App\Controllers\ProcurementReportingController::class, 'showBlueprint'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);
$router->get('/procurement/reporting/export', [\App\Controllers\ProcurementReportingController::class, 'exportCsv'], [AuthMiddleware::class, 'can:procurement.reporting,procurement.manage,system.settings', 'module:app_procurement']);

$router->get('/app-procurement/{id}', [\App\Controllers\AppProcurementController::class, 'show'], [AuthMiddleware::class, 'module:app_procurement']);
$router->get('/app-procurement/{id}/edit', [\App\Controllers\AppProcurementController::class, 'edit'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement']);
$router->post('/app-procurement/{id}/edit', [\App\Controllers\AppProcurementController::class, 'update'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement']);
$router->post('/app-procurement/{id}', [\App\Controllers\AppProcurementController::class, 'update'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement']);
$router->post('/app-procurement/{id}/submit', [\App\Controllers\AppProcurementController::class, 'submitDraft'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/restart', [\App\Controllers\AppProcurementController::class, 'restart'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/decide', [\App\Controllers\AppProcurementController::class, 'decideGate'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/vote', [\App\Controllers\AppProcurementController::class, 'voteGate'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/clarify', [\App\Controllers\AppProcurementController::class, 'requestClarification'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/clarifications/{clarId}/answer', [\App\Controllers\AppProcurementController::class, 'answerClarification'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/reopen', [\App\Controllers\AppProcurementController::class, 'reopenGate'], [AuthMiddleware::class, 'can:procurement.gate.reopen,procurement.manage', 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/reassign', [\App\Controllers\AppProcurementController::class, 'reassignGate'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/delegate', [\App\Controllers\AppProcurementController::class, 'delegateGate'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/gates/{gateId}/test-cases', [\App\Controllers\AppProcurementController::class, 'saveTestCase'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/test-cases/{caseId}/delete', [\App\Controllers\AppProcurementController::class, 'deleteTestCase'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/test-cases/{caseId}/screenshots', [\App\Controllers\AppProcurementController::class, 'uploadTestScreenshot'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/adhoc-gate', [\App\Controllers\AppProcurementController::class, 'insertAdhocGate'], [AuthMiddleware::class, 'can:procurement.gate.adhoc,procurement.manage', 'module:app_procurement']);
$router->post('/app-procurement/{id}/comments', [\App\Controllers\AppProcurementController::class, 'addComment'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/emails/send', [\App\Controllers\AppProcurementController::class, 'sendEmail'], [AuthMiddleware::class, 'can:procurement.email.send', 'module:app_procurement']);
$router->post('/app-procurement/{id}/sla/resume-vendor-pause', [\App\Controllers\AppProcurementController::class, 'resumeVendorPause'], [AuthMiddleware::class, 'can:procurement.email.send', 'module:app_procurement']);
$router->post('/app-procurement/{id}/vendor-contact', [\App\Controllers\AppProcurementController::class, 'updateVendorContact'], [AuthMiddleware::class, 'can:procurement.email.send', 'module:app_procurement']);
$router->post('/app-procurement/{id}/attachments', [\App\Controllers\AppProcurementController::class, 'uploadAttachment'], [AuthMiddleware::class, 'module:app_procurement']);
$router->get('/app-procurement/{id}/attachments/{attachmentId}/download', [\App\Controllers\AppProcurementController::class, 'downloadAttachment'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/app-procurement/{id}/transition', [\App\Controllers\AppProcurementController::class, 'executeTransition'], [AuthMiddleware::class, 'can:procurement.transition,procurement.manage', 'module:app_procurement']);
$router->get('/app-procurement/{id}/pdf', [\App\Controllers\AppProcurementController::class, 'exportPdf'], [AuthMiddleware::class, 'module:app_procurement']);

// F-046: Prozess-Blueprint-Designer (Admin WebGUI)
$router->get('/admin/app-procurement/blueprints', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'index'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);
$router->get('/admin/app-procurement/blueprints/create', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'create'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);
$router->post('/admin/app-procurement/blueprints', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'store'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);
$router->get('/admin/app-procurement/blueprints/{id}/edit', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'edit'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);
$router->post('/admin/app-procurement/blueprints/{id}', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'update'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);
$router->post('/admin/app-procurement/blueprints/{id}/clone', [\App\Controllers\Admin\AppProcurementBlueprintController::class, 'clone'], [AuthMiddleware::class, 'can:procurement.blueprint.manage,system.settings', 'module:app_procurement']);

// F-046: KI-Dokumenten-Assistent & Live-Dublettenprüfung API
$router->get('/api/app-procurement/duplicate-check', [\App\Controllers\Api\AppProcurementApiController::class, 'duplicateCheck'], [AuthMiddleware::class, 'module:app_procurement']);
$router->post('/api/app-procurement/ai/prefill-intake', [\App\Controllers\Api\AppProcurementApiController::class, 'aiPrefillIntake'], [AuthMiddleware::class, 'can:procurement.create', 'module:app_procurement', 'module:ai_assistant']);
$router->post('/api/app-procurement/{id}/gates/{gateId}/ai-prefill', [\App\Controllers\Api\AppProcurementApiController::class, 'aiPrefillGate'], [AuthMiddleware::class, 'module:app_procurement', 'module:ai_assistant']);

// ============================================================================
// F-081 bis F-084: Enterprise-Schwachstellenmanagement (Vulnerability Management)
// ============================================================================
$router->get('/vulnerabilities', [VulnerabilityController::class, 'index'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_own_assets,vulnerability.view_all', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings', [VulnerabilityController::class, 'createFinding'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/bulk', [VulnerabilityController::class, 'bulkFindingsAction'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);
$router->get('/vulnerabilities/findings/{id}', [VulnerabilityController::class, 'showFinding'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_own_assets,vulnerability.view_all', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/status', [VulnerabilityController::class, 'updateFindingStatus'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/risk-override', [VulnerabilityController::class, 'overrideRisk'], [AuthMiddleware::class, 'can:vulnerability.manage,vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/assign', [VulnerabilityController::class, 'assignFinding'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/comments', [VulnerabilityController::class, 'addComment'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_own_assets,vulnerability.view_all,vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/exceptions', [VulnerabilityController::class, 'requestException'], [AuthMiddleware::class, 'can:vulnerability.exception.request', 'module:vulnerability_management']);
$router->post('/vulnerabilities/findings/{id}/itsm', [VulnerabilityController::class, 'createItsmItem'], [AuthMiddleware::class, 'can:vulnerability.manage,vulnerability.triage', 'module:vulnerability_management']);

$router->get('/vulnerabilities/exceptions', [VulnerabilityController::class, 'exceptions'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_all,vulnerability.exception.request,vulnerability.exception.approve', 'module:vulnerability_management']);
$router->post('/vulnerabilities/exceptions/{id}/decide', [VulnerabilityController::class, 'decideException'], [AuthMiddleware::class, 'can:vulnerability.exception.approve', 'module:vulnerability_management']);

$router->get('/vulnerabilities/triage', [VulnerabilityController::class, 'triageInbox'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.triage,vulnerability.view_all', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/bulk', [VulnerabilityController::class, 'bulkTriageAdvisories'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/recorrelate', [VulnerabilityController::class, 'recorrelateInventory'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/exclusions', [VulnerabilityController::class, 'saveExclusionRule'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/exclusions/{id}/review', [VulnerabilityController::class, 'reviewExclusionRule'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/exclusions/{id}/apply', [VulnerabilityController::class, 'applyExclusionRule'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/triage/exclusions/{id}/delete', [VulnerabilityController::class, 'deleteExclusionRule'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->get('/vulnerabilities/advisories', [VulnerabilityController::class, 'triageInbox'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.triage,vulnerability.view_all', 'module:vulnerability_management']);
$router->get('/vulnerabilities/advisories/{id}', [VulnerabilityController::class, 'showAdvisory'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.triage,vulnerability.view_all', 'module:vulnerability_management']);
$router->post('/vulnerabilities/advisories/{id}/triage', [VulnerabilityController::class, 'triageAdvisory'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/advisories/{id}/create-new-ci-findings', [VulnerabilityController::class, 'createFindingsForNewCiMatches'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management']);

$router->get('/vulnerabilities/imports', [VulnerabilityController::class, 'imports'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.manage,vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/imports/preview', [VulnerabilityController::class, 'previewImport'], [AuthMiddleware::class, 'can:vulnerability.manage,vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/imports/commit', [VulnerabilityController::class, 'commitImport'], [AuthMiddleware::class, 'can:vulnerability.manage,vulnerability.settings.manage', 'module:vulnerability_management']);

$router->get('/vulnerabilities/shadow-it', [VulnerabilityController::class, 'shadowIt'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.triage,vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/shadow-it/{id}/resolve', [VulnerabilityController::class, 'resolveShadowIt'], [AuthMiddleware::class, 'can:vulnerability.triage,vulnerability.manage', 'module:vulnerability_management']);

$router->get('/vulnerabilities/campaigns', [VulnerabilityController::class, 'campaigns'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_all,vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/campaigns', [VulnerabilityController::class, 'createCampaign'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);
$router->get('/vulnerabilities/campaigns/{id}', [VulnerabilityController::class, 'showCampaign'], [AuthMiddleware::class, 'can:vulnerability.view,vulnerability.view_all,vulnerability.manage', 'module:vulnerability_management']);
$router->post('/vulnerabilities/campaigns/{id}/create-change', [VulnerabilityController::class, 'createCampaignChange'], [AuthMiddleware::class, 'can:vulnerability.manage', 'module:vulnerability_management']);

$router->get('/vulnerabilities/reports', [VulnerabilityController::class, 'reports'], [AuthMiddleware::class, 'can:vulnerability.report,vulnerability.view,vulnerability.view_all', 'module:vulnerability_management']);
$router->get('/vulnerabilities/reports/export.csv', [VulnerabilityController::class, 'exportCsv'], [AuthMiddleware::class, 'can:vulnerability.report', 'module:vulnerability_management']);
$router->get('/vulnerabilities/reports/export.pdf', [VulnerabilityController::class, 'exportPdf'], [AuthMiddleware::class, 'can:vulnerability.report', 'module:vulnerability_management']);
$router->get('/vulnerabilities/reports/export.openvex.json', [VulnerabilityController::class, 'exportOpenVex'], [AuthMiddleware::class, 'can:vulnerability.report', 'module:vulnerability_management']);
$router->get('/vulnerabilities/reports/export.csaf-vex.json', [VulnerabilityController::class, 'exportCsafVex'], [AuthMiddleware::class, 'can:vulnerability.report', 'module:vulnerability_management']);

// Admin-Hub Schwachstellenmanagement (SLA, Feeds, Watchlists, Scanner, Automation)
$router->get('/admin/vulnerabilities', [VulnerabilityAdminController::class, 'index'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/sla', [VulnerabilityAdminController::class, 'saveSlaPolicies'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/feeds', [VulnerabilityAdminController::class, 'saveFeed'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/feeds/{id}/sync', [VulnerabilityAdminController::class, 'syncFeed'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/feeds/{id}/delete', [VulnerabilityAdminController::class, 'deleteFeed'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/feeds/offline-import', [VulnerabilityAdminController::class, 'importOfflineFeed'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/watchlists', [VulnerabilityAdminController::class, 'saveWatchlist'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/watchlists/{id}/apply', [VulnerabilityAdminController::class, 'applyWatchlist'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/watchlists/{id}/delete', [VulnerabilityAdminController::class, 'deleteWatchlist'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/recorrelate', [VulnerabilityAdminController::class, 'recorrelateInventory'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/scanners', [VulnerabilityAdminController::class, 'saveScanner'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/scanners/{id}/test', [VulnerabilityAdminController::class, 'testScanner'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/scanners/{id}/sync', [VulnerabilityAdminController::class, 'syncScanner'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/scanners/{id}/rotate-key', [VulnerabilityAdminController::class, 'rotateScannerKey'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/scanners/{id}/delete', [VulnerabilityAdminController::class, 'deleteScanner'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/automation', [VulnerabilityAdminController::class, 'saveAutomationRule'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/automation/{id}/delete', [VulnerabilityAdminController::class, 'deleteAutomationRule'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/mitigations', [VulnerabilityAdminController::class, 'saveMitigationTemplate'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);
$router->post('/admin/vulnerabilities/mitigations/{id}/delete', [VulnerabilityAdminController::class, 'deleteMitigationTemplate'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);

// Zustandslose REST-APIs für Scanner-Push & CI/CD-/Flotten-SBOM sowie authentifizierte KI-Entwürfe & Watchlist-Trockenlauf
$router->post('/api/v1/vulnerabilities/ingest', [VulnerabilityApiController::class, 'ingestPush']);
$router->post('/api/v1/cmdb/cis/{id}/sbom', [VulnerabilityApiController::class, 'uploadCiSbom']);
$router->post('/api/v1/cmdb/sbom/ingest', [VulnerabilityApiController::class, 'ingestFleetSbom']);
$router->post('/api/vulnerabilities/advisories/{id}/ai-summary', [VulnerabilityApiController::class, 'aiAdvisorySummary'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management', 'module:ai_assistant']);
$router->post('/api/vulnerabilities/advisories/{id}/ai-triage-draft', [VulnerabilityApiController::class, 'aiTriageDraft'], [AuthMiddleware::class, 'can:vulnerability.triage', 'module:vulnerability_management', 'module:ai_assistant']);
$router->post('/api/admin/vulnerabilities/watchlists/preview', [VulnerabilityApiController::class, 'previewWatchlist'], [AuthMiddleware::class, 'can:vulnerability.settings.manage', 'module:vulnerability_management']);





