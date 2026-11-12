<?php
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiDrift> $drifts
 * @var int|null $selectedCiId
 * @var list<\App\Models\ConfigurationItem> $allCis
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Configuration Drift Cockpit</h2>
            <p class="text-muted text-sm mt-xs">Überwachung unautorisierter Änderungen und Abweichungen zwischen Ist-Zustand und genehmigtem Soll.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CIs)</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-primary btn-sm">Drift Cockpit</a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Health & Policies</a>
        </div>
    </div>

    <form method="get" action="/cmdb/drifts" class="filter-bar">
        <div class="form-group">
            <label for="filter-ci">Nach Configuration Item filtern</label>
            <select id="filter-ci" name="ci_id" class="form-control" onchange="this.form.submit()">
                <option value="">Alle CIs mit Drift anzeigen</option>
                <?php foreach ($allCis as $c): ?>
                    <option value="<?= (int) $c->id ?>" <?= $selectedCiId === $c->id ? 'selected' : '' ?>>
                        <?= e($c->ciNumber) ?> – <?= e($c->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group flex-end">
            <?php if ($selectedCiId !== null): ?>
                <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Filter zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>CI-Nummer & Name</th>
                    <th>Drift-Typ</th>
                    <th>Feld / Attribut</th>
                    <th>Erwarteter Soll-Wert</th>
                    <th>Erfasster Ist-Wert</th>
                    <th>Erkannt am</th>
                    <th>Status</th>
                    <th class="text-right">Behebung & Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($drifts)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg">
                            <span class="text-success font-bold">Hervorragend!</span> Aktuell liegen keine ungelösten Configuration Drifts vor.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($drifts as $drift): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $drift->ciId ?>" class="font-bold">
                                    <?= e($drift->ciNumber) ?>
                                </a><br>
                                <span class="text-sm"><?= e($drift->ciName) ?></span>
                            </td>
                            <td>
                                <span class="badge badge-warning">
                                    <?= e($drift->driftType->label()) ?>
                                </span>
                                <?php if ($drift->baselineNumber): ?>
                                    <div class="text-xs text-muted">Baseline: <?= e($drift->baselineNumber) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($drift->fieldName) ?></code></td>
                            <td class="text-danger"><del><?= e($drift->expectedValue ?: '(leer)') ?></del></td>
                            <td class="text-success"><strong><?= e($drift->actualValue ?: '(leer)') ?></strong></td>
                            <td class="text-sm text-muted">
                                <?= e($drift->detectedAt->format('d.m.Y H:i')) ?>
                            </td>
                            <td>
                                <span class="badge <?= e($drift->status->badgeClass()) ?>">
                                    <?= e($drift->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <?php if (in_array($drift->status, [\App\Enums\CiDriftStatus::DETECTED, \App\Enums\CiDriftStatus::ACKNOWLEDGED], true) && (\App\Core\Session::hasPermission('cmdb.drift_manage') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                                    <form method="post" action="/cmdb/drifts/<?= (int) $drift->id ?>/resolve" style="display:inline-block;" class="d-flex gap-1 justify-content-end">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" name="action" value="accepted" class="btn btn-outline btn-xs" title="Ist-Wert als neuen Baseline-Standard akzeptieren">
                                            Als Soll übernehmen
                                        </button>
                                        <button type="submit" name="action" value="reverted" class="btn btn-danger btn-xs"
                                                title="Wert im Inventarobjekt (CI) auf den erwarteten Soll-Wert zurücksetzen"
                                                data-confirm="Möchtest du das Attribut im Inventarobjekt (CI) wirklich auf den Soll-Wert zurücksetzen?"
                                                data-confirm-title="Wert zurücksetzen"
                                                data-confirm-type="danger"
                                                data-confirm-btn="Zurücksetzen">
                                            Zurücksetzen
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-muted">Behoben durch <?= e($drift->resolvedByName ?? 'System') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

