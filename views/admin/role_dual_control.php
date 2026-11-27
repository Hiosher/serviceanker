<?php
declare(strict_types=1);

/**
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $dualControlSlugs
 * @var list<\App\Models\PermissionGrantRequest>|null $pendingRemovals
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';

$pendingRemovalBySlug = [];
if (!empty($pendingRemovals)) {
    foreach ($pendingRemovals as $rem) {
        if ($rem->permissionSlug !== null && $rem->permissionSlug !== '') {
            $pendingRemovalBySlug[$rem->permissionSlug] = $rem;
        }
    }
}

$moduleLabels = [
    'ticket'                  => 'Tickets (Störungen, Anfragen, Änderungen)',
    'approval'                => 'Genehmigungen',
    'sla'                     => 'Fristen & Prioritäten',
    'change'                  => 'Change Management (RfC & CAB)',
    'problem'                 => 'Problem Management & RCA',
    'major_incidents'         => 'Major Incident Management & War-Room',
    'canned_responses_macros' => 'Textbausteine & Aktions-Makros',
    'cmdb'                    => 'Inventar (CMDB & Discovery)',
    'kb'                      => 'Wissensdatenbank',
    'deflection'              => 'Suche & Lösungsvorschläge',
    'llm'                     => 'KI & Sprachmodelle (LLM)',
    'service_status'          => 'Service-Status & Wartungsfenster',
    'irm'                     => 'Identity & Rights Management (IRM)',
    'data'                    => 'Daten-Import & -Export',
    'report'                  => 'Kennzahlen & Berichte',
    'webhooks'                => 'Webhooks & Event-Automation',
    'audit'                   => 'Änderungsprotokoll & Revision',
    'admin'                   => 'System & Benutzer (Administration)',
];

$totalPermissionsCount = 0;
$totalDualControlCount = 0;
foreach ($groupedPermissions as $perms) {
    foreach ($perms as $p) {
        $totalPermissionsCount++;
        if ($p->requiresDualControl || in_array($p->slug, $dualControlSlugs, true)) {
            $totalDualControlCount++;
        }
    }
}
?>
<div data-admin-users-rbac="true">
    <div class="adm-rbac-toolbar">
        <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> Zurück zu Rollen</a>
        <div class="badge-list">
            <span class="badge badge-revisor" id="total-dual-control-badge">
                <?= svg_icon('shield') ?>
                <span id="total-dc-count"><?= (int) $totalDualControlCount ?></span> von <?= (int) $totalPermissionsCount ?> Berechtigungen 4AP-geschützt
            </span>
        </div>
    </div>

    <?php if (!empty($pendingRemovals)): ?>
        <section class="card mb-lg adm-rbac-pending-card">
            <div class="card-header flex-between">
                <h2 class="adm-rbac-heading-icon">
                    <?= svg_icon('shield') ?> Ausstehende 4AP-Aufhebungen (<?= count($pendingRemovals) ?>)
                </h2>
                <span class="badge badge-warning">Zweitprüfung erforderlich</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Berechtigung</th>
                            <th>Antragsteller</th>
                            <th>Zeitpunkt</th>
                            <th class="text-right">Aktion (Zweitprüfung)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingRemovals as $grant): ?>
                            <tr>
                                <td>
                                    <span class="badge badge-warning">4AP aufheben</span>
                                    <code><?= e((string) $grant->permissionSlug) ?></code>
                                    <div class="adm-rbac-subtext"><?= e((string) ($grant->permissionDescription ?? 'Aufhebung der 4-Augen-Pflicht')) ?></div>
                                </td>
                                <td>
                                    <?= e((string) ($grant->requesterName ?? ('Benutzer #' . $grant->requestedByUserId))) ?>
                                    <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                        <span class="badge badge-neutral">Eigener Antrag</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-mono"><?= e(\App\Core\View::formatLocal($grant->createdAt, 'd.m.Y H:i')) ?></td>
                                <td class="adm-rbac-actions-cell">
                                    <?php if ($grant->requestedByUserId === \App\Core\Session::userId()): ?>
                                        <span class="text-muted" title="Vier-Augen-Prinzip: Antragsteller kann eigenen Antrag nicht freigeben">
                                            <?= svg_icon('lock') ?> Wartet auf Zweitprüfer
                                        </span>
                                    <?php elseif ($canManageRoles): ?>
                                        <div class="action-group">
                                            <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/approve" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="return_url" value="/admin/roles/dual-control">
                                                <button type="submit" class="btn btn-sm btn-secondary">
                                                    <?= svg_icon('check') ?> Genehmigen
                                                </button>
                                            </form>
                                            <form method="post" action="/admin/roles/permission-grants/<?= (int) $grant->id ?>/reject" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="return_url" value="/admin/roles/dual-control">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger">
                                                    <?= svg_icon('x') ?> Ablehnen
                                                </button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Nur Lesezugriff</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <div class="card">
        <div class="card-header flex-between justify-content-end">
            <span class="badge badge-warning">Privileged Access Management</span>
        </div>

        <?php if (!$canManageRoles): ?>
            <div class="alert alert-warning mb-lg">
                Leseansicht: Du hast keine Bearbeitungsrechte für Rollen und die 4-Augen-Konfiguration.
            </div>
        <?php endif; ?>

        <form id="dual-control-form" method="post" action="/admin/roles/dual-control" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="adm-rbac-control-bar">
                <div class="adm-rbac-control-left">
                    <span class="adm-rbac-control-label">Bereiche:</span>
                    <button type="button" class="btn btn-sm btn-outline" id="btn-expand-all">
                        <?= svg_icon('chevron-down') ?> Alle aufklappen
                    </button>
                    <button type="button" class="btn btn-sm btn-outline" id="btn-collapse-all">
                        <?= svg_icon('chevron-right') ?> Alle einklappen
                    </button>
                </div>
                <div class="adm-rbac-control-right">
                    <div class="adm-rbac-search-wrap">
                        <span class="adm-rbac-search-icon"><?= svg_icon('search') ?></span>
                        <input type="text" id="dc-search-input" class="form-control form-control-sm adm-rbac-search-input" placeholder="Berechtigungen filtern...">
                    </div>
                    <button type="button" class="btn btn-sm btn-ghost d-none" id="btn-clear-search" title="Filter zurücksetzen">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>

            <?php foreach ($groupedPermissions as $module => $permissions): ?>
                <?php
                $totalInModule = count($permissions);
                $activeInModule = 0;
                foreach ($permissions as $p) {
                    if ($p->requiresDualControl || in_array($p->slug, $dualControlSlugs, true)) {
                        $activeInModule++;
                    }
                }
                ?>
                <details class="card card-collapsible adm-rbac-module-card" data-module="<?= e((string) $module) ?>" open>
                    <summary class="card-header flex-between">
                        <div class="card-summary-left">
                            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
                            <h3 class="adm-rbac-module-title">
                                <?= e((string) ($moduleLabels[$module] ?? ucfirst((string) $module))) ?>
                            </h3>
                            <span class="badge <?= $activeInModule > 0 ? 'badge-revisor' : 'badge-neutral' ?>" id="badge-count-<?= e((string) $module) ?>">
                                <span id="active-count-<?= e((string) $module) ?>"><?= (int) $activeInModule ?></span> / <?= (int) $totalInModule ?> mit 4AP
                            </span>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($canManageRoles): ?>
                                <div class="action-group">
                                    <button type="button" class="btn btn-xs btn-outline" data-dc-module-toggle="all" data-module="<?= e((string) $module) ?>">Alle 4AP</button>
                                    <button type="button" class="btn btn-xs btn-outline" data-dc-module-toggle="none" data-module="<?= e((string) $module) ?>">Keine 4AP</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content adm-rbac-module-body">
                        <div class="adm-rbac-perm-grid">
                            <?php foreach ($permissions as $perm): ?>
                                <?php
                                $isDc = $perm->requiresDualControl || in_array($perm->slug, $dualControlSlugs, true);
                                $pendingRemoval = $pendingRemovalBySlug[$perm->slug] ?? null;
                                $itemClasses = 'adm-rbac-perm-item';
                                if (!$canManageRoles) {
                                    $itemClasses .= ' is-readonly';
                                }
                                if ($isDc) {
                                    $itemClasses .= ' is-dc-active';
                                }
                                if ($pendingRemoval !== null) {
                                    $itemClasses .= ' is-pending';
                                }
                                ?>
                                <label class="<?= $itemClasses ?>">
                                    <input type="checkbox" name="dual_control_slugs[]" value="<?= e((string) $perm->slug) ?>" data-dc-module="<?= e((string) $module) ?>" class="adm-rbac-perm-check dc-check-item" <?= $isDc ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?>>

                                    <div class="adm-rbac-perm-content">
                                        <div class="adm-rbac-perm-header">
                                            <strong class="adm-rbac-perm-slug"><?= e((string) $perm->slug) ?></strong>
                                            <div class="adm-rbac-perm-badges">
                                                <span class="badge badge-revisor<?= $isDc ? '' : ' d-none' ?>" data-dc-indicator="true">4-Augen</span>
                                                <?php if ($pendingRemoval !== null): ?>
                                                    <span class="badge badge-warning">Aufhebung beantragt</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="adm-rbac-perm-desc">
                                            <?= e((string) $perm->description) ?>
                                        </div>
                                        <?php if ($pendingRemoval !== null): ?>
                                            <div class="adm-rbac-pending-note">
                                                <strong>Ausstehende 4-Augen-Freigabe zur Aufhebung:</strong> Beantragt von <?= e((string) ($pendingRemoval->requesterName ?? ('Benutzer #' . $pendingRemoval->requestedByUserId))) ?> am <?= e(\App\Core\View::formatLocal($pendingRemoval->createdAt, 'd.m.Y H:i')) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </details>
            <?php endforeach; ?>

            <?php if ($canManageRoles): ?>
                <div class="form-actions-end">
                    <a href="/admin/roles" class="btn btn-secondary">Abbrechen</a>
                    <button type="submit" class="btn btn-primary"><?= svg_icon('shield') ?> 4-Augen-Konfiguration speichern</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
