<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\RoutingRule> $routingRules
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\User> $agents
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 */
$canEditSettings = \App\Core\Session::hasPermission('system.settings');
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="card mb-lg" data-admin-service-routing="routing-rules">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= (int) count($routingRules) ?> Regeln</span>
        <?php if ($canEditSettings): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btn-create-rule">
                <?= svg_icon('plus') ?> Neue Routing-Regel
            </button>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <?php if ($routingRules === []): ?>
            <div class="adm-rt-empty">
                Keine aktiven Routing-Regeln definiert. Klicke oben auf <strong>Neue Routing-Regel</strong>, um eine Regel anzulegen.
            </div>
        <?php else: ?>
            <div class="adm-rt-rule-list">
                <?php foreach ($routingRules as $rule): ?>
                    <?php
                    $ruleJson = json_encode([
                        'id'                       => $rule->id,
                        'name'                     => $rule->name,
                        'match_category'           => $rule->matchCategory,
                        'match_catalog_slug'       => $rule->matchCatalogSlug,
                        'target_service_center_id' => $rule->targetServiceCenterId,
                        'target_agent_id'          => $rule->targetAgentId,
                        'subtask_templates'        => $rule->subtaskTemplates,
                        'priority_order'           => $rule->priorityOrder,
                        'is_active'                => $rule->isActive,
                    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                    ?>
                    <div class="adm-rt-rule-card <?= !$rule->isActive ? 'adm-rt-rule-inactive' : '' ?>">
                        <div class="flex-between">
                            <div class="adm-rt-rule-title-group">
                                <strong class="adm-rt-rule-name"><?= e($rule->name) ?></strong>
                                <?php if (!$rule->isActive): ?>
                                    <span class="badge badge-warning">Inaktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php endif; ?>
                            </div>
                            <span class="badge badge-info">Rang #<?= (int) $rule->priorityOrder ?></span>
                        </div>

                        <div class="adm-rt-criteria text-muted">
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
                            <div class="adm-rt-subtasks-preview">
                                <span class="adm-rt-subtasks-label">Automatisch generierte Teilaufgaben:</span>
                                <ul class="adm-rt-subtasks-ul">
                                    <?php foreach ($rule->subtaskTemplates as $tpl): ?>
                                        <li>
                                            <?= e((string) ($tpl['title'] ?? '')) ?>
                                            <?php if (!empty($tpl['assigned_group'])): ?>
                                                <span class="text-muted">(Gruppe: <?= e((string) $tpl['assigned_group']) ?>)</span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if ($canEditSettings): ?>
                            <div class="adm-rt-rule-actions flex-between">
                                <form method="post" action="/admin/routing/rules/toggle" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="rule_id" value="<?= (int) $rule->id ?>">
                                    <input type="hidden" name="is_active" value="<?= $rule->isActive ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-outline btn-xs">
                                        <?= $rule->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                    </button>
                                </form>

                                <div class="action-group">
                                    <button type="button" class="btn btn-outline btn-xs btn-edit-rule"
                                            data-rule="<?= e((string) $ruleJson) ?>">
                                        <?= svg_icon('edit') ?> Bearbeiten
                                    </button>

                                    <form method="post" action="/admin/routing/rules/delete" class="inline-form"
                                          data-confirm="Möchtest du die Routing-Regel „<?= e($rule->name) ?>“ wirklich löschen?"
                                          data-confirm-title="Routing-Regel löschen">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="rule_id" value="<?= (int) $rule->id ?>">
                                        <button type="submit" class="btn btn-outline btn-xs text-danger">
                                            <?= svg_icon('trash') ?> Löschen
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
    <div id="modal-routing-rule" class="adm-rt-modal-overlay d-none" data-rt-modal-overlay>
        <div class="adm-rt-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modal-rule-heading">
            <div class="adm-rt-modal-header flex-between">
                <h3 id="modal-rule-heading">Routing-Regel</h3>
                <button type="button" class="btn btn-sm btn-ghost" data-rt-modal-close="modal-routing-rule" aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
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
                    <label class="radio-inline-label">
                        <input type="checkbox" id="rule-active" name="is_active" value="1" checked>
                        <span>Regel sofort aktiv schalten</span>
                    </label>
                </div>

                <div class="adm-rt-fieldset">
                    <h3 class="adm-rt-fieldset-title">Bedingungen (Filterkriterien)</h3>
                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="rule-match-category">Ticket-Kategorie (optional)</label>
                            <input type="text" id="rule-match-category" name="match_category" class="form-control" placeholder="z. B. hardware, network, software">
                        </div>
                        <div class="form-group mb-0">
                            <label for="rule-match-catalog">Katalog-Vorlage (optional)</label>
                            <select id="rule-match-catalog" name="match_catalog_slug" class="form-control" data-searchable="true">
                                <option value="">– Keine Einschränkung –</option>
                                <?php foreach ($catalogItems as $ci): ?>
                                    <option value="<?= e($ci->slug) ?>"><?= e($ci->name) ?> (<?= e($ci->slug) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="adm-rt-fieldset">
                    <h3 class="adm-rt-fieldset-title">Ziel-Zuweisung</h3>
                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="rule-target-center">Service-Center zuweisen (optional)</label>
                            <select id="rule-target-center" name="target_service_center_id" class="form-control" data-searchable="true">
                                <option value="">– Keine Änderung –</option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label for="rule-target-agent">Bearbeiter zuweisen (optional)</label>
                            <select id="rule-target-agent" name="target_agent_id" class="form-control" data-searchable="true">
                                <option value="">– Keine Änderung –</option>
                                <?php foreach ($agents as $agent): ?>
                                    <option value="<?= (int) $agent->id ?>"><?= e($agent->fullName()) ?> (<?= e($agent->email) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="adm-rt-fieldset">
                    <div class="adm-rt-fieldset-header flex-between">
                        <h3 class="adm-rt-fieldset-title">Parallele Teilaufgaben generieren</h3>
                        <button type="button" id="btn-add-subtask-row" class="btn btn-outline btn-xs">
                            <?= svg_icon('plus') ?> Teilaufgabe hinzufügen
                        </button>
                    </div>
                    <div id="subtask-templates-list" class="adm-rt-subtask-list"></div>
                </div>

                <div class="adm-rt-modal-footer flex-between">
                    <button type="button" class="btn btn-outline" data-rt-modal-close="modal-routing-rule">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Regel speichern</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
