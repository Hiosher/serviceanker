<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\DTOs\Navigation\NavigationContextDto;
use App\DTOs\Navigation\NavigationGroupDto;
use App\DTOs\Navigation\NavigationItemDto;
use App\Enums\SystemModule;
use App\Repositories\MajorIncidentRepository;
use Closure;
use Throwable;

/**
 * Zentrale Navigationsdefinition (Single Source of Truth) für Sidebar und
 * Startseiten-Widget „Navigation & Schnellzugriff“ (F-054).
 *
 * Bündelt sämtliche Modul- (SystemModule) und RBAC-Bedingungen der Hauptnavigation.
 * Die Sidebar (views/partials/sidebar.php) und das Dashboard-Widget
 * (views/dashboard/partials/navigation_tiles.php) rendern ausschließlich die hier
 * erzeugten DTOs.
 */
final class NavigationService
{
    /** Navigationsziele, die im Startseiten-Widget nicht erneut angezeigt werden. */
    public const DASHBOARD_EXCLUDED_HREFS = ['/'];

    private ModuleManagementService $moduleService;
    /** @var Closure(string): bool */
    private Closure $permissionChecker;
    /** @var Closure(int): bool */
    private Closure $mimResponderChecker;

    /** @var array<string, bool> */
    private array $moduleCache = [];

    /**
     * @param (Closure(string): bool)|null $permissionChecker   Prüft eine Berechtigung des aktuellen Benutzers.
     * @param (Closure(int): bool)|null    $mimResponderChecker Prüft, ob der Benutzer Responder eines offenen Major Incidents ist.
     */
    public function __construct(
        ?ModuleManagementService $moduleService = null,
        ?Closure $permissionChecker = null,
        ?Closure $mimResponderChecker = null,
    ) {
        $this->moduleService       = $moduleService ?? new ModuleManagementService();
        $this->permissionChecker   = $permissionChecker ?? static fn (string $permission): bool => Session::hasPermission($permission);
        $this->mimResponderChecker = $mimResponderChecker ?? static function (int $userId): bool {
            try {
                return (new MajorIncidentRepository(Database::getConnection()))->isUserResponderInAnyMajorIncident($userId);
            } catch (Throwable) {
                return false;
            }
        };
    }

    /**
     * Baut die Navigation für den aktuellen HTTP-Request (View-Adapter für Session & Request-URI).
     *
     * @return list<NavigationGroupDto>
     */
    public function buildForCurrentRequest(): array
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $tab = $_GET['tab'] ?? '';

