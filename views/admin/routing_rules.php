<?php
/**
 * @var list<\App\Models\RoutingRule> $routingRules
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\User> $agents
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 */
$canEditSettings = \App\Core\Session::hasPermission('system.settings');
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Ticket-Routing &amp; Dispatching-Regeln (<?= count($routingRules) ?>)</h2>
            <p class="text-muted" style="margin: 0.2rem 0 0 0; font-size: 0.85rem;">
                Ereignisgesteuertes Ticket-Routing an Service-Center/Agenten und globale Teilaufgaben (Sub-Tasks) bei Ticketerstellung.
            </p>
        </div>
        <?php if ($canEditSettings): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btn-create-rule">
                + Neue Routing-Regel
            </button>
        <?php endif; ?>
    </div>

    <div class="form-stack" style="padding: 1.25rem;">
        <?php if ($routingRules === []): ?>
            <div class="text-center text-muted" style="padding: 3rem 1rem; background: var(--bg-body, #f8fafc); border-radius: 6px; border: 1px dashed var(--border-color, #cbd5e1);">
                Keine aktiven Routing-Regeln definiert. Klicken Sie oben auf <strong>„+ Neue Routing-Regel“</strong>, um Regeln anzulegen.
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                <?php foreach ($routingRules as $rule): ?>
                    <div class="card" style="border: 1px solid var(--border-color, #e2e8f0); border-radius: 6px; padding: 1rem; background: var(--bg-surface, #fff); <?= !$rule->isActive ? 'opacity:0.65;' : '' ?>">
                        <div class="flex-between">
                            <div>
                                <strong style="font-size: 1.05rem;"><?= e($rule->name) ?></strong>
                                <?php if (!$rule->isActive): ?>
                                    <span class="badge badge-warning" style="font-size:0.75rem; margin-left:0.35rem;">Inaktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-success" style="font-size:0.75rem; margin-left:0.35rem;">Aktiv</span>
                                <?php endif; ?>
                            </div>
                            <span class="badge badge-permission" style="font-size: 0.8rem;">Rang #<?= e($rule->priorityOrder) ?></span>
                        </div>

                        <div class="text-muted" style="font-size:0.85rem; margin-top:0.4rem; display: flex; flex-wrap: wrap; gap: 0.75rem;">
                            <?php if ($rule->matchCategory !== null): ?>
                                <span>Kategorie: <code><?= e($rule->matchCategory) ?></code></span>
                            <?php endif; ?>
                            <?php if ($rule->matchCatalogSlug !== null): ?>
                                <span>Vorlage/Katalog: <code><?= e($rule->matchCatalogSlug) ?></code></span>
                            <?php endif; ?>
                            <?php if ($rule->targetServiceCenterName !== null): ?>
                                <span>Service-Center: <strong><?= e($rule->targetServiceCenterName) ?></strong></span>
                            <?php endif; ?>
                            <?php if ($rule->targetAgentName !== null): ?>
                                <span>Bearbeiter: <strong><?= e($rule->targetAgentName) ?></strong></span>
                            <?php endif; ?>
                        </div>

                        <?php if ($rule->subtaskTemplates !== []): ?>
                            <div style="margin-top:0.6rem; padding-top:0.6rem; border-top:1px dashed var(--border-color, #e2e8f0);">
                                <span style="font-size:0.75rem; font-weight:600; text-transform:uppercase; color:var(--text-muted);">Automatisch generierte Teilaufgaben:</span>
                                <ul style="margin:0.25rem 0 0 1.25rem; padding:0; font-size:0.85rem;">
                                    <?php foreach ($rule->subtaskTemplates as $tpl): ?>
                                        <li>
                                            <?= e($tpl['title'] ?? '') ?>
                                            <?php if (!empty($tpl['assigned_group'])): ?>
                                                <span class="text-muted">(Gruppe: <?= e((string) $tpl['assigned_group']) ?>)</span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if ($canEditSettings): ?>
                            <div class="flex-between" style="margin-top:0.75rem; padding-top:0.65rem; border-top:1px solid var(--border-color, #e2e8f0);">
                                <form method="post" action="/admin/routing/rules/toggle" style="margin:0;">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="rule_id" value="<?= e($rule->id) ?>">
                                    <input type="hidden" name="is_active" value="<?= $rule->isActive ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.8rem; padding:0.25rem 0.6rem;">
                                        <?= $rule->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                    </button>
                                </form>

                                <div style="display:flex; gap:0.5rem;">
                                    <button type="button" class="btn btn-outline btn-sm btn-edit-rule"
                                        data-rule='<?= json_encode([
                                            'id'                       => $rule->id,
                                            'name'                     => $rule->name,
                                            'match_category'           => $rule->matchCategory,
                                            'match_catalog_slug'       => $rule->matchCatalogSlug,
                                            'target_service_center_id' => $rule->targetServiceCenterId,
                                            'target_agent_id'          => $rule->targetAgentId,
                                            'subtask_templates'        => $rule->subtaskTemplates,
                                            'priority_order'           => $rule->priorityOrder,
                                            'is_active'                => $rule->isActive,
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>'
                                        style="font-size:0.8rem; padding:0.25rem 0.6rem;">
                                        Bearbeiten
                                    </button>

                                    <form method="post" action="/admin/routing/rules/delete" data-confirm="Routing-Regel '<?= e(addslashes($rule->name)) ?>' wirklich löschen?" data-confirm-title="Routing-Regel löschen" style="margin:0;">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="rule_id" value="<?= e($rule->id) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm text-danger" style="font-size:0.8rem; padding:0.25rem 0.6rem;">
                                            Löschen
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Routing-Regel anlegen / bearbeiten -->
<?php if ($canEditSettings): ?>
<div id="modal-routing-rule" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:700px; margin:40px auto; background:var(--bg-surface, #fff); padding:24px; border-radius:8px; border:1px solid var(--border-color, #e2e8f0);">
        <div class="flex-between" style="margin-bottom: 1.25rem; border-bottom:1px solid var(--border-color, #e2e8f0); padding-bottom:0.75rem;">
            <h3 id="modal-rule-heading" style="margin: 0; font-size: 1.15rem;">Routing-Regel</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-routing-rule').style.display='none'">&times;</button>
        </div>

        <form id="form-routing-rule" method="post" action="/admin/routing/rules" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" id="edit-rule-id" name="rule_id" value="">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="rule-name">Regelname *</label>
                    <input type="text" id="rule-name" name="name" class="form-control" placeholder="z. B. Netzwerk-Störungen Weiterleitung" required>
                </div>
                <div class="form-group">
                    <label for="rule-priority">Ausführungs-Rang (niedrig = zuerst) *</label>
                    <input type="number" id="rule-priority" name="priority_order" min="1" max="999" value="10" class="form-control" required>
                </div>
            </div>

            <div class="form-group">
                <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                    <input type="checkbox" id="rule-active" name="is_active" value="1" checked>
                    <strong>Regel sofort aktiv schalten</strong>
                </label>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <h4 style="margin:0 0 0.75rem 0; font-size:0.95rem;">Bedingungen (Filterkriterien)</h4>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="rule-match-category">Ticket-Kategorie (optional)</label>
                        <input type="text" id="rule-match-category" name="match_category" class="form-control" placeholder="z. B. hardware, network, software">
                    </div>
                    <div class="form-group">
                        <label for="rule-match-catalog">Service-Katalog-Vorlage (optional)</label>
                        <select id="rule-match-catalog" name="match_catalog_slug" class="form-control" data-searchable="true">
                            <option value="">-- Keine Einschränkung --</option>
                            <?php foreach ($catalogItems as $ci): ?>
                                <option value="<?= e($ci->slug) ?>"><?= e($ci->name) ?> (<?= e($ci->slug) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <h4 style="margin:0 0 0.75rem 0; font-size:0.95rem;">Ziel-Zuweisung</h4>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="rule-target-center">Service-Center zuweisen (optional)</label>
                        <select id="rule-target-center" name="target_service_center_id" class="form-control" data-searchable="true">
                            <option value="">-- Keine Änderung --</option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="rule-target-agent">Bearbeiter / Agent zuweisen (optional)</label>
                        <select id="rule-target-agent" name="target_agent_id" class="form-control" data-searchable="true">
                            <option value="">-- Keine Änderung --</option>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= e($agent->id) ?>"><?= e($agent->fullName()) ?> (<?= e($agent->email) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <div class="flex-between" style="margin-bottom:0.75rem;">
                    <h4 style="margin:0; font-size:0.95rem;">Parallele Teilaufgaben (Sub-Tasks) generieren</h4>
                    <button type="button" id="btn-add-subtask-row" class="btn btn-outline btn-sm" style="font-size:0.75rem;">
                        + Teilaufgabe hinzufügen
                    </button>
                </div>
                <div id="subtask-templates-list">
                    <!-- Dynamische Zeilen via JS -->
                </div>
            </div>

            <div class="flex-between" style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-color, #e2e8f0);">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-routing-rule').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Regel speichern</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalRule = document.getElementById('modal-routing-rule');
    const formRule = document.getElementById('form-routing-rule');
    const subtaskContainer = document.getElementById('subtask-templates-list');

    const addSubtaskRow = (title = '', group = '1st-Level Support') => {
        const row = document.createElement('div');
        row.style.cssText = 'display:flex; gap:0.5rem; margin-bottom:0.5rem; align-items:center;';
        row.innerHTML = `
            <input type="text" name="subtask_title[]" value="${escapeHtml(title)}" class="form-control" placeholder="Titel der Teilaufgabe" required style="flex:2;">
            <input type="text" name="subtask_group[]" value="${escapeHtml(group)}" class="form-control" placeholder="Gruppe (z.B. IT-Support)" style="flex:1;">
            <button type="button" class="btn btn-outline btn-sm text-danger btn-remove-subtask" style="padding:0.25rem 0.5rem;" title="Entfernen">&times;</button>
        `;
        row.querySelector('.btn-remove-subtask').addEventListener('click', () => row.remove());
        subtaskContainer.appendChild(row);
    };

    const escapeHtml = (str) => {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    };

    document.getElementById('btn-add-subtask-row').addEventListener('click', () => addSubtaskRow('', '1st-Level Support'));

    document.getElementById('btn-create-rule').addEventListener('click', function () {
        document.getElementById('modal-rule-heading').textContent = 'Neue Routing-Regel anlegen';
        formRule.action = '/admin/routing/rules';
        document.getElementById('edit-rule-id').value = '';
        document.getElementById('rule-name').value = '';
        document.getElementById('rule-priority').value = '10';
        document.getElementById('rule-active').checked = true;
        document.getElementById('rule-match-category').value = '';
        document.getElementById('rule-match-catalog').value = '';
        document.getElementById('rule-target-center').value = '';
        document.getElementById('rule-target-agent').value = '';
        subtaskContainer.innerHTML = '';
        modalRule.style.display = 'block';
    });

    document.querySelectorAll('.btn-edit-rule').forEach(btn => {
        btn.addEventListener('click', function () {
            const data = JSON.parse(this.dataset.rule);
            document.getElementById('modal-rule-heading').textContent = 'Routing-Regel bearbeiten: ' + data.name;
            formRule.action = '/admin/routing/rules/update';
            document.getElementById('edit-rule-id').value = data.id;
            document.getElementById('rule-name').value = data.name || '';
            document.getElementById('rule-priority').value = data.priority_order || 10;
            document.getElementById('rule-active').checked = !!data.is_active;
            document.getElementById('rule-match-category').value = data.match_category || '';
            document.getElementById('rule-match-catalog').value = data.match_catalog_slug || '';
            document.getElementById('rule-target-center').value = data.target_service_center_id || '';
            document.getElementById('rule-target-agent').value = data.target_agent_id || '';

            subtaskContainer.innerHTML = '';
            if (Array.isArray(data.subtask_templates) && data.subtask_templates.length > 0) {
                data.subtask_templates.forEach(tpl => addSubtaskRow(tpl.title, tpl.assigned_group));
            }

            modalRule.style.display = 'block';
        });
    });

    window.addEventListener('click', function (e) {
        if (e.target === modalRule) modalRule.style.display = 'none';
    });
});
</script>
<?php endif; ?>
