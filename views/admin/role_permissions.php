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
$dualControlPerms = $dualControlSlugs ?? \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS;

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

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.75rem; background: var(--bg-surface, #ffffff); padding: 0.75rem 1rem; border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--radius, 6px);">
            <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                <span style="font-size: 0.85rem; font-weight: 600; color: var(--text-muted, #64748b);">Bereiche:</span>
                <button type="button" class="btn btn-sm btn-outline" id="btn-expand-all">
                    <?= svg_icon('chevron-down', ['style' => 'width:14px;height:14px;margin-right:4px;vertical-align:-2px;']) ?> Alle aufklappen
                </button>
                <button type="button" class="btn btn-sm btn-outline" id="btn-collapse-all">
                    <?= svg_icon('chevron-right', ['style' => 'width:14px;height:14px;margin-right:4px;vertical-align:-2px;']) ?> Alle einklappen
                </button>
            </div>
            <div style="display: flex; align-items: center; gap: 0.5rem;">
                <div style="position: relative; min-width: 260px;">
                    <input type="text" id="perm-search-input" class="form-control form-control-sm" placeholder="Berechtigungen filtern..." style="padding-left: 2rem; font-size: 0.85rem; height: 32px;">
                    <span style="position: absolute; left: 0.65rem; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; display: flex; align-items: center;">
                        <?= svg_icon('search', ['style' => 'width:14px;height:14px;']) ?>
                    </span>
                </div>
                <button type="button" class="btn btn-sm btn-ghost" id="btn-clear-search" style="display: none; padding: 0.2rem 0.5rem; font-size: 0.8rem;" title="Filter zurücksetzen">
                    <?= svg_icon('x', ['style' => 'width:14px;height:14px;']) ?>
                </button>
            </div>
        </div>

        <?php foreach ($groupedPermissions as $module => $permissions): ?>
            <?php
            $totalInModule = count($permissions);
            $activeInModule = 0;
            foreach ($permissions as $p) {
                if (in_array($p->slug, $rolePermissions, true) || isset($pendingByPerm[$p->slug])) {
                    $activeInModule++;
                }
            }
            ?>
            <details class="card card-collapsible permission-module-card mb-md" data-module="<?= e($module) ?>" style="margin-bottom: 1rem;" open>
                <summary class="card-header cursor-pointer flex-between">
                    <div class="card-summary-left">
                        <span class="collapse-chevron"><?= svg_icon('chevron-right', ['style' => 'width:16px;height:16px;']) ?></span>
                        <h3 style="margin: 0; font-size: 0.95rem; font-weight: 600; color: #1e293b; display: inline-block;">
                            <?= e($moduleLabels[$module] ?? ucfirst($module)) ?>
                        </h3>
                        <span class="badge" id="badge-count-<?= e($module) ?>" style="font-size: 0.72rem; font-weight: normal; <?= $activeInModule > 0 ? 'background: #e0f2fe; color: #0369a1;' : 'background: #f1f5f9; color: #64748b;' ?>">
                            <span id="active-count-<?= e($module) ?>"><?= $activeInModule ?></span> / <?= $totalInModule ?> aktiv
                        </span>
                    </div>
                    <div class="card-summary-right" onclick="event.stopPropagation();">
                        <?php if ($canManageRoles): ?>
                            <div style="display: flex; gap: 0.5rem;">
                                <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleModuleCheckboxes('<?= e($module) ?>', true)">Alle auswählen</button>
                                <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleModuleCheckboxes('<?= e($module) ?>', false)">Alle abwählen</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </summary>

                <div class="card-collapsible-content" style="background: var(--bg-subtle, #f8fafc);">
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 0.75rem;">
                        <?php foreach ($permissions as $perm): ?>
                            <?php
                            $isChecked = in_array($perm->slug, $rolePermissions, true);
                            $isCoreLocked = ($role->slug === 'admin' && in_array($perm->slug, $coreAdminPermissions, true));
                            $isDualControl = $perm->requiresDualControl || in_array($perm->slug, $dualControlPerms, true);
                            $pendingGrant = $pendingByPerm[$perm->slug] ?? null;
                            ?>
                            <label class="permission-item-label" style="display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.65rem 0.75rem; background: #ffffff; border: 1px solid <?= $pendingGrant !== null ? '#f59e0b' : '#e2e8f0' ?>; border-radius: 6px; cursor: <?= ($canManageRoles && !$isCoreLocked) ? 'pointer' : 'default' ?>;">
                                <?php if ($isCoreLocked): ?>
                                    <input type="hidden" name="permissions[]" value="<?= e($perm->slug) ?>" class="perm-locked-<?= e($module) ?>">
                                    <input type="checkbox" checked disabled style="margin-top: 0.25rem;">
                                <?php else: ?>
                                    <input type="checkbox" name="permissions[]" value="<?= e($perm->slug) ?>" class="perm-check-<?= e($module) ?>" <?= ($isChecked || $pendingGrant !== null) ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?> style="margin-top: 0.25rem;">
                                <?php endif; ?>

                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; flex-wrap: wrap;">
                                        <strong style="font-size: 0.88rem;" class="permission-slug"><?= e($perm->slug) ?></strong>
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
                                    <div class="text-muted permission-desc" style="font-size: 0.8rem; margin-top: 2px;">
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
            </details>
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
const MODULES_STORAGE_KEY = 'serviceanker_roles_perm_modules_state';
let isFiltering = false;

function updateModuleCount(moduleName) {
    const checkboxes = document.querySelectorAll('.perm-check-' + moduleName);
    let count = 0;
    checkboxes.forEach(cb => {
        if (cb.checked) {
            count++;
        }
    });
    const lockedInputs = document.querySelectorAll('.perm-locked-' + moduleName);
    count += lockedInputs.length;

    const counterEl = document.getElementById('active-count-' + moduleName);
    if (counterEl) {
        counterEl.textContent = count;
    }
    const badgeEl = document.getElementById('badge-count-' + moduleName);
    if (badgeEl) {
        if (count > 0) {
            badgeEl.style.background = '#e0f2fe';
            badgeEl.style.color = '#0369a1';
        } else {
            badgeEl.style.background = '#f1f5f9';
            badgeEl.style.color = '#64748b';
        }
    }
}

function toggleModuleCheckboxes(moduleName, checkState) {
    const checkboxes = document.querySelectorAll('.perm-check-' + moduleName);
    checkboxes.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checkState;
        }
    });
    updateModuleCount(moduleName);
}

