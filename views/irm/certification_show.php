<?php
/**
 * @var \App\Models\IrmCertificationCampaign $campaign
 * @var list<\App\Models\IrmCertificationItem> $items
 * @var int $currentUserId
 */
$canReview = \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin');

// Aufteilung nach Standardrechten (Sollkonzept) vs Sonderberechtigungen (Ausnahmen)
$standardItems = [];
$exceptionItems = [];

foreach ($items as $item) {
    if ($item->assignmentType === \App\Enums\IrmAssignmentType::DIRECT_EXCEPTION) {
        $exceptionItems[] = $item;
    } else {
        $standardItems[] = $item;
    }
}
?>
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <a href="/irm/certification" class="btn btn-sm btn-outline">&larr; Zurück zur Kampagnenübersicht</a>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
        <span class="badge <?= $campaign->status->badgeClass() ?>"><?= $campaign->status->label() ?></span>
        <span class="text-muted">Deadline: <strong><?= e($campaign->deadline) ?></strong></span>
    </div>
</div>

<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Access Review: <?= e($campaign->name) ?></h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Anwendung: <strong><?= e($campaign->ciName) ?></strong> &bull; Prüfer: <?= e($campaign->reviewerName) ?>
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <div style="text-align: right;">
                <div style="font-size: 1.15rem; font-weight: 700;">
                    <?= $campaign->totalItems - $campaign->pendingItems ?> / <?= $campaign->totalItems ?> geprüft
                </div>
                <small class="text-muted"><?= $campaign->pendingItems ?> Entscheidungen ausstehend</small>
            </div>
        </div>
    </div>
</div>

<!-- 1. Direkte Sonderberechtigungen (Ausnahmen) – Hohe Priorität bei der Prüfung -->
<div class="card" style="margin-bottom: 1.5rem; border-left: 4px solid var(--warning);">
    <div class="card-header" style="background: #fffbeb;">
        <h2 style="color: #92400e; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('warning', ['class' => 'icon text-warning']) ?> Direkte Sonderberechtigungen &amp; Ausnahmen (<?= count($exceptionItems) ?>)
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem; color: #b45309;">
            Diese Berechtigungen weichen vom Sollkonzept der jeweiligen Stelle ab. Bitte besonders sorgfältig auf Fortbestand der Berechtigung prüfen!
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Sonderberechtigung</th>
                    <th>Risiko</th>
                    <th>Gültig bis</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; width: 220px;">Review-Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exceptionItems)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted" style="padding: 1.5rem;">Keine Sonderberechtigungen (Ausnahmen) für diese Anwendung vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($exceptionItems as $item): ?>
                        <tr style="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'background: #fef2f2;' : ($item->decision === \App\Enums\IrmDecision::CONFIRMED ? 'background: #f0fdf4;' : '') ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= $item->riskLevel?->badgeClass() ?? 'badge-neutral' ?>">
                                    <?= $item->riskLevel?->label() ?? '–' ?>
                                </span>
                            </td>
                            <td><?= e($item->validUntil ?? 'Unbefristet') ?></td>
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted" style="font-size: 0.72rem;"><?= e($item->comment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="confirmed">
                                            <button type="submit" class="btn btn-xs btn-success" title="Zugriff bestätigen"><?= svg_icon('check') ?> Bestätigen</button>
                                        </form>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="revoked">
                                            <button type="submit" class="btn btn-xs btn-danger" title="Zugriff sofort entziehen"><?= svg_icon('x') ?> Entziehen</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 2. Stellenbasierte Standard-Berechtigungen (Sollkonzept) -->
<div class="card">
    <div class="card-header">
        <h2>Stellenbasierte Standard-Berechtigungen (Sollkonzept) (<?= count($standardItems) ?>)</h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
            Diese Berechtigungen sind gemäß dem definierten Sollkonzept der organisatorischen Stellen hinterlegt.
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Stelle (Herkunft)</th>
                    <th>Standard-Berechtigung</th>
                    <th>Risiko</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; width: 220px;">Review-Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($standardItems)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted" style="padding: 1.5rem;">Keine stellenbasierten Berechtigungen vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($standardItems as $item): ?>
                        <tr style="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'background: #fef2f2;' : ($item->decision === \App\Enums\IrmDecision::CONFIRMED ? 'background: #f0fdf4;' : '') ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->userEmail) ?></div>
                            </td>
                            <td><?= e($item->sourcePositionName ?? '–') ?></td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= $item->riskLevel?->badgeClass() ?? 'badge-neutral' ?>">
                                    <?= $item->riskLevel?->label() ?? '–' ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="confirmed">
                                            <button type="submit" class="btn btn-xs btn-success"><?= svg_icon('check') ?> Bestätigen</button>
                                        </form>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="revoked">
                                            <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> Entziehen</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
