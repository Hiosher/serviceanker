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
        <div>
            <h2>Service Configuration Management – Baselines</h2>
            <p class="text-muted text-sm mt-xs">Revisionssicher eingefrorene Referenz- und Soll-Konfigurationen (SACM).</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CIs)</a>
            <a href="/cmdb/baselines" class="btn btn-primary btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">
                Drift Cockpit
                <?php if ($openDriftsCount > 0): ?>
                    <span class="badge badge-danger"><?= (int) $openDriftsCount ?></span>
                <?php endif; ?>
            </a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Health & Policies</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.baseline_manage') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <button type="button" class="btn btn-success btn-sm" onclick="document.getElementById('modal-create-baseline').style.display='block'">
                    + Neue Baseline einfrieren
                </button>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="/cmdb/baselines" class="filter-bar">
        <div class="form-group">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" class="form-control" onchange="this.form.submit()">
                <option value="">Alle Status</option>
                <option value="draft" <?= $selectedStatus === 'draft' ? 'selected' : '' ?>>Entwurf</option>
                <option value="active" <?= $selectedStatus === 'active' ? 'selected' : '' ?>>Aktiv</option>
                <option value="superseded" <?= $selectedStatus === 'superseded' ? 'selected' : '' ?>>Abgelöst</option>
            </select>
        </div>
        <div class="form-group flex-end">
            <?php if ($selectedStatus !== ''): ?>
                <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Filter zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Baseline-Nummer</th>
                    <th>Name</th>
                    <th>Bezugsservice</th>
                    <th>Status</th>
                    <th>CIs</th>
                    <th>Erstellt von</th>
                    <th>Freigabe</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($baselines)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg">
                            Keine Configuration Baselines vorhanden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($baselines as $base): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="font-bold">
                                    <?= e($base->baselineNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?= e($base->name) ?>
                                <?php if ($base->description): ?>
                                    <div class="text-xs text-muted"><?= e(mb_strimwidth($base->description, 0, 60, '...')) ?></div>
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
                                <?= e($base->createdByName) ?><br>
                                <span class="text-xs text-muted"><?= e($base->createdAt->format('d.m.Y H:i')) ?></span>
                            </td>
                            <td>
                                <?php if ($base->approvedByName): ?>
                                    <?= e($base->approvedByName) ?><br>
                                    <span class="text-xs text-muted"><?= e($base->approvedAt?->format('d.m.Y H:i') ?? '') ?></span>
                                <?php else: ?>
                                    <span class="text-muted">Ausstehend</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>" class="btn btn-outline btn-xs">Details</a>
                                <a href="/cmdb/baselines/<?= (int) $base->id ?>/diff" class="btn btn-outline btn-xs">Live-Diff</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Neue Baseline anlegen -->
<div id="modal-create-baseline" class="modal" style="display: none;">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Neue Configuration Baseline einfrieren</h3>
                <button type="button" class="close" onclick="document.getElementById('modal-create-baseline').style.display='none'">&times;</button>
            </div>
            <form method="post" action="/cmdb/baselines">
                <?= \App\Core\Csrf::tokenField() ?>
                <div class="modal-body">
                    <div class="form-group mb-md">
                        <label for="base-name" class="required">Name der Baseline</label>
                        <input type="text" id="base-name" name="name" class="form-control" placeholder="z.B. ERP Cluster Release 2.4 Soll-Zustand" required>
                    </div>

                    <div class="form-group mb-md">
                        <label for="base-desc">Beschreibung / Anlass</label>
                        <textarea id="base-desc" name="description" class="form-control" rows="2" placeholder="Grundlage für Audits, geplantes Major Release oder Soll-Architektur..."></textarea>
                    </div>

                    <div class="form-group mb-md">
                        <label for="base-service">Optionaler Bezugsservice</label>
                        <select id="base-service" name="service_ci_id" class="form-control">
                            <option value="">-- Kein Service (Übergreifender Verbund) --</option>
                            <?php foreach ($services as $svc): ?>
                                <?php if ($svc->type->value === 'service'): ?>
                                    <option value="<?= (int) $svc->id ?>"><?= e($svc->name) ?> (<?= e($svc->ciNumber) ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-md">
                        <label class="required">Einzuschließende Configuration Items (Schnappschuss)</label>
                        <p class="text-xs text-muted mb-xs">Wählen Sie alle Komponenten aus, deren Ist-Stand in diese Baseline eingefroren werden soll.</p>
                        <div class="border rounded p-sm" style="max-height: 220px; overflow-y: auto;">
                            <?php foreach ($services as $c): ?>
                                <label class="d-flex align-items-center gap-2 mb-xs text-sm">
                                    <input type="checkbox" name="ci_ids[]" value="<?= (int) $c->id ?>">
                                    <span><strong><?= e($c->ciNumber) ?></strong>: <?= e($c->name) ?> <span class="badge badge-neutral text-xs"><?= e($c->type->label()) ?></span></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-create-baseline').style.display='none'">Abbrechen</button>
                    <button type="submit" class="btn btn-success">Baseline einfrieren</button>
                </div>
            </form>
        </div>
    </div>
</div>

