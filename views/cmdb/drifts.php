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
        <h2>Konfigurationsabweichungen (Drifts)</h2>
        <div class="action-group">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CMDB)</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-secondary btn-sm">Abweichungen (Drifts)</a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Prüfregeln (Health)</a>
        </div>
    </div>

    <div class="card-body">
        <form method="get" action="/cmdb/drifts" class="filter-bar">
            <div class="form-group">
                <label for="filter-ci">Nach Inventarobjekt (CI) filtern</label>
                <select id="filter-ci" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Objekte mit Abweichung anzeigen</option>
                    <?php foreach ($allCis as $c): ?>
                        <option value="<?= (int) $c->id ?>" <?= $selectedCiId === $c->id ? 'selected' : '' ?>>
                            <?= e($c->ciNumber) ?> – <?= e($c->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($selectedCiId !== null): ?>
                <div class="filter-actions">
                    <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Zurücksetzen</a>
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
                    <th>Inventarobjekt (CI)</th>
                    <th>Abweichungstyp</th>
                    <th>Feld / Attribut</th>
                    <th>Erwarteter Soll-Wert</th>
                    <th>Erfasster Ist-Wert</th>
                    <th>Erkannt am</th>
                    <th>Status</th>
                    <th class="text-right">Behebung &amp; Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($drifts)): ?>
                    <tr>
                        <td colspan="8" class="empty-cell">Aktuell liegen keine offenen Konfigurationsabweichungen (Drifts) vor.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($drifts as $drift): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $drift->ciId ?>" class="text-mono fw-bold">
                                    <?= e($drift->ciNumber) ?>
                                </a>
                                <div><?= e($drift->ciName) ?></div>
                            </td>
                            <td>
                                <span class="badge badge-warning">
                                    <?= e($drift->driftType->label()) ?>
                                </span>
                                <?php if ($drift->baselineNumber): ?>
                                    <div><small class="text-muted">Baseline: <?= e($drift->baselineNumber) ?></small></div>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($drift->fieldName) ?></code></td>
                            <td class="text-danger"><del><?= e($drift->expectedValue ?: '(leer)') ?></del></td>
                            <td class="text-success"><strong><?= e($drift->actualValue ?: '(leer)') ?></strong></td>
                            <td class="text-muted">
                                <?= e($drift->detectedAt->format('d.m.Y H:i')) ?>
                            </td>
                            <td>
                                <span class="badge <?= e($drift->status->badgeClass()) ?>">
                                    <?= e($drift->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right cell-nowrap">
                                <?php if (in_array($drift->status, [\App\Enums\CiDriftStatus::DETECTED, \App\Enums\CiDriftStatus::ACKNOWLEDGED], true) && (\App\Core\Session::hasPermission('cmdb.drift_manage') || \App\Core\Session::hasPermission('cmdb.manage'))): ?>
                                    <form method="post" action="/cmdb/drifts/<?= (int) $drift->id ?>/resolve" class="action-group">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" name="action" value="accepted" class="btn btn-outline btn-xs" title="Ist-Wert als neuen Soll-Standard akzeptieren">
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
                                    <small class="text-muted">Behoben durch <?= e($drift->resolvedByName ?? 'System') ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
