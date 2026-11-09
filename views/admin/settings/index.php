<?php
/**
 * @var \App\DTOs\Csat\CsatConfigurationDto $config
 * @var \App\DTOs\SslSettingsDto $sslSettings
 * @var array<string, mixed>|null $systemHealth
 * @var array<string, mixed>|null $maintenanceStatus
 * @var array<string, \App\DTOs\Module\ModuleStatusInfoDto> $moduleStatuses
 * @var list<array<string, mixed>> $dashboardWidgets
 * @var string $activeTab
 */
$cert = $sslSettings->certificateDetails;
$health = $systemHealth ?? [];
$moduleStatuses = $moduleStatuses ?? [];
$dashboardWidgets = $dashboardWidgets ?? [];
$smConfig = $stateMachineConfig ?? \App\Services\TicketStateMachine::createItilDefaultConfig();
$itilStaffMap = $itilStaffTransitions ?? \App\Services\TicketStateMachine::getItilDefaultStaffTransitions();
$itilReqMap = $itilRequesterTransitions ?? \App\Services\TicketStateMachine::getItilDefaultRequesterTransitions();
$flexStaffMap = $flexibleStaffTransitions ?? \App\Services\TicketStateMachine::getFlexibleDefaultStaffTransitions();
$flexReqMap = $flexibleRequesterTransitions ?? \App\Services\TicketStateMachine::getFlexibleDefaultRequesterTransitions();
$maint = $maintenanceStatus ?? [
    'maintenance_active'    => false,
    'is_quiet'              => true,
    'ready_for_maintenance' => false,
    'state'                 => 'inactive',
    'state_label'           => 'Normalbetrieb – Wartungsmodus ist nicht aktiviert.',
    'blockers_count'        => 0,
    'blockers'              => [],
    'workers'               => ['active_count' => 0, 'total_count' => 8, 'items' => []],
    'queues'                => ['in_progress_count' => 0, 'items' => []],
    'cli_processes'         => ['active_count' => 0, 'items' => []],
    'database'              => ['active_count' => 0, 'open_transactions' => 0, 'active_queries' => 0, 'items' => []],
    'ticket_locks'          => ['active_count' => 0, 'items' => []],
    'checked_at'            => gmdate('d.m.Y H:i:s') . ' UTC',
];
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Systemeinstellungen &amp; Sicherheit</h2>
            <div class="text-muted" style="font-size:0.9rem;margin-top:0.25rem;">
                Komponenten-Status, Lifecycle-Monitoring, SSL/TLS-Zertifikate und globale Service-Parameter
            </div>
        </div>
        <div style="display:flex;gap:0.5rem;">
            <a href="/admin/csat" class="btn btn-outline btn-sm">&larr; CSAT-Dashboard</a>
            <a href="/admin/services" class="btn btn-outline btn-sm">Services &amp; Status</a>
        </div>
    </div>

    <!-- Tab-Navigation -->
    <div class="tab-nav mb-lg" style="display:flex;border-bottom:1px solid var(--border-color,#e2e8f0);gap:0.5rem;padding:0 1rem;flex-wrap:wrap;">
        <button type="button" class="tab-btn <?= $activeTab === 'system' ? 'active' : '' ?>" data-tab="tab-system">
            <?= svg_icon('server', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Komponenten &amp; Lifecycle
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'modules' ? 'active' : '' ?>" data-tab="tab-modules">
            <?= svg_icon('layers', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Module &amp; Funktionen
            <?php if (!empty($pendingModuleRequests)): ?>
                <span class="badge badge-warning" style="margin-left:0.4rem;font-size:0.7rem;"><?= count($pendingModuleRequests) ?> OFFEN</span>
            <?php endif; ?>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'dashboard' ? 'active' : '' ?>" data-tab="tab-dashboard">
            <?= svg_icon('grid', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Startseite &amp; Widgets
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'transitions' ? 'active' : '' ?>" data-tab="tab-transitions">
            <?= svg_icon('git-branch', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Ticket-Statusübergänge
            <span class="badge <?= $smConfig->mode->isCustom() ? 'badge-primary' : 'badge-neutral' ?>" style="margin-left:0.4rem;font-size:0.7rem;">
                <?= $smConfig->mode->isCustom() ? 'INDIVIDUELL' : 'ITIL' ?>
            </span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'maintenance' ? 'active' : '' ?>" data-tab="tab-maintenance">
            <?= svg_icon('hourglass', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Wartungsmodus
            <span id="tab-maint-badge" class="badge badge-warning" style="margin-left:0.4rem;font-size:0.7rem;<?= !empty($maint['maintenance_active']) ? '' : 'display:none;' ?>">AKTIV</span>
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'ssl' ? 'active' : '' ?>" data-tab="tab-ssl">
            <?= svg_icon('shield', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> SSL/TLS &amp; HTTPS
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'csat' ? 'active' : '' ?>" data-tab="tab-csat">
            <?= svg_icon('check-circle', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> CSAT &amp; Kundenbefragung
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'procurement' ? 'active' : '' ?>" data-tab="tab-procurement">
            <?= svg_icon('file-text', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Beschaffung &amp; Compliance-PDF
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'database' ? 'active' : '' ?>" data-tab="tab-database">
            <?= svg_icon('database', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Externe DB &amp; Migration
        </button>
        <button type="button" class="tab-btn <?= $activeTab === 'documentation' ? 'active' : '' ?>" data-tab="tab-documentation">
            <?= svg_icon('file-text', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Technische Dokumentation
        </button>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 1: KOMPONENTEN & LIFECYCLE-MONITORING                               -->
    <!-- ======================================================================= -->
    <div id="tab-system" class="tab-content <?= $activeTab === 'system' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">

        <!-- 1. Gesamtstatus-Banner -->
        <?php
        $overallStatus = $health['overall_status'] ?? 'ok';
        $bannerBg = match ($overallStatus) {
            'danger'  => 'var(--danger-light)',
            'warning' => 'var(--warning-light)',
            default   => 'var(--success-light)',
        };
        $bannerBorder = match ($overallStatus) {
            'danger'  => 'var(--danger)',
            'warning' => 'var(--warning)',
            default   => 'var(--success)',
        };
        $bannerColor = match ($overallStatus) {
            'danger'  => 'var(--danger)',
            'warning' => 'var(--warning)',
            default   => 'var(--success)',
        };
        $bannerIcon = match ($overallStatus) {
            'danger'  => 'critical',
            'warning' => 'warning',
            default   => 'check-circle',
        };
        ?>
        <div style="background:<?= $bannerBg ?>;border:1px solid <?= $bannerBorder ?>;color:<?= $bannerColor ?>;border-radius:6px;padding:1rem 1.25rem;margin-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
            <div style="display:flex;align-items:center;gap:0.75rem;">
                <?= svg_icon($bannerIcon, ['style' => 'width:24px;height:24px;flex-shrink:0;color:' . $bannerColor]) ?>
                <div>
                    <strong style="font-size:1.05rem;"><?= e($health['overall_label'] ?? 'Systemdiagnose') ?></strong>
                    <div style="font-size:0.85rem;margin-top:0.15rem;opacity:0.9;">
                        Laufzeit-Komponenten, Datenbank, Hintergrund-Worker und Dateisystem-Berechtigungen
                    </div>
                </div>
            </div>
            <div style="font-size:0.8rem;opacity:0.85;font-family:monospace;">
                Geprüft: <?= e($health['checked_at'] ?? '–') ?>
            </div>
        </div>

        <!-- 2. PHP Runtime & Support-Lifecycle -->
        <?php $php = $health['php'] ?? []; ?>
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('server', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;">PHP Runtime &amp; Support-Lifecycle</h3>
                </div>
                <div>
                    <?php if (($php['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e($php['status_label'] ?? 'Aktiv unterstützt') ?></span>
                    <?php elseif (($php['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e($php['status_label'] ?? 'Supportende naht') ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e($php['status_label'] ?? 'End of Life (EOL)') ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="padding:1.25rem;">
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:1rem;margin-bottom:1rem;">
                    <div>
                        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">PHP-Version</div>
                        <div style="font-size:1.15rem;font-weight:700;margin-top:0.25rem;font-family:monospace;color:#0f172a;">
                            PHP <?= e($php['version'] ?? PHP_VERSION) ?>
                        </div>
                        <small class="text-muted">Branch: <?= e($php['branch'] ?? '–') ?></small>
                    </div>

                    <div>
                        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">SAPI / Webserver</div>
                        <div style="font-size:0.95rem;font-weight:600;margin-top:0.25rem;color:#0f172a;">
                            <?= e($health['webserver'] ?? '–') ?>
                        </div>
                        <small class="text-muted">SAPI: <?= e($php['sapi'] ?? PHP_SAPI) ?></small>
                    </div>

                    <div>
                        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Support-Zeitraum</div>
                        <div style="font-size:0.9rem;margin-top:0.25rem;">
                            Aktiver Support: <strong><?= e($php['active_support_until'] ?? '–') ?></strong><br>
                            Sicherheits-Fixes: <strong><?= e($php['security_support_until'] ?? '–') ?></strong>
                        </div>
                    </div>

                    <div>
                        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Limits &amp; Zeitzone</div>
                        <div style="font-size:0.9rem;margin-top:0.25rem;">
                            Memory: <strong><?= e($php['memory_limit'] ?? '–') ?></strong> | Max Time: <strong><?= e($php['max_execution_time'] ?? '–') ?></strong><br>
                            Zeitzone: <strong><?= e($php['timezone'] ?? 'UTC') ?></strong>
                        </div>
                    </div>
                </div>

                <?php if (!empty($php['recommendation'])): ?>
                    <div style="background:#fff7ed;border-left:4px solid #f97316;padding:0.75rem 1rem;border-radius:4px;font-size:0.9rem;color:#9a3412;">
                        <strong>Hinweis / Empfehlung:</strong> <?= e($php['recommendation']) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 3. PHP-Erweiterungen & OPcache -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(min(100%, 360px), 1fr));gap:1.25rem;margin-bottom:1.25rem;">
            
            <!-- Erweiterungen -->
            <div class="card" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
                <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <?= svg_icon('package', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                        <h4 style="margin:0;font-size:1rem;">Erforderliche PHP-Erweiterungen</h4>
                    </div>
                    <?php if ($health['extensions']['all_required_loaded'] ?? false): ?>
                        <span class="badge badge-success">Vollständig</span>
                    <?php else: ?>
                        <span class="badge badge-danger">Module fehlen</span>
                    <?php endif; ?>
                </div>
                <div style="padding:0.75rem 1rem;">
                    <table style="width:100%;font-size:0.85rem;border-collapse:collapse;">
                        <thead>
                            <tr style="border-bottom:1px solid #e2e8f0;text-align:left;color:#64748b;">
                                <th style="padding:0.4rem 0.5rem;">Modul</th>
                                <th style="padding:0.4rem 0.5rem;">Zweck</th>
                                <th style="padding:0.4rem 0.5rem;text-align:right;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($health['extensions']['items'] ?? [] as $ext): ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:0.45rem 0.5rem;font-family:monospace;font-weight:600;">
                                        <?= e($ext['name']) ?>
                                    </td>
                                    <td style="padding:0.45rem 0.5rem;color:#475569;font-size:0.8rem;">
                                        <?= e($ext['purpose']) ?>
                                    </td>
                                    <td style="padding:0.45rem 0.5rem;text-align:right;">
                                        <?php if ($ext['loaded']): ?>
                                            <span class="badge badge-success" style="font-size:0.75rem;">Aktiv</span>
                                        <?php elseif ($ext['required']): ?>
                                            <span class="badge badge-danger" style="font-size:0.75rem;">Fehlt</span>
                                        <?php else: ?>
                                            <span class="badge" style="background:#e2e8f0;color:#64748b;font-size:0.75rem;">Optional</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 5. Dateisystem-Rechte & Storage -->
            <?php $storage = $health['storage'] ?? []; ?>
            <div class="card" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
                <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <?= svg_icon('tag', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.1rem;">Dateisystem-Berechtigungen &amp; Speicherplatz</h3>
                    </div>
                    <div>
                        <span class="text-muted" style="font-size:0.85rem;">
                            Frei: <strong><?= e($storage['disk_free_human'] ?? '–') ?></strong> / <?= e($storage['disk_total_human'] ?? '–') ?> (<?= $storage['disk_used_percent'] ?? 0 ?>% belegt)
                        </span>
                    </div>
                </div>

                <div style="padding:1rem;">
                    <div style="background:#e2e8f0;border-radius:999px;height:8px;overflow:hidden;margin-bottom:1rem;">
                        <div style="background:<?= ($storage['disk_used_percent'] ?? 0) > 85 ? 'var(--danger)' : 'var(--primary)' ?>;height:100%;width:<?= min(100, max(0, $storage['disk_used_percent'] ?? 0)) ?>%;"></div>
                    </div>

                    <table style="width:100%;font-size:0.85rem;border-collapse:collapse;">
                        <thead>
                            <tr style="border-bottom:1px solid #e2e8f0;text-align:left;color:#64748b;">
                                <th style="padding:0.4rem 0.5rem;">Speicherpfad</th>
                                <th style="padding:0.4rem 0.5rem;">Existiert</th>
                                <th style="padding:0.4rem 0.5rem;text-align:right;">Schreibrechte</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($storage['paths'] ?? [] as $p): ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:0.45rem 0.5rem;font-family:monospace;"><?= e($p['name']) ?>/</td>
                                    <td style="padding:0.45rem 0.5rem;">
                                        <?= $p['exists'] ? '<span class="text-success">Ja</span>' : '<span class="text-danger">Nein</span>' ?>
                                    </td>
                                    <td style="padding:0.45rem 0.5rem;text-align:right;">
                                        <?php if ($p['writable']): ?>
                                            <span class="badge badge-success" style="font-size:0.75rem;">Beschreibbar</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger" style="font-size:0.75rem;">Schreibgeschützt / Fehlt</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- 4. Datenbank & Migrationsstatus -->
        <?php $db = $health['database'] ?? []; ?>
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('database', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;">Datenbank &amp; Schema-Migrationen</h3>
                </div>
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <button type="button" onclick="document.querySelector('[data-tab=\'tab-database\']').click();" class="btn btn-outline btn-sm" style="display:inline-flex;align-items:center;gap:0.35rem;font-size:0.8rem;padding:0.2rem 0.5rem;">
                        <?= svg_icon('database', ['style' => 'width:13px;height:13px;']) ?> Migrations-Assistent
                    </button>
                    <?php if (($db['status'] ?? '') === 'ok'): ?>
                        <span class="badge badge-success"><?= e($db['status_label'] ?? 'Verbunden') ?></span>
                    <?php elseif (($db['status'] ?? '') === 'warning'): ?>
                        <span class="badge badge-warning"><?= e($db['status_label'] ?? 'Achtung') ?></span>
                    <?php else: ?>
                        <span class="badge badge-danger"><?= e($db['status_label'] ?? 'Nicht verbunden') ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="padding:1.25rem;">
                <?php if ($db['connected'] ?? false): ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:1rem;margin-bottom:1rem;">
                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Engine &amp; Version</div>
                            <div style="font-size:1.05rem;font-weight:700;margin-top:0.25rem;font-family:monospace;color:#0f172a;">
                                <?= e($db['raw_version'] ?? '–') ?>
                            </div>
                            <small class="text-muted"><?= $db['is_mariadb'] ? 'MariaDB-kompatibel' : 'Oracle MySQL' ?></small>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Schema-Migrationen</div>
                            <div style="font-size:1.05rem;font-weight:700;margin-top:0.25rem;">
                                <?= (int) ($db['executed_migrations'] ?? 0) ?> / <?= (int) ($db['total_migrations'] ?? 0) ?> aktiv
                            </div>
                            <?php if (($db['pending_migrations'] ?? 0) > 0): ?>
                                <small style="color:#b45309;font-weight:600;"><?= $db['pending_migrations'] ?> ausstehend</small>
                            <?php else: ?>
                                <small class="text-muted" style="color:#16a34a;font-weight:600;">Schema auf neuestem Stand</small>
                            <?php endif; ?>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Zeichensatz &amp; Collation</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;font-family:monospace;">
                                <?= e($db['charset'] ?? 'utf8mb4') ?>
                            </div>
                            <small class="text-muted"><?= e($db['collation'] ?? 'utf8mb4_unicode_ci') ?></small>
                        </div>
                    </div>

                    <?php if (!empty($db['recommendation'])): ?>
                        <div style="background:#fff7ed;border-left:4px solid #f97316;padding:0.75rem 1rem;border-radius:4px;font-size:0.9rem;color:#9a3412;">
                            <strong>Hinweis / Empfehlung:</strong> <?= e($db['recommendation']) ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="text-danger" style="font-size:0.95rem;">
                        <strong>Verbindung fehlgeschlagen:</strong> <?= e($db['error'] ?? 'Keine Verbindung möglich') ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- OPcache & Bytecode -->
        <?php $opcache = $health['opcache'] ?? []; ?>
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('refresh', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                    <h4 style="margin:0;font-size:1rem;">Bytecode-Cache (Zend OPcache)</h4>
                </div>
                <?php if ($opcache['enabled'] ?? false): ?>
                    <span class="badge badge-success">Aktiviert</span>
                <?php else: ?>
                    <span class="badge badge-warning">Deaktiviert</span>
                <?php endif; ?>
            </div>
            <div style="padding:1rem;">
                <?php if ($opcache['enabled'] ?? false): ?>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:0.75rem;margin-bottom:0.75rem;">
                        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:4px;padding:0.75rem;">
                            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;">Speichernutzung</div>
                            <div style="font-size:1.1rem;font-weight:700;margin-top:0.25rem;">
                                <?= $opcache['used_memory_mb'] !== null ? $opcache['used_memory_mb'] . ' MB' : '–' ?>
                            </div>
                            <small class="text-muted">Frei: <?= $opcache['free_memory_mb'] !== null ? $opcache['free_memory_mb'] . ' MB' : '–' ?></small>
                        </div>
                        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:4px;padding:0.75rem;">
                            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;">Hit-Rate</div>
                            <div style="font-size:1.1rem;font-weight:700;color:#16a34a;margin-top:0.25rem;">
                                <?= $opcache['hit_rate'] !== null ? $opcache['hit_rate'] . ' %' : '–' ?>
                            </div>
                            <small class="text-muted">Gecacht: <?= $opcache['cached_scripts'] ?? 0 ?> Dateien</small>
                        </div>
                    </div>
                    <small class="text-muted">OPcache beschleunigt die Skriptausführung durch Vorkompilierung von PHP-Bytecode im RAM.</small>
                <?php else: ?>
                    <p style="font-size:0.9rem;color:#64748b;margin:0;">
                        OPcache ist in dieser Umgebung derzeit nicht aktiv. Für Produktivumgebungen wird empfohlen, <code>opcache.enable = 1</code> in der <code>php.ini</code> zu aktivieren.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- 6. Hintergrund-Worker & Queues -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('hourglass', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;">Hintergrund-Worker &amp; Queues (Heartbeats)</h3>
                </div>
                <div>
                    <span class="text-muted" style="font-size:0.85rem;">
                        Container: <code>serviceanker_worker</code>
                    </span>
                </div>
            </div>

            <div style="padding:1.25rem;">
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:0.75rem;margin-bottom:1rem;">
                    <?php foreach ($health['workers']['items'] ?? [] as $worker): ?>
                        <div style="background:#fff;border:1px solid #e2e8f0;border-radius:6px;padding:0.75rem 1rem;">
                            <div style="display:flex;justify-content:space-between;align-items:center;">
                                <strong style="font-size:0.9rem;color:#0f172a;"><?= e($worker['name']) ?></strong>
                                <?php if ($worker['status'] === 'ok'): ?>
                                    <span class="badge badge-success" style="font-size:0.75rem;">Aktiv</span>
                                <?php elseif ($worker['status'] === 'warning'): ?>
                                    <span class="badge badge-warning" style="font-size:0.75rem;">Verzögert</span>
                                <?php else: ?>
                                    <span class="badge" style="background:#e2e8f0;color:#64748b;font-size:0.75rem;">Idle / Wartend</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted" style="font-size:0.75rem;margin-top:0.25rem;"><?= e($worker['description']) ?></div>
                            <div style="font-size:0.8rem;margin-top:0.5rem;font-family:monospace;color:#475569;">
                                Letzte Ausführung: <?= $worker['last_run'] ? e($worker['last_run']) : 'noch nicht ausgeführt' ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Queues -->
                <?php $queues = $health['queues'] ?? []; ?>
                <div style="display:flex;gap:1.5rem;flex-wrap:wrap;font-size:0.85rem;background:#fff;padding:0.75rem 1rem;border-radius:4px;border:1px solid #e2e8f0;">
                    <div>
                        E-Mail-Queue: <strong><?= (int) ($queues['mail_queued'] ?? 0) ?></strong> wartend
                        <?php if (($queues['mail_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger" style="font-weight:600;"><?= (int) $queues['mail_failed'] ?> fehlgeschlagen</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        Webhook-Queue: <strong><?= (int) ($queues['webhook_queued'] ?? 0) ?></strong> wartend
                        <?php if (($queues['webhook_failed'] ?? 0) > 0): ?>
                            | <span class="text-danger" style="font-weight:600;"><?= (int) $queues['webhook_failed'] ?> fehlgeschlagen</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- ======================================================================= -->
    <!-- TAB: MODULE & FUNKTIONEN                                                -->
    <!-- ======================================================================= -->
    <div id="tab-modules" class="tab-content <?= $activeTab === 'modules' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <!-- Hinweis / 4-Augen-Prinzip Banner -->
        <div style="background:var(--card-bg, #f8fafc);border:1px solid var(--border-color, #e2e8f0);border-left:4px solid var(--primary, #2563eb);border-radius:6px;padding:1rem 1.25rem;margin-bottom:1.5rem;">
            <div style="display:flex;align-items:flex-start;gap:0.75rem;">
                <?= svg_icon('shield', ['style' => 'width:20px;height:20px;color:var(--primary, #2563eb);margin-top:2px;flex-shrink:0;']) ?>
                <div>
                    <strong style="font-size:1rem;color:var(--text, #1e293b);">Modul-Steuerung &amp; Technisches Vier-Augen-Prinzip (Dual Control)</strong>
                    <p style="margin:0.25rem 0 0;font-size:0.875rem;color:var(--text-muted, #64748b);line-height:1.45;">
                        Einzelne Funktionsbereiche von ServiceAnker können schrittweise ein- oder ausgeschaltet werden. 
                        Jede Statusänderung (Aktivierung sowie Deaktivierung) erfordert zwingend das Vier-Augen-Prinzip: Ein Administrator stellt einen begründeten Antrag (Erstes Auge), der von einem zweiten Administrator geprüft und freigegeben werden muss (Zweites Auge). Selbstfreigaben sind technisch ausgeschlossen.
                        Wurden Module über Umgebungsvariablen (<code>.env</code>) fest vorgegeben, haben diese Vorrang vor der Datenbankkonfiguration.
                    </p>
                </div>
            </div>
        </div>

        <!-- 1. Offene Freigabeanträge (Zweites Auge) -->
        <?php if (!empty($pendingModuleRequests)): ?>
            <div class="card mb-lg" style="border:1px solid #f59e0b;background:#fffbeb;border-radius:8px;padding:1.25rem;margin-bottom:1.5rem;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
                    <h3 style="font-size:1.1rem;color:#b45309;margin:0;display:flex;align-items:center;gap:0.5rem;">
                        <?= svg_icon('hourglass', ['style' => 'width:18px;height:18px;']) ?>
                        Offene Freigabeanträge (<?= count($pendingModuleRequests) ?> ausstehend)
                    </h3>
                    <span class="badge badge-warning" style="background:#fef3c7;color:#b45309;border:1px solid #fcd34d;">Zweites Auge erforderlich</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover" style="background:#ffffff;border-radius:6px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                        <thead>
                            <tr style="background:#fef3c7;color:#92400e;">
                                <th>Modul</th>
                                <th>Zielzustand</th>
                                <th>Antragsteller</th>
                                <th>Begründung</th>
                                <th>Zeitpunkt (UTC)</th>
                                <th style="text-align:right;">Freigabeprüfung</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingModuleRequests as $req): ?>
                                <?php $isSelf = ($currentUserId === $req->requestedByUserId); ?>
                                <tr>
                                    <td>
                                        <strong><?= e($req->module->label()) ?></strong>
                                        <div class="text-muted" style="font-size:0.75rem;"><?= e($req->module->value) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($req->requestedState): ?>
                                            <span class="badge badge-success">Aktivieren</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Deaktivieren</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= e($req->requesterName ?? ('Benutzer #' . $req->requestedByUserId)) ?>
                                        <?php if ($isSelf): ?>
                                            <span class="badge badge-secondary" style="font-size:0.7rem;margin-left:0.25rem;">Dein Antrag</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="max-width:280px;font-size:0.875rem;line-height:1.4;">
                                        &bdquo;<?= e($req->reason) ?>&ldquo;
                                    </td>
                                    <td class="text-mono" style="font-size:0.8rem;">
                                        <?= e($req->createdAt->format('d.m.Y H:i')) ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($isSelf): ?>
                                            <span class="badge badge-secondary" style="background:#94a3b8;color:#fff;" title="Vier-Augen-Prinzip: Du kannst eigene Anträge nicht selbst freigeben.">
                                                Keine Selbstfreigabe
                                            </span>
                                        <?php else: ?>
                                            <div style="display:inline-flex;gap:0.35rem;justify-content:flex-end;">
                                                <form method="POST" action="/admin/settings/modules/review" style="display:inline;" data-confirm="Möchtest du diesen Antrag genehmigen und das Modul umschalten?" data-confirm-title="Antrag genehmigen" data-confirm-type="primary" data-confirm-btn="Genehmigen">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="request_id" value="<?= e((string)$req->id) ?>">
                                                    <input type="hidden" name="decision" value="approve">
                                                    <button type="submit" class="btn btn-sm btn-success">
                                                        <?= svg_icon('check-circle', ['style' => 'width:14px;height:14px;margin-right:0.2rem;']) ?> Genehmigen
                                                    </button>
                                                </form>
                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="const f = document.getElementById('reject-form-<?= $req->id ?>'); f.style.display = (f.style.display === 'none' ? 'block' : 'none');">
                                                    Ablehnen
                                                </button>
                                            </div>
                                            <div id="reject-form-<?= $req->id ?>" style="display:none;margin-top:0.5rem;text-align:left;">
                                                <form method="POST" action="/admin/settings/modules/review">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="request_id" value="<?= e((string)$req->id) ?>">
                                                    <input type="hidden" name="decision" value="reject">
                                                    <div style="display:flex;gap:0.35rem;">
                                                        <input type="text" name="review_note" class="form-control form-control-sm" placeholder="Grund für die Ablehnung (optional)" style="font-size:0.8rem;">
                                                        <button type="submit" class="btn btn-sm btn-danger">Ablehnung bestätigen</button>
                                                    </div>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- 2. Modul-Katalog & Antragsstellung -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);border-radius:8px;padding:1.25rem;margin-bottom:1.5rem;">
            <div class="flex-between mb-md">
                <div>
                    <h3 style="font-size:1.15rem;margin:0;">Installierte Systemmodule</h3>
                    <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.875rem;">
                        Übersicht aller <?= count($moduleStatuses) ?> Fachmodule, deren aktueller Betriebsstatus und Antragsstellung für Statuswechsel.
                    </p>
                </div>
            </div>

            <div style="display:flex;flex-direction:column;gap:1rem;">
                <?php foreach ($moduleStatuses as $item): ?>
                    <?php
                    $mEnum = $item->module;
                    $isActive = $item->effectiveEnabled ?? $item->isEnabled;
                    $isLocked = $item->isEnvOverridden;
                    $isPending = $item->isPendingChange ?? $item->hasPendingRequest;
                    ?>
                    <div class="card" style="border:1px solid <?= $isActive ? 'var(--border-color,#e2e8f0)' : '#fecaca' ?>;background:<?= $isActive ? '#ffffff' : '#fef2f2' ?>;border-radius:8px;padding:1.25rem;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:1rem;">
                            <div style="flex:1;min-width:280px;">
                                <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                                    <strong style="font-size:1.05rem;color:var(--text,#1e293b);"><?= e($mEnum->label()) ?></strong>
                                    <code style="font-size:0.75rem;background:#f1f5f9;padding:0.15rem 0.35rem;border-radius:4px;"><?= e($mEnum->value) ?></code>
                                    
                                    <?php if ($isActive): ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Inaktiv</span>
                                    <?php endif; ?>

                                    <?php if ($isLocked): ?>
                                        <span class="badge badge-info" title="Status wird über <?= e($mEnum->envKey()) ?> in der Serverumgebung gesteuert">Fixiert via .env</span>
                                    <?php endif; ?>

                                    <?php if ($isPending): ?>
                                        <span class="badge badge-warning">Freigabe ausstehend</span>
                                    <?php endif; ?>
                                </div>

                                <p style="margin:0.5rem 0 0.25rem;font-size:0.875rem;color:var(--text-muted,#475569);line-height:1.45;">
                                    <?= e($mEnum->description()) ?>
                                </p>

                                <?php if ($mEnum === \App\Enums\SystemModule::TICKETING && !$isActive): ?>
                                    <div style="font-size:0.8rem;color:#b91c1c;margin-top:0.35rem;display:flex;align-items:center;gap:0.35rem;">
                                        <?= svg_icon('warning', ['style' => 'width:14px;height:14px;flex-shrink:0;']) ?>
                                        <span>Ticketing inaktiv: Ticket-Menü wird durch die schlanke Auftragsverwaltung (<code>/orders</code>) ersetzt; E-Mail-Ingest ist pausiert.</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Aktionsbereich (Erstes Auge) -->
                            <div style="display:flex;flex-direction:column;align-items:flex-end;gap:0.5rem;">
                                <?php if ($isLocked): ?>
                                    <button class="btn btn-sm btn-outline" disabled style="opacity:0.6;cursor:not-allowed;" title="Über .env-Variable <?= e($mEnum->envKey()) ?> gesperrt">
                                        <?= svg_icon('lock', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Durch .env fixiert
                                    </button>
                                <?php elseif ($isPending): ?>
                                    <button class="btn btn-sm btn-outline-warning" disabled style="cursor:not-allowed;">
                                        <?= svg_icon('hourglass', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Antrag in Prüfung
                                    </button>
                                <?php elseif ($isActive): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="const f = document.getElementById('req-box-<?= e($mEnum->value) ?>'); f.style.display = (f.style.display === 'none' ? 'block' : 'none');">
                                        Deaktivierung beantragen &hellip;
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-primary" onclick="const f = document.getElementById('req-box-<?= e($mEnum->value) ?>'); f.style.display = (f.style.display === 'none' ? 'block' : 'none');">
                                        Aktivierung beantragen &hellip;
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Ausklappbares Antragsformular (Erstes Auge) -->
                        <?php if (!$isLocked && !$isPending): ?>
                            <div id="req-box-<?= e($mEnum->value) ?>" style="display:none;margin-top:1rem;padding-top:1rem;border-top:1px dashed var(--border-color,#e2e8f0);">
                                <form method="POST" action="/admin/settings/modules/request">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="module" value="<?= e($mEnum->value) ?>">
                                    <input type="hidden" name="requested_state" value="<?= $isActive ? '0' : '1' ?>">

                                    <div style="display:flex;flex-direction:column;gap:0.5rem;max-width:640px;">
                                        <label style="font-size:0.875rem;font-weight:600;">
                                            Begründung für die <?= $isActive ? 'Deaktivierung' : 'Aktivierung' ?> (Erstes Auge, mind. 10 Zeichen):
                                        </label>
                                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                                            <input type="text" name="reason" class="form-control" required minlength="10" placeholder="z.B. Wartungsarbeiten am Subsystem, schrittweise Einführung etc." style="flex:1;min-width:260px;font-size:0.875rem;">
                                            <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-success' ?>" style="font-size:0.875rem;">
                                                Antrag einreichen
                                            </button>
                                        </div>
                                        <span class="text-muted" style="font-size:0.75rem;">
                                            Nach dem Absenden muss ein zweiter Administrator diesen Antrag im Reiter &bdquo;Module &amp; Funktionen&ldquo; bestätigen, bevor die Umschaltung wirksam wird.
                                        </span>
                                    </div>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 3. Historie vergangener Anträge -->
        <div class="card" style="border:1px solid var(--border-color,#e2e8f0);border-radius:8px;padding:1.25rem;">
            <div class="flex-between mb-md">
                <div>
                    <h3 style="font-size:1.1rem;margin:0;">Antragshistorie (Vier-Augen-Protokoll)</h3>
                    <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.85rem;">
                        Vollständige Historie der letzten Modulanträge und Freigabeentscheidungen.
                    </p>
                </div>
            </div>

            <?php if (empty($moduleRequestsHistory)): ?>
                <div class="text-muted" style="font-size:0.875rem;padding:0.75rem 0;">
                    Es liegen bisher keine protokollierten Anträge vor.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="font-size:0.85rem;">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Modul</th>
                                <th>Zielstatus</th>
                                <th>Antragsteller</th>
                                <th>Begründung</th>
                                <th>Status</th>
                                <th>Prüfer</th>
                                <th>Prüfzeitpunkt</th>
                                <th>Prüfnotiz</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($moduleRequestsHistory as $h): ?>
                                <tr>
                                    <td class="text-mono">#<?= e((string)$h->id) ?></td>
                                    <td><strong><?= e($h->module->label()) ?></strong></td>
                                    <td>
                                        <?= $h->requestedState ? '<span class="badge badge-success">Aktivieren</span>' : '<span class="badge badge-danger">Deaktivieren</span>' ?>
                                    </td>
                                    <td><?= e($h->requesterName ?? ('Benutzer #' . $h->requestedByUserId)) ?></td>
                                    <td style="max-width:200px;"><?= e($h->reason) ?></td>
                                    <td>
                                        <?php if ($h->status === \App\Enums\ModuleRequestStatus::PENDING): ?>
                                            <span class="badge badge-warning">Ausstehend</span>
                                        <?php elseif ($h->status === \App\Enums\ModuleRequestStatus::APPROVED): ?>
                                            <span class="badge badge-success">Genehmigt</span>
                                        <?php else: ?>
                                            <span class="badge badge-danger">Abgelehnt</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= $h->reviewerName ? e($h->reviewerName) : ($h->reviewedByUserId ? 'Benutzer #' . e((string)$h->reviewedByUserId) : '&ndash;') ?></td>
                                    <td class="text-mono"><?= $h->reviewedAt ? e($h->reviewedAt->format('d.m.Y H:i')) : '&ndash;' ?></td>
                                    <td style="max-width:180px;"><?= ($h->reviewComment ?? $h->reviewNote) ? e($h->reviewComment ?? $h->reviewNote) : '&ndash;' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    </div>

    <!-- ======================================================================= -->
    <!-- TAB: STARTSEITE & WIDGETS                                               -->
    <!-- ======================================================================= -->
    <div id="tab-dashboard" class="tab-content <?= $activeTab === 'dashboard' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <div style="background:var(--card-bg, #f8fafc);border:1px solid var(--border-color, #e2e8f0);border-left:4px solid var(--primary, #2563eb);border-radius:6px;padding:1rem 1.25rem;margin-bottom:1.5rem;">
            <div style="display:flex;align-items:flex-start;gap:0.75rem;">
                <?= svg_icon('grid', ['style' => 'width:20px;height:20px;color:var(--primary, #2563eb);margin-top:2px;flex-shrink:0;']) ?>
                <div>
                    <strong style="font-size:1rem;color:var(--text, #1e293b);">Startseiten-Widgets individualisieren</strong>
                    <p style="margin:0.25rem 0 0;font-size:0.875rem;color:var(--text-muted, #64748b);line-height:1.45;">
                        Aktiviere oder deaktiviere die Bausteine auf der zentralen Startseite für alle Benutzer. 
                        <strong>Wichtig:</strong> Ist ein für ein Widget erforderliches Modul inaktiv geschaltet, wird das Widget automatisch auf der Startseite unterdrückt, unabhängig vom hier gewählten Schalterzustand.
                    </p>
                </div>
            </div>
        </div>

        <form method="POST" action="/admin/settings/dashboard">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div style="display:flex;flex-direction:column;gap:1rem;margin-bottom:1.5rem;">
                <?php foreach ($dashboardWidgets as $w): ?>
                    <div class="card" style="border:1px solid var(--border-color,#e2e8f0);border-radius:8px;padding:1.25rem;background:#ffffff;">
                        <div style="display:flex;align-items:flex-start;gap:1rem;justify-content:space-between;flex-wrap:wrap;">
                            <div style="display:flex;align-items:flex-start;gap:0.85rem;flex:1;min-width:280px;">
                                <input type="checkbox" name="widgets[<?= e($w['key']) ?>]" value="1" id="w-<?= e($w['key']) ?>" <?= $w['enabled'] ? 'checked' : '' ?> style="width:1.25rem;height:1.25rem;margin-top:0.2rem;cursor:pointer;">
                                <div>
                                    <label for="w-<?= e($w['key']) ?>" style="font-weight:600;font-size:1rem;cursor:pointer;color:var(--text,#1e293b);display:block;">
                                        <?= e($w['label']) ?>
                                    </label>
                                    <p style="margin:0.25rem 0 0.5rem;font-size:0.875rem;color:var(--text-muted,#64748b);line-height:1.4;">
                                        <?= e($w['description']) ?>
                                    </p>
                                    <div>
                                        <?php if ($w['required_module'] !== null): ?>
                                            <?php if (!$w['is_module_active']): ?>
                                                <span class="badge badge-warning" style="background:#fee2e2;color:#b91c1c;border:1px solid #f87171;">
                                                    <?= svg_icon('warning', ['style' => 'width:12px;height:12px;margin-right:0.2rem;']) ?> Modul &bdquo;<?= e($w['required_module']->label()) ?>&ldquo; ist inaktiv &ndash; Widget wird auf der Startseite ausgeblendet
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-success" style="background:#dcfce7;color:#15803d;border:1px solid #86efac;">
                                                    <?= svg_icon('check', ['style' => 'width:12px;height:12px;margin-right:0.2rem;']) ?> Modul &bdquo;<?= e($w['required_module']->label()) ?>&ldquo; aktiv
                                                </span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge badge-secondary" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;">
                                                Basiskomponente (modulunabhängig)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <span class="badge <?= $w['enabled'] ? 'badge-primary' : 'badge-secondary' ?>">
                                    <?= $w['enabled'] ? 'Eingeschaltet' : 'Ausgeschaltet' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div style="display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary" style="padding:0.6rem 1.5rem;font-size:0.95rem;">
                    <?= svg_icon('check-circle', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?>
                    Widget-Konfiguration speichern
                </button>
            </div>
        </form>

    </div>

    <!-- ======================================================================= -->
    <!-- TAB: KONFIGURIERBARE TICKET-STATUSÜBERGÄNGE                             -->
    <!-- ======================================================================= -->
    <div id="tab-transitions" class="tab-content <?= $activeTab === 'transitions' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        <?php
        $allTicketStatuses = \App\Enums\TicketStatus::cases();
        $isCustomMode = $smConfig->mode === \App\Enums\StateMachineMode::CUSTOM;
        ?>

        <div style="background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);border-radius:8px;padding:1.25rem;margin-bottom:1.5rem;">
            <div class="flex-between" style="flex-wrap:wrap;gap:1rem;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.35rem;">
                        <?= svg_icon('git-branch', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1.1rem;">Steuerung der Ticket-Statusübergänge (State-Machine)</h3>
                        <span class="badge <?= $isCustomMode ? 'badge-primary' : 'badge-success' ?>">
                            <?= e($smConfig->mode->label()) ?>
                        </span>
                    </div>
                    <p class="text-muted" style="margin:0;font-size:0.88rem;line-height:1.5;">
                        Lege fest, ob Ticket-Statuswechsel strikt nach dem mehrstufigen <strong>ITIL-v4-Regelwerk</strong> geprüft werden oder ob dein Betrieb eine <strong>individuell angepasste Übergangs-Matrix</strong> nutzt (z. B. um aus dem Status <em>„Neu“</em> direkt auf <em>„Warten auf Kunde“</em> oder <em>„Geschlossen“</em> zu wechseln).
                    </p>
                </div>
                <form method="post" action="/admin/settings/transitions/reset" data-confirm="Möchtest du die Ticket-Statusübergänge wirklich auf das strikte ITIL-v4-Standardregelwerk zurücksetzen?" data-confirm-title="Statusübergänge zurücksetzen" data-confirm-type="warning" data-confirm-btn="Zurücksetzen">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-outline btn-sm" style="display:inline-flex;align-items:center;gap:0.35rem;">
                        <?= svg_icon('rotate-ccw', ['style' => 'width:14px;height:14px;']) ?> Auf ITIL-Standard zurücksetzen
                    </button>
                </form>
            </div>
        </div>

        <form method="post" action="/admin/settings/transitions" id="form-state-machine-settings">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <!-- 1. Auswahl des Betriebsmodus -->
            <div class="grid-two-col mb-lg" style="gap:1rem;">
                <label class="card cursor-pointer" style="padding:1rem 1.25rem;border:2px solid <?= !$isCustomMode ? 'var(--primary,#2563eb)' : 'var(--border-color,#e2e8f0)' ?>;background:<?= !$isCustomMode ? 'var(--bg-subtle,#f8fafc)' : '#fff' ?>;border-radius:8px;display:flex;align-items:flex-start;gap:0.75rem;" id="card-mode-itil">
                    <input type="radio" name="mode" value="itil" <?= !$isCustomMode ? 'checked' : '' ?> onchange="toggleStateMachineMode(this.value)" style="margin-top:0.25rem;width:1.1rem;height:1.1rem;">
                    <div>
                        <div style="font-weight:700;font-size:0.98rem;color:var(--text,#0f172a);">
                            Striktes ITIL-v4-Regelwerk (Standard)
                        </div>
                        <div class="text-muted" style="font-size:0.84rem;margin-top:0.25rem;line-height:1.45;">
                            Erzwingt den klassischen ITIL-Lebenszyklus: Neue Tickets (<em>Neu</em>) müssen zuerst <em>Zugewiesen</em> oder <em>In Bearbeitung</em> genommen werden, bevor ein Wechsel in <em>Warten auf Kunde</em>, <em>Warten auf Drittanbieter</em> oder <em>Geschlossen</em> möglich ist.
                        </div>
                    </div>
                </label>

                <label class="card cursor-pointer" style="padding:1rem 1.25rem;border:2px solid <?= $isCustomMode ? 'var(--primary,#2563eb)' : 'var(--border-color,#e2e8f0)' ?>;background:<?= $isCustomMode ? 'var(--bg-subtle,#f8fafc)' : '#fff' ?>;border-radius:8px;display:flex;align-items:flex-start;gap:0.75rem;" id="card-mode-custom">
                    <input type="radio" name="mode" value="custom" <?= $isCustomMode ? 'checked' : '' ?> onchange="toggleStateMachineMode(this.value)" style="margin-top:0.25rem;width:1.1rem;height:1.1rem;">
                    <div>
                        <div style="font-weight:700;font-size:0.98rem;color:var(--text,#0f172a);">
                            Individuell steuerbare Statusübergänge (Praxis / KMU)
                        </div>
                        <div class="text-muted" style="font-size:0.84rem;margin-top:0.25rem;line-height:1.45;">
                            Erlaubt die freie Konfiguration aller Statusübergänge über die nachfolgende Matrix – ideal für Teams, in denen Bearbeiter und Administratoren direkt aus <em>Neu</em> Rückfragen stellen oder Vorgänge unmittelbar abschließen.
                        </div>
                    </div>
                </label>
            </div>

            <!-- Schnellvorlagen-Leiste für die Matrix -->
            <div class="card mb-lg" style="padding:0.85rem 1.25rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
                <div style="font-size:0.86rem;">
                    <strong>Schnellvorlagen für die Übergangs-Matrix:</strong>
                    <span class="text-muted">Befüllt die Checkboxen unten mit einem Klick (wechselt automatisch in den individuellen Modus).</span>
                </div>
                <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="applyTransitionPreset('flexible')">
                        <?= svg_icon('zap', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Vorlage: Praxis / KMU (Flexibel) laden
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="applyTransitionPreset('itil')">
                        <?= svg_icon('check-circle', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Vorlage: ITIL-Standard laden
                    </button>
                </div>
            </div>

            <!-- 2. Matrix für IT-Personal (Agent, Teamlead, Asset Manager, Admin) -->
            <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);">
                <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div>
                        <h4 style="margin:0;font-size:1rem;">1. Übergangs-Matrix für IT-Personal (Bearbeiter, Teamleitung, Inventarverwaltung &amp; Administrator)</h4>
                        <div class="text-muted" style="font-size:0.82rem;margin-top:0.15rem;">
                            Zeile = Aktueller Ticket-Status (Von) &bull; Spalte = Erlaubter Ziel-Status (Nach)
                        </div>
                    </div>
                    <span class="badge badge-info" id="matrix-mode-hint-badge">
                        <?= $isCustomMode ? 'Individuell editierbar' : 'ITIL-Standard (Klick auf Checkbox aktiviert Individuell)' ?>
                    </span>
                </div>

                <div style="overflow-x:auto;padding:1rem;">
                    <table style="width:100%;border-collapse:collapse;font-size:0.84rem;">
                        <thead>
                            <tr style="border-bottom:2px solid var(--border-color,#cbd5e1);background:var(--bg-subtle,#f8fafc);">
                                <th style="padding:0.6rem 0.75rem;text-align:left;min-width:170px;">Von Status &darr; \ Nach &rarr;</th>
                                <?php foreach ($allTicketStatuses as $toStatus): ?>
                                    <th style="padding:0.6rem 0.5rem;text-align:center;min-width:110px;">
                                        <span class="badge <?= e($toStatus->badgeClass()) ?>" style="font-size:0.73rem;">
                                            <?= e($toStatus->label()) ?>
                                        </span>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                <?php
                                $fromKey = $fromStatus->value;
                                $activeTargets = $isCustomMode
                                    ? ($smConfig->staffTransitions[$fromKey] ?? [])
                                    : ($itilStaffMap[$fromKey] ?? []);
                                ?>
                                <tr style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                                    <td style="padding:0.65rem 0.75rem;font-weight:600;background:var(--bg-subtle,#f8fafc);">
                                        <span class="badge <?= e($fromStatus->badgeClass()) ?>" style="font-size:0.76rem;">
                                            <?= e($fromStatus->label()) ?>
                                        </span>
                                    </td>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <?php
                                        $toKey = $toStatus->value;
                                        $isSame = ($fromKey === $toKey);
                                        $isChecked = !$isSame && in_array($toKey, $activeTargets, true);
                                        ?>
                                        <td style="padding:0.65rem 0.5rem;text-align:center;<?= $isSame ? 'background:#f1f5f9;color:#94a3b8;' : '' ?>">
                                            <?php if ($isSame): ?>
                                                <span title="Identischer Status">&mdash;</span>
                                            <?php else: ?>
                                                <input type="checkbox"
                                                       class="sm-staff-checkbox"
                                                       data-from="<?= e($fromKey) ?>"
                                                       data-to="<?= e($toKey) ?>"
                                                       name="staff_transitions[<?= e($fromKey) ?>][]"
                                                       value="<?= e($toKey) ?>"
                                                       <?= $isChecked ? 'checked' : '' ?>
                                                       onchange="autoSwitchToCustomMode()"
                                                       title="Übergang von '<?= e($fromStatus->label()) ?>' nach '<?= e($toStatus->label()) ?>' erlauben"
                                                       style="width:1.1rem;height:1.1rem;cursor:pointer;">
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. Matrix für Melder (Requester) -->
            <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);">
                <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div>
                        <h4 style="margin:0;font-size:1rem;">2. Übergangs-Matrix für Melder / Endanwender (Requester – nur eigene Tickets)</h4>
                        <div class="text-muted" style="font-size:0.82rem;margin-top:0.15rem;">
                            Steuert, welche Statuswechsel ein Melder an seinen eigenen Tickets im Self-Service durchführen darf (z. B. Lösung bestätigen, wiedereröffnen oder eigene neue Anfrage stornieren/schließen).
                        </div>
                    </div>
                </div>

                <div style="overflow-x:auto;padding:1rem;">
                    <table style="width:100%;border-collapse:collapse;font-size:0.84rem;">
                        <thead>
                            <tr style="border-bottom:2px solid var(--border-color,#cbd5e1);background:var(--bg-subtle,#f8fafc);">
                                <th style="padding:0.6rem 0.75rem;text-align:left;min-width:170px;">Von Status &darr; \ Nach &rarr;</th>
                                <?php foreach ($allTicketStatuses as $toStatus): ?>
                                    <th style="padding:0.6rem 0.5rem;text-align:center;min-width:110px;">
                                        <span class="badge <?= e($toStatus->badgeClass()) ?>" style="font-size:0.73rem;">
                                            <?= e($toStatus->label()) ?>
                                        </span>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                <?php
                                $fromKey = $fromStatus->value;
                                $activeReqTargets = $isCustomMode
                                    ? ($smConfig->requesterTransitions[$fromKey] ?? [])
                                    : ($itilReqMap[$fromKey] ?? []);
                                ?>
                                <tr style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                                    <td style="padding:0.65rem 0.75rem;font-weight:600;background:var(--bg-subtle,#f8fafc);">
                                        <span class="badge <?= e($fromStatus->badgeClass()) ?>" style="font-size:0.76rem;">
                                            <?= e($fromStatus->label()) ?>
                                        </span>
                                    </td>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <?php
                                        $toKey = $toStatus->value;
                                        $isSame = ($fromKey === $toKey);
                                        $isChecked = !$isSame && in_array($toKey, $activeReqTargets, true);
                                        ?>
                                        <td style="padding:0.65rem 0.5rem;text-align:center;<?= $isSame ? 'background:#f1f5f9;color:#94a3b8;' : '' ?>">
                                            <?php if ($isSame): ?>
                                                <span title="Identischer Status">&mdash;</span>
                                            <?php else: ?>
                                                <input type="checkbox"
                                                       class="sm-req-checkbox"
                                                       data-from="<?= e($fromKey) ?>"
                                                       data-to="<?= e($toKey) ?>"
                                                       name="requester_transitions[<?= e($fromKey) ?>][]"
                                                       value="<?= e($toKey) ?>"
                                                       <?= $isChecked ? 'checked' : '' ?>
                                                       onchange="autoSwitchToCustomMode()"
                                                       title="Melder-Übergang von '<?= e($fromStatus->label()) ?>' nach '<?= e($toStatus->label()) ?>' erlauben"
                                                       style="width:1.1rem;height:1.1rem;cursor:pointer;">
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. Pflichtfeld-Regeln & Compliance-Hinweise -->
            <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);padding:1.25rem;">
                <h4 style="margin:0 0 0.75rem 0;font-size:1rem;">3. Pflichtfeld-Regeln bei Statusübergängen (im individuellen Modus steuerbar)</h4>
                <div style="display:flex;flex-direction:column;gap:0.75rem;">
                    <label style="display:flex;align-items:flex-start;gap:0.6rem;cursor:pointer;font-size:0.88rem;">
                        <input type="checkbox" id="sm-req-resolution" name="require_resolution_summary" value="1"
                               <?= $smConfig->requireResolutionSummary ? 'checked' : '' ?>
                               onchange="autoSwitchToCustomMode()"
                               style="margin-top:0.2rem;width:1.05rem;height:1.05rem;">
                        <span>
                            <strong>Lösungstext-Pflicht bei „Gelöst“ und „Geschlossen“:</strong>
                            Erfordert eine dokumentierte Lösung (<code>resolution_summary</code>, mind. 10 Zeichen), bevor ein Ticket gelöst oder geschlossen werden kann.
                        </span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:0.6rem;cursor:pointer;font-size:0.88rem;">
                        <input type="checkbox" id="sm-req-pending" name="require_pending_comment" value="1"
                               <?= $smConfig->requirePendingComment ? 'checked' : '' ?>
                               onchange="autoSwitchToCustomMode()"
                               style="margin-top:0.2rem;width:1.05rem;height:1.05rem;">
                        <span>
                            <strong>Kommentar-/Rückfrage-Pflicht bei „Warten auf Kunde“ und „Warten auf Drittanbieter“:</strong>
                            Da diese Status die Netto-SLA-Frist pausieren, muss ein Kommentar (oder eine ausgehende E-Mail) den Wartegrund dokumentieren.
                        </span>
                    </label>

                    <label style="display:flex;align-items:flex-start;gap:0.6rem;cursor:pointer;font-size:0.88rem;">
                        <input type="checkbox" id="sm-req-reopen" name="require_reopen_comment" value="1"
                               <?= $smConfig->requireReopenComment ? 'checked' : '' ?>
                               onchange="autoSwitchToCustomMode()"
                               style="margin-top:0.2rem;width:1.05rem;height:1.05rem;">
                        <span>
                            <strong>Begründungs-Pflicht beim Wiedereröffnen („Gelöst“ / „Geschlossen“ &rarr; „In Bearbeitung“):</strong>
                            Erfordert einen Kommentar mit dem Grund für die Wiederaufnahme der Bearbeitung.
                        </span>
                    </label>
                </div>

                <div style="margin-top:1rem;padding:0.75rem 1rem;background:var(--bg-subtle,#f8fafc);border-left:4px solid var(--primary,#2563eb);border-radius:4px;font-size:0.82rem;color:var(--text-muted,#475569);">
                    <strong>Revisions- &amp; Rollen-Invariante:</strong> Die Rolle <strong>Prüfer (<code>revisor</code>)</strong> ist systemweit schreibgeschützt (Read-Only) und kann unabhängig von dieser Matrix niemals Statuswechsel ausführen. Die Rolle <strong>Genehmiger (<code>approver</code>)</strong> steuert Freigaben gezielt über die Genehmigungsschritte eines Tickets.
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:0.75rem;">
                <button type="submit" class="btn btn-primary" style="padding:0.6rem 1.5rem;font-size:0.95rem;">
                    <?= svg_icon('check-circle', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?>
                    Statusübergänge speichern
                </button>
            </div>
        </form>

        <script>
        window.SM_PRESET_ITIL_STAFF = <?= json_encode($itilStaffMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.SM_PRESET_ITIL_REQ   = <?= json_encode($itilReqMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.SM_PRESET_FLEX_STAFF = <?= json_encode($flexStaffMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.SM_PRESET_FLEX_REQ   = <?= json_encode($flexReqMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        function toggleStateMachineMode(mode) {
            const cardItil = document.getElementById('card-mode-itil');
            const cardCustom = document.getElementById('card-mode-custom');
            const badge = document.getElementById('matrix-mode-hint-badge');

            if (mode === 'custom') {
                if (cardCustom) {
                    cardCustom.style.borderColor = 'var(--primary,#2563eb)';
                    cardCustom.style.background = 'var(--bg-subtle,#f8fafc)';
                }
                if (cardItil) {
                    cardItil.style.borderColor = 'var(--border-color,#e2e8f0)';
                    cardItil.style.background = '#fff';
                }
                if (badge) {
                    badge.textContent = 'Individuell editierbar';
                }
            } else {
                if (cardItil) {
                    cardItil.style.borderColor = 'var(--primary,#2563eb)';
                    cardItil.style.background = 'var(--bg-subtle,#f8fafc)';
                }
                if (cardCustom) {
                    cardCustom.style.borderColor = 'var(--border-color,#e2e8f0)';
                    cardCustom.style.background = '#fff';
                }
                if (badge) {
                    badge.textContent = 'ITIL-Standard aktiv';
                }
            }
        }

        function autoSwitchToCustomMode() {
            const customRadio = document.querySelector('#form-state-machine-settings input[name="mode"][value="custom"]');
            if (customRadio && !customRadio.checked) {
                customRadio.checked = true;
                toggleStateMachineMode('custom');
            }
        }

        function applyTransitionPreset(presetName) {
            const staffMap = presetName === 'flexible' ? window.SM_PRESET_FLEX_STAFF : window.SM_PRESET_ITIL_STAFF;
            const reqMap   = presetName === 'flexible' ? window.SM_PRESET_FLEX_REQ   : window.SM_PRESET_ITIL_REQ;

            document.querySelectorAll('.sm-staff-checkbox').forEach(function (cb) {
                const fromKey = cb.getAttribute('data-from') || '';
                const toKey   = cb.getAttribute('data-to') || '';
                const allowed = Array.isArray(staffMap[fromKey]) ? staffMap[fromKey] : [];
                cb.checked = allowed.indexOf(toKey) !== -1;
            });

            document.querySelectorAll('.sm-req-checkbox').forEach(function (cb) {
                const fromKey = cb.getAttribute('data-from') || '';
                const toKey   = cb.getAttribute('data-to') || '';
                const allowed = Array.isArray(reqMap[fromKey]) ? reqMap[fromKey] : [];
                cb.checked = allowed.indexOf(toKey) !== -1;
            });

            if (presetName === 'flexible') {
                autoSwitchToCustomMode();
            }
        }
        </script>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB: WARTUNGSMODUS & RUHE-/DRAIN-PRÜFUNG                                -->
    <!-- ======================================================================= -->
    <div id="tab-maintenance" class="tab-content <?= $activeTab === 'maintenance' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        <?php
        $mActive = !empty($maint['maintenance_active']);
        $mState  = (string) ($maint['state'] ?? 'inactive');
        $mBannerBg = match ($mState) {
            'ready'    => 'var(--success-light, #dcfce7)',
            'draining' => 'var(--warning-light, #fef3c7)',
            default    => '#f1f5f9',
        };
        $mBannerBorder = match ($mState) {
            'ready'    => 'var(--success, #16a34a)',
            'draining' => 'var(--warning, #d97706)',
            default    => '#cbd5e1',
        };
        $mBannerColor = match ($mState) {
            'ready'    => '#15803d',
            'draining' => '#92400e',
            default    => '#334155',
        };
        ?>

        <!-- 1. Haupt-Ampel & Freigabe-Banner -->
        <div id="maint-status-banner" style="background:<?= $mBannerBg ?>;border:2px solid <?= $mBannerBorder ?>;color:<?= $mBannerColor ?>;border-radius:8px;padding:1.25rem 1.5rem;margin-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem;">
            <div style="display:flex;align-items:center;gap:1rem;">
                <div id="maint-status-icon" style="display:inline-flex;align-items:center;justify-content:center;line-height:1;">
                    <?php if ($mState === 'ready'): ?>
                        <?= svg_icon('check-circle', ['style' => 'width:28px;height:28px;color:#16a34a;']) ?>
                    <?php elseif ($mState === 'draining'): ?>
                        <?= svg_icon('hourglass', ['style' => 'width:28px;height:28px;color:#d97706;']) ?>
                    <?php else: ?>
                        <?= svg_icon('status-dot', ['style' => 'width:28px;height:28px;color:#16a34a;']) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div id="maint-status-headline" style="font-size:1.15rem;font-weight:700;">
                        <?php if ($mState === 'ready'): ?>
                            OK – Alles ruhig! Wartungsarbeiten können jetzt sicher durchgeführt werden.
                        <?php elseif ($mState === 'draining'): ?>
                            Wartungsmodus aktiv – Warte auf laufende Hintergrundprozesse (Drain-Phase)...
                        <?php else: ?>
                            Normalbetrieb – Wartungsmodus ist deaktiviert
                        <?php endif; ?>
                    </div>
                    <div id="maint-status-subline" style="font-size:0.9rem;margin-top:0.25rem;opacity:0.9;">
                        <?php if ($mState === 'ready'): ?>
                            Flag <code>/storage/maintenance.flag</code> ist gesetzt, Benutzer werden auf die Wartungsseite umgeleitet und es laufen keine Hintergrund-Worker oder DB-Prozesse mehr.
                        <?php elseif ($mState === 'draining'): ?>
                            Flag <code>/storage/maintenance.flag</code> ist gesetzt (keine neuen Aufrufe/Worker-Starts), aber es sind noch Prozesse aktiv. Bitte warte mit den Arbeiten auf das grüne OK.
                        <?php else: ?>
                            Alle Benutzer und Hintergrund-Worker arbeiten regulär. Aktiviere den Wartungsmodus vor Updates, Backups oder Infrastrukturarbeiten.
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div style="display:flex;align-items:center;gap:0.75rem;">
                <button type="button" class="btn btn-outline btn-sm" onclick="refreshMaintenanceStatus()" id="btn-maint-refresh" title="Ruhe-Prüfung sofort aktualisieren">
                    <?= svg_icon('refresh', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Jetzt prüfen
                </button>
                <form method="post" action="/admin/settings/maintenance" id="maint-toggle-form" onsubmit="return handleMaintenanceFormSubmit(event);" style="margin:0;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="hidden" name="action" id="maint-form-action" value="<?= $mActive ? 'disable' : 'enable' ?>">
                    <button type="submit" id="btn-maint-toggle" class="btn <?= $mActive ? 'btn-primary' : 'btn-danger' ?>" style="font-weight:600;">
                        <?= $mActive ? svg_icon('unlock', ['style' => 'width:15px;height:15px;margin-right:0.3rem;']) . ' Wartungsmodus beenden' : svg_icon('lock', ['style' => 'width:15px;height:15px;margin-right:0.3rem;']) . ' Wartungsmodus aktivieren' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- 2. Ablauf-Erklärung (2-Phasen-Prinzip) -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);padding:1rem 1.25rem;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:1rem;font-size:0.88rem;">
                <div>
                    <strong style="color:#0f172a;">1. Flag setzen &amp; Umleitung</strong>
                    <div class="text-muted" style="margin-top:0.2rem;">
                        Setzt <code>/storage/maintenance.flag</code>. Alle regulären Aufrufe werden sofort auf die HTTP-503-Wartungsseite umgeleitet; Hintergrund-Worker starten keine neuen Zyklen mehr.
                    </div>
                </div>
                <div>
                    <strong style="color:#0f172a;">2. Ruhe-Prüfung (Drain-Phase)</strong>
                    <div class="text-muted" style="margin-top:0.2rem;">
                        Prüft im 2-Sekunden-Takt Dateisperren (<code>flock</code>) aller 8 CLI-Worker, laufende Queue-Jobs, Container-Prozesse, DB-Transaktionen und Ticket-Heartbeats.
                    </div>
                </div>
                <div>
                    <strong style="color:#0f172a;">3. Grünes OK für Wartungsarbeiten</strong>
                    <div class="text-muted" style="margin-top:0.2rem;">
                        Erst wenn alle 4 Prüfbereiche vollständig ruhig sind, wechselt die Anzeige auf Grün und gibt das sichere Durchführen der Wartungsarbeiten frei.
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Vier-Säulen Ruhe-Checkliste -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(min(100%, 360px), 1fr));gap:1.25rem;margin-bottom:1rem;">

            <!-- Säule A: Hintergrund-Worker (8 CLI-Locks) -->
            <div class="card" style="border:1px solid var(--border-color,#e2e8f0);">
                <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <?= svg_icon('hourglass', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                        <h3 style="margin:0;font-size:1rem;">1. Hintergrund-Worker (Dateisperren / flock)</h3>
                    </div>
                    <span id="maint-workers-badge" class="badge <?= ($maint['workers']['active_count'] ?? 0) === 0 ? 'badge-success' : 'badge-warning' ?>">
                        <?= ($maint['workers']['active_count'] ?? 0) === 0 ? 'Alle ruhig (0 aktiv)' : ((int) $maint['workers']['active_count'] . ' aktiv') ?>
                    </span>
                </div>
                <div style="padding:0.75rem 1rem;">
                    <table style="width:100%;font-size:0.85rem;border-collapse:collapse;">
                        <thead>
                            <tr style="border-bottom:1px solid #e2e8f0;text-align:left;color:#64748b;">
                                <th style="padding:0.4rem;">Worker</th>
                                <th style="padding:0.4rem;">Letzte Aktivität</th>
                                <th style="padding:0.4rem;text-align:right;">Status</th>
                            </tr>
                        </thead>
                        <tbody id="maint-workers-tbody">
                            <?php foreach ($maint['workers']['items'] ?? [] as $w): ?>
                                <tr style="border-bottom:1px solid #f1f5f9;">
                                    <td style="padding:0.45rem 0.4rem;font-weight:500;"><?= e($w['name']) ?></td>
                                    <td style="padding:0.45rem 0.4rem;font-family:monospace;font-size:0.78rem;color:#64748b;">
                                        <?= e($w['last_activity'] ?? 'Noch nie') ?>
                                    </td>
                                    <td style="padding:0.45rem 0.4rem;text-align:right;">
                                        <?php if (!empty($w['is_running'])): ?>
                                            <span class="badge badge-warning" style="font-size:0.75rem;"><?= svg_icon('hourglass', ['style' => 'width:12px;height:12px;margin-right:0.2rem;']) ?> Arbeitet...</span>
                                        <?php else: ?>
                                            <span class="badge badge-success" style="font-size:0.75rem;">Ruhig</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Säule B: Queues, CLI-Prozesse, DB-Transaktionen & Ticket-Locks -->
            <div style="display:flex;flex-direction:column;gap:1.25rem;">

                <!-- Queues & CLI-Prozesse -->
                <div class="card" style="border:1px solid var(--border-color,#e2e8f0);">
                    <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                        <div style="display:flex;align-items:center;gap:0.5rem;">
                            <?= svg_icon('server', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                            <h3 style="margin:0;font-size:1rem;">2. Laufende Queue-Jobs &amp; CLI-Prozesse</h3>
                        </div>
                        <?php
                        $qAndProcActive = (int) ($maint['queues']['in_progress_count'] ?? 0) + (int) ($maint['cli_processes']['active_count'] ?? 0);
                        ?>
                        <span id="maint-queues-badge" class="badge <?= $qAndProcActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $qAndProcActive === 0 ? 'Ruhig (0 in Arbeit)' : ($qAndProcActive . ' in Arbeit') ?>
                        </span>
                    </div>
                    <div style="padding:0.75rem 1rem;font-size:0.85rem;" id="maint-queues-box">
                        <?php foreach ($maint['queues']['items'] ?? [] as $q): ?>
                            <div style="display:flex;justify-content:space-between;padding:0.35rem 0;border-bottom:1px solid #f1f5f9;">
                                <span><?= e($q['name']) ?></span>
                                <span>
                                    <?php if (($q['in_progress'] ?? 0) > 0): ?>
                                        <strong class="text-warning"><?= (int) $q['in_progress'] ?> wird gerade versendet</strong>
                                    <?php else: ?>
                                        <span class="text-success">0 in Verarbeitung</span>
                                    <?php endif; ?>
                                    <span class="text-muted"> (<?= (int) ($q['queued'] ?? 0) ?> wartend)</span>
                                </span>
                            </div>
                        <?php endforeach; ?>
                        <div style="display:flex;justify-content:space-between;padding:0.4rem 0 0.1rem;">
                            <span>Aktive PHP-CLI-Worker-Prozesse im Container</span>
                            <span id="maint-cli-proc-count">
                                <?php if (($maint['cli_processes']['active_count'] ?? 0) > 0): ?>
                                    <strong class="text-warning"><?= (int) $maint['cli_processes']['active_count'] ?> Prozess(e) aktiv</strong>
                                <?php else: ?>
                                    <span class="text-success">Keine aktiven Prozesse</span>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Datenbank-Transaktionen & Aktive Ticket-Bearbeitungen -->
                <div class="card" style="border:1px solid var(--border-color,#e2e8f0);">
                    <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                        <div style="display:flex;align-items:center;gap:0.5rem;">
                            <?= svg_icon('database', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                            <h3 style="margin:0;font-size:1rem;">3. Datenbank &amp; Aktive Bearbeitungen</h3>
                        </div>
                        <?php
                        $dbAndLocksActive = (int) ($maint['database']['active_count'] ?? 0) + (int) ($maint['ticket_locks']['active_count'] ?? 0);
                        ?>
                        <span id="maint-db-badge" class="badge <?= $dbAndLocksActive === 0 ? 'badge-success' : 'badge-warning' ?>">
                            <?= $dbAndLocksActive === 0 ? 'Ruhig' : ($dbAndLocksActive . ' aktiv') ?>
                        </span>
                    </div>
                    <div style="padding:0.75rem 1rem;font-size:0.85rem;">
                        <div style="display:flex;justify-content:space-between;padding:0.35rem 0;border-bottom:1px solid #f1f5f9;">
                            <span>Laufende DB-Abfragen / offene Transaktionen</span>
                            <span id="maint-db-detail">
                                <?php if (($maint['database']['active_count'] ?? 0) > 0): ?>
                                    <strong class="text-warning"><?= (int) $maint['database']['active_count'] ?> aktiv</strong>
                                <?php else: ?>
                                    <span class="text-success">0 aktiv (ruhig)</span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div style="display:flex;justify-content:space-between;padding:0.4rem 0 0.1rem;">
                            <span>Aktive Ticket-Bearbeitungen (Heartbeats &lt; 60s)</span>
                            <span id="maint-locks-detail">
                                <?php if (($maint['ticket_locks']['active_count'] ?? 0) > 0): ?>
                                    <strong class="text-warning"><?= (int) $maint['ticket_locks']['active_count'] ?> Benutzer aktiv</strong>
                                <?php else: ?>
                                    <span class="text-success">0 aktive Bearbeitungen</span>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <div style="text-align:right;font-size:0.8rem;color:#64748b;font-family:monospace;">
            Letzte Ruhe-Prüfung: <span id="maint-checked-at"><?= e($maint['checked_at'] ?? '–') ?></span> (Auto-Refresh alle 2s bei geöffnetem Tab)
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: SSL/TLS & HTTPS                                                  -->
    <!-- ======================================================================= -->
    <div id="tab-ssl" class="tab-content <?= $activeTab === 'ssl' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <!-- Status-Karte: Aktives Zertifikat -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);background:var(--bg-subtle,#f8fafc);">
            <div class="card-header flex-between" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('lock', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;">Aktives SSL/TLS-Zertifikat</h3>
                </div>
                <div>
                    <?php if ($cert !== null && $cert->installed): ?>
                        <?php if ($cert->isExpired): ?>
                            <span class="badge badge-danger">Abgelaufen</span>
                        <?php elseif ($cert->daysRemaining <= 30): ?>
                            <span class="badge badge-warning">Gültig (noch <?= $cert->daysRemaining ?> Tage)</span>
                        <?php else: ?>
                            <span class="badge badge-success">Gültig (noch <?= $cert->daysRemaining ?> Tage)</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge" style="background:#e2e8f0;color:#475569;">Kein Zertifikat installiert</span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="padding:1.25rem;">
                <?php if ($cert !== null && $cert->installed): ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:1rem;margin-bottom:1.25rem;">
                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Haupt-Domain (Common Name)</div>
                            <div style="font-size:1.05rem;font-weight:600;margin-top:0.25rem;font-family:monospace;"><?= e($cert->commonName ?? '–') ?></div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Aussteller (Issuer)</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= e($cert->issuerCommonName ?? $cert->issuerOrganization ?? '–') ?>
                                <?php if (!empty($cert->issuerOrganization) && $cert->issuerOrganization !== $cert->issuerCommonName): ?>
                                    <span class="text-muted">(<?= e($cert->issuerOrganization) ?>)</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Gültigkeitszeitraum</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= $cert->validFrom ? e(\App\Core\View::formatLocal($cert->validFrom, 'd.m.Y H:i')) : '–' ?> bis<br>
                                <strong><?= $cert->validUntil ? e(\App\Core\View::formatLocal($cert->validUntil, 'd.m.Y H:i')) : '–' ?></strong>
                            </div>
                        </div>

                        <div>
                            <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Kryptografie &amp; Schlüssel</div>
                            <div style="font-size:0.95rem;margin-top:0.25rem;">
                                <?= e($cert->keyType ?? 'RSA') ?> <?= $cert->keyBits ? '(' . $cert->keyBits . ' Bit)' : '' ?><br>
                                <span class="text-muted" style="font-size:0.85rem;"><?= e($cert->signatureAlgorithm ?? 'SHA256withRSA') ?></span>
                            </div>
                        </div>

                        <?php if (!empty($cert->sans)): ?>
                            <div style="grid-column:1 / -1;">
                                <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Alternative Namen (SANs)</div>
                                <div style="display:flex;flex-wrap:wrap;gap:0.35rem;margin-top:0.35rem;">
                                    <?php foreach ($cert->sans as $san): ?>
                                        <span class="badge" style="background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;font-family:monospace;font-size:0.8rem;">
                                            <?= e($san) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($cert->fingerprintSha256)): ?>
                            <div style="grid-column:1 / -1;">
                                <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">SHA-256 Fingerprint</div>
                                <div style="font-family:monospace;font-size:0.8rem;color:#475569;margin-top:0.25rem;word-break:break-all;">
                                    <?= e($cert->fingerprintSha256) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="flex-between" style="border-top:1px solid var(--border-color,#e2e8f0);padding-top:1rem;">
                        <span class="text-muted" style="font-size:0.85rem;">
                            <?= $cert->hasChain ? svg_icon('check-circle', ['style' => 'width:14px;height:14px;color:#16a34a;margin-right:0.25rem;']) . ' Zertifikatskette (Intermediate) hinterlegt' : svg_icon('info') . ' Keine separate Zertifikatskette hinterlegt' ?>
                        </span>
                        <form method="post" action="/admin/settings/ssl/delete" data-confirm="Möchtest du dieses SSL/TLS-Zertifikat wirklich entfernen?&#10;&#10;Hinweis: Die HTTPS-Erzwingung wird dabei automatisch deaktiviert." data-confirm-title="Zertifikat entfernen">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="btn btn-outline btn-sm text-danger">
                                <?= svg_icon('trash', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Zertifikat entfernen
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div style="display:flex;align-items:flex-start;gap:0.75rem;">
                        <div style="color:#64748b;margin-top:0.15rem;">
                            <?= svg_icon('info', ['style' => 'width:24px;height:24px;']) ?>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:0.95rem;margin-bottom:0.25rem;">Kein SSL/TLS-Zertifikat installiert</div>
                            <div class="text-muted" style="font-size:0.88rem;line-height:1.4;">
                                Binde nachfolgend dein X.509-Zertifikat und den privaten Schlüssel ein, um die Datenübertragung zu verschlüsseln und HTTPS systemweit erzwingen zu können.
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- HTTPS-Erzwingung & HSTS Konfiguration -->
        <form method="post" action="/admin/settings/https" class="form-stack mb-lg">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('shield') ?> HTTPS-Erzwingung &amp; HSTS-Sicherheit</legend>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:<?= ($cert !== null && $cert->installed) ? 'pointer' : 'not-allowed' ?>;">
                        <input type="checkbox" name="force_https" value="1"
                               <?= $sslSettings->forceHttps ? 'checked' : '' ?>
                               <?= ($cert === null || !$cert->installed) ? 'disabled' : '' ?>
                               style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">HTTPS systemweit erzwingen (HTTP zu HTTPS 301 Weiterleitung)</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Wenn aktiv, werden alle unverschlüsselten HTTP-Anfragen automatisch permanent (HTTP Status 301) auf HTTPS umgeleitet.
                                <?php if ($cert === null || !$cert->installed): ?>
                                    <br><strong class="text-danger">Hinweis:</strong> Erfordert ein zuvor eingebundenes SSL/TLS-Zertifikat.
                                <?php endif; ?>
                            </div>
                        </div>
                    </label>
                </div>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                        <input type="checkbox" name="hsts_enabled" value="1" <?= $sslSettings->hstsEnabled ? 'checked' : '' ?> style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">HTTP Strict Transport Security (HSTS) aktivieren</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Sendet den Sicherheits-Header <code>Strict-Transport-Security</code> mit. Dieser weist Browser an, die Verbindung ausschließlich verschlüsselt aufzubauen.
                            </div>
                        </div>
                    </label>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group">
                        <label for="hsts_max_age">HSTS Gültigkeitsdauer (Sekunden) *</label>
                        <input type="number" id="hsts_max_age" name="hsts_max_age" class="form-control"
                               min="0" max="63072000" required value="<?= e($sslSettings->hstsMaxAge) ?>">
                        <small class="text-muted">
                            Empfohlen: 31536000 (1 Jahr) oder 15768000 (6 Monate).
                        </small>
                    </div>

                    <div class="form-group" style="padding-top:1.5rem;">
                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;margin-bottom:0.5rem;">
                            <input type="checkbox" name="hsts_include_subdomains" value="1" <?= $sslSettings->hstsIncludeSubdomains ? 'checked' : '' ?>>
                            <span><strong>includeSubDomains</strong> (auch für Subdomains erzwingen)</span>
                        </label>

                        <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;">
                            <input type="checkbox" name="hsts_preload" value="1" <?= $sslSettings->hstsPreload ? 'checked' : '' ?>>
                            <span><strong>preload</strong> (Berechtigung für Browser-Preload-Listen)</span>
                        </label>
                    </div>
                </div>

                <div style="background:#fffbeb;padding:0.75rem 1rem;border-radius:6px;border:1px solid #fef3c7;margin-top:0.5rem;display:flex;gap:0.6rem;align-items:flex-start;">
                    <?= svg_icon('warning', ['style' => 'width:18px;height:18px;color:#d97706;flex-shrink:0;margin-top:0.1rem;']) ?>
                    <div style="font-size:0.82rem;color:#92400e;line-height:1.4;">
                        <strong>Sicherheitshinweis:</strong> Stelle sicher, dass dein Webserver (Apache/Nginx) oder Reverse-Proxy auf Port 443 erreichbar ist, bevor du die HTTPS-Erzwingung aktivierst, um versehentliche Aussperrungen zu vermeiden.
                    </div>
                </div>

                <div style="margin-top:1rem;">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <?= svg_icon('check') ?> HTTPS-Einstellungen speichern
                    </button>
                </div>
            </fieldset>
        </form>

        <!-- Formular: Zertifikat einbinden / aktualisieren -->
        <form method="post" action="/admin/settings/ssl" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset">
                <legend><?= svg_icon('key') ?> SSL/TLS-Zertifikat einbinden oder aktualisieren</legend>

                <p class="text-muted" style="font-size:0.9rem;margin-top:0;margin-bottom:1.25rem;">
                    Lade dein X.509-Zertifikat und den zugehörigen privaten Schlüssel entweder als Datei hoch oder füge den PEM-Text direkt ein.
                    Der private Schlüssel wird verschlüsselt gespeichert und vor dem Speichern kryptografisch mit dem Zertifikat abgeglichen.
                </p>

                <!-- 1. X.509 Zertifikat -->
                <div class="form-group mb-md">
                    <label for="cert_file"><strong>1. SSL/TLS-Zertifikat (.crt, .pem, .cer)</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="cert_file" name="cert_file" accept=".pem,.crt,.cer,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="cert_text" rows="5" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII...&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="text-muted">Das Hauptzertifikat Ihrer Domain im X.509 PEM-Format.</small>
                </div>

                <!-- 2. Privater Schlüssel -->
                <div class="form-group mb-md">
                    <label for="key_file"><strong>2. Privater Schlüssel (.key, .pem) *</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="key_file" name="key_file" accept=".key,.pem,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="key_text" rows="5" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN PRIVATE KEY-----&#10;MII...&#10;-----END PRIVATE KEY-----"></textarea>
                    <small class="text-muted">Der private Schlüssel (RSA oder ECDSA). Dateirechte werden auf 0600 gehärtet.</small>
                </div>

                <!-- Passphrase für Key -->
                <div class="form-group mb-md" style="max-width:400px;">
                    <label for="passphrase">Passphrase für den privaten Schlüssel (optional)</label>
                    <input type="password" id="passphrase" name="passphrase" class="form-control" autocomplete="off" placeholder="Nur falls Key verschlüsselt ist">
                </div>

                <!-- 3. Optionale Zwischenzertifikate (Chain) -->
                <div class="form-group mb-lg">
                    <label for="chain_file"><strong>3. Zertifikatskette / Intermediate CA (optional)</strong></label>
                    <div style="display:flex;gap:1rem;align-items:center;margin-bottom:0.5rem;">
                        <input type="file" id="chain_file" name="chain_file" accept=".pem,.crt,.cer,.txt" class="form-control" style="max-width:400px;">
                        <span class="text-muted" style="font-size:0.85rem;">oder Textfeld unten nutzen:</span>
                    </div>
                    <textarea name="chain_text" rows="4" class="form-control" style="font-family:monospace;font-size:0.82rem;"
                              placeholder="-----BEGIN CERTIFICATE-----&#10;MII... (Intermediate / CA Bundle)&#10;-----END CERTIFICATE-----"></textarea>
                    <small class="text-muted">Optionale Zwischenzertifikate zur Vervollständigung der Vertrauenskette.</small>
                </div>

                <div class="flex-between">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('shield') ?> Zertifikat validieren &amp; speichern
                    </button>
                    <a href="/admin/settings?tab=ssl" class="btn btn-outline">Zurücksetzen</a>
                </div>
            </fieldset>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 2: CSAT & KUNDENBEFRAGUNG                                           -->
    <!-- ======================================================================= -->
    <div id="tab-csat" class="tab-content <?= $activeTab === 'csat' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        <form method="post" action="/admin/settings/csat" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend>CSAT &amp; Kundenbefragung</legend>

                <div class="form-group mb-md">
                    <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                        <input type="checkbox" name="csat_enabled" value="1" <?= $config->enabled ? 'checked' : '' ?> style="margin-top:0.25rem;">
                        <div>
                            <strong style="font-size:1.05rem;">CSAT-Feedback-Loop global aktivieren</strong>
                            <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                                Zentraler Hauptschalter. Wenn deaktiviert, werden systemweit keinerlei Feedback-Einladungen versendet (Standard: deaktiviert).
                            </div>
                        </div>
                    </label>
                </div>

                <div class="grid-two-col mb-md">
                    <div class="form-group">
                        <label for="token_validity_days">Link-Gültigkeit (Tage) *</label>
                        <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                               min="1" max="90" required value="<?= e($config->tokenValidityDays) ?>">
                        <small class="text-muted">Gültigkeitsdauer des Einmal-Feedback-Links (Standard: 7 Tage).</small>
                    </div>

                    <div class="form-group">
                        <label for="cooldown_days">Cooldown je Melder (Tage) *</label>
                        <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                               min="0" max="365" required value="<?= e($config->cooldownDays) ?>">
                        <small class="text-muted">Sperrfrist gegen Umfrage-Müdigkeit (0 = immer senden, Standard: 14 Tage).</small>
                    </div>
                </div>

                <div class="form-group mb-md">
                    <label for="default_sample_rate">Stichprobenquote (%) *</label>
                    <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                           min="1" max="100" required value="<?= e($config->defaultSampleRate) ?>" style="max-width:200px;">
                    <small class="text-muted">Prozentsatz der berechtigten gelösten Tickets, für die Feedback angefordert wird (1–100 %, Standard: 100 %).</small>
                </div>

                <div style="background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);margin-top:1rem;">
                    <div style="font-weight:600;font-size:0.88rem;margin-bottom:0.25rem;display:flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('info', ['style' => 'width:16px;height:16px;']) ?> 3-stufige Kaskaden-Steuerung
                    </div>
                    <div class="text-muted" style="font-size:0.8rem;line-height:1.4;">
                        1. <strong>Global:</strong> Dieser Hauptschalter muss aktiv sein.<br>
                        2. <strong>Service-Center:</strong> In der <a href="/admin/service-centers">Service-Center-Verwaltung</a> muss CSAT für das zuständige Center freigeschaltet sein.<br>
                        3. <strong>Leistung:</strong> Bei Vorlagen-Tickets muss in der jeweiligen <a href="/admin/templates">Katalog-Leistung</a> das CSAT-Häkchen gesetzt sein.
                    </div>
                </div>
            </fieldset>

            <div class="flex-between">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> CSAT-Einstellungen speichern
                </button>
                <a href="/admin/csat" class="btn btn-outline">Abbrechen</a>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB: BESCHAFFUNG & COMPLIANCE-PDF DOSSIER                               -->
    <!-- ======================================================================= -->
    <?php
    $pdfSettings = $procurementPdfSettings ?? [
        'document_title'    => \App\Services\AppProcurementPdfService::DEFAULT_TITLE,
        'document_subtitle' => \App\Services\AppProcurementPdfService::DEFAULT_SUBTITLE,
        'footer_text'       => \App\Services\AppProcurementPdfService::DEFAULT_FOOTER,
    ];
    ?>
    <div id="tab-procurement" class="tab-content <?= $activeTab === 'procurement' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        <form method="post" action="/admin/settings/procurement-pdf" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <fieldset class="schema-fieldset mb-lg">
                <legend>Organisationsweiter PDF-Dossier-Standard (F-052)</legend>

                <div class="alert alert-info mb-4" style="font-size:0.875rem;">
                    <strong>Zentralisierte Governance:</strong> Das Prüf-, Compliance- &amp; Freigabedossier zur Anwendungsbeschaffung wird in ServiceAnker standardmäßig mit maximalem Detaillierungsgrad erzeugt (inklusive aller Phasen, DAG-Gates, Checklisten-Antworten, Betriebsauflagen, QS-Testmatrizen, Klärungsschleifen, verknüpften Folge-Artefakten, Anlagenverzeichnis mit SHA-256 Hashes und lückenlosem Statuswechsel-Audit-Trail). Hier legen Sie die organisationsweit gültigen redaktionellen Metadaten fest.
                </div>

                <div class="form-group mb-3">
                    <label for="pdf_document_title" class="form-label font-weight-bold">
                        Dokumententitel (Hauptüberschrift im Dossier) *
                    </label>
                    <input type="text" id="pdf_document_title" name="document_title" class="form-control"
                           value="<?= e($pdfSettings['document_title']) ?>" required
                           placeholder="z. B. Prüf-, Compliance- &amp; Freigabedossier zur Anwendungsbeschaffung">
                    <small class="text-muted">Erscheint als prominenter Titel im Kopfbereich jeder generierten PDF-Dossier-Erstseite.</small>
                </div>

                <div class="form-group mb-3">
                    <label for="pdf_document_subtitle" class="form-label font-weight-bold">
                        Untertitel &amp; Governance-Referenz *
                    </label>
                    <input type="text" id="pdf_document_subtitle" name="document_subtitle" class="form-control"
                           value="<?= e($pdfSettings['document_subtitle']) ?>" required
                           placeholder="z. B. Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) &amp; DSGVO">
                    <small class="text-muted">Beschreibt den regulatorischen und methodischen Rahmen des Prüfnachweises im Header.</small>
                </div>

                <div class="form-group mb-3">
                    <label for="pdf_footer_text" class="form-label font-weight-bold">
                        Fußzeilentext auf allen PDF-Dossier-Seiten *
                    </label>
                    <input type="text" id="pdf_footer_text" name="footer_text" class="form-control"
                           value="<?= e($pdfSettings['footer_text']) ?>" required
                           placeholder="ServiceAnker Compliance-Dossier | Vorgang: {request_number}">
                    <small class="text-muted">
                        Wird am unteren Rand jeder Seite links neben der automatischen Seitenzählung (<em>Seite X von Y</em>) angedruckt. Der Platzhalter <code>{request_number}</code> wird automatisch durch die jeweilige Antragsnummer ersetzt.
                    </small>
                </div>
            </fieldset>

            <div class="flex-between">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> PDF-Standardeinstellungen speichern
                </button>
                <a href="/admin/settings?tab=procurement" class="btn btn-outline">Zurücksetzen</a>
            </div>
        </form>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 4: EXTERNE UNTERNEHMENS-DATENBANK & LIVE-MIGRATIONSASSISTENT        -->
    <!-- ======================================================================= -->
    <?php $dbData = $dbInfo ?? []; ?>
    <div id="tab-database" class="tab-content <?= $activeTab === 'database' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <!-- Status-Banner aktive Verbindung -->
        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;padding:1.25rem;margin-bottom:1.5rem;">
            <div class="flex-between" style="margin-bottom:0.75rem;">
                <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
                    <?= svg_icon('database', ['style' => 'width:22px;height:22px;color:var(--primary,#2563eb);']) ?>
                    <h3 style="margin:0;font-size:1.1rem;font-weight:700;">Aktive Datenbank-Konfiguration</h3>
                    <span class="badge" style="background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;font-size:0.75rem;font-weight:600;display:inline-flex;align-items:center;gap:0.3rem;">
                        <?= svg_icon('shield', ['style' => 'width:12px;height:12px;color:#0284c7;']) ?> Teilweise anonymisiert
                    </span>
                </div>
                <div>
                    <?php if (!empty($dbData['maintenance_mode'])): ?>
                        <span class="badge badge-warning" style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;display:inline-flex;align-items:center;gap:0.3rem;">
                            <?= svg_icon('warning', ['style' => 'width:14px;height:14px;color:#92400e;']) ?> Wartungsmodus aktiv
                        </span>
                    <?php else: ?>
                        <span class="badge badge-success">Produktivbetrieb</span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:1rem;font-size:0.9rem;">
                <div>
                    <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Treiber:</span>
                    <div style="font-weight:700;font-family:monospace;"><?= e(strtoupper($dbData['driver'] ?? 'MYSQL')) ?></div>
                </div>
                <div>
                    <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Host / Server:</span>
                    <div style="font-weight:700;font-family:monospace;"><?= e($dbData['host'] ?? '127.0.0.1') ?>:<?= e($dbData['port'] ?? '3306') ?></div>
                </div>
                <div>
                    <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Datenbankname:</span>
                    <div style="font-weight:700;font-family:monospace;"><?= e($dbData['database'] ?? 'serviceanker') ?></div>
                </div>
                <div>
                    <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;">Benutzer:</span>
                    <div style="font-weight:700;font-family:monospace;"><?= e($dbData['username'] ?? 'serviceanker_user') ?></div>
                </div>
            </div>
        </div>

        <!-- ======================================================================= -->
        <!-- ASSISTENT FÜR RDBMS-ROLLENMODELL & AUDIT-HÄRTUNG                        -->
        <!-- ======================================================================= -->
        <?php $dbHard = $dbHardening ?? null; ?>
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);">
            <div class="card-header" style="border-bottom:1px solid var(--border-color,#e2e8f0);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:0.75rem;">
                <div style="display:flex;align-items:center;gap:0.6rem;">
                    <?= svg_icon('shield', ['style' => 'width:22px;height:22px;color:var(--primary,#2563eb);']) ?>
                    <div>
                        <h3 style="margin:0;font-size:1.1rem;font-weight:700;">RDBMS-Rollenmodell &amp; Audit-Trail Härtung</h3>
                        <div class="text-muted" style="font-size:0.85rem;margin-top:0.15rem;">
                            Principle of Least Privilege: Geführte Auswahl und Generierung der drei RDBMS-Berechtigungsstufen
                        </div>
                    </div>
                </div>
                <div>
                    <?php if ($dbHard?->isHardened): ?>
                        <span class="badge badge-success" style="display:inline-flex;align-items:center;gap:0.35rem;font-size:0.85rem;padding:0.35rem 0.65rem;">
                            <?= svg_icon('shield', ['style' => 'width:14px;height:14px;color:#16a34a;']) ?>
                            <?= e($dbHard->activeTierLabel) ?>
                        </span>
                    <?php else: ?>
                        <span class="badge badge-warning" style="display:inline-flex;align-items:center;gap:0.35rem;font-size:0.85rem;padding:0.35rem 0.65rem;background:#fef3c7;color:#92400e;border:1px solid #fde68a;">
                            <?= svg_icon('warning', ['style' => 'width:14px;height:14px;color:#92400e;']) ?>
                            <?= e($dbHard?->activeTierLabel ?? 'Stufe A: Single-User') ?> (Ungehärtet)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div style="padding:1.5rem;">
                <!-- 1. Übersicht der 3 Rollenmodell-Stufen -->
                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:1rem;margin-bottom:1.5rem;">
                    <!-- Stufe A -->
                    <div style="border:1px solid <?= ($dbHard?->activeTier === 'a') ? 'var(--primary,#2563eb)' : 'var(--border-color,#e2e8f0)' ?>;border-radius:8px;padding:1.15rem;background:<?= ($dbHard?->activeTier === 'a') ? 'rgba(37,99,235,0.03)' : 'var(--bg-surface,#fff)' ?>;position:relative;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:0.5rem;">
                            <strong style="font-size:0.95rem;">a) Nur DDL-User</strong>
                            <?php if ($dbHard?->activeTier === 'a'): ?>
                                <span class="badge badge-primary">Aktiv</span>
                            <?php else: ?>
                                <span class="badge" style="background:#f1f5f9;color:#64748b;">Inaktiv</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted" style="font-size:0.82rem;line-height:1.45;margin-bottom:0.75rem;">
                            Klassisches <strong>Single-User-Modell</strong>. Die Applikation verbindet sich mit vollen DDL- und DML-Rechten. Audit-Trail ist nur anwendungsseitig im Code geschützt.
                        </div>
                        <div style="font-family:monospace;font-size:0.78rem;background:#f8fafc;padding:0.4rem 0.6rem;border-radius:4px;border:1px solid #e2e8f0;">
                            DB_USERNAME=<?= e($dbHard?->runtimeUser ?? 'serviceanker_user') ?>
                        </div>
                    </div>

                    <!-- Stufe B -->
                    <div style="border:1px solid <?= ($dbHard?->activeTier === 'b') ? 'var(--success,#16a34a)' : 'var(--border-color,#e2e8f0)' ?>;border-radius:8px;padding:1.15rem;background:<?= ($dbHard?->activeTier === 'b') ? 'rgba(22,163,74,0.03)' : 'var(--bg-surface,#fff)' ?>;position:relative;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:0.5rem;">
                            <div>
                                <strong style="font-size:0.95rem;">b) mit Runtime-User</strong>
                                <span class="badge" style="background:#dcfce7;color:#15803d;font-size:0.7rem;margin-left:0.3rem;">Empfohlen</span>
                            </div>
                            <?php if ($dbHard?->activeTier === 'b'): ?>
                                <span class="badge badge-success">Aktiv</span>
                            <?php else: ?>
                                <span class="badge" style="background:#f1f5f9;color:#64748b;">Inaktiv</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted" style="font-size:0.82rem;line-height:1.45;margin-bottom:0.75rem;">
                            <strong>Least-Privilege (2 User):</strong> DDL exklusiv für <code>bin/migrate.php</code>. App-User hat nur DML; auf <code>audit_logs</code> sind UPDATE &amp; DELETE RDBMS-seitig verboten.
                        </div>
                        <div style="font-family:monospace;font-size:0.78rem;background:#f8fafc;padding:0.4rem 0.6rem;border-radius:4px;border:1px solid #e2e8f0;">
                            DB_MIGRATION_USERNAME=<?= e($dbHard?->migrationUser ?? 'serviceanker_migrator') ?>
                        </div>
                    </div>

                    <!-- Stufe C -->
                    <div style="border:1px solid <?= ($dbHard?->activeTier === 'c') ? 'var(--revisor,#7c3aed)' : 'var(--border-color,#e2e8f0)' ?>;border-radius:8px;padding:1.15rem;background:<?= ($dbHard?->activeTier === 'c') ? 'rgba(124,58,237,0.03)' : 'var(--bg-surface,#fff)' ?>;position:relative;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:0.5rem;">
                            <strong style="font-size:0.95rem;">c) Runtime + Audit-User</strong>
                            <?php if ($dbHard?->activeTier === 'c'): ?>
                                <span class="badge" style="background:#ede9fe;color:#6d28d9;border:1px solid #ddd6fe;">Aktiv</span>
                            <?php else: ?>
                                <span class="badge" style="background:#f1f5f9;color:#64748b;">Inaktiv</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted" style="font-size:0.82rem;line-height:1.45;margin-bottom:0.75rem;">
                            <strong>Enterprise-Compliance (3 User):</strong> Wie Stufe B, plus isolierter Read-Only Revisor-User für SIEM-Systeme, Auditoren und externe Log-Archive.
                        </div>
                        <div style="font-family:monospace;font-size:0.78rem;background:#f8fafc;padding:0.4rem 0.6rem;border-radius:4px;border:1px solid #e2e8f0;">
                            DB_AUDIT_READONLY_USERNAME=<?= e($dbHard?->auditorUser ?? 'serviceanker_auditor') ?>
                        </div>
                    </div>
                </div>

                <!-- 2. Interaktiver Assistent: Auswahl & Skript-Generierung -->
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:1.25rem;margin-bottom:1.5rem;">
                    <h4 style="margin:0 0 1rem;font-size:0.98rem;display:flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('terminal', ['style' => 'width:18px;height:18px;color:var(--primary,#2563eb);']) ?>
                        Interaktiver Grant- &amp; Konfigurations-Generator
                    </h4>

                    <form id="hardening-generator-form" onsubmit="event.preventDefault(); generateHardeningGrants();">
                        <div style="margin-bottom:1.25rem;">
                            <label class="form-label" style="font-weight:600;display:block;margin-bottom:0.4rem;">Gewünschtes Rollenmodell auswählen:</label>
                            <div style="display:flex;gap:1.5rem;flex-wrap:wrap;">
                                <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.9rem;cursor:pointer;">
                                    <input type="radio" name="target_tier" value="a" onchange="onHardeningTierChange('a');" <?= ($dbHard?->activeTier === 'a') ? 'checked' : '' ?>>
                                    <strong>a) Nur DDL-User</strong> (Single-User)
                                </label>
                                <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.9rem;cursor:pointer;">
                                    <input type="radio" name="target_tier" value="b" onchange="onHardeningTierChange('b');" <?= ($dbHard?->activeTier === 'b' || !$dbHard?->isHardened) ? 'checked' : '' ?>>
                                    <strong>b) mit Runtime-User</strong> (2-User Least Privilege)
                                </label>
                                <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.9rem;cursor:pointer;">
                                    <input type="radio" name="target_tier" value="c" onchange="onHardeningTierChange('c');" <?= ($dbHard?->activeTier === 'c') ? 'checked' : '' ?>>
                                    <strong>c) mit Runtime + Audit-User</strong> (3-User Compliance)
                                </label>
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:1rem;margin-bottom:1.25rem;">
                            <div>
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-driver">RDBMS-Treiber *</label>
                                <select id="gen-driver" class="form-control" style="font-size:0.88rem;" required>
                                    <option value="mysql" <?= ($dbHard?->driver === 'mysql') ? 'selected' : '' ?>>MySQL / MariaDB</option>
                                    <option value="pgsql" <?= ($dbHard?->driver === 'pgsql') ? 'selected' : '' ?>>PostgreSQL 14+</option>
                                    <option value="sqlsrv" <?= ($dbHard?->driver === 'sqlsrv') ? 'selected' : '' ?>>Microsoft SQL Server</option>
                                </select>
                            </div>

                            <div>
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-database">Datenbankname *</label>
                                <input type="text" id="gen-database" class="form-control" style="font-size:0.88rem;" value="<?= e($dbHard?->database ?? 'serviceanker') ?>" required>
                            </div>

                            <div>
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-app-user">Runtime- / App-User *</label>
                                <input type="text" id="gen-app-user" class="form-control" style="font-size:0.88rem;" value="<?= e($dbHard?->runtimeUser ?? 'serviceanker_app') ?>" required>
                            </div>

                            <div>
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-app-pass">Runtime-Passwort</label>
                                <input type="password" id="gen-app-pass" class="form-control" style="font-size:0.88rem;" placeholder="•••••••••••• (Optional)">
                            </div>

                            <div id="gen-box-migrator">
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-mig-user">Migrations- / DDL-User *</label>
                                <input type="text" id="gen-mig-user" class="form-control" style="font-size:0.88rem;" value="<?= e($dbHard?->migrationUser ?? 'serviceanker_migrator') ?>">
                            </div>

                            <div id="gen-box-migrator-pass">
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-mig-pass">Migrations-Passwort</label>
                                <input type="password" id="gen-mig-pass" class="form-control" style="font-size:0.88rem;" placeholder="•••••••••••• (Optional)">
                            </div>

                            <div id="gen-box-auditor" style="display:none;">
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-aud-user">Audit- / Revisor-User *</label>
                                <input type="text" id="gen-aud-user" class="form-control" style="font-size:0.88rem;" value="<?= e($dbHard?->auditorUser ?? 'serviceanker_auditor') ?>">
                            </div>

                            <div id="gen-box-auditor-pass" style="display:none;">
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-aud-pass">Audit-Passwort</label>
                                <input type="password" id="gen-aud-pass" class="form-control" style="font-size:0.88rem;" placeholder="•••••••••••• (Optional)">
                            </div>

                            <div>
                                <label class="form-label" style="font-size:0.85rem;font-weight:600;" for="gen-host">Host-Filter / Schema</label>
                                <input type="text" id="gen-host" class="form-control" style="font-size:0.88rem;" value="%" placeholder="% (MySQL) oder public (PG)">
                            </div>
                        </div>

                        <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.4rem;">
                                <?= svg_icon('terminal', ['style' => 'width:15px;height:15px;']) ?> SQL-Grant-Skript &amp; .env generieren
                            </button>
                            <button type="button" class="btn btn-outline" onclick="runHardeningVerification();" style="display:inline-flex;align-items:center;gap:0.4rem;">
                                <?= svg_icon('shield', ['style' => 'width:15px;height:15px;color:var(--primary,#2563eb);']) ?> Härtungsstatus &amp; Berechtigungen live prüfen
                            </button>
                        </div>
                    </form>

                    <!-- Generiertes Ergebnis -->
                    <div id="hardening-results-area" style="display:none;margin-top:1.5rem;padding-top:1.25rem;border-top:1px solid #e2e8f0;">
                        <div id="hardening-tier-summary" style="margin-bottom:1rem;padding:0.75rem 1rem;border-radius:6px;background:#e0f2fe;color:#0369a1;font-size:0.88rem;"></div>

                        <div class="grid-two-col mb-md" style="gap:1.25rem;">
                            <!-- SQL-Berechtigungen -->
                            <div>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.4rem;">
                                    <strong style="font-size:0.85rem;">1. RDBMS-Berechtigungsskript (im DBMS ausführen):</strong>
                                    <div style="display:flex;gap:0.4rem;">
                                        <button type="button" class="btn btn-outline btn-sm" onclick="copyHardeningCode('hardening-sql-output', this);" style="font-size:0.78rem;padding:0.2rem 0.5rem;">
                                            <?= svg_icon('copy', ['style' => 'width:12px;height:12px;']) ?> Kopieren
                                        </button>
                                        <button type="button" class="btn btn-outline btn-sm" onclick="downloadHardeningSql();" style="font-size:0.78rem;padding:0.2rem 0.5rem;">
                                            <?= svg_icon('download', ['style' => 'width:12px;height:12px;']) ?> Als .sql
                                        </button>
                                    </div>
                                </div>
                                <textarea id="hardening-sql-output" readonly style="width:100%;height:220px;font-family:monospace;font-size:0.82rem;background:#0f172a;color:#f8fafc;padding:0.75rem;border-radius:6px;border:1px solid #334155;resize:vertical;"></textarea>
                            </div>

                            <!-- .env Snippet -->
                            <div>
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.4rem;">
                                    <strong style="font-size:0.85rem;">2. Konfiguration für die Datei <code>.env</code>:</strong>
                                    <button type="button" class="btn btn-outline btn-sm" onclick="copyHardeningCode('hardening-env-output', this);" style="font-size:0.78rem;padding:0.2rem 0.5rem;">
                                        <?= svg_icon('copy', ['style' => 'width:12px;height:12px;']) ?> Kopieren
                                    </button>
                                </div>
                                <textarea id="hardening-env-output" readonly style="width:100%;height:220px;font-family:monospace;font-size:0.82rem;background:#0f172a;color:#38bdf8;padding:0.75rem;border-radius:6px;border:1px solid #334155;resize:vertical;"></textarea>
                            </div>
                        </div>

                        <div style="font-size:0.82rem;color:#64748b;line-height:1.4;">
                            ℹ️ <strong>Nächste Schritte:</strong> Führe das SQL-Skript als Datenbank-Administrator (z. B. <code>root</code> / <code>sa</code> / <code>postgres</code>) in deinem RDBMS aus. Hinterlege anschließend die angezeigten Zeilen in deiner <code>.env</code>-Datei und führe <code>php bin/migrate.php</code> aus.
                        </div>
                    </div>

                    <!-- Live-Prüfergebnisse -->
                    <div id="hardening-verification-box" style="display:none;margin-top:1.5rem;padding-top:1.25rem;border-top:1px solid #e2e8f0;">
                        <h5 style="margin:0 0 0.75rem;font-size:0.95rem;display:flex;align-items:center;gap:0.4rem;">
                            <?= svg_icon('shield', ['style' => 'width:16px;height:16px;color:var(--primary,#2563eb);']) ?>
                            Ergebnisse der Live-Berechtigungsprüfung:
                        </h5>
                        <div id="hardening-checks-list" style="display:flex;flex-direction:column;gap:0.5rem;"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Live-Migrationsassistent (BYODB) -->
        <div class="card mb-lg" style="border:1px solid var(--border-color,#e2e8f0);">
            <div class="card-header" style="border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div style="display:flex;align-items:center;gap:0.5rem;">
                    <?= svg_icon('refresh-cw', ['style' => 'width:20px;height:20px;color:var(--primary,#2563eb);']) ?>
                    <div>
                        <h3 style="margin:0;font-size:1.1rem;">Live-Migrationsassistent (Bring Your Own Database)</h3>
                        <div class="text-muted" style="font-size:0.85rem;margin-top:0.15rem;">
                            Geführter, unterbrechungsarmer Umzug der Daten von der lokalen Docker-DB auf Microsoft SQL Server, PostgreSQL oder externes MySQL/MariaDB
                        </div>
                    </div>
                </div>
            </div>

            <div style="padding:1.5rem;">
                <!-- Test-Ergebnis-Banner -->
                <div id="migration-alert" style="display:none;padding:1rem 1.25rem;border-radius:6px;margin-bottom:1.25rem;font-size:0.9rem;"></div>

                <form id="db-migration-form" onsubmit="return false;">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:1.25rem;margin-bottom:1.25rem;">
                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-driver">Ziel-Datenbanksystem *</label>
                            <select id="target-driver" class="form-control" onchange="updateDriverDefaults(this.value);" required>
                                <option value="sqlsrv">Microsoft SQL Server (T-SQL / sqlsrv)</option>
                                <option value="pgsql">PostgreSQL 14+ (pdo_pgsql)</option>
                                <option value="mysql">Externes MySQL 8.x / MariaDB (pdo_mysql)</option>
                            </select>
                            <small class="text-muted">Wähle das Ziel-RDBMS deines Unternehmens.</small>
                        </div>

                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-host">Host / IP-Adresse *</label>
                            <input type="text" id="target-host" class="form-control" placeholder="z. B. sqlserver.corp.local" required>
                            <small class="text-muted">FQDN oder Host-IP der Ziel-Instanz.</small>
                        </div>

                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-port">TCP-Port *</label>
                            <input type="number" id="target-port" class="form-control" value="1433" required>
                            <small class="text-muted" id="port-hint">Standard-Port für MS-SQL: 1433</small>
                        </div>

                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-database">Datenbankname *</label>
                            <input type="text" id="target-database" class="form-control" value="serviceanker_prod" required>
                            <small class="text-muted">Ziel-Datenbank muss bereits existieren.</small>
                        </div>

                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-username">Benutzername *</label>
                            <input type="text" id="target-username" class="form-control" placeholder="sa_serviceanker" required>
                            <small class="text-muted">Benötigt DDL-Rechte (CREATE, ALTER, DROP).</small>
                        </div>

                        <div>
                            <label class="form-label" style="font-weight:600;" for="target-password">Passwort *</label>
                            <input type="password" id="target-password" class="form-control" placeholder="••••••••••••" required>
                            <small class="text-muted">Sicheres DB-Passwort der Zielinstanz.</small>
                        </div>
                    </div>

                    <!-- Treiber-spezifische Optionen -->
                    <div id="sqlsrv-options" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:1rem;margin-bottom:1.25rem;">
                        <strong style="font-size:0.9rem;display:block;margin-bottom:0.5rem;">Spezifische Optionen für Microsoft SQL Server:</strong>
                        <div style="display:flex;gap:1.5rem;flex-wrap:wrap;">
                            <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.9rem;cursor:pointer;">
                                <input type="checkbox" id="sqlsrv-trust-cert" checked>
                                Server-Zertifikat vertrauen (Self-Signed / Internal CA)
                            </label>
                            <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.9rem;cursor:pointer;">
                                <input type="checkbox" id="sqlsrv-encrypt" checked>
                                Verbindung verschlüsseln (Encrypt=true)
                            </label>
                        </div>
                    </div>

                    <div id="pgsql-options" style="display:none;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;padding:1rem;margin-bottom:1.25rem;">
                        <strong style="font-size:0.9rem;display:block;margin-bottom:0.5rem;">Spezifische Optionen für PostgreSQL:</strong>
                        <div style="max-width:300px;">
                            <label class="form-label" style="font-size:0.85rem;" for="pgsql-ssl-mode">SSL-Modus</label>
                            <select id="pgsql-ssl-mode" class="form-control" style="font-size:0.9rem;">
                                <option value="prefer" selected>prefer (Fallback erlaubt)</option>
                                <option value="require">require (SSL zwingend)</option>
                                <option value="disable">disable (Klartext)</option>
                            </select>
                        </div>
                    </div>

                    <!-- Aktionsleiste -->
                    <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;border-top:1px solid #e2e8f0;padding-top:1.25rem;">
                        <button type="button" id="btn-test-conn" class="btn btn-outline" onclick="runConnectionTest();" style="display:inline-flex;align-items:center;gap:0.4rem;">
                            <?= svg_icon('shield', ['style' => 'width:16px;height:16px;']) ?> 1. Verbindung testen &amp; DDL prüfen
                        </button>
                        
                        <button type="button" id="btn-start-mig" class="btn btn-primary" onclick="startLiveMigration();" disabled style="display:inline-flex;align-items:center;gap:0.4rem;">
                            <?= svg_icon('refresh-cw', ['style' => 'width:16px;height:16px;']) ?> 2. Live-Migration starten
                        </button>

                        <?php if (!empty($dbData['maintenance_mode'])): ?>
                            <button type="button" class="btn btn-outline text-danger" onclick="cancelMigration();">
                                <?= svg_icon('warning') ?> Wartungsmodus aufheben
                            </button>
                        <?php endif; ?>
                    </div>
                </form>

                <!-- Migrations-Fortschrittsbalken & Live-Log -->
                <div id="migration-progress-card" style="display:none;margin-top:1.5rem;border-top:1px solid #e2e8f0;padding-top:1.25rem;">
                    <div class="flex-between" style="margin-bottom:0.5rem;">
                        <strong id="progress-phase-label" style="font-size:0.95rem;color:#0f172a;">Initialisiere Migration...</strong>
                        <span id="progress-percent-label" style="font-weight:700;font-size:0.95rem;font-family:monospace;color:var(--primary,#2563eb);">0%</span>
                    </div>

                    <div style="background:#e2e8f0;border-radius:999px;height:14px;overflow:hidden;margin-bottom:1rem;">
                        <div id="migration-progress-bar" style="background:var(--primary,#2563eb);height:100%;width:0%;transition:width 0.25s ease-in-out;"></div>
                    </div>

                    <div style="margin-bottom:0.5rem;display:flex;justify-content:space-between;align-items:center;">
                        <span class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Echtzeit-Migrationsprotokoll:</span>
                        <span id="progress-detail-label" style="font-size:0.85rem;color:#64748b;font-family:monospace;">Bereit</span>
                    </div>

                    <div id="migration-console-log" style="background:#0f172a;color:#f8fafc;font-family:Consolas, Monaco, monospace;font-size:0.82rem;padding:1rem;border-radius:6px;height:180px;overflow-y:auto;white-space:pre-wrap;line-height:1.5;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- TAB 6: DOKUMENTATIONS-CENTER & ARCHITEKTUR-KATALOG                      -->
    <!-- ======================================================================= -->
    <div id="tab-documentation" class="tab-content <?= $activeTab === 'documentation' ? 'active' : '' ?>" style="padding:0 1rem 1rem;">
        
        <!-- Header Banner mit Aktionen -->
        <div style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;padding:1.25rem;margin-bottom:1.25rem;">
            <div class="flex-between" style="flex-wrap:wrap;gap:1rem;">
                <div>
                    <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:0.25rem;flex-wrap:wrap;">
                        <span class="badge badge-info" style="font-size:0.75rem;">Documentation-as-Code</span>
                        <span class="badge badge-success" style="font-size:0.75rem;">Integrität synchron</span>
                        <span class="badge badge-secondary" style="font-size:0.75rem;"><?= e($selectedDoc ?? 'docs/TECHNICAL_DOCUMENTATION.md') ?></span>
                        <span class="text-muted small">Dateigröße: <?= number_format($techDocSize ?? 0, 0, ',', '.') ?> Bytes</span>
                    </div>
                    <h3 style="margin:0 0 0.25rem 0;font-size:1.2rem;color:#0f172a;"><?= e($selectedDocTitle ?? 'Dokumentation') ?></h3>
                    <p class="text-muted small" style="margin:0;">
                        Vollständige Master-Dokumentation, Spezifikationen und Handbücher direkt aus dem Repository (/docs).
                    </p>
                </div>
                <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
                    <a href="/documentation/admin?doc=<?= urlencode($selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md') ?>" class="btn btn-primary btn-sm">
                        <?= svg_icon('file-text', ['style' => 'width:14px;height:14px;margin-right:0.3rem;']) ?> Im Dokumentations-Center öffnen (Volle Höhe)
                    </a>
                </div>
            </div>
        </div>

        <!-- Hinweis für maximale Lesehöhe -->
        <div style="background:var(--bg-subtle,#eff6ff);border:1px solid var(--border-color,#bfdbfe);border-radius:6px;padding:0.75rem 1.25rem;margin-bottom:1.25rem;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
            <div style="display:flex;align-items:center;gap:0.5rem;">
                <span><?= svg_icon('info', ['class' => 'icon', 'style' => 'width:18px;height:18px;color:var(--primary);']) ?></span>
                <span style="font-size:0.88rem;color:var(--primary);">
                    <strong>Mehr vertikaler Platz zum Lesen:</strong> Die gesamte Dokumentation steht ab sofort als eigenes <strong>Dokumentations-Center</strong> mit voller Fensterhöhe direkt in der linken Seitenleiste zur Verfügung.
                </span>
            </div>
            <a href="/documentation/admin?doc=<?= urlencode($selectedDoc ?? 'TECHNICAL_DOCUMENTATION.md') ?>" class="btn btn-outline-primary btn-sm" style="font-size:0.8rem;">
                Zur Vollansicht wechseln &rarr;
            </a>
        </div>

        <!-- 2-Spalten Layout: Dokumenten-Katalog (Links) & Markdown-Viewer (Rechts) -->
        <div class="doc-explorer-container">
            <!-- Linke Spalte: Dokumenten-Katalog -->
            <div class="doc-explorer-sidebar shadow-sm">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.6rem;">
                    <strong style="font-size:0.9rem;color:var(--text-main);"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Dokumente (/docs)</strong>
                    <span class="badge badge-secondary" style="font-size:0.7rem;">
                        <?= (count($docCatalog['master'] ?? []) + count($docCatalog['architecture'] ?? []) + count($docCatalog['features'] ?? [])) ?> Dateien
                    </span>
                </div>
                <input type="search" id="doc-filter-input" class="form-control form-control-sm mb-2" placeholder="Dokument filtern..." oninput="filterDocCatalog(this.value)" style="font-size:0.82rem;padding:0.35rem 0.6rem;">

                <div class="doc-explorer-list" id="doc-catalog-list">
                    <?php if (!empty($docCatalog['master'])): ?>
                        <div class="doc-category-title"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Master-Dokumentation</div>
                        <?php foreach ($docCatalog['master'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= ($selectedDoc ?? '') === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e($doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e($doc['filename']) ?></span>
                                    <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['architecture'])): ?>
                        <div class="doc-category-title"><?= svg_icon('shield', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Architektur &amp; Richtlinien</div>
                        <?php foreach ($docCatalog['architecture'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= ($selectedDoc ?? '') === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e($doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e($doc['filename']) ?></span>
                                    <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if (!empty($docCatalog['features'])): ?>
                        <div class="doc-category-title"><?= svg_icon('sparkles', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-1px;margin-right:4px;']) ?> Feature-Spezifikationen</div>
                        <?php foreach ($docCatalog['features'] as $doc): ?>
                            <a href="/admin/settings?tab=documentation&doc=<?= urlencode($doc['path']) ?>" class="doc-item-link <?= ($selectedDoc ?? '') === $doc['path'] ? 'active' : '' ?>" data-name="<?= strtolower(e($doc['title'] . ' ' . $doc['filename'])) ?>">
                                <span class="doc-item-title"><?= e($doc['title']) ?></span>
                                <div class="doc-item-meta">
                                    <span><?= e($doc['filename']) ?></span>
                                    <span><?= number_format($doc['size'] / 1024, 1, ',', '.') ?> KB</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Rechte Spalte: Gerendertes Dokument -->
            <div class="doc-viewer-wrapper">
                <div id="techdoc-viewer" class="card p-4 markdown-body shadow-sm" style="background:#ffffff;border:1px solid #e2e8f0;border-radius:6px;max-height:850px;overflow-y:auto;font-size:0.95rem;line-height:1.7;">
                    <div id="top"></div>
                    <?= $techDocHtml ?? '' ?>
                    <div class="border-top pt-4 mt-5 text-center text-muted small">
                        <p class="mb-2">ServiceAnker Documentation-as-Code &bull; Stand: <?= date('Y-m-d') ?></p>
                        <a href="#top" class="btn btn-outline btn-sm">&uarr; Nach oben</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function filterDocCatalog(query) {
    const q = query.toLowerCase().trim();
    document.querySelectorAll('#doc-catalog-list .doc-item-link').forEach(item => {
        const name = item.getAttribute('data-name') || '';
        item.style.display = name.includes(q) ? 'block' : 'none';
    });
}
</script>

<script>
function updateDriverDefaults(driver) {
    const portInput = document.getElementById('target-port');
    const portHint = document.getElementById('port-hint');
    const sqlsrvOpt = document.getElementById('sqlsrv-options');
    const pgsqlOpt = document.getElementById('pgsql-options');

    if (driver === 'sqlsrv') {
        portInput.value = 1433;
        portHint.textContent = 'Standard-Port für MS-SQL: 1433';
        sqlsrvOpt.style.display = 'block';
        pgsqlOpt.style.display = 'none';
    } else if (driver === 'pgsql') {
        portInput.value = 5432;
        portHint.textContent = 'Standard-Port für PostgreSQL: 5432';
        sqlsrvOpt.style.display = 'none';
        pgsqlOpt.style.display = 'block';
    } else {
        portInput.value = 3306;
        portHint.textContent = 'Standard-Port für MySQL / MariaDB: 3306';
        sqlsrvOpt.style.display = 'none';
        pgsqlOpt.style.display = 'none';
    }
}

function getMigrationConfig() {
    const driver = document.getElementById('target-driver').value;
    return {
        driver: driver,
        host: document.getElementById('target-host').value.trim(),
        port: document.getElementById('target-port').value.trim(),
        database: document.getElementById('target-database').value.trim(),
        username: document.getElementById('target-username').value.trim(),
        password: document.getElementById('target-password').value,
        trust_server_certificate: document.getElementById('sqlsrv-trust-cert')?.checked ?? true,
        encrypt: document.getElementById('sqlsrv-encrypt')?.checked ?? true,
        ssl_mode: document.getElementById('pgsql-ssl-mode')?.value ?? 'prefer'
    };
}

function logToConsole(msg) {
    const consoleBox = document.getElementById('migration-console-log');
    if (!consoleBox) return;
    const now = new Date().toISOString().substring(11, 19);
    consoleBox.textContent += `[${now}] ${msg}\n`;
    consoleBox.scrollTop = consoleBox.scrollHeight;
}

function showBanner(type, message) {
    const b = document.getElementById('migration-alert');
    if (!b) return;
    b.style.display = 'block';
    if (type === 'success') {
        b.style.background = 'var(--success-light)';
        b.style.border = '1px solid var(--success)';
        b.style.color = 'var(--success)';
    } else if (type === 'warning') {
        b.style.background = 'var(--warning-light)';
        b.style.border = '1px solid var(--warning)';
        b.style.color = 'var(--warning)';
    } else {
        b.style.background = 'var(--danger-light)';
        b.style.border = '1px solid var(--danger)';
        b.style.color = 'var(--danger)';
    }
    b.textContent = message;
}

async function runConnectionTest() {
    const cfg = getMigrationConfig();
    const btn = document.getElementById('btn-test-conn');
    const startBtn = document.getElementById('btn-start-mig');

    if (!cfg.host || !cfg.database || !cfg.username) {
        showBanner('error', 'Bitte Host, Datenbankname und Benutzername angeben.');
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Prüfe Verbindung...';

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch('/api/admin/database/test-connection', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify(cfg)
        });

        const data = await res.json();
        if (data.success) {
            showBanner('success', `Verbindungstest erfolgreich! Zielversion: ${data.data?.server_version || 'OK'}. DDL-Rechte bestätigt.`);
            startBtn.disabled = false;
        } else {
            showBanner('error', `Verbindungsfehler: ${data.error?.message || 'Unbekannter Fehler'}`);
            startBtn.disabled = true;
        }
    } catch (e) {
        showBanner('error', `Netzwerkfehler beim Verbindungstest: ${e.message}`);
        startBtn.disabled = true;
    } finally {
        btn.disabled = false;
        btn.innerHTML = <?= json_encode(svg_icon('shield', ['style' => 'width:16px;height:16px;']) . ' 1. Verbindung testen &amp; DDL prüfen') ?>;
    }
}

async function startLiveMigration() {
    const ok = window.ServiceAnker?.confirm
        ? await window.ServiceAnker.confirm('ACHTUNG: Die Live-Migration aktiviert den Wartungsmodus und überträgt alle Stammdaten, Tickets und Einstellungen auf die Zieldatenbank. Fortfahren?', {
            title: 'Live-Migration starten',
            type: 'warning',
            confirmText: 'Migration starten'
        })
        : confirm('ACHTUNG: Die Live-Migration aktiviert den Wartungsmodus und überträgt alle Stammdaten, Tickets und Einstellungen auf die Zieldatenbank. Fortfahren?');

    if (!ok) {
        return;
    }

    const cfg = getMigrationConfig();
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const progressCard = document.getElementById('migration-progress-card');
    const progressBar = document.getElementById('migration-progress-bar');
    const phaseLabel = document.getElementById('progress-phase-label');
    const percentLabel = document.getElementById('progress-percent-label');
    const detailLabel = document.getElementById('progress-detail-label');
    const consoleBox = document.getElementById('migration-console-log');

    progressCard.style.display = 'block';
    consoleBox.textContent = '';
    document.getElementById('btn-test-conn').disabled = true;
    document.getElementById('btn-start-mig').disabled = true;

    try {
        // Schritt 1: Wartungsmodus aktivieren & Tabellen abrufen
        phaseLabel.textContent = 'Schritt 1/5: Aktiviere Wartungsmodus...';
        logToConsole('Aktiviere Wartungsmodus (storage/maintenance.flag)...');

        const startRes = await fetch('/api/admin/database/start-migration', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ target: cfg })
        });
        const startData = await startRes.json();
        if (!startData.success) throw new Error(startData.error?.message || 'Fehler beim Starten');

        const tables = startData.data?.tables || [];
        logToConsole(`Wartungsmodus aktiv. ${tables.length} Tabellen in geordneter Sequenz identifiziert.`);

        // Schritt 2: Schema-Erstellung
        phaseLabel.textContent = 'Schritt 2/5: Erstelle Zielschema (DDL)...';
        progressBar.style.width = '10%';
        percentLabel.textContent = '10%';
        logToConsole(`Führe DDL-Migrationen für Treiber '${cfg.driver}' auf Zielinstanz aus...`);

        const ddlRes = await fetch('/api/admin/database/migrate-schema', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ target: cfg })
        });
        const ddlData = await ddlRes.json();
        if (!ddlData.success) throw new Error(ddlData.error?.message || 'Schema-Erstellung fehlgeschlagen');

        logToConsole(`Schema erfolgreich erstellt: ${ddlData.data?.executed?.length || 0} DDL-Skripte angewandt.`);

        // Schritt 3: Chunked Data Transfer (ETL)
        phaseLabel.textContent = 'Schritt 3/5: Übertrage Datensätze (ETL-Chunking)...';
        let tableIndex = 0;

        for (const tbl of tables) {
            tableIndex++;
            let offset = 0;
            let finished = false;

            while (!finished) {
                const chunkRes = await fetch('/api/admin/database/transfer-chunk', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg, table: tbl, offset: offset, limit: 500 })
                });

                const cData = await chunkRes.json();
                if (!cData.success) throw new Error(cData.error?.message || `Fehler bei Tabelle ${tbl}`);

                const info = cData.data;
                offset += info.transferred;
                finished = info.is_finished;

                const overallPercent = Math.min(85, Math.round(10 + (tableIndex / tables.length) * 75));
                progressBar.style.width = `${overallPercent}%`;
                percentLabel.textContent = `${overallPercent}%`;
                detailLabel.textContent = `${tbl}: ${offset}/${info.total} Zeilen`;
                logToConsole(`-> ${tbl}: Chunk kopiert (${offset}/${info.total} Datensätze)`);
            }
        }

        // Schritt 4: Validierung & Finalisierung
        phaseLabel.textContent = 'Schritt 4/5: Validiere Zeilenzahlen und schalte .env um...';
        progressBar.style.width = '95%';
        percentLabel.textContent = '95%';
        logToConsole('Gleiche Zeilenzahlen aller 55 Tabellen ab...');

        const finalRes = await fetch('/api/admin/database/finalize', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ target: cfg })
        });
        const fData = await finalRes.json();
        if (!fData.success) throw new Error(fData.error?.message || 'Validierungsfehler bei Finalisierung');

        progressBar.style.width = '100%';
        percentLabel.textContent = '100%';
        phaseLabel.textContent = 'Schritt 5/5: Live-Migration erfolgreich abgeschlossen!';
        logToConsole('Wartungsmodus deaktiviert. .env aktualisiert. Audit-Log geschrieben.');
        logToConsole('System erfolgreich auf die neue Unternehmensdatenbank migriert!');

        showBanner('success', 'Die Live-Migration wurde erfolgreich abgeschlossen! Die Seite wird in Kürze neu geladen.');
        setTimeout(() => window.location.reload(), 3000);

    } catch (err) {
        logToConsole(`ABBRUCH WEGEN FEHLER: ${err.message}`);
        showBanner('error', `Fehler während der Live-Migration: ${err.message}`);
        phaseLabel.textContent = 'Migration mit Fehlern abgebrochen.';
    }
}

async function cancelMigration() {
    const ok = window.ServiceAnker?.confirm
        ? await window.ServiceAnker.confirm('Möchtest du den Wartungsmodus wirklich deaktivieren und den Vorgang abbrechen?', {
            title: 'Migration abbrechen',
            type: 'warning',
            confirmText: 'Abbrechen'
        })
        : confirm('Möchtest du den Wartungsmodus wirklich deaktivieren und den Vorgang abbrechen?');
    if (!ok) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    try {
        const res = await fetch('/api/admin/database/cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken }
        });
        const data = await res.json();
        if (window.ServiceAnker?.toast?.success) {
            window.ServiceAnker.toast.success(data.data?.message || 'Wartungsmodus deaktiviert.');
        }
        setTimeout(() => window.location.reload(), 800);
    } catch (e) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error('Fehler: ' + e.message);
        } else {
            console.error('Fehler:', e);
        }
    }
}
</script>

<script>
function onHardeningTierChange(tier) {
    const migBox = document.getElementById('gen-box-migrator');
    const migPassBox = document.getElementById('gen-box-migrator-pass');
    const audBox = document.getElementById('gen-box-auditor');
    const audPassBox = document.getElementById('gen-box-auditor-pass');

    if (tier === 'a') {
        if (migBox) migBox.style.display = 'none';
        if (migPassBox) migPassBox.style.display = 'none';
        if (audBox) audBox.style.display = 'none';
        if (audPassBox) audPassBox.style.display = 'none';
    } else if (tier === 'c') {
        if (migBox) migBox.style.display = 'block';
        if (migPassBox) migPassBox.style.display = 'block';
        if (audBox) audBox.style.display = 'block';
        if (audPassBox) audPassBox.style.display = 'block';
    } else {
        // Tier b
        if (migBox) migBox.style.display = 'block';
        if (migPassBox) migPassBox.style.display = 'block';
        if (audBox) audBox.style.display = 'none';
        if (audPassBox) audPassBox.style.display = 'none';
    }
}

async function generateHardeningGrants() {
    const tier = document.querySelector('input[name="target_tier"]:checked')?.value || 'b';
    const driver = document.getElementById('gen-driver')?.value || 'mysql';
    const database = document.getElementById('gen-database')?.value.trim() || 'serviceanker';
    const appUser = document.getElementById('gen-app-user')?.value.trim() || 'serviceanker_app';
    const appPass = document.getElementById('gen-app-pass')?.value || '';
    const migUser = document.getElementById('gen-mig-user')?.value.trim() || 'serviceanker_migrator';
    const migPass = document.getElementById('gen-mig-pass')?.value || '';
    const audUser = document.getElementById('gen-aud-user')?.value.trim() || 'serviceanker_auditor';
    const audPass = document.getElementById('gen-aud-pass')?.value || '';
    const host = document.getElementById('gen-host')?.value.trim() || '%';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    try {
        const res = await fetch('/api/admin/database/generate-grants', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                tier: tier,
                driver: driver,
                database: database,
                app_user: appUser,
                app_pass: appPass,
                migrator_user: migUser,
                migrator_pass: migPass,
                auditor_user: audUser,
                auditor_pass: audPass,
                host: host
            })
        });

        const json = await res.json();
        if (json.success && json.data) {
            document.getElementById('hardening-results-area').style.display = 'block';
            document.getElementById('hardening-sql-output').value = json.data.sql || '';
            document.getElementById('hardening-env-output').value = json.data.env_snippet || '';
            document.getElementById('hardening-tier-summary').innerHTML = `
                <strong>${escapeHtmlText(json.data.tier_label)}:</strong> ${escapeHtmlText(json.data.summary)}
            `;
        } else {
            if (window.ServiceAnker?.toast?.error) {
                window.ServiceAnker.toast.error('Fehler: ' + (json.error?.message || json.message || 'Unbekannter Fehler'));
            } else {
                console.error('Fehler:', json);
            }
        }
    } catch (e) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error('Netzwerkfehler: ' + e.message);
        } else {
            console.error('Netzwerkfehler:', e);
        }
    }
}

function copyHardeningCode(elementId, btn) {
    const el = document.getElementById(elementId);
    if (!el) return;
    el.select();
    navigator.clipboard.writeText(el.value).then(() => {
        const origText = btn.innerHTML;
        btn.innerHTML = 'Kopiert!';
        setTimeout(() => { btn.innerHTML = origText; }, 2000);
    });
}

function downloadHardeningSql() {
    const sql = document.getElementById('hardening-sql-output')?.value || '';
    if (!sql) return;
    const blob = new Blob([sql], { type: 'text/plain;charset=utf-8' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'serviceanker_grants.sql';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
}

async function runHardeningVerification() {
    const box = document.getElementById('hardening-verification-box');
    const list = document.getElementById('hardening-checks-list');
    if (!box || !list) return;

    box.style.display = 'block';
    list.innerHTML = '<div style="padding:1rem;color:#64748b;">⏳ Führe Diagnoseprüfungen aus...</div>';

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    try {
        const res = await fetch('/api/admin/database/verify-hardening', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            }
        });

        const json = await res.json();
        if (json.success && json.data) {
            const checks = json.data.checks || [];
            if (checks.length === 0) {
                list.innerHTML = '<div class="text-muted">Keine Prüfergebnisse vorhanden.</div>';
                return;
            }

            list.innerHTML = checks.map(c => {
                let badgeClass = 'badge-success';
                let badgeText = 'Bestanden';
                let borderColor = '#e2e8f0';
                let bg = '#fff';

                if (c.status === 'warning') {
                    badgeClass = 'badge-warning';
                    badgeText = 'Warnung / Info';
                    borderColor = '#fde68a';
                    bg = '#fffbeb';
                } else if (c.status === 'fail') {
                    badgeClass = 'badge-danger';
                    badgeText = 'Fehlgeschlagen';
                    borderColor = '#fecaca';
                    bg = '#fef2f2';
                } else if (c.status === 'info') {
                    badgeClass = 'badge-info';
                    badgeText = 'Hinweis';
                    borderColor = '#bae6fd';
                    bg = '#f0f9ff';
                }

                return `
                    <div style="border:1px solid ${borderColor};background:${bg};border-radius:6px;padding:0.75rem 1rem;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.25rem;">
                            <strong style="font-size:0.9rem;">${escapeHtmlText(c.title)}</strong>
                            <span class="badge ${badgeClass}" style="font-size:0.75rem;">${badgeText}</span>
                        </div>
                        <div style="font-size:0.84rem;color:#334155;">${escapeHtmlText(c.message)}</div>
                        ${c.details ? `<div style="font-size:0.78rem;font-family:monospace;color:#64748b;margin-top:0.35rem;background:rgba(0,0,0,0.03);padding:0.3rem 0.5rem;border-radius:4px;">${escapeHtmlText(c.details)}</div>` : ''}
                    </div>
                `;
            }).join('');
        } else {
            list.innerHTML = `<div class="text-danger">Fehler bei der Prüfung: ${escapeHtmlText(json.error?.message || json.message)}</div>`;
        }
    } catch (e) {
        list.innerHTML = `<div class="text-danger">Netzwerkfehler: ${escapeHtmlText(e.message)}</div>`;
    }
}
</script>

<style>
.tab-btn {
    border: none;
    background: none;
    padding: 0.6rem 1.2rem;
    font-size: 0.95rem;
    font-weight: 500;
    color: #64748b;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    transition: all 0.15s ease-in-out;
}
.tab-btn:hover {
    color: #0f172a;
}
.tab-btn.active {
    color: var(--primary, #2563eb);
    border-bottom-color: var(--primary, #2563eb);
    font-weight: 600;
}
.tab-content {
    display: none;
}
.tab-content.active {
    display: block;
}
</style>

<script>
let maintenancePollTimer = null;

function escapeHtmlText(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

function renderMaintenanceUI(data) {
    if (!data) return;

    const banner = document.getElementById('maint-status-banner');
    const icon = document.getElementById('maint-status-icon');
    const headline = document.getElementById('maint-status-headline');
    const subline = document.getElementById('maint-status-subline');
    const toggleBtn = document.getElementById('btn-maint-toggle');
    const formAction = document.getElementById('maint-form-action');
    const tabBadge = document.getElementById('tab-maint-badge');
    const checkedAt = document.getElementById('maint-checked-at');

    if (checkedAt && data.checked_at) {
        checkedAt.textContent = data.checked_at;
    }

    if (tabBadge) {
        tabBadge.style.display = data.maintenance_active ? 'inline-block' : 'none';
    }

    if (banner && icon && headline && subline) {
        if (data.state === 'ready') {
            banner.style.background = 'var(--success-light, #dcfce7)';
            banner.style.borderColor = 'var(--success, #16a34a)';
            banner.style.color = '#15803d';
            icon.innerHTML = <?= json_encode(svg_icon('check-circle', ['style' => 'width:28px;height:28px;color:#16a34a;'])) ?>;
            headline.textContent = 'OK – Alles ruhig! Wartungsarbeiten können jetzt sicher durchgeführt werden.';
            subline.innerHTML = 'Flag <code>/storage/maintenance.flag</code> ist gesetzt, Benutzer werden auf die Wartungsseite umgeleitet und es laufen keine Hintergrund-Worker oder DB-Prozesse mehr.';
        } else if (data.state === 'draining') {
            banner.style.background = 'var(--warning-light, #fef3c7)';
            banner.style.borderColor = 'var(--warning, #d97706)';
            banner.style.color = '#92400e';
            icon.innerHTML = <?= json_encode(svg_icon('hourglass', ['style' => 'width:28px;height:28px;color:#d97706;'])) ?>;
            headline.textContent = 'Wartungsmodus aktiv – Warte auf laufende Hintergrundprozesse (Drain-Phase)...';
            subline.innerHTML = 'Flag <code>/storage/maintenance.flag</code> ist gesetzt (keine neuen Aufrufe/Worker-Starts), aber es sind noch Prozesse aktiv. Bitte warte mit den Arbeiten auf das grüne OK.';
        } else {
            banner.style.background = '#f1f5f9';
            banner.style.borderColor = '#cbd5e1';
            banner.style.color = '#334155';
            icon.innerHTML = <?= json_encode(svg_icon('status-dot', ['style' => 'width:28px;height:28px;color:#16a34a;'])) ?>;
            headline.textContent = 'Normalbetrieb – Wartungsmodus ist deaktiviert';
            subline.textContent = 'Alle Benutzer und Hintergrund-Worker arbeiten regulär. Aktiviere den Wartungsmodus vor Updates, Backups oder Infrastrukturarbeiten.';
        }
    }

    if (toggleBtn && formAction) {
        if (data.maintenance_active) {
            formAction.value = 'disable';
            toggleBtn.className = 'btn btn-primary';
            toggleBtn.innerHTML = <?= json_encode(svg_icon('unlock', ['style' => 'width:15px;height:15px;margin-right:0.3rem;']) . ' Wartungsmodus beenden') ?>;
        } else {
            formAction.value = 'enable';
            toggleBtn.className = 'btn btn-danger';
            toggleBtn.innerHTML = <?= json_encode(svg_icon('lock', ['style' => 'width:15px;height:15px;margin-right:0.3rem;']) . ' Wartungsmodus aktivieren') ?>;
        }
    }

    // 1. Workers
    const workersBadge = document.getElementById('maint-workers-badge');
    const workersTbody = document.getElementById('maint-workers-tbody');
    if (workersBadge && data.workers) {
        const wCount = data.workers.active_count || 0;
        workersBadge.className = 'badge ' + (wCount === 0 ? 'badge-success' : 'badge-warning');
        workersBadge.textContent = wCount === 0 ? 'Alle ruhig (0 aktiv)' : `${wCount} aktiv`;
    }
    if (workersTbody && data.workers && Array.isArray(data.workers.items)) {
        const runningIcon = <?= json_encode(svg_icon('hourglass', ['style' => 'width:12px;height:12px;margin-right:0.2rem;'])) ?>;
        workersTbody.innerHTML = data.workers.items.map(w => `
            <tr style="border-bottom:1px solid #f1f5f9;">
                <td style="padding:0.45rem 0.4rem;font-weight:500;">${escapeHtmlText(w.name)}</td>
                <td style="padding:0.45rem 0.4rem;font-family:monospace;font-size:0.78rem;color:#64748b;">${escapeHtmlText(w.last_activity || 'Noch nie')}</td>
                <td style="padding:0.45rem 0.4rem;text-align:right;">
                    ${w.is_running
                        ? `<span class="badge badge-warning" style="font-size:0.75rem;">${runningIcon} Arbeitet...</span>`
                        : '<span class="badge badge-success" style="font-size:0.75rem;">Ruhig</span>'}
                </td>
            </tr>
        `).join('');
    }

    // 2. Queues & CLI Processes
    const queuesBadge = document.getElementById('maint-queues-badge');
    const cliProcCount = document.getElementById('maint-cli-proc-count');
    const qInProg = (data.queues?.in_progress_count || 0) + (data.cli_processes?.active_count || 0);
    if (queuesBadge) {
        queuesBadge.className = 'badge ' + (qInProg === 0 ? 'badge-success' : 'badge-warning');
        queuesBadge.textContent = qInProg === 0 ? 'Ruhig (0 in Arbeit)' : `${qInProg} in Arbeit`;
    }
    if (cliProcCount && data.cli_processes) {
        const cCount = data.cli_processes.active_count || 0;
        cliProcCount.innerHTML = cCount > 0
            ? `<strong class="text-warning">${cCount} Prozess(e) aktiv</strong>`
            : '<span class="text-success">Keine aktiven Prozesse</span>';
    }

    // 3. DB & Locks
    const dbBadge = document.getElementById('maint-db-badge');
    const dbDetail = document.getElementById('maint-db-detail');
    const locksDetail = document.getElementById('maint-locks-detail');
    const dbCount = data.database?.active_count || 0;
    const locksCount = data.ticket_locks?.active_count || 0;
    if (dbBadge) {
        dbBadge.className = 'badge ' + ((dbCount + locksCount) === 0 ? 'badge-success' : 'badge-warning');
        dbBadge.textContent = (dbCount + locksCount) === 0 ? 'Ruhig' : `${dbCount + locksCount} aktiv`;
    }
    if (dbDetail) {
        dbDetail.innerHTML = dbCount > 0
            ? `<strong class="text-warning">${dbCount} aktiv</strong>`
            : '<span class="text-success">0 aktiv (ruhig)</span>';
    }
    if (locksDetail) {
        locksDetail.innerHTML = locksCount > 0
            ? `<strong class="text-warning">${locksCount} Benutzer aktiv</strong>`
            : '<span class="text-success">0 aktive Bearbeitungen</span>';
    }
}

async function refreshMaintenanceStatus() {
    try {
        const res = await fetch('/api/admin/maintenance/status', {
            headers: { 'Accept': 'application/json' }
        });
        const json = await res.json();
        if (json.success && json.data) {
            renderMaintenanceUI(json.data);
        }
    } catch (e) {
        // Ignoriere transiente Polling-Fehler
    }
}

async function handleMaintenanceFormSubmit(event) {
    event.preventDefault();
    const formAction = document.getElementById('maint-form-action')?.value || 'enable';
    const toggleBtn = document.getElementById('btn-maint-toggle');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const endpoint = formAction === 'disable'
        ? '/api/admin/maintenance/disable'
        : '/api/admin/maintenance/enable';

    if (toggleBtn) toggleBtn.disabled = true;

    try {
        const res = await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({})
        });
        const json = await res.json();
        if (json.success && json.data) {
            renderMaintenanceUI(json.data);
        } else {
            document.getElementById('maint-toggle-form').submit();
        }
    } catch (e) {
        document.getElementById('maint-toggle-form').submit();
    } finally {
        if (toggleBtn) toggleBtn.disabled = false;
    }
    return false;
}

function updateMaintenancePolling() {
    const maintTab = document.getElementById('tab-maintenance');
    const isVisible = maintTab && maintTab.classList.contains('active');
    if (isVisible) {
        if (!maintenancePollTimer) {
            refreshMaintenanceStatus();
            maintenancePollTimer = setInterval(refreshMaintenanceStatus, 2000);
        }
    } else if (maintenancePollTimer) {
        clearInterval(maintenancePollTimer);
        maintenancePollTimer = null;
    }
}

document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const targetTab = this.getAttribute('data-tab');
        
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
        
        this.classList.add('active');
        const content = document.getElementById(targetTab);
        if (content) {
            content.classList.add('active');
        }

        const tabKey = targetTab.replace('tab-', '');
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabKey);
        window.history.replaceState({}, '', url.toString());

        updateMaintenancePolling();
    });
});

updateMaintenancePolling();
</script>
