<?php
/**
 * @var array<int, array{user_position: \App\Models\UserPosition, entitlements: list<\App\Models\IrmUserEntitlement>}> $teamMembers
 */
?>
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Berechtigungs-Übersicht unterstellter Mitarbeiter (Teamlead-View)</h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Einsicht in alle Standard- und Sonderrechte der Ihnen disziplinarisch unterstellten Mitarbeiter.
            </p>
        </div>
    </div>

    <?php if (empty($teamMembers)): ?>
        <div style="padding: 3rem; text-align: center;" class="text-muted">
            Aktuell sind Ihrem Benutzerkonto über die Stellenhierarchie keine Mitarbeiter unterstellt.
        </div>
    <?php else: ?>
        <div style="padding: 1rem 1.25rem;">
            <?php foreach ($teamMembers as $userId => $item): ?>
                <?php
                    $up = $item['user_position'];
                    $entitlements = $item['entitlements'];
                ?>
                <div style="border: 1px solid var(--border-color); border-radius: var(--radius); margin-bottom: 1.25rem; overflow: hidden;">
                    <div style="background: var(--bg-body); padding: 0.75rem 1rem; display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong style="font-size: 1rem;"><?= e($up->userName) ?></strong>
                            <span class="text-muted" style="margin-left: 0.5rem;">Stelle: <?= e($up->positionName) ?> (<?= e($up->positionCode) ?>)</span>
                        </div>
                        <div>
                            <span class="badge badge-info"><?= count($entitlements) ?> Berechtigungen</span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover" style="margin: 0;">
                            <thead>
                                <tr>
                                    <th>Anwendung / CI</th>
                                    <th>Berechtigung</th>
                                    <th>Typ</th>
                                    <th>Gültig bis</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($entitlements)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted" style="padding: 1rem;">Keine Berechtigungen zugewiesen.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($entitlements as $ue): ?>
                                        <tr>
                                            <td><strong><?= e($ue->ciName ?? '–') ?></strong></td>
                                            <td>
                                                <?= e($ue->entitlementName) ?>
                                                <code class="text-mono" style="font-size: 0.75rem; margin-left: 0.25rem;"><?= e($ue->entitlementIdentifier) ?></code>
                                            </td>
                                            <td>
                                                <span class="badge <?= $ue->assignmentType->badgeClass() ?>">
                                                    <?= $ue->assignmentType->label() ?>
                                                </span>
                                            </td>
                                            <td><?= e($ue->validUntil ?? 'Dauerhaft') ?></td>
                                            <td>
                                                <span class="badge <?= $ue->status->badgeClass() ?>">
                                                    <?= $ue->status->label() ?>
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
