<?php
/**
 * @var list<\App\Models\IrmProvisioningQueueItem> $items
 * @var string|null $selectedStatus
 * @var list<\App\Enums\IrmQueueStatus> $statuses
 */
$canManage = \App\Core\Session::hasPermission('irm.admin')
    || \App\Core\Session::hasPermission('irm.fulfillment.process');
?>
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Asynchrone Provisionierungs-Warteschlange (<?= count($items) ?>)</h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Dual-Mode-Provisionierung: Automatischer LDAP-Connector &amp; strukturierte Arbeitsaufträge an Berechtigungsmanager.
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <?php if ($canManage): ?>
                <form method="POST" action="/irm/queue/run-batch" style="display: inline;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-sm btn-primary">Queue jetzt abarbeiten (CLI-Lauf)</button>
                </form>
            <?php endif; ?>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline">Berechtigungen</a>
        </div>
    </div>

    <div style="padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-color); display: flex; gap: 0.5rem; align-items: center; background: var(--bg-body);">
        <span class="stat-label" style="margin: 0;">Status filtern:</span>
        <a href="/irm/queue" class="btn btn-xs <?= empty($selectedStatus) ? 'btn-primary' : 'btn-outline' ?>">Alle</a>
        <?php foreach ($statuses as $st): ?>
            <a href="/irm/queue?status=<?= e($st->value) ?>" class="btn btn-xs <?= $selectedStatus === $st->value ? 'btn-primary' : 'btn-outline' ?>">
                <?= $st->label() ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Aktion</th>
                    <th>Benutzer</th>
                    <th>Anwendung / CI</th>
                    <th>Berechtigung &amp; Ziel</th>
                    <th>Connector-Typ</th>
                    <th>Versuche</th>
                    <th>Status</th>
                    <th style="text-align: right;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted" style="padding: 2.5rem;">Aktuell keine Einträge in der Provisionierungs-Warteschlange.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><span class="text-mono" style="font-weight: 600;">#<?= e($item->id) ?></span></td>
                            <td>
                                <span class="badge <?= $item->action === \App\Enums\IrmQueueAction::GRANT ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $item->action->label() ?>
                                </span>
                            </td>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->userEmail) ?></div>
                            </td>
                            <td><?= e($item->ciName ?? '–') ?></td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <?php if ($item->provisioningTarget): ?>
                                    <div class="text-muted text-mono" style="font-size: 0.72rem;"><?= e($item->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $item->provisioningType === \App\Enums\IrmProvisioningType::LDAP_GROUP ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= $item->provisioningType?->label() ?? 'Manuell' ?>
                                </span>
                            </td>
                            <td><?= e($item->attempts) ?></td>
                            <td>
                                <span class="badge <?= $item->status->badgeClass() ?>">
                                    <?= $item->status->label() ?>
                                </span>
                                <?php if ($item->errorMessage): ?>
                                    <div class="text-danger" style="font-size: 0.72rem;"><?= e($item->errorMessage) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canManage && ($item->status === \App\Enums\IrmQueueStatus::FAILED || $item->status === \App\Enums\IrmQueueStatus::PENDING)): ?>
                                    <form method="POST" action="/irm/queue/<?= e($item->id) ?>/retry" style="display: inline;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-xs btn-outline">Wiederholen</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
