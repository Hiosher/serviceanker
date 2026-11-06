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
        <div>
            <h2>Configuration Diff: <?= e($baseline->baselineNumber) ?></h2>
            <p class="text-muted text-sm mt-xs">
                <?php if ($isLive): ?>
                    Vergleich zwischen Baseline-Stand (<?= e($baseline->createdAt->format('d.m.Y H:i')) ?> UTC) und dem <strong>Live-Ist-Zustand</strong>.
                <?php else: ?>
                    Vergleich zwischen <strong><?= e($baseline->baselineNumber) ?></strong> und <strong><?= e($baseB->baselineNumber ?? '') ?> (<?= e($baseB->name ?? '') ?>)</strong>.
                <?php endif; ?>
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>" class="btn btn-outline btn-sm">&larr; Zurück zur Baseline</a>
            <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="d-flex gap-2">
                <select name="compare_with" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">Gegen aktuellen Live-Stand vergleichen</option>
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

    <!-- Summary KPI Cards -->
    <div class="grid grid-4 gap-md p-md border-top">
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-muted">Geprüfte CIs</div>
            <div class="text-2xl font-bold"><?= (int) $summary['total_items'] ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-success">Identisch (In-Sync)</div>
            <div class="text-2xl font-bold text-success"><?= (int) $summary['identical_items'] ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-warning">Abweichungen (Drift)</div>
            <div class="text-2xl font-bold text-warning"><?= (int) $summary['modified_items'] ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-danger">Fehlende Assets</div>
            <div class="text-2xl font-bold text-danger"><?= (int) $summary['missing_items'] ?></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Detail-Abweichungen (<?= count($diffs) ?>)</h3>
    </div>

    <?php if (empty($diffs)): ?>
        <div class="p-lg text-center text-success">
            <strong>Keine Abweichungen festgestellt!</strong> Alle CIs entsprechen exakt der Baseline.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 250px;">Configuration Item</th>
                        <th style="width: 140px;">Status</th>
                        <th>Abweichungen (Feld / Soll vs. Ist)</th>
                        <th class="text-right" style="width: 120px;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diffs as $diff): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $diff['ci_id'] ?>" class="font-bold">
                                    <?= e($diff['ci_number']) ?>
                                </a><br>
                                <span class="text-sm"><?= e($diff['ci_name']) ?></span>
                            </td>
                            <td>
                                <?php if ($diff['status'] === 'modified'): ?>
                                    <span class="badge badge-warning">Modifiziert</span>
                                <?php elseif ($diff['status'] === 'missing'): ?>
                                    <span class="badge badge-danger">Im Live gelöscht</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= e($diff['status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (is_array($diff['changes']) && !empty($diff['changes'])): ?>
                                    <table class="table table-sm border">
                                        <thead>
                                            <tr class="bg-light">
                                                <th>Feld</th>
                                                <th>Soll (Baseline <?= e($baseline->baselineNumber) ?>)</th>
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

