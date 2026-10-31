<?php
/**
 * @var \App\Models\Role $role
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $rolePermissions
 * @var list<\App\Models\PermissionGrantRequest>|null $rolePendingGrants
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';

$coreAdminPermissions = ['user.manage', 'role.manage', 'system.settings'];
$dualControlPerms = \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS;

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
    'sla'                     => 'Fristen &amp; Prioritäten',
    'change'                  => 'Change Management (RfC &amp; CAB)',
    'problem'                 => 'Problem Management &amp; RCA',
    'major_incidents'         => 'Major Incident Management &amp; War-Room',
    'canned_responses_macros' => 'Textbausteine &amp; Aktions-Makros',
    'cmdb'                    => 'Inventar (CMDB &amp; Discovery)',
    'kb'                      => 'Wissensdatenbank',
    'deflection'              => 'Suche &amp; Lösungsvorschläge',
    'llm'                     => 'KI &amp; Sprachmodelle (LLM)',
    'service_status'          => 'Service-Status &amp; Wartungsfenster',
    'irm'                     => 'Identity &amp; Rights Management (IRM)',
    'data'                    => 'Daten-Import &amp; -Export',
    'report'                  => 'Kennzahlen &amp; Berichte',
    'webhooks'                => 'Webhooks &amp; Event-Automation',
    'audit'                   => 'Änderungsprotokoll &amp; Revision',
    'admin'                   => 'System &amp; Benutzer (Administration)',
];
?>
<div style="margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center;">
    <a href="/admin/roles" class="btn btn-sm btn-outline">&larr; Zurück</a>
    <div class="badge-list">
        <?php if ($role->isSystem): ?>
            <span class="badge" style="background: #e2e8f0; color: #1e293b;">Systemrolle</span>
        <?php else: ?>
            <span class="badge" style="background: #fef3c7; color: #92400e;">Eigene Rolle</span>
        <?php endif; ?>
        <span class="badge badge-permission">Basistyp: <?= e($role->baseRole->label()) ?></span>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Berechtigungen: <?= e($role->name) ?> <code style="font-size: 0.85rem; font-weight: normal;">(<?= e($role->slug) ?>)</code></h2>
    </div>

    <?php if ($role->slug === 'admin'): ?>
        <div class="alert alert-info" style="margin-bottom: 1.25rem;">
            Geschützte Berechtigungen für Administratoren (<code>user.manage</code>, <code>role.manage</code>, <code>system.settings</code>) können nicht entfernt werden.
        </div>
    <?php endif; ?>

    <?php if (!$canManageRoles): ?>
        <div class="alert alert-info" style="margin-bottom: 1.25rem;">
            Leseansicht: Keine Bearbeitungsrechte.
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/roles/<?= e($role->id) ?>/permissions" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <?php foreach ($groupedPermissions as $module => $permissions): ?>
            <div class="permission-module-card" style="border: 1px solid var(--border-color); border-radius: var(--radius); padding: 1.25rem; margin-bottom: 1.25rem; background: #fafafa;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.85rem; padding-bottom: 0.5rem; border-bottom: 1px solid #e2e8f0;">
                    <h3 style="margin: 0; font-size: 1rem; color: #1e293b;">
                        <?= e($moduleLabels[$module] ?? ucfirst($module)) ?>
                    </h3>
                    <?php if ($canManageRoles): ?>
                        <div style="display: flex; gap: 0.5rem;">
                            <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleModuleCheckboxes('<?= e($module) ?>', true)">Alle auswählen</button>
                            <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleModuleCheckboxes('<?= e($module) ?>', false)">Alle abwählen</button>
                        </div>
                    <?php endif; ?>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 0.75rem;">
                    <?php foreach ($permissions as $perm): ?>
                        <?php
                        $isChecked = in_array($perm->slug, $rolePermissions, true);
                        $isCoreLocked = ($role->slug === 'admin' && in_array($perm->slug, $coreAdminPermissions, true));
                        $isDualControl = in_array($perm->slug, $dualControlPerms, true);
                        $pendingGrant = $pendingByPerm[$perm->slug] ?? null;
                        ?>
                        <label style="display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.65rem 0.75rem; background: #ffffff; border: 1px solid <?= $pendingGrant !== null ? '#f59e0b' : '#e2e8f0' ?>; border-radius: 6px; cursor: <?= ($canManageRoles && !$isCoreLocked) ? 'pointer' : 'default' ?>;">
                            <?php if ($isCoreLocked): ?>
                                <input type="hidden" name="permissions[]" value="<?= e($perm->slug) ?>">
                                <input type="checkbox" checked disabled style="margin-top: 0.25rem;">
                            <?php else: ?>
                                <input type="checkbox" name="permissions[]" value="<?= e($perm->slug) ?>" class="perm-check-<?= e($module) ?>" <?= ($isChecked || $pendingGrant !== null) ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?> style="margin-top: 0.25rem;">
                            <?php endif; ?>

                            <div style="flex: 1;">
                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; flex-wrap: wrap;">
                                    <strong style="font-size: 0.88rem;"><?= e($perm->slug) ?></strong>
                                    <div style="display: flex; gap: 4px; align-items: center;">
                                        <?php if ($isCoreLocked): ?>
                                            <span class="badge" style="font-size: 0.65rem; background: #fef3c7; color: #92400e;">Fixiert</span>
                                        <?php endif; ?>
                                        <?php if ($isDualControl): ?>
                                            <span class="badge" style="font-size: 0.65rem; background: #e0e7ff; color: #3730a3;" title="Erfordert Vier-Augen-Freigabe">4-Augen</span>
                                        <?php endif; ?>
                                        <?php if ($isChecked && $isDualControl): ?>
                                            <span class="badge" style="font-size: 0.65rem; background: #d1fae5; color: #065f46;">Aktiv</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-muted" style="font-size: 0.8rem; margin-top: 2px;">
                                    <?= e($perm->description) ?>
                                </div>
                                <?php if ($pendingGrant !== null): ?>
                                    <div style="margin-top: 6px; padding: 6px 8px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 4px; font-size: 0.78rem;">
                                        <strong>Ausstehende 4-Augen-Freigabe:</strong> Beantragt von <?= e($pendingGrant->requesterName ?? ('Benutzer #' . $pendingGrant->requestedByUserId)) ?> am <?= e(\App\Core\View::formatLocal($pendingGrant->createdAt, 'd.m.Y H:i')) ?>
                                        <?php if ($pendingGrant->requestedByUserId === \App\Core\Session::userId()): ?>
                                            <div class="text-muted" style="margin-top: 2px;">(Wartet auf Zweitprüfung durch einen anderen Administrator)</div>
                                        <?php elseif ($canManageRoles): ?>
                                            <div style="margin-top: 4px;">
                                                <a href="/admin/roles" class="btn btn-sm btn-primary" style="font-size: 0.72rem; padding: 2px 6px;">Zur Freigabe in Rollenübersicht</a>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if ($canManageRoles): ?>
            <div style="display: flex; justify-content: flex-end; gap: 1rem; align-items: center; margin-top: 1rem;">
                <a href="/admin/roles" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Berechtigungen speichern</button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
function toggleModuleCheckboxes(moduleName, checkState) {
    const checkboxes = document.querySelectorAll('.perm-check-' + moduleName);
    checkboxes.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checkState;
        }
    });
}
</script>
