<?php
declare(strict_types=1);

/**
 * @var \App\Models\Role $role
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $rolePermissions
 * @var list<\App\Models\PermissionGrantRequest>|null $rolePendingGrants
 * @var list<string>|null $dualControlSlugs
 */
$isDemoProtectedRole = \App\Core\DemoMode::isEnabled()
    && \App\Core\DemoMode::isProtectedRole($role->isSystem, (string) $role->slug);
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor'
    && !$isDemoProtectedRole;

$coreAdminPermissions = ['user.manage', 'role.manage', 'system.settings'];
$dualControlPerms = $dualControlSlugs ?? [];

$pendingByPerm = [];
if (!empty($rolePendingGrants)) {
    foreach ($rolePendingGrants as $g) {
        if ($g->status === \App\Enums\PermissionGrantStatus::PENDING) {
            $pendingByPerm[$g->permissionSlug] = $g;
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
?>
<div data-admin-users-rbac="true">
    <div class="adm-rbac-toolbar">
        <div class="action-group">
            <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('arrow-left') ?> Zurück</a>
            <a href="/admin/roles/dual-control" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> 4-Augen-Prinzip verwalten</a>
        </div>
        <div class="badge-list">
            <?php if ($role->isSystem): ?>
                <span class="badge badge-neutral">Systemrolle</span>
            <?php else: ?>
                <span class="badge badge-warning">Eigene Rolle</span>
            <?php endif; ?>
            <span class="badge badge-primary">Basistyp: <?= e((string) $role->baseRole->label()) ?></span>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="badge badge-neutral text-mono"><?= e((string) $role->slug) ?></span>
        </div>

        <?php if ($role->slug === 'admin'): ?>
            <div class="alert alert-warning mb-lg">
                Geschützte Kernberechtigungen für Administratoren (<code>user.manage</code>, <code>role.manage</code>, <code>system.settings</code>) sind fixiert und können nicht entfernt werden.
            </div>
        <?php endif; ?>

        <?php if ($isDemoProtectedRole): ?>
            <div class="alert alert-warning mb-lg">
                Demo-Schutz aktiv: Standard-Rollen sind im öffentlichen Demo-Modus schreibgeschützt und können nur eingesehen werden.
            </div>
        <?php elseif (!$canManageRoles): ?>
            <div class="alert alert-warning mb-lg">
                Leseansicht: Du hast keine Bearbeitungsrechte für Rollenberechtigungen.
            </div>
        <?php endif; ?>

        <form id="role-permissions-form" method="post" action="/admin/roles/<?= (int) $role->id ?>/permissions" class="form-stack">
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
                        <input type="text" id="perm-search-input" class="form-control form-control-sm adm-rbac-search-input" placeholder="Berechtigungen filtern...">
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
                    if (\App\Core\DemoMode::isPermissionForbiddenInDemo((string) $p->slug)) {
                        continue;
                    }
                    if (in_array($p->slug, $rolePermissions, true) || isset($pendingByPerm[$p->slug])) {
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
                            <span class="badge <?= $activeInModule > 0 ? 'badge-primary' : 'badge-neutral' ?>" id="badge-count-<?= e((string) $module) ?>">
                                <span id="active-count-<?= e((string) $module) ?>"><?= (int) $activeInModule ?></span> / <?= (int) $totalInModule ?> aktiv
                            </span>
                        </div>
                        <div class="card-summary-right">
                            <?php if ($canManageRoles): ?>
                                <div class="action-group">
                                    <button type="button" class="btn btn-xs btn-outline" data-perm-module-toggle="all" data-module="<?= e((string) $module) ?>">Alle auswählen</button>
                                    <button type="button" class="btn btn-xs btn-outline" data-perm-module-toggle="none" data-module="<?= e((string) $module) ?>">Alle abwählen</button>
                                </div>
                            <?php endif; ?>
                        </div>
                    </summary>

                    <div class="card-collapsible-content adm-rbac-module-body">
                        <div class="adm-rbac-perm-grid">
                            <?php foreach ($permissions as $perm): ?>
                                <?php
                                $isDemoForbiddenPerm = \App\Core\DemoMode::isPermissionForbiddenInDemo((string) $perm->slug);
                                $isChecked = !$isDemoForbiddenPerm && in_array($perm->slug, $rolePermissions, true);
                                $isCoreLocked = ($role->slug === 'admin' && in_array($perm->slug, $coreAdminPermissions, true));
                                $isDualControl = $perm->requiresDualControl || in_array($perm->slug, $dualControlPerms, true);
                                $pendingGrant = $isDemoForbiddenPerm ? null : ($pendingByPerm[$perm->slug] ?? null);
                                $itemClasses = 'adm-rbac-perm-item';
                                if (!$canManageRoles || $isCoreLocked || $isDemoForbiddenPerm) {
                                    $itemClasses .= ' is-readonly';
                                }
                                if ($pendingGrant !== null) {
                                    $itemClasses .= ' is-pending';
                                }
                                ?>
                                <label class="<?= $itemClasses ?>">
                                    <?php if ($isDemoForbiddenPerm): ?>
                                        <input type="checkbox" disabled class="adm-rbac-perm-check">
                                    <?php elseif ($isCoreLocked): ?>
                                        <input type="hidden" name="permissions[]" value="<?= e((string) $perm->slug) ?>" data-perm-locked="<?= e((string) $module) ?>">
                                        <input type="checkbox" checked disabled class="adm-rbac-perm-check">
                                    <?php else: ?>
                                        <input type="checkbox" name="permissions[]" value="<?= e((string) $perm->slug) ?>" data-perm-module="<?= e((string) $module) ?>" class="adm-rbac-perm-check" <?= ($isChecked || $pendingGrant !== null) ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?>>
                                    <?php endif; ?>

                                    <div class="adm-rbac-perm-content">
                                        <div class="adm-rbac-perm-header">
                                            <strong class="adm-rbac-perm-slug"><?= e((string) $perm->slug) ?></strong>
                                            <div class="adm-rbac-perm-badges">
                                                <?php if ($isDemoForbiddenPerm): ?>
                                                    <span class="badge badge-danger" title="Aus Datenschutzgründen im öffentlichen Demo-Modus dauerhaft deaktiviert">In Demo gesperrt</span>
                                                <?php endif; ?>
                                                <?php if ($isCoreLocked): ?>
                                                    <span class="badge badge-warning">Fixiert</span>
                                                <?php endif; ?>
                                                <?php if ($isDualControl): ?>
                                                    <span class="badge badge-revisor" title="Erfordert Vier-Augen-Freigabe">4-Augen</span>
                                                <?php endif; ?>
                                                <?php if ($isChecked && $isDualControl): ?>
                                                    <span class="badge badge-success">Aktiv</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="adm-rbac-perm-desc">
                                            <?= e((string) $perm->description) ?>
                                        </div>
                                        <?php if ($pendingGrant !== null): ?>
                                            <div class="adm-rbac-pending-note">
                                                <strong>Ausstehende 4-Augen-Freigabe:</strong> Beantragt von <?= e((string) ($pendingGrant->requesterName ?? ('Benutzer #' . $pendingGrant->requestedByUserId))) ?> am <?= e(\App\Core\View::formatLocal($pendingGrant->createdAt, 'd.m.Y H:i')) ?>
                                                <?php if ($pendingGrant->requestedByUserId === \App\Core\Session::userId()): ?>
                                                    <div class="text-muted">(Wartet auf Zweitprüfung durch einen anderen Administrator)</div>
                                                <?php elseif ($canManageRoles): ?>
                                                    <div class="adm-rbac-pending-actions">
                                                        <a href="/admin/roles" class="btn btn-xs btn-outline">Zur Freigabe in Rollenübersicht</a>
                                                    </div>
                                                <?php endif; ?>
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
                    <button type="submit" class="btn btn-primary">Berechtigungen speichern</button>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>