        return $this->buildForContext(new NavigationContextDto(
            currentPath: is_string($path) && $path !== '' ? $path : '/',
            currentTab:  is_string($tab) ? $tab : '',
            roleSlug:    (string) Session::get('role_slug', 'requester'),
            userId:      (int) Session::get('user_id', 0),
        ));
    }

    /**
     * Liefert die Gruppen für das Startseiten-Widget: alle Sidebar-Gruppen ohne den Punkt „Startseite“,
     * leere Gruppen werden entfernt.
     *
     * @param list<NavigationGroupDto> $groups
     * @return list<NavigationGroupDto>
     */
    public function filterForDashboard(array $groups): array
    {
        $result = [];
        foreach ($groups as $group) {
            $filtered = $group->withoutHrefs(self::DASHBOARD_EXCLUDED_HREFS);
            if ($filtered->items !== []) {
                $result[] = $filtered;
            }
        }
        return $result;
    }

    /**
     * @return list<NavigationGroupDto>
     */
    public function buildForContext(NavigationContextDto $ctx): array
    {
        $this->moduleCache = [];
        $path    = $ctx->currentPath;
        $tab     = $ctx->currentTab;
        $isAdmin = $ctx->roleSlug === 'admin';

        $ticketing   = $this->module(SystemModule::TICKETING);
        $change      = $this->module(SystemModule::CHANGE_MANAGEMENT);
        $cmdb        = $this->module(SystemModule::CMDB);
        $irm         = $this->module(SystemModule::IRM);
        $kb          = $this->module(SystemModule::KNOWLEDGE_BASE);
        $reporting   = $this->module(SystemModule::REPORTING_CSAT);
        $status      = $this->module(SystemModule::STATUS_PAGE);
        $problem     = $this->module(SystemModule::PROBLEM_MANAGEMENT);
        $mim         = $this->module(SystemModule::MAJOR_INCIDENTS);
        $canned      = $this->module(SystemModule::CANNED_RESPONSES_MACROS);
        $contracts   = $this->module(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);
        $procurement = $this->module(SystemModule::APP_PROCUREMENT);
        $scim        = $this->module(SystemModule::SCIM);
        $orders      = $this->module(SystemModule::SELF_SERVICE_ORDERS);

        $groups = [];

        // Übersicht
        $items = [new NavigationItemDto('Startseite', '/', $path === '/')];
        if ($status) {
            $items[] = new NavigationItemDto('Systemstatus', '/status', $path === '/status');
        }
        $groups[] = new NavigationGroupDto('overview', 'Übersicht', 'grid', $items);

        if ($ticketing) {
            $items = [new NavigationItemDto('Alle Tickets', '/tickets', $path === '/tickets')];
            if ($this->can('ticket.create')) {
                $items[] = new NavigationItemDto('Störung melden', '/tickets/create-incident', $path === '/tickets/create-incident');
                $items[] = new NavigationItemDto('Servicekatalog', '/tickets/create-request', $path === '/tickets/create-request');
                if ($change && $this->can('change.create')) {
                    $items[] = new NavigationItemDto('Änderung planen', '/changes/create', $path === '/tickets/create-change' || $path === '/changes/create');
                }
            }
            if ($change && $this->can('change.view')) {
                $items[] = new NavigationItemDto('Änderungsübersicht', '/changes', $path === '/changes');
                $items[] = new NavigationItemDto('Change-Kalender', '/changes/calendar', $path === '/changes/calendar');
            }
            $groups[] = new NavigationGroupDto('ticketing', 'Tickets', 'ticket', $items);
        } else {
            // Schlanke Auftragsansicht – nur bei aktivem Modul „Self-Service-Aufträge“ (F-054)
            if ($orders) {
                $items = [new NavigationItemDto('Meine Aufträge', '/orders', $path === '/orders')];
                if ($irm && ($isAdmin || $this->can('irm.catalog.request'))) {
                    $items[] = new NavigationItemDto('Rechte beantragen', '/irm/request', $path === '/irm/request');
                }
                if ($isAdmin || $this->can('irm.certification.review', 'approval.decide')) {
                    $items[] = new NavigationItemDto('Genehmigungen', '/orders?tab=approvals', $path === '/orders' && $tab === 'approvals');
                }
                if ($isAdmin || $this->can('irm.fulfillment.process')) {
                    $items[] = new NavigationItemDto('Bereitstellung', '/orders?tab=queue', $path === '/orders' && $tab === 'queue');
                }
                $groups[] = new NavigationGroupDto('orders', 'Aufträge', 'ticket', $items, str_starts_with($path, '/orders'));
            }

            if ($change) {
                $items = [];
                if ($this->can('change.view')) {
                    $items[] = new NavigationItemDto('Änderungsübersicht', '/changes', $path === '/changes');
                    $items[] = new NavigationItemDto('Change-Kalender', '/changes/calendar', $path === '/changes/calendar');
                }
                if ($this->can('change.create') && $ctx->roleSlug !== 'revisor') {
                    $items[] = new NavigationItemDto('Änderung planen', '/changes/create', $path === '/changes/create');
                }
                $groups[] = new NavigationGroupDto('changes', 'Change Management', 'calendar', $items, str_starts_with($path, '/changes'));
            }
        }

        if ($problem && ($isAdmin || $this->can('problem.view'))) {
            $items = [new NavigationItemDto('Problem-Übersicht', '/problems', $path === '/problems')];
            if ($this->can('problem.create') && $ctx->roleSlug !== 'revisor') {
                $items[] = new NavigationItemDto('Problem erfassen', '/problems/create', $path === '/problems/create');
            }
            $groups[] = new NavigationGroupDto('problems', 'Problem Management', 'alert-octagon', $items, str_starts_with($path, '/problems'));
        }

        if ($mim && ($isAdmin || $this->can('major_incident.view') || ($ctx->userId > 0 && ($this->mimResponderChecker)($ctx->userId)))) {
            $groups[] = new NavigationGroupDto('major-incidents', 'Major Incidents', 'zap', [
                new NavigationItemDto('Krisen-Cockpit', '/major-incidents', $path === '/major-incidents'),
            ], str_starts_with($path, '/major-incidents'));
        }

        if ($kb) {
            $groups[] = new NavigationGroupDto('knowledge', 'Wissen', 'book-open', [
                new NavigationItemDto('Wissensdatenbank', '/kb', str_starts_with($path, '/kb')),
            ], str_starts_with($path, '/kb'));
        }

        if ($cmdb) {
            $items = [
                new NavigationItemDto('Inventar', '/cmdb', $path === '/cmdb'),
                new NavigationItemDto('Baselines', '/cmdb/baselines', str_starts_with($path, '/cmdb/baselines')),
                new NavigationItemDto('Drift Cockpit', '/cmdb/drifts', str_starts_with($path, '/cmdb/drifts')),
                new NavigationItemDto('Health & Policies', '/cmdb/health', str_starts_with($path, '/cmdb/health')),
            ];
            if ($isAdmin || $this->can('cmdb.manage', 'system.settings')) {
                $items[] = new NavigationItemDto('CMDB-Vorlagen', '/admin/cmdb/templates', str_starts_with($path, '/admin/cmdb/templates'));
            }
            if ($isAdmin || $this->can('cmdb.external.manage')) {
                $items[] = new NavigationItemDto('Externe CMDB', '/admin/cmdb/external',
                    $path === '/admin/cmdb/external'
                    || str_starts_with($path, '/admin/cmdb/external/create')
                    || (str_starts_with($path, '/admin/cmdb/external/') && !str_starts_with($path, '/admin/cmdb/external/conflicts'))
                );
            }
            if ($isAdmin || $this->can('cmdb.external.resolve_conflicts')) {
                $items[] = new NavigationItemDto('CMDB-Konflikte', '/admin/cmdb/external/conflicts', str_starts_with($path, '/admin/cmdb/external/conflicts'));
            }
            $groups[] = new NavigationGroupDto('cmdb', 'CMDB', 'server', $items, str_starts_with($path, '/cmdb') || str_starts_with($path, '/admin/cmdb'));
        }

        if ($contracts && $this->can('contract.view', 'license.view')) {
            $items = [];
            if ($this->can('contract.view')) {
                $items[] = new NavigationItemDto('Verträge', '/contracts', str_starts_with($path, '/contracts'));
            }
            if ($this->can('license.view')) {
                $items[] = new NavigationItemDto('Lizenzen (SAM)', '/licenses', str_starts_with($path, '/licenses'));
            }
            $groups[] = new NavigationGroupDto('contracts-licenses', 'Verträge & Lizenzen', 'file-text', $items, str_starts_with($path, '/contracts') || str_starts_with($path, '/licenses'));
        }

        if ($procurement) {
            $items = [new NavigationItemDto('Beschaffungs-Dossiers', '/app-procurement', $path === '/app-procurement')];
            if ($isAdmin || $this->can('procurement.create')) {
                $items[] = new NavigationItemDto('Anwendung beantragen', '/app-procurement/create', $path === '/app-procurement/create');
            }
            $groups[] = new NavigationGroupDto('app-procurement', 'Beschaffung', 'layers', $items, str_starts_with($path, '/app-procurement'));
        }

        if ($irm && $this->can(
            'irm.positions.manage', 'irm.entitlements.manage', 'irm.ci.manage_entitlements', 'irm.certification.review',
            'irm.team.view_rights', 'irm.fulfillment.process', 'irm.catalog.request', 'irm.target_systems.import',
            'irm.audit.view', 'irm.reports.export'
        )) {
            $items = [new NavigationItemDto('Meine Berechtigungen', '/irm/my-access', $path === '/irm/my-access')];
            if ($this->can('irm.catalog.request')) {
                $items[] = new NavigationItemDto('Rechte beantragen', '/irm/request', $path === '/irm/request');
            }
            if ($this->can('irm.team.view_rights', 'irm.requests.approve_supervisor')) {
                $items[] = new NavigationItemDto('Team-Berechtigungen', '/irm/team-access', $path === '/irm/team-access');
            }
            if ($this->can('irm.positions.manage', 'irm.audit.view')) {
                $items[] = new NavigationItemDto('Stellen & Organisation', '/irm/positions', str_starts_with($path, '/irm/positions'));
            }
            if ($this->can('irm.entitlements.manage', 'irm.ci.manage_entitlements', 'irm.audit.view')) {
                $items[] = new NavigationItemDto('Sollkonzepte (CIs)', '/irm/entitlements', str_starts_with($path, '/irm/entitlements'));
            }
            if ($this->can('irm.target_systems.import', 'irm.admin', 'irm.audit.view')) {
                $items[] = new NavigationItemDto('Ist-Berechtigungen (Import)', '/irm/actual-entitlements', str_starts_with($path, '/irm/actual-entitlements'));
            }
            if ($this->can('irm.certification.review', 'irm.audit.view')) {
                $items[] = new NavigationItemDto('Rezertifizierung', '/irm/certification', str_starts_with($path, '/irm/certification'));
            }
            if ($this->can('irm.fulfillment.process', 'irm.admin', 'irm.audit.view')) {
                $items[] = new NavigationItemDto('Provisionierungs-Queue', '/irm/queue', str_starts_with($path, '/irm/queue'));
            }
            $groups[] = new NavigationGroupDto('irm', 'Identität & Rechte', 'shield', $items);
        }

        if ($this->can('audit.view')) {
            $items = [];
            if ($reporting) {
                $items[] = new NavigationItemDto('Kennzahlen & Berichte', '/reports', str_starts_with($path, '/reports'));
                if ($this->can('csat.view')) {
                    $items[] = new NavigationItemDto('Zufriedenheit (CSAT)', '/admin/csat', str_starts_with($path, '/admin/csat'));
                }
            }
            $items[] = new NavigationItemDto('Revision', '/revisor', str_starts_with($path, '/revisor'));
            $items[] = new NavigationItemDto('Änderungsprotokoll', '/audit', $path === '/audit');
            $groups[] = new NavigationGroupDto('reporting-revision', 'Berichte & Revision', 'bar-chart', $items);
        }

        if ($isAdmin || $this->can('data.templates.manage', 'data.history.view', 'data.cmdb.import', 'data.cmdb.export', 'data.irm.import', 'data.irm.export')) {
            $canTemplates = $isAdmin || $this->can('data.templates.manage');
            $items = [];
            if ($canTemplates) {
                $items[] = new NavigationItemDto('Import-Vorlagen', '/data/templates/import', $path === '/data' || str_starts_with($path, '/data/templates/import'));
            }
            $items[] = new NavigationItemDto('Import-Assistent', '/data/import', str_starts_with($path, '/data/import'));
            if ($canTemplates) {
                $items[] = new NavigationItemDto('Export-Vorlagen', '/data/templates/export', str_starts_with($path, '/data/templates/export'));
            }
            $items[] = new NavigationItemDto('Export', '/data/export', str_starts_with($path, '/data/export'));
            if ($isAdmin || $this->can('data.history.view')) {
                $items[] = new NavigationItemDto('Verlauf & Historie', '/data/history', str_starts_with($path, '/data/history'));
            }
            $groups[] = new NavigationGroupDto('data-management', 'Datenverwaltung', 'database', $items, str_starts_with($path, '/data'));
        }

        $isTransitionsTab = $path === '/admin/settings' && $tab === 'transitions';

        if ($isAdmin || $this->can('service_center.manage', 'category.manage', 'category.view', 'template.manage', 'template.view', 'change.manage', 'sla.override', 'system.settings')) {
            $items = [];
            if ($isAdmin || $this->can('service_center.manage')) {
                $items[] = new NavigationItemDto('Service-Center', '/admin/service-centers', str_starts_with($path, '/admin/service-centers'));
            }
            if ($isAdmin || $this->can('category.manage', 'category.view')) {
                $items[] = new NavigationItemDto('Kategorien', '/admin/categories', str_starts_with($path, '/admin/categories'));
            }
            if ($isAdmin || $this->can('template.manage', 'template.view', 'system.settings')) {
                $items[] = new NavigationItemDto('Vorlagen', '/admin/templates', str_starts_with($path, '/admin/templates'));
            }
            if ($change && ($isAdmin || $this->can('change.manage', 'template.manage', 'template.view'))) {
                $items[] = new NavigationItemDto('Ausbringungstypen', '/admin/change-deployment-types', str_starts_with($path, '/admin/change-deployment-types'));
            }
            if ($procurement && ($isAdmin || $this->can('procurement.blueprint.manage', 'system.settings'))) {
                $items[] = new NavigationItemDto('Beschaffungs-Blueprints', '/admin/app-procurement/blueprints', str_starts_with($path, '/admin/app-procurement/blueprints'));
            }
            if ($ticketing && ($isAdmin || $this->can('system.settings', 'sla.override'))) {
                $items[] = new NavigationItemDto('Fristen & SLAs', '/admin/sla', str_starts_with($path, '/admin/sla'));
            }
            if ($ticketing && ($isAdmin || $this->can('system.settings'))) {
                $items[] = new NavigationItemDto('Statusübergänge', '/admin/settings?tab=transitions', $isTransitionsTab);
            }
            $groups[] = new NavigationGroupDto('service-config', 'Service-Konfiguration', 'sliders', $items,
                str_starts_with($path, '/admin/service-centers')
                || str_starts_with($path, '/admin/categories')
                || str_starts_with($path, '/admin/templates')
                || str_starts_with($path, '/admin/change-deployment-types')
                || str_starts_with($path, '/admin/sla')
                || $isTransitionsTab
            );
        }

        $canSeeCanned = $canned && $this->can('canned_response.view', 'canned_response.manage', 'macro.view', 'macro.manage');
        if ($isAdmin || $this->can('system.settings', 'webhook.view', 'webhook.manage', 'llm_config.view', 'llm_config.manage') || $canSeeCanned) {
            $items = [];
            if ($ticketing && ($isAdmin || $this->can('system.settings'))) {
                $items[] = new NavigationItemDto('Ticket-Routing', '/admin/routing', str_starts_with($path, '/admin/routing'));
            }
            if ($canned && ($isAdmin || $this->can('canned_response.view', 'canned_response.manage'))) {
                $items[] = new NavigationItemDto('Textbausteine', '/admin/canned-responses', str_starts_with($path, '/admin/canned-responses'));
            }
            if ($canned && ($isAdmin || $this->can('macro.view', 'macro.manage'))) {
                $items[] = new NavigationItemDto('Aktions-Makros', '/admin/macros', str_starts_with($path, '/admin/macros'));
            }
            if ($isAdmin || $this->can('llm_config.view', 'llm_config.manage', 'system.settings')) {
                $items[] = new NavigationItemDto('KI & Suche', '/admin/llm', str_starts_with($path, '/admin/llm'));
            }
            if ($isAdmin || $this->can('webhook.view', 'webhook.manage')) {
                $items[] = new NavigationItemDto('Schnittstellen & Webhooks', '/admin/webhooks', str_starts_with($path, '/admin/webhooks'));
            }
            $groups[] = new NavigationGroupDto('automation-ai', 'Automatisierung & KI', 'sparkles', $items,
                str_starts_with($path, '/admin/routing')
                || str_starts_with($path, '/admin/canned-responses')
                || str_starts_with($path, '/admin/macros')
                || str_starts_with($path, '/admin/llm')
                || str_starts_with($path, '/admin/webhooks')
            );
        }

        // F-065: E-Mail-Administration ist modulunabhängige Kern-Infrastruktur (Ausgangsversand wird modulübergreifend genutzt).
        $canSeeMail = $isAdmin || $this->can('mail.manage', 'mail_account.view', 'mail_account.manage', 'mail_monitor.view');
        if ($isAdmin || $this->can('user.view', 'system.settings', 'service_status.manage', 'ldap.view', 'ldap.manage', 'auth_security.view', 'auth_security.manage') || $canSeeMail) {
            $isSettingsPage = ($path === '/admin/settings' && $tab !== 'transitions')
                || str_starts_with($path, '/admin/settings/positions');
            $items = [];
            if ($this->can('user.view')) {
                $items[] = new NavigationItemDto('Benutzer', '/admin/users', str_starts_with($path, '/admin/users'));
                $items[] = new NavigationItemDto('Rollen & Berechtigungen', '/admin/roles', str_starts_with($path, '/admin/roles'));
            }
            if ($this->can('ldap.view', 'ldap.manage')) {
                $items[] = new NavigationItemDto('Verzeichnisdienst', '/admin/ldap', str_starts_with($path, '/admin/ldap'));
            }
            if ($this->can('auth_security.view', 'auth_security.manage')) {
                $items[] = new NavigationItemDto('SSO & MFA', '/admin/security/sso', str_starts_with($path, '/admin/security/sso'));
            }
            if ($scim && $this->can('scim.view', 'scim.manage')) {
                $items[] = new NavigationItemDto('SCIM 2.0 Provisioning', '/admin/scim', str_starts_with($path, '/admin/scim'));
            }
            if ($canSeeMail) {
                $items[] = new NavigationItemDto('E-Mail', '/admin/mail', str_starts_with($path, '/admin/mail'));
            }
            if ($this->can('service_status.manage')) {
                $items[] = new NavigationItemDto('Status & Wartung', '/admin/services', str_starts_with($path, '/admin/services'));
            }
            if ($this->can('system.settings')) {
                $items[] = new NavigationItemDto('Datenschutz & Bereinigung', '/admin/gdpr', str_starts_with($path, '/admin/gdpr'));
                $items[] = new NavigationItemDto('Dokumentation', '/admin/documentation', str_starts_with($path, '/admin/documentation') || str_starts_with($path, '/admin/settings/documentation'));
                $items[] = new NavigationItemDto('Systemeinstellungen', '/admin/settings', $isSettingsPage);
            }
            $groups[] = new NavigationGroupDto('administration', 'Administration', 'settings', $items,
                str_starts_with($path, '/admin/users')
                || str_starts_with($path, '/admin/roles')
                || str_starts_with($path, '/admin/ldap')
                || str_starts_with($path, '/admin/security/sso')
                || str_starts_with($path, '/admin/scim')
                || str_starts_with($path, '/admin/mail')
                || str_starts_with($path, '/admin/services')
                || str_starts_with($path, '/admin/gdpr')
                || $isSettingsPage
            );
        }

        return $groups;
    }

    private function module(SystemModule $module): bool
    {
        return $this->moduleCache[$module->value] ??= $this->moduleService->isEnabled($module);
    }

    /**
     * Wahr, wenn der Benutzer mindestens eine der angegebenen Berechtigungen besitzt.
     */
    private function can(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if (($this->permissionChecker)($permission)) {
                return true;
            }
        }
        return false;
    }
}
