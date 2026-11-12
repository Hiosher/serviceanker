<?php
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiPolicyRule> $rules
 * @var list<\App\Models\CiPolicyViolation> $violations
 * @var array<string, int> $stats
 * @var int $totalOpen
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Datenqualität &amp; Prüfregeln (Health)</h2>
        <div class="action-group">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CMDB)</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Abweichungen (Drifts)</a>
            <a href="/cmdb/health" class="btn btn-secondary btn-sm">Prüfregeln (Health)</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.policy_manage') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <form method="post" action="/cmdb/health/run" class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('play') ?> Prüfung ausführen</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <div class="cmdb-kpi-grid mt-0">
            <div class="cmdb-kpi-box">
                <small class="text-muted">Offene Verstöße gesamt</small>
                <div class="cmdb-kpi-value"><?= (int) $totalOpen ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-danger">Kritisch</small>
                <div class="cmdb-kpi-value text-danger"><?= (int) ($stats['critical'] ?? 0) ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-warning">Warnungen</small>
                <div class="cmdb-kpi-value text-warning"><?= (int) ($stats['warning'] ?? 0) ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-info">Hinweise</small>
                <div class="cmdb-kpi-value text-info"><?= (int) ($stats['info'] ?? 0) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="cmdb-split-grid mb-lg">
    <div class="card">
        <div class="card-header">
            <h3>Konfigurierte Prüfregeln (<?= (int) count($rules) ?>)</h3>
        </div>
        <div class="card-body">
            <?php foreach ($rules as $r): ?>
                <div class="cmdb-rule-item">
                    <div class="flex-between">
                        <strong><?= e($r->name) ?></strong>
                        <span class="badge <?= e($r->severity->badgeClass()) ?>"><?= e($r->severity->label()) ?></span>
                    </div>
                    <p class="text-muted mb-0"><small><?= e($r->description) ?></small></p>
                    <div class="flex-between text-muted">
                        <small>Code: <code><?= e($r->code) ?></code></small>
                        <small><?= (int) $r->violationCount ?> Verstöße</small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Aktive Verstöße</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
                <thead>
                    <tr>
                        <th>Schweregrad</th>
                        <th>Inventarobjekt (CI)</th>
                        <th>Regel</th>
                        <th>Meldung</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($violations)): ?>
                        <tr>
                            <td colspan="5" class="empty-cell">Keine Richtlinien-Verstöße vorhanden.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($violations as $v): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= e($v->ruleSeverity->badgeClass()) ?>">
                                        <?= e($v->ruleSeverity->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="/cmdb/<?= (int) $v->ciId ?>" class="text-mono fw-bold">
                                        <?= e($v->ciNumber) ?>
                                    </a>
                                    <div><small class="text-muted"><?= e($v->ciName) ?></small></div>
                                </td>
                                <td><code><?= e($v->ruleCode) ?></code></td>
                                <td><?= e($v->violationMessage) ?></td>
                                <td class="text-right cell-nowrap">
                                    <a href="/cmdb/<?= (int) $v->ciId ?>/edit" class="btn btn-outline btn-xs">Korrigieren</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
