<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\IrmUserEntitlement> $userEntitlements
 */
?>
<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
    <div>
        <h2>Meine Stellen &amp; Berechtigungen</h2>
    </div>
    <div>
        <a href="/irm/request" class="btn btn-primary">+ Neue Berechtigung anfordern</a>
    </div>
</div>

<div class="grid-two-col" style="display: grid; grid-template-columns: 1fr 2fr; gap: 1.5rem;">
    <!-- Meine Stellen -->
    <div class="card">
        <div class="card-header">
            <h2>Zugeordnete Stellen (<?= count($userPositions) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Stelle</th>
                        <th>Abteilung</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userPositions)): ?>
                        <tr>
                            <td colspan="3" class="text-center text-muted" style="padding: 1.5rem;">Keine organisatorischen Stellen zugeordnet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userPositions as $up): ?>
                            <tr>
                                <td>
                                    <strong><?= e($up->positionName) ?></strong>
                                    <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($up->positionCode) ?></code></div>
                                </td>
                                <td><?= e($up->department ?? '–') ?></td>
                                <td>
                                    <?php $isActive = ($up->validUntil === null || $up->validUntil >= date('Y-m-d')); ?>
                                    <span class="badge <?= $isActive ? 'badge-success' : 'badge-neutral' ?>">
                                        <?= $isActive ? 'Aktiv' : 'Beendet' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Meine Berechtigungen -->
    <div class="card">
        <div class="card-header">
            <h2>Aktive &amp; beantragte Berechtigungen (<?= count($userEntitlements) ?>)</h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Anwendung / CI</th>
                        <th>Berechtigung</th>
                        <th>Zuweisungstyp</th>
                        <th>Gültig bis</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($userEntitlements)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted" style="padding: 2rem;">Noch keine Berechtigungen vergeben.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($userEntitlements as $ue): ?>
                            <tr>
                                <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                <td>
                                    <strong><?= e($ue->entitlementName) ?></strong>
                                    <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($ue->entitlementIdentifier) ?></code></div>
                                </td>
                                <td>
                                    <span class="badge <?= $ue->assignmentType->badgeClass() ?>">
                                        <?= $ue->assignmentType->label() ?>
                                    </span>
                                    <?php if ($ue->sourcePositionName): ?>
                                        <div class="text-muted" style="font-size: 0.75rem;">aus: <?= e($ue->sourcePositionName) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ue->validUntil ?? 'Dauerhaft') ?></td>
                                <td>
                                    <span class="badge <?= $ue->status->badgeClass() ?>">
                                        <?= $ue->status->label() ?>
                                    </span>
                                    <?php if ($ue->lastCertifiedAt): ?>
                                        <div class="text-muted" style="font-size: 0.72rem;">Rezertifiziert: <?= e(\App\Core\View::formatLocal($ue->lastCertifiedAt, 'd.m.Y')) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
