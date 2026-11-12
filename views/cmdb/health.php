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
        <div>
            <h2>Configuration Health & Policy Rules</h2>
            <p class="text-muted text-sm mt-xs">Automatisierte Prüfung auf Datenqualität, fehlende Verantwortlichkeiten und Vollständigkeit der CMDB.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb" class="btn btn-outline btn-sm">Inventar (CIs)</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Drift Cockpit</a>
            <a href="/cmdb/health" class="btn btn-secondary btn-sm">Health & Policies</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.policy_manage') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <form method="post" action="/cmdb/health/run" style="display:inline;">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('play') ?> Audit jetzt ausführen</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Severity Stat Cards -->
    <div class="grid grid-4 gap-md p-md border-top">
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-muted">Offene Verstöße Gesamt</div>
            <div class="text-2xl font-bold"><?= (int) $totalOpen ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-danger">Kritisch</div>
            <div class="text-2xl font-bold text-danger"><?= (int) ($stats['critical'] ?? 0) ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-warning">Warnungen</div>
            <div class="text-2xl font-bold text-warning"><?= (int) ($stats['warning'] ?? 0) ?></div>
        </div>
        <div class="card bg-light p-sm text-center">
            <div class="text-xs text-info">Hinweise (Info)</div>
            <div class="text-2xl font-bold text-info"><?= (int) ($stats['info'] ?? 0) ?></div>
        </div>
    </div>
</div>

<div class="grid grid-3 gap-lg mb-lg">
    <!-- Aktive Policy-Regeln -->
    <div class="card col-span-1">
        <div class="card-header">
            <h3>Konfigurierte Prüfregeln (<?= count($rules) ?>)</h3>
        </div>
        <div class="p-md">
            <?php foreach ($rules as $r): ?>
                <div class="mb-md pb-md border-bottom last:border-none">
                    <div class="d-flex align-items-center justify-content-between">
                        <strong><?= e($r->name) ?></strong>
                        <span class="badge <?= e($r->severity->badgeClass()) ?>"><?= e($r->severity->label()) ?></span>
                    </div>
                    <p class="text-xs text-muted mt-xs"><?= e($r->description) ?></p>
                    <div class="d-flex justify-content-between align-items-center text-xs mt-xs text-muted">
                        <span>Code: <code><?= e($r->code) ?></code></span>
                        <span><?= (int) $r->violationCount ?> Verstöße</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Offene Regelverstöße Tabelle -->
    <div class="card col-span-2">
        <div class="card-header">
            <h3>Aktive Verstöße</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Schweregrad</th>
                        <th>Betroffenes CI</th>
                        <th>Regel</th>
                        <th>Meldung</th>
                        <th class="text-right">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($violations)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-success py-lg">
                                Keine Richtlinien-Verstöße vorhanden. Deine CMDB ist zu 100% konform!
                            </td>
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
                                    <a href="/cmdb/<?= (int) $v->ciId ?>" class="font-bold">
                                        <?= e($v->ciNumber) ?>
                                    </a><br>
                                    <span class="text-xs text-muted"><?= e($v->ciName) ?></span>
                                </td>
                                <td><code><?= e($v->ruleCode) ?></code></td>
                                <td class="text-sm"><?= e($v->violationMessage) ?></td>
                                <td class="text-right whitespace-nowrap">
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