function saveModulesState() {
    if (isFiltering) return;
    try {
        const state = {};
        document.querySelectorAll('details.permission-module-card').forEach(d => {
            const mod = d.getAttribute('data-module');
            if (mod) {
                state[mod] = d.open;
            }
        });
        localStorage.setItem(MODULES_STORAGE_KEY, JSON.stringify(state));
    } catch (e) {
        // Ignore storage errors
    }
}

function restoreModulesState() {
    try {
        const raw = localStorage.getItem(MODULES_STORAGE_KEY);
        if (!raw) return;
        const state = JSON.parse(raw);
        if (state && typeof state === 'object') {
            document.querySelectorAll('details.permission-module-card').forEach(d => {
                const mod = d.getAttribute('data-module');
                if (mod && state.hasOwnProperty(mod)) {
                    d.open = Boolean(state[mod]);
                }
            });
        }
    } catch (e) {
        // Ignore storage errors
    }
}

function initRolePermissions() {
    restoreModulesState();

    document.querySelectorAll('details.permission-module-card').forEach(d => {
        d.addEventListener('toggle', saveModulesState);
    });

    const btnExpandAll = document.getElementById('btn-expand-all');
    if (btnExpandAll) {
        btnExpandAll.addEventListener('click', function() {
            document.querySelectorAll('details.permission-module-card').forEach(d => {
                d.open = true;
            });
            saveModulesState();
        });
    }

    const btnCollapseAll = document.getElementById('btn-collapse-all');
    if (btnCollapseAll) {
        btnCollapseAll.addEventListener('click', function() {
            document.querySelectorAll('details.permission-module-card').forEach(d => {
                d.open = false;
            });
            saveModulesState();
        });
    }

    // Dynamic count update on manual checkbox toggling
    document.addEventListener('change', function(e) {
        if (e.target && e.target.classList) {
            for (const cls of e.target.classList) {
                if (cls.startsWith('perm-check-')) {
                    const mod = cls.replace('perm-check-', '');
                    updateModuleCount(mod);
                    break;
                }
            }
        }
    });

    // Permission search / filter
    const searchInput = document.getElementById('perm-search-input');
    const clearBtn = document.getElementById('btn-clear-search');

    function applyFilter() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        isFiltering = q !== '';
        if (clearBtn) {
            clearBtn.style.display = isFiltering ? 'inline-flex' : 'none';
        }

        const modules = document.querySelectorAll('details.permission-module-card');
        modules.forEach(mod => {
            const items = mod.querySelectorAll('.permission-item-label');
            let hasMatch = false;

            items.forEach(item => {
                const slug = (item.querySelector('.permission-slug')?.textContent || '').toLowerCase();
                const desc = (item.querySelector('.permission-desc')?.textContent || '').toLowerCase();
                const matches = q === '' || slug.includes(q) || desc.includes(q);

                item.style.display = matches ? 'flex' : 'none';
                if (matches) {
                    hasMatch = true;
                }
            });

            if (q !== '') {
                mod.style.display = hasMatch ? 'block' : 'none';
                if (hasMatch) {
                    mod.open = true;
                }
            } else {
                mod.style.display = 'block';
            }
        });

        if (!isFiltering) {
            restoreModulesState();
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            if (searchInput) {
                searchInput.value = '';
                applyFilter();
                searchInput.focus();
            }
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initRolePermissions);
} else {
    initRolePermissions();
}
</script>
