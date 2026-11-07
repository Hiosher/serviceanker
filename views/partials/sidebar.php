<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');

$isTicketingEnabled = is_module_enabled(\App\Enums\SystemModule::TICKETING);
$isChangeEnabled    = is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT);
$isCmdbEnabled      = is_module_enabled(\App\Enums\SystemModule::CMDB);
$isIrmEnabled       = is_module_enabled(\App\Enums\SystemModule::IRM);
$isKbEnabled        = is_module_enabled(\App\Enums\SystemModule::KNOWLEDGE_BASE);
$isReportingEnabled = is_module_enabled(\App\Enums\SystemModule::REPORTING_CSAT);
$isStatusEnabled    = is_module_enabled(\App\Enums\SystemModule::STATUS_PAGE);
$isProblemEnabled   = is_module_enabled(\App\Enums\SystemModule::PROBLEM_MANAGEMENT);
$isMajorIncidentsEnabled = is_module_enabled(\App\Enums\SystemModule::MAJOR_INCIDENTS);
$isCannedMacrosEnabled   = is_module_enabled(\App\Enums\SystemModule::CANNED_RESPONSES_MACROS);
$isContractAndLicenseEnabled = is_module_enabled(\App\Enums\SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT);
$isAppProcurementEnabled = is_module_enabled(\App\Enums\SystemModule::APP_PROCUREMENT);

