<?php
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiBaseline> $baselines
 * @var string $selectedStatus
 * @var list<\App\Models\ConfigurationItem> $services
 * @var int $openDriftsCount
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Soll-Konfigurationen (Baselines)</h2>
        <div class="action-group">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CMDB)</a>
            <a href="/cmdb/baselines" class="btn btn-secondary btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">
                Abweichungen (Drifts)
                <?php if ($openDriftsCount > 0): ?>
                    <span class="badge badge-danger"><?= (int) $openDriftsCount ?></span>
                <?php endif; ?>
            </a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Prüfregeln (Health)</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.baseline_manage') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-baseline">
                    <?= svg_icon('plus') ?> Neue Baseline einfrieren
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <form method="get" action="/cmdb/baselines" class="filter-bar">
            <div class="form-group">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Status</option>
                    <option value="draft" <?= $selectedStatus === 'draft' ? 'selected' : '' ?>>Entwurf</option>
                    <option value="active" <?= $selectedStatus === 'active' ? 'selected' : '' ?>>Aktiv</option>
                    <option value="superseded" <?= $selectedStatus === 'superseded' ? 'selected' : '' ?>>Abgelöst</option>
                </select>
            </div>
            <?php if ($selectedStatus !== ''): ?>
                <div class="filter-actions">
                    <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Zurücksetzen</a>
                </div>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Baseline-Nummer</th>
                    <th>Name</th>
                    <th>Bezugsservice</th>
                    <th>Status</th>
                    <th>Objekte (CIs)</th>
                    <th>Erstellt von</th>
                    <th>Freigabe</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($baselines)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell">Keine Soll-Konfigurationen (Baselines) vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($baselines as $base): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="text-mono fw-bold">
                                    <?= e($base->baselineNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?= e($base->name) ?>
                                <?php if ($base->description): ?>
                                    <div><small class="text-muted"><?= e(mb_strimwidth($base->description, 0, 60, '…')) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $base->serviceCiName ? e($base->serviceCiName) : '<span class="text-muted">–</span>' ?>
                            </td>
                            <td>
                                <span class="badge <?= e($base->status->badgeClass()) ?>">
                                    <?= e($base->status->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= (int) $base->itemCount ?> CIs</span>
                            </td>
                            <td>
                                <?= e($base->createdByName) ?>
                                <div><small class="text-muted"><?= e($base->createdAt->format('d.m.Y H:i')) ?></small></div>
                            </td>
                            <td>
                                <?php if ($base->approvedByName): ?>
                                    <?= e($base->approvedByName) ?>
                                    <div><small class="text-muted"><?= e($base->approvedAt?->format('d.m.Y H:i') ?? '') ?></small></div>
                                <?php else: ?>
                                    <span class="text-muted">Ausstehend</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right cell-nowrap">
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="btn btn-outline btn-xs">Details</a>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>/diff" class="btn btn-outline btn-xs">Soll-Ist-Vergleich</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-create-baseline" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Neue Soll-Konfiguration (Baseline) einfrieren</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-baseline" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/baselines" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>

            <div class="form-group mb-0">
                <label for="base-name">Name der Baseline *</label>
                <input type="text" id="base-name" name="name" class="form-control" placeholder="z. B. ERP-Cluster Release 2.4 Soll-Zustand" required>
            </div>

            <div class="form-group mb-0">
                <label for="base-desc">Beschreibung / Anlass</label>
                <textarea id="base-desc" name="description" class="form-control" rows="2" placeholder="Grundlage für Prüfungen, geplantes Release oder Soll-Architektur…"></textarea>
            </div>

            <div class="form-group mb-0">
                <label for="base-service">Optionaler Bezugsservice</label>
                <select id="base-service" name="service_ci_id" class="form-control">
                    <option value="">– Kein Service (übergreifender Verbund) –</option>
                    <?php foreach ($services as $svc): ?>
                        <?php if ($svc->type->value === 'service'): ?>
                            <option value="<?= (int) $svc->id ?>"><?= e($svc->name) ?> (<?= e($svc->ciNumber) ?>)</option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label>Einzuschließende Inventarobjekte (CIs) *</label>
                <small class="text-muted">Wähle alle Komponenten aus, deren Ist-Stand in diese Baseline eingefroren werden soll.</small>
                <div class="cmdb-snapshot-list">
                    <?php foreach ($services as $c): ?>
                        <label class="cmdb-snapshot-option">
                            <input type="checkbox" name="ci_ids[]" value="<?= (int) $c->id ?>">
                            <span>
                                <strong><?= e($c->ciNumber) ?></strong>: <?= e($c->name) ?>
                                <span class="badge badge-neutral"><?= e($c->type->label()) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-baseline">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Baseline einfrieren</button>
            </div>
        </form>
    </div>
</div>
