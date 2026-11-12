<?php
/**
 * @var array<int, array{user_position: \App\Models\UserPosition, entitlements: list<\App\Models\IrmUserEntitlement>}> $teamMembers
 */
?>
<div class="card">
    <div class="card-header flex-between">
        <h2>Berechtigungs-Übersicht unterstellter Mitarbeiter (Teamleitung)</h2>
    </div>

    <?php if (empty($teamMembers)): ?>
        <div class="irm-empty-box">
            Aktuell sind deinem Benutzerkonto über die Stellenhierarchie keine Mitarbeiter unterstellt.
        </div>
    <?php else: ?>
        <div class="irm-team-list">
            <?php foreach ($teamMembers as $userId => $item): ?>
                <?php
                $up = $item['user_position'];
                $entitlements = $item['entitlements'];
                ?>
                <div class="irm-team-member-card">
                    <div class="irm-team-member-header">
                        <div>
                            <strong><?= e($up->userName) ?></strong>
                            <span class="text-muted">Stelle: <?= e($up->positionName) ?> (<?= e($up->positionCode) ?>)</span>
                        </div>
                        <div>
                            <span class="badge badge-info"><?= (int) count($entitlements) ?> Berechtigungen</span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Anwendung / System (CI)</th>
                                    <th>Berechtigung</th>
                                    <th>Typ</th>
                                    <th>Gültig bis</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($entitlements)): ?>
                                    <tr>
                                        <td colspan="5" class="empty-cell">Keine Berechtigungen zugewiesen.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($entitlements as $ue): ?>
                                        <tr>
                                            <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                            <td>
                                                <?= e($ue->entitlementName) ?>
                                                <code class="text-mono irm-code-sm"><?= e($ue->entitlementIdentifier) ?></code>
                                            </td>
                                            <td>
                                                <span class="badge <?= e($ue->assignmentType->badgeClass()) ?>">
                                                    <?= e($ue->assignmentType->label()) ?>
                                                </span>
                                            </td>
                                            <td><?= e($ue->validUntil ?? 'Dauerhaft') ?></td>
                                            <td>
                                                <span class="badge <?= e($ue->status->badgeClass()) ?>">
                                                    <?= e($ue->status->label()) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