$userId = (int) \App\Core\Session::get('user_id', 0);
$isMimResponder = false;
if ($isMajorIncidentsEnabled && $userId > 0) {
    if (\App\Core\Session::hasPermission('major_incident.view') || $roleSlug === 'admin') {
        $isMimResponder = true;
    } else {
        try {
            $pdo = \App\Core\Database::connection();
            $stmt = $pdo->prepare("SELECT 1 FROM `major_incident_responders` mir INNER JOIN `major_incidents` mi ON mi.id = mir.major_incident_id WHERE mir.user_id = :uid AND mi.current_status != 'closed' LIMIT 1");
            $stmt->execute([':uid' => $userId]);
            $isMimResponder = (bool) $stmt->fetchColumn();
        } catch (\Throwable) {
            $isMimResponder = false;
        }
    }
}
?>
<aside class="app-sidebar" id="app-sidebar">
    <div class="sidebar-brand">
        <a href="/" class="brand-link" style="display:flex;align-items:center;gap:0.75rem;text-decoration:none;color:inherit;">
            <span class="brand-icon"><?= svg_icon('anchor') ?></span>
            <div class="brand-text">
                <div class="brand-name">ServiceAnker</div>
            </div>
        </a>
        <button type="button" class="sidebar-toggle-btn" id="sidebar-toggle-btn" aria-label="Sidebar einklappen" title="Navigation verkleinern">
            <?= svg_icon('panel-left') ?>
        </button>
    </div>

    <nav class="sidebar-nav">
        <details class="nav-group" data-nav-id="overview">
            <summary class="nav-section">
                <span class="nav-section-title">
                    <span class="nav-section-icon"><?= svg_icon('grid') ?></span>
                    <span>Übersicht</span>
                </span>
                <span class="nav-section-arrow" aria-hidden="true"></span>
            </summary>
            <div class="nav-group-items">
                <a href="/" class="nav-link <?= $currentPath === '/' ? 'active' : '' ?>">Startseite</a>
                <?php if ($isStatusEnabled): ?>
                    <a href="/status" class="nav-link <?= $currentPath === '/status' ? 'active' : '' ?>">Systemstatus</a>
                <?php endif; ?>
            </div>
        </details>

        <?php if ($isTicketingEnabled): ?>
            <details class="nav-group" data-nav-id="ticketing">
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('ticket') ?></span>
                        <span>Tickets</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/tickets" class="nav-link <?= $currentPath === '/tickets' ? 'active' : '' ?>">Alle Tickets</a>
                    <?php if (\App\Core\Session::hasPermission('ticket.create')): ?>
                        <a href="/tickets/create-incident" class="nav-link <?= $currentPath === '/tickets/create-incident' ? 'active' : '' ?>">Störung melden</a>
                        <a href="/tickets/create-request" class="nav-link <?= $currentPath === '/tickets/create-request' ? 'active' : '' ?>">Servicekatalog</a>
                        <?php if ($isChangeEnabled && \App\Core\Session::hasPermission('change.create')): ?>
                            <a href="/changes/create" class="nav-link <?= $currentPath === '/tickets/create-change' || $currentPath === '/changes/create' ? 'active' : '' ?>">Änderung planen</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($isChangeEnabled && \App\Core\Session::hasPermission('change.view')): ?>
                        <a href="/changes" class="nav-link <?= $currentPath === '/changes' ? 'active' : '' ?>">Änderungsübersicht</a>
                        <a href="/changes/calendar" class="nav-link <?= $currentPath === '/changes/calendar' ? 'active' : '' ?>">Change-Kalender</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php else: ?>
            <details class="nav-group" data-nav-id="orders" <?= str_starts_with($currentPath, '/orders') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('layers') ?></span>
                        <span>Aufträge</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/orders" class="nav-link <?= $currentPath === '/orders' ? 'active' : '' ?>">Meine Aufträge</a>
                    <?php if ($isIrmEnabled && (\App\Core\Session::hasPermission('irm.catalog.request') || $roleSlug === 'admin')): ?>
                        <a href="/irm/request" class="nav-link <?= $currentPath === '/irm/request' ? 'active' : '' ?>">Rechte beantragen</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('approval.decide')): ?>
                        <a href="/orders?tab=approvals" class="nav-link <?= $currentPath === '/orders' && (($_GET['tab'] ?? '') === 'approvals') ? 'active' : '' ?>">Genehmigungen</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('irm.fulfillment.process')): ?>
                        <a href="/orders?tab=queue" class="nav-link <?= $currentPath === '/orders' && (($_GET['tab'] ?? '') === 'queue') ? 'active' : '' ?>">Bereitstellung</a>
                    <?php endif; ?>
                </div>
            </details>

            <?php if ($isChangeEnabled): ?>
                <details class="nav-group" data-nav-id="changes" <?= str_starts_with($currentPath, '/changes') ? 'open' : '' ?>>
                    <summary class="nav-section">
                        <span class="nav-section-title">
                            <span class="nav-section-icon"><?= svg_icon('calendar') ?></span>
                            <span>Change Management</span>
                        </span>
                        <span class="nav-section-arrow" aria-hidden="true"></span>
                    </summary>
                    <div class="nav-group-items">
                        <?php if (\App\Core\Session::hasPermission('change.view')): ?>
                            <a href="/changes" class="nav-link <?= $currentPath === '/changes' ? 'active' : '' ?>">Änderungsübersicht</a>
                            <a href="/changes/calendar" class="nav-link <?= $currentPath === '/changes/calendar' ? 'active' : '' ?>">Change-Kalender</a>
                        <?php endif; ?>
                        <?php if (\App\Core\Session::hasPermission('change.create') && $roleSlug !== 'revisor'): ?>
                            <a href="/changes/create" class="nav-link <?= $currentPath === '/changes/create' ? 'active' : '' ?>">Änderung planen</a>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($isProblemEnabled && (\App\Core\Session::hasPermission('problem.view') || $roleSlug === 'admin')): ?>
            <details class="nav-group" data-nav-id="problems" <?= str_starts_with($currentPath, '/problems') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('alert-octagon') ?></span>
                        <span>Problem Management</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/problems" class="nav-link <?= $currentPath === '/problems' ? 'active' : '' ?>">Problem-Übersicht</a>
                    <?php if (\App\Core\Session::hasPermission('problem.create') && $roleSlug !== 'revisor'): ?>
                        <a href="/problems/create" class="nav-link <?= $currentPath === '/problems/create' ? 'active' : '' ?>">Problem erfassen</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isMajorIncidentsEnabled && ($isMimResponder || \App\Core\Session::hasPermission('major_incident.view') || $roleSlug === 'admin')): ?>
            <details class="nav-group" data-nav-id="major-incidents" <?= str_starts_with($currentPath, '/major-incidents') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('zap') ?></span>
                        <span>Major Incidents</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/major-incidents" class="nav-link <?= $currentPath === '/major-incidents' ? 'active' : '' ?>">Krisen-Cockpit</a>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isKbEnabled): ?>
            <details class="nav-group" data-nav-id="knowledge" <?= str_starts_with($currentPath, '/kb') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('book-open') ?></span>
                        <span>Wissen</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/kb" class="nav-link <?= str_starts_with($currentPath, '/kb') ? 'active' : '' ?>">Wissensdatenbank</a>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isCmdbEnabled): ?>
            <details class="nav-group" data-nav-id="cmdb" <?= (str_starts_with($currentPath, '/cmdb') || str_starts_with($currentPath, '/admin/cmdb')) ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('server') ?></span>
                        <span>CMDB</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/cmdb" class="nav-link <?= $currentPath === '/cmdb' ? 'active' : '' ?>">Inventar</a>
                    <a href="/cmdb/baselines" class="nav-link <?= str_starts_with($currentPath, '/cmdb/baselines') ? 'active' : '' ?>">Baselines</a>
                    <a href="/cmdb/drifts" class="nav-link <?= str_starts_with($currentPath, '/cmdb/drifts') ? 'active' : '' ?>">Drift Cockpit</a>
                    <a href="/cmdb/health" class="nav-link <?= str_starts_with($currentPath, '/cmdb/health') ? 'active' : '' ?>">Health &amp; Policies</a>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                        <a href="/admin/cmdb/templates" class="nav-link <?= str_starts_with($currentPath, '/admin/cmdb/templates') ? 'active' : '' ?>">CMDB-Vorlagen</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('cmdb.external.manage')): ?>
                        <a href="/admin/cmdb/external" class="nav-link <?= ($currentPath === '/admin/cmdb/external' || str_starts_with($currentPath, '/admin/cmdb/external/create') || (str_starts_with($currentPath, '/admin/cmdb/external/') && !str_starts_with($currentPath, '/admin/cmdb/external/conflicts'))) ? 'active' : '' ?>">Externe CMDB</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('cmdb.external.resolve_conflicts')): ?>
                        <a href="/admin/cmdb/external/conflicts" class="nav-link <?= str_starts_with($currentPath, '/admin/cmdb/external/conflicts') ? 'active' : '' ?>">CMDB-Konflikte</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isContractAndLicenseEnabled && (\App\Core\Session::hasPermission('contract.view') || \App\Core\Session::hasPermission('license.view'))): ?>
            <details class="nav-group" data-nav-id="contracts-licenses" <?= (str_starts_with($currentPath, '/contracts') || str_starts_with($currentPath, '/licenses')) ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('file-text') ?></span>
                        <span>Verträge &amp; Lizenzen</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if (\App\Core\Session::hasPermission('contract.view')): ?>
                        <a href="/contracts" class="nav-link <?= str_starts_with($currentPath, '/contracts') ? 'active' : '' ?>">Verträge</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('license.view')): ?>
                        <a href="/licenses" class="nav-link <?= str_starts_with($currentPath, '/licenses') ? 'active' : '' ?>">Lizenzen (SAM)</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isAppProcurementEnabled): ?>
            <details class="nav-group" data-nav-id="app-procurement" <?= str_starts_with($currentPath, '/app-procurement') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('layers') ?></span>
                        <span>Anwendungsbeschaffung</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/app-procurement" class="nav-link <?= $currentPath === '/app-procurement' ? 'active' : '' ?>">Beschaffungs-Dossiers</a>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('procurement.create')): ?>
                        <a href="/app-procurement/create" class="nav-link <?= $currentPath === '/app-procurement/create' ? 'active' : '' ?>">Anwendung beantragen</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($isIrmEnabled && (\App\Core\Session::hasPermission('irm.positions.manage') || \App\Core\Session::hasPermission('irm.entitlements.manage') || \App\Core\Session::hasPermission('irm.ci.manage_entitlements') || \App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('irm.team.view_rights') || \App\Core\Session::hasPermission('irm.fulfillment.process') || \App\Core\Session::hasPermission('irm.catalog.request') || \App\Core\Session::hasPermission('irm.target_systems.import') || \App\Core\Session::hasPermission('irm.audit.view') || \App\Core\Session::hasPermission('irm.reports.export'))): ?>
            <details class="nav-group" data-nav-id="irm">
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('shield') ?></span>
                        <span>Identität &amp; Rechte</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <a href="/irm/my-access" class="nav-link <?= $currentPath === '/irm/my-access' ? 'active' : '' ?>">Meine Berechtigungen</a>
                    <?php if (\App\Core\Session::hasPermission('irm.catalog.request')): ?>
                        <a href="/irm/request" class="nav-link <?= $currentPath === '/irm/request' ? 'active' : '' ?>">Rechte beantragen</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.team.view_rights') || \App\Core\Session::hasPermission('irm.requests.approve_supervisor')): ?>
                        <a href="/irm/team-access" class="nav-link <?= $currentPath === '/irm/team-access' ? 'active' : '' ?>">Team-Berechtigungen</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.positions.manage') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                        <a href="/irm/positions" class="nav-link <?= str_starts_with($currentPath, '/irm/positions') ? 'active' : '' ?>">Stellen &amp; Organisation</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.entitlements.manage') || \App\Core\Session::hasPermission('irm.ci.manage_entitlements') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                        <a href="/irm/entitlements" class="nav-link <?= str_starts_with($currentPath, '/irm/entitlements') ? 'active' : '' ?>">Sollkonzepte (CIs)</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.target_systems.import') || \App\Core\Session::hasPermission('irm.admin') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                        <a href="/irm/actual-entitlements" class="nav-link <?= str_starts_with($currentPath, '/irm/actual-entitlements') ? 'active' : '' ?>">Ist-Berechtigungen (Import)</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                        <a href="/irm/certification" class="nav-link <?= str_starts_with($currentPath, '/irm/certification') ? 'active' : '' ?>">Rezertifizierung</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('irm.fulfillment.process') || \App\Core\Session::hasPermission('irm.admin') || \App\Core\Session::hasPermission('irm.audit.view')): ?>
                        <a href="/irm/queue" class="nav-link <?= str_starts_with($currentPath, '/irm/queue') ? 'active' : '' ?>">Provisionierungs-Queue</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('audit.view')): ?>
            <details class="nav-group" data-nav-id="reporting-revision">
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('bar-chart') ?></span>
                        <span>Berichte &amp; Revision</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if ($isReportingEnabled): ?>
                        <a href="/reports" class="nav-link <?= str_starts_with($currentPath, '/reports') ? 'active' : '' ?>">Kennzahlen &amp; Berichte</a>
                        <?php if (\App\Core\Session::hasPermission('csat.view')): ?>
                            <a href="/admin/csat" class="nav-link <?= str_starts_with($currentPath, '/admin/csat') ? 'active' : '' ?>">Zufriedenheit (CSAT)</a>
                        <?php endif; ?>
                    <?php endif; ?>
                    <a href="/revisor" class="nav-link <?= str_starts_with($currentPath, '/revisor') ? 'active' : '' ?>">Revision</a>
                    <a href="/audit" class="nav-link <?= $currentPath === '/audit' ? 'active' : '' ?>">Änderungsprotokoll</a>
                </div>
            </details>
        <?php endif; ?>

        <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('data.templates.manage') || \App\Core\Session::hasPermission('data.history.view') || \App\Core\Session::hasPermission('data.cmdb.import') || \App\Core\Session::hasPermission('data.cmdb.export') || \App\Core\Session::hasPermission('data.irm.import') || \App\Core\Session::hasPermission('data.irm.export')): ?>
            <details class="nav-group" data-nav-id="data-management" <?= str_starts_with($currentPath, '/data') ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('database') ?></span>
                        <span>Datenverwaltung</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('data.templates.manage')): ?>
                        <a href="/data/templates/import" class="nav-link <?= $currentPath === '/data' || str_starts_with($currentPath, '/data/templates/import') ? 'active' : '' ?>">Import-Vorlagen</a>
                    <?php endif; ?>
                    <a href="/data/import" class="nav-link <?= str_starts_with($currentPath, '/data/import') ? 'active' : '' ?>">Import-Assistent</a>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('data.templates.manage')): ?>
                        <a href="/data/templates/export" class="nav-link <?= str_starts_with($currentPath, '/data/templates/export') ? 'active' : '' ?>">Export-Vorlagen</a>
                    <?php endif; ?>
                    <a href="/data/export" class="nav-link <?= str_starts_with($currentPath, '/data/export') ? 'active' : '' ?>">Export</a>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('data.history.view')): ?>
                        <a href="/data/history" class="nav-link <?= str_starts_with($currentPath, '/data/history') ? 'active' : '' ?>">Verlauf &amp; Historie</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php 
        $canSeeServiceConfig = $roleSlug === 'admin' 
            || \App\Core\Session::hasPermission('service_center.manage')
            || \App\Core\Session::hasPermission('category.manage')
            || \App\Core\Session::hasPermission('category.view')
            || \App\Core\Session::hasPermission('template.manage')
            || \App\Core\Session::hasPermission('template.view')
            || \App\Core\Session::hasPermission('change.manage')
            || \App\Core\Session::hasPermission('sla.override')
            || \App\Core\Session::hasPermission('system.settings');
        if ($canSeeServiceConfig): ?>
            <details class="nav-group" data-nav-id="service-config" <?= (str_starts_with($currentPath, '/admin/service-centers') || str_starts_with($currentPath, '/admin/categories') || str_starts_with($currentPath, '/admin/templates') || str_starts_with($currentPath, '/admin/change-deployment-types') || str_starts_with($currentPath, '/admin/sla') || ($currentPath === '/admin/settings' && (($_GET['tab'] ?? '') === 'transitions'))) ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('sliders') ?></span>
                        <span>Service-Konfiguration</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('service_center.manage')): ?>
                        <a href="/admin/service-centers" class="nav-link <?= str_starts_with($currentPath, '/admin/service-centers') ? 'active' : '' ?>">Service-Center</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('category.manage') || \App\Core\Session::hasPermission('category.view')): ?>
                        <a href="/admin/categories" class="nav-link <?= str_starts_with($currentPath, '/admin/categories') ? 'active' : '' ?>">Kategorien</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('template.manage') || \App\Core\Session::hasPermission('template.view') || \App\Core\Session::hasPermission('system.settings')): ?>
                        <a href="/admin/templates" class="nav-link <?= str_starts_with($currentPath, '/admin/templates') ? 'active' : '' ?>">Vorlagen</a>
                    <?php endif; ?>
                    <?php if ($isChangeEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('change.manage') || \App\Core\Session::hasPermission('template.manage') || \App\Core\Session::hasPermission('template.view'))): ?>
                        <a href="/admin/change-deployment-types" class="nav-link <?= str_starts_with($currentPath, '/admin/change-deployment-types') ? 'active' : '' ?>">Ausbringungstypen</a>
                    <?php endif; ?>
                    <?php if ($isAppProcurementEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('procurement.blueprint.manage') || \App\Core\Session::hasPermission('system.settings'))): ?>
                        <a href="/admin/app-procurement/blueprints" class="nav-link <?= str_starts_with($currentPath, '/admin/app-procurement/blueprints') ? 'active' : '' ?>">Beschaffungs-Blueprints</a>
                    <?php endif; ?>
                    <?php if ($isTicketingEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('sla.override'))): ?>
                        <a href="/admin/sla" class="nav-link <?= str_starts_with($currentPath, '/admin/sla') ? 'active' : '' ?>">Fristen &amp; SLAs</a>
                    <?php endif; ?>
                    <?php if ($isTicketingEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('system.settings'))): ?>
                        <a href="/admin/settings?tab=transitions" class="nav-link <?= ($currentPath === '/admin/settings' && (($_GET['tab'] ?? '') === 'transitions')) ? 'active' : '' ?>">Statusübergänge</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php 
        $canSeeAutomation = $roleSlug === 'admin' 
            || \App\Core\Session::hasPermission('system.settings') 
            || \App\Core\Session::hasPermission('webhook.view') 
            || \App\Core\Session::hasPermission('webhook.manage') 
            || \App\Core\Session::hasPermission('llm_config.view')
            || \App\Core\Session::hasPermission('llm_config.manage')
            || ($isCannedMacrosEnabled && (\App\Core\Session::hasPermission('canned_response.view') || \App\Core\Session::hasPermission('canned_response.manage') || \App\Core\Session::hasPermission('macro.view') || \App\Core\Session::hasPermission('macro.manage')));
        if ($canSeeAutomation): ?>
            <details class="nav-group" data-nav-id="automation-ai" <?= (str_starts_with($currentPath, '/admin/routing') || str_starts_with($currentPath, '/admin/canned-responses') || str_starts_with($currentPath, '/admin/macros') || str_starts_with($currentPath, '/admin/llm') || str_starts_with($currentPath, '/admin/webhooks')) ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('sparkles') ?></span>
                        <span>Automatisierung &amp; KI</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if ($isTicketingEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('system.settings'))): ?>
                        <a href="/admin/routing" class="nav-link <?= str_starts_with($currentPath, '/admin/routing') ? 'active' : '' ?>">Ticket-Routing</a>
                    <?php endif; ?>
                    <?php if ($isCannedMacrosEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('canned_response.view') || \App\Core\Session::hasPermission('canned_response.manage'))): ?>
                        <a href="/admin/canned-responses" class="nav-link <?= str_starts_with($currentPath, '/admin/canned-responses') ? 'active' : '' ?>">Textbausteine</a>
                    <?php endif; ?>
                    <?php if ($isCannedMacrosEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('macro.view') || \App\Core\Session::hasPermission('macro.manage'))): ?>
                        <a href="/admin/macros" class="nav-link <?= str_starts_with($currentPath, '/admin/macros') ? 'active' : '' ?>">Aktions-Makros</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('llm_config.view') || \App\Core\Session::hasPermission('llm_config.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                        <a href="/admin/llm" class="nav-link <?= str_starts_with($currentPath, '/admin/llm') ? 'active' : '' ?>">KI &amp; Suche</a>
                    <?php endif; ?>
                    <?php if ($roleSlug === 'admin' || \App\Core\Session::hasPermission('webhook.view') || \App\Core\Session::hasPermission('webhook.manage')): ?>
                        <a href="/admin/webhooks" class="nav-link <?= str_starts_with($currentPath, '/admin/webhooks') ? 'active' : '' ?>">Schnittstellen &amp; Webhooks</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>

        <?php 
        $canSeeAdministration = $roleSlug === 'admin' 
            || \App\Core\Session::hasPermission('user.view') 
            || \App\Core\Session::hasPermission('system.settings') 
            || \App\Core\Session::hasPermission('service_status.manage')
            || \App\Core\Session::hasPermission('ldap.view')
            || \App\Core\Session::hasPermission('ldap.manage')
            || \App\Core\Session::hasPermission('auth_security.view')
            || \App\Core\Session::hasPermission('auth_security.manage')
            || ($isTicketingEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('mail.manage') || \App\Core\Session::hasPermission('mail_account.view') || \App\Core\Session::hasPermission('mail_account.manage') || \App\Core\Session::hasPermission('mail_monitor.view')));
        if ($canSeeAdministration): ?>
            <details class="nav-group" data-nav-id="administration" <?= (str_starts_with($currentPath, '/admin/users') || str_starts_with($currentPath, '/admin/roles') || str_starts_with($currentPath, '/admin/ldap') || str_starts_with($currentPath, '/admin/security/sso') || str_starts_with($currentPath, '/admin/scim') || str_starts_with($currentPath, '/admin/mail') || str_starts_with($currentPath, '/admin/services') || str_starts_with($currentPath, '/admin/gdpr') || ($currentPath === '/admin/settings' && (($_GET['tab'] ?? '') !== 'transitions'))) ? 'open' : '' ?>>
                <summary class="nav-section">
                    <span class="nav-section-title">
                        <span class="nav-section-icon"><?= svg_icon('settings') ?></span>
                        <span>Administration</span>
                    </span>
                    <span class="nav-section-arrow" aria-hidden="true"></span>
                </summary>
                <div class="nav-group-items">
                    <?php if (\App\Core\Session::hasPermission('user.view')): ?>
                        <a href="/admin/users" class="nav-link <?= str_starts_with($currentPath, '/admin/users') ? 'active' : '' ?>">Benutzer</a>
                        <a href="/admin/roles" class="nav-link <?= str_starts_with($currentPath, '/admin/roles') ? 'active' : '' ?>">Rollen &amp; Berechtigungen</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('ldap.view') || \App\Core\Session::hasPermission('ldap.manage')): ?>
                        <a href="/admin/ldap" class="nav-link <?= str_starts_with($currentPath, '/admin/ldap') ? 'active' : '' ?>">Verzeichnisdienst</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('auth_security.view') || \App\Core\Session::hasPermission('auth_security.manage')): ?>
                        <a href="/admin/security/sso" class="nav-link <?= str_starts_with($currentPath, '/admin/security/sso') ? 'active' : '' ?>">SSO &amp; MFA</a>
                    <?php endif; ?>
                    <?php if (is_module_enabled(\App\Enums\SystemModule::SCIM) && (\App\Core\Session::hasPermission('scim.view') || \App\Core\Session::hasPermission('scim.manage'))): ?>
                        <a href="/admin/scim" class="nav-link <?= str_starts_with($currentPath, '/admin/scim') ? 'active' : '' ?>">SCIM 2.0 Provisioning</a>
                    <?php endif; ?>
                    <?php if ($isTicketingEnabled && ($roleSlug === 'admin' || \App\Core\Session::hasPermission('mail.manage') || \App\Core\Session::hasPermission('mail_account.view') || \App\Core\Session::hasPermission('mail_account.manage') || \App\Core\Session::hasPermission('mail_monitor.view'))): ?>
                        <a href="/admin/mail" class="nav-link <?= str_starts_with($currentPath, '/admin/mail') || str_starts_with($currentPath, '/admin/mail-accounts') ? 'active' : '' ?>">E-Mail</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('service_status.manage')): ?>
                        <a href="/admin/services" class="nav-link <?= str_starts_with($currentPath, '/admin/services') ? 'active' : '' ?>">Status &amp; Wartung</a>
                    <?php endif; ?>
                    <?php if (\App\Core\Session::hasPermission('system.settings')): ?>
                        <a href="/admin/gdpr" class="nav-link <?= str_starts_with($currentPath, '/admin/gdpr') ? 'active' : '' ?>">Datenschutz &amp; Bereinigung</a>
                        <a href="/admin/documentation" class="nav-link <?= str_starts_with($currentPath, '/admin/documentation') || str_starts_with($currentPath, '/admin/settings/documentation') ? 'active' : '' ?>">Dokumentation</a>
                        <a href="/admin/settings" class="nav-link <?= ($currentPath === '/admin/settings' && (($_GET['tab'] ?? '') !== 'transitions')) ? 'active' : '' ?>">Systemeinstellungen</a>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="/documentation" class="sidebar-footer-link" title="ServiceAnker Dokumentation">
            <span class="sidebar-footer-icon" aria-hidden="true"><?= svg_icon('book-open', ['style' => 'width:16px;height:16px;']) ?></span>
            <span class="sidebar-footer-text">ServiceAnker Dokumentation</span>
        </a>
    </div>
</aside>
<script>
(function () {
    var layout = document.getElementById('app-layout') || document.querySelector('.layout-app');
    if (layout && window.innerWidth > 768) {
        try {
            var collapsed = localStorage.getItem('serviceanker_sidebar_collapsed');
            if (collapsed === 'true') {
                layout.classList.add('sidebar-collapsed');
            } else if (collapsed === 'false') {
                layout.classList.remove('sidebar-collapsed');
            }
        } catch (e) {}
    }
    var groups = document.querySelectorAll('#app-sidebar .nav-group');
    for (var i = 0; i < groups.length; i++) {
        var group = groups[i];
        var hasActive = Boolean(group.querySelector('.nav-link.active'));
        if (hasActive) {
            group.classList.add('has-active-link');
            group.open = true;
        }
        var navId = group.getAttribute('data-nav-id');
        if (navId) {
            try {
                var savedState = sessionStorage.getItem('serviceanker_sidebar_' + navId);
                if (savedState === 'open') {
                    group.open = true;
                } else if (savedState === 'closed' && !hasActive) {
                    group.open = false;
                }
            } catch (e) {}
        }
    }
})();
</script>
