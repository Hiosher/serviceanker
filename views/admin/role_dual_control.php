<?php
/**
 * @var array<string, list<\App\Models\Permission>> $groupedPermissions
 * @var list<string> $dualControlSlugs
 */
$canManageRoles = \App\Core\Session::hasPermission('role.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';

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
<div style="margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
    <a href="/admin/roles" class="btn btn-sm btn-outline">&larr; Zurück zu Rollen</a>
    <div class="badge-list">
        <span class="badge badge-revisor" id="total-dual-control-badge" style="font-size: 0.82rem;">
            <?= svg_icon('shield', ['style' => 'width:14px;height:14px;vertical-align:-2px;']) ?>
            <span id="total-dc-count"><?= $totalDualControlCount ?></span> von <?= $totalPermissionsCount ?> Berechtigungen 4AP-geschützt
        </span>
    </div>
</div>

<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2>Vier-Augen-Prinzip (Dual Control) Konfiguration</h2>
            <div class="text-muted small" style="margin-top: 4px;">
                Aktivieren Sie das 4-Augen-Prinzip für sensible Berechtigungen. Die Vergabe an Rollen sowie die Zuweisung von Benutzern zu Rollen mit 4AP-Rechten erfordert zwingend eine Zweitfreigabe.
            </div>
        </div>
        <span class="badge" style="background: #fef3c7; color: #92400e;">Privileged Access Management</span>
    </div>

    <?php if (!$canManageRoles): ?>
        <div class="alert alert-info" style="margin-bottom: 1.25rem;">
            Leseansicht: Keine Bearbeitungsrechte für Rollen und 4-Augen-Konfiguration.
        </div>
    <?php endif; ?>

    <form method="post" action="/admin/roles/dual-control" class="form-stack">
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
                    <input type="text" id="dc-search-input" class="form-control form-control-sm" placeholder="Berechtigungen filtern..." style="padding-left: 2rem; font-size: 0.85rem; height: 32px;">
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
                if ($p->requiresDualControl || in_array($p->slug, $dualControlSlugs, true)) {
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
                        <span class="badge" id="badge-count-<?= e($module) ?>" style="font-size: 0.72rem; font-weight: normal; <?= $activeInModule > 0 ? 'background: #e0e7ff; color: #3730a3;' : 'background: #f1f5f9; color: #64748b;' ?>">
                            <span id="active-count-<?= e($module) ?>"><?= $activeInModule ?></span> / <?= $totalInModule ?> mit 4AP
                        </span>
                    </div>
                    <div class="card-summary-right" onclick="event.stopPropagation();">
                        <?php if ($canManageRoles): ?>
                            <div style="display: flex; gap: 0.5rem;">
                                <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleDcCheckboxes('<?= e($module) ?>', true)">Alle 4AP</button>
                                <button type="button" class="btn btn-sm btn-outline" style="font-size: 0.75rem; padding: 0.2rem 0.5rem;" onclick="toggleDcCheckboxes('<?= e($module) ?>', false)">Keine 4AP</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </summary>

                <div class="card-collapsible-content" style="background: var(--bg-subtle, #f8fafc);">
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 0.75rem;">
                        <?php foreach ($permissions as $perm): ?>
                            <?php
                            $isDc = $perm->requiresDualControl || in_array($perm->slug, $dualControlSlugs, true);
                            ?>
                            <label class="permission-item-label" style="display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.65rem 0.75rem; background: #ffffff; border: 1px solid <?= $isDc ? '#6366f1' : '#e2e8f0' ?>; border-radius: 6px; cursor: <?= $canManageRoles ? 'pointer' : 'default' ?>;">
                                <input type="checkbox" name="dual_control_slugs[]" value="<?= e($perm->slug) ?>" class="dc-check-<?= e($module) ?> dc-check-item" <?= $isDc ? 'checked' : '' ?> <?= !$canManageRoles ? 'disabled' : '' ?> style="margin-top: 0.25rem;">

                                <div style="flex: 1;">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; flex-wrap: wrap;">
                                        <strong style="font-size: 0.88rem;" class="permission-slug"><?= e($perm->slug) ?></strong>
                                        <div style="display: flex; gap: 4px; align-items: center;">
                                            <span class="badge dc-indicator-<?= e($perm->slug) ?>" style="font-size: 0.65rem; <?= $isDc ? 'background: #e0e7ff; color: #3730a3;' : 'display: none;' ?>">4-Augen</span>
                                        </div>
                                    </div>
                                    <div class="text-muted permission-desc" style="font-size: 0.8rem; margin-top: 2px;">
                                        <?= e($perm->description) ?>
                                    </div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </details>
        <?php endforeach; ?>

        <?php if ($canManageRoles): ?>
            <div style="display: flex; justify-content: flex-end; gap: 1rem; align-items: center; margin-top: 1.5rem;">
                <a href="/admin/roles" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary"><?= svg_icon('shield') ?> 4-Augen-Konfiguration speichern</button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
const DC_STORAGE_KEY = 'serviceanker_dual_control_modules_state';
let isDcFiltering = false;

function updateDcModuleCount(moduleName) {
    const checkboxes = document.querySelectorAll('.dc-check-' + moduleName);
    let count = 0;
    checkboxes.forEach(cb => {
        if (cb.checked) {
            count++;
        }
    });

    const counterEl = document.getElementById('active-count-' + moduleName);
    if (counterEl) {
        counterEl.textContent = count;
    }
    const badgeEl = document.getElementById('badge-count-' + moduleName);
    if (badgeEl) {
        if (count > 0) {
            badgeEl.style.background = '#e0e7ff';
            badgeEl.style.color = '#3730a3';
        } else {
            badgeEl.style.background = '#f1f5f9';
            badgeEl.style.color = '#64748b';
        }
    }

    updateOverallDcCount();
}

function updateOverallDcCount() {
    let overall = 0;
    document.querySelectorAll('.dc-check-item').forEach(cb => {
        if (cb.checked) overall++;
    });
    const totalEl = document.getElementById('total-dc-count');
    if (totalEl) totalEl.textContent = overall;
}

function toggleDcCheckboxes(moduleName, checkState) {
    const checkboxes = document.querySelectorAll('.dc-check-' + moduleName);
    checkboxes.forEach(cb => {
        if (!cb.disabled) {
            cb.checked = checkState;
            const parentLabel = cb.closest('label');
            if (parentLabel) {
                parentLabel.style.borderColor = checkState ? '#6366f1' : '#e2e8f0';
            }
            const indicator = parentLabel ? parentLabel.querySelector('.dc-indicator-' + cb.value.replace('.', '\\.')) : null;
            if (indicator) {
                indicator.style.display = checkState ? 'inline-block' : 'none';
            }
        }
    });
    updateDcModuleCount(moduleName);
}

function saveDcModulesState() {
    if (isDcFiltering) return;
    try {
        const state = {};
        document.querySelectorAll('details.permission-module-card').forEach(d => {
            const mod = d.getAttribute('data-module');
            if (mod) {
                state[mod] = d.open;
            }
        });
        localStorage.setItem(DC_STORAGE_KEY, JSON.stringify(state));
    } catch (e) {
        // Ignore
    }
}

function restoreDcModulesState() {
    try {
        const raw = localStorage.getItem(DC_STORAGE_KEY);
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
        // Ignore
    }
}

function initDcPage() {
    restoreDcModulesState();

    document.querySelectorAll('details.permission-module-card').forEach(d => {
        d.addEventListener('toggle', saveDcModulesState);
    });

    const btnExpandAll = document.getElementById('btn-expand-all');
    if (btnExpandAll) {
        btnExpandAll.addEventListener('click', function() {
            document.querySelectorAll('details.permission-module-card').forEach(d => {
                d.open = true;
            });
            saveDcModulesState();
        });
    }

    const btnCollapseAll = document.getElementById('btn-collapse-all');
    if (btnCollapseAll) {
        btnCollapseAll.addEventListener('click', function() {
            document.querySelectorAll('details.permission-module-card').forEach(d => {
                d.open = false;
            });
            saveDcModulesState();
        });
    }

    document.addEventListener('change', function(e) {
        if (e.target && e.target.classList && e.target.classList.contains('dc-check-item')) {
            const parentLabel = e.target.closest('label');
            if (parentLabel) {
                parentLabel.style.borderColor = e.target.checked ? '#6366f1' : '#e2e8f0';
                const indicator = parentLabel.querySelector('.badge');
                if (indicator) {
                    indicator.style.display = e.target.checked ? 'inline-block' : 'none';
                }
            }

            for (const cls of e.target.classList) {
                if (cls.startsWith('dc-check-') && cls !== 'dc-check-item') {
                    const mod = cls.replace('dc-check-', '');
                    updateDcModuleCount(mod);
                    break;
                }
            }
        }
    });

    // Search filter
    const searchInput = document.getElementById('dc-search-input');
    const clearBtn = document.getElementById('btn-clear-search');

    function applyDcFilter() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        isDcFiltering = q !== '';
        if (clearBtn) {
            clearBtn.style.display = isDcFiltering ? 'inline-flex' : 'none';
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
                if (matches) hasMatch = true;
            });

            if (q !== '') {
                mod.style.display = hasMatch ? 'block' : 'none';
                if (hasMatch) mod.open = true;
            } else {
                mod.style.display = 'block';
            }
        });

        if (!isDcFiltering) {
            restoreDcModulesState();
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyDcFilter);
    }
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            if (searchInput) {
                searchInput.value = '';
                applyDcFilter();
                searchInput.focus();
            }
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initDcPage);
} else {
    initDcPage();
}
</script>

