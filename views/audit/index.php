<?php
/**
 * @var list<\App\Models\AuditLog> $logs
 * @var list<string> $entityTypes
 * @var list<string> $actions
 * @var int $totalCount
 * @var \App\DTOs\AuditLogFilterDto $filter
 */
$canViewIp = \App\Core\Session::hasPermission('audit.view_ip');
?>
<section class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Änderungsprotokoll (Audit-Trail)</h2>
        </div>
    </div>

    <form method="get" action="/audit" class="filter-bar">
        <div class="form-group">
            <label for="entity_type">Objekt (Entität)</label>
            <select name="entity_type" id="entity_type" class="form-control">
                <option value="">Alle Objekte</option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filter->entityType === $type ? 'selected' : '' ?>>
                        <?= e($type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="action">Aktion</label>
            <select name="action" id="action" class="form-control">
                <option value="">Alle Aktionen</option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filter->action === $act ? 'selected' : '' ?>>
                        <?= e($act) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="limit">Anzahl</label>
            <select name="limit" id="limit" class="form-control">
                <?php foreach ([50, 100, 250, 500] as $lim): ?>
                    <option value="<?= e($lim) ?>" <?= $filter->limit === $lim ? 'selected' : '' ?>>
                        <?= e($lim) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Filtern</button>
            <a href="/audit" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Zeitpunkt</th>
                    <th>Akteur</th>
                    <th>Objekt (Entität)</th>
                    <th>Aktion</th>
                    <th>Alter Wert</th>
                    <th>Neuer Wert</th>
                    <th>IP / Client</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg">Keine Einträge für diesen Filter gefunden.</td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="text-mono">#<?= e($log->id) ?></td>
                        <td class="text-mono">
                            <div><?= e(\App\Core\View::formatLocal($log->createdAt, 'd.m.Y H:i:s')) ?></div>
                        </td>
                        <td>
                            <?php if ($log->actorUsername !== null): ?>
                                <strong><?= e($log->actorFullName ?? $log->actorUsername) ?></strong>
                                <div class="text-muted">@<?= e($log->actorUsername) ?> (ID: <?= e($log->actorUserId) ?>)</div>
                            <?php else: ?>
                                <span class="badge badge-neutral">System / CLI</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-neutral"><?= e($log->entityType) ?></span>
                            <span class="text-mono">#<?= e($log->entityId) ?></span>
                        </td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td>
                            <?php if ($log->oldValues !== null): ?>
                                <pre class="json-preview"><?= e(json_encode($log->oldValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log->newValues !== null): ?>
                                <pre class="json-preview"><?= e(json_encode($log->newValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canViewIp): ?>
                                <div class="text-mono"><?= e($log->ipAddress ?? '–') ?></div>
                            <?php else: ?>
                                <div class="text-muted small"><em>IP verborgen</em></div>
                            <?php endif; ?>
                            <small class="text-muted"><?= e($log->userAgent ?? '') ?></small>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
