<?php
/**
 * @var string $pageTitle
 * @var array<string, mixed> $diffResult
 * @var \App\Models\CiBaseline $baseline
 * @var int|null $compareBaselineId
 * @var list<\App\Models\CiBaseline> $allBaselines
 */
$summary = $diffResult['summary'];
$diffs = $diffResult['differences'];
$isLive = $diffResult['is_live_compare'];
$baseB = $diffResult['baseline_b'];
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <span class="badge badge-neutral text-mono"><?= e($baseline->baselineNumber) ?></span>
        <div class="action-group">
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Baseline</a>
            <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="action-group">
                <select name="compare_with" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Gegen aktuellen Ist-Stand vergleichen</option>
                    <?php foreach ($allBaselines as $ob): ?>
                        <?php if ($ob->id !== $baseline->id): ?>
                            <option value="<?= (int) $ob->id ?>" <?= $compareBaselineId === $ob->id ? 'selected' : '' ?>>
                                Gegen <?= e($ob->baselineNumber) ?> (<?= e($ob->name) ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    </div>

    <div class="card-body">
        <div class="text-muted">
            <?php if ($isLive): ?>
                Vergleich zwischen Soll-Stand (<?= e($baseline->createdAt->format('d.m.Y H:i')) ?> UTC) und dem <strong>aktuellen Ist-Zustand</strong>.
            <?php else: ?>
                Vergleich zwischen <strong><?= e($baseline->baselineNumber) ?></strong> und <strong><?= e($baseB->baselineNumber ?? '') ?> (<?= e($baseB->name ?? '') ?>)</strong>.
            <?php endif; ?>
        </div>

        <div class="cmdb-kpi-grid">
            <div class="cmdb-kpi-box">
                <small class="text-muted">Geprüfte Objekte (CIs)</small>
                <div class="cmdb-kpi-value"><?= (int) $summary['total_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-success">Identisch (Konform)</small>
                <div class="cmdb-kpi-value text-success"><?= (int) $summary['identical_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-warning">Abweichungen (Drift)</small>
                <div class="cmdb-kpi-value text-warning"><?= (int) $summary['modified_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-danger">Fehlende Objekte</small>
                <div class="cmdb-kpi-value text-danger"><?= (int) $summary['missing_items'] ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Detail-Abweichungen (<?= (int) count($diffs) ?>)</h3>
    </div>

    <?php if (empty($diffs)): ?>
        <div class="card-body text-center text-success">
            <strong>Keine Abweichungen festgestellt.</strong> Alle Inventarobjekte (CIs) entsprechen exakt der Soll-Konfiguration (Baseline).
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Inventarobjekt (CI)</th>
                        <th>Status</th>
                        <th>Abweichungen (Feld / Soll vs. Ist)</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diffs as $diff): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $diff['ci_id'] ?>" class="text-mono fw-bold">
                                    <?= e($diff['ci_number']) ?>
                                </a>
                                <div><?= e($diff['ci_name']) ?></div>
                            </td>
                            <td>
                                <?php if ($diff['status'] === 'modified'): ?>
                                    <span class="badge badge-warning">Abweichend</span>
                                <?php elseif ($diff['status'] === 'missing'): ?>
                                    <span class="badge badge-danger">Fehlt im Ist-Stand</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= e($diff['status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (is_array($diff['changes']) && !empty($diff['changes'])): ?>
                                    <table class="table table-sm table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                <th>Feld</th>
                                                <th>Soll (<?= e($baseline->baselineNumber) ?>)</th>
                                                <th><?= $isLive ? 'Aktueller Ist-Wert' : 'Vergleichswert' ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($diff['changes'] as $ch): ?>
                                                <?php if (is_array($ch)): ?>
                                                    <tr>
                                                        <td><code><?= e($ch['field']) ?></code></td>
                                                        <td class="text-danger"><del><?= e($ch['baseline_value'] ?: '(leer)') ?></del></td>
                                                        <td class="text-success"><strong><?= e($ch['current_value'] ?: '(leer)') ?></strong></td>
                                                    </tr>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="3"><?= e((string) $ch) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="/cmdb/<?= (int) $diff['ci_id'] ?>/topology" class="btn btn-outline btn-xs">Topologie</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
