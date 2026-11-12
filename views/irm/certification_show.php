<?php
/**
 * @var \App\Models\IrmCertificationCampaign $campaign
 * @var list<\App\Models\IrmCertificationItem> $items
 * @var int $currentUserId
 */
$canReview = (\App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin'))
    && $campaign->status === \App\Enums\IrmCampaignStatus::ACTIVE
    && \App\Core\Session::get('role_slug') !== 'revisor';

$isSollIst = ($campaign->campaignType === \App\Enums\IrmCampaignType::SOLL_IST);

$unauthorizedItems = [];
$orphanItems = [];
$missingItems = [];
$conformItems = [];

$standardItems = [];
$exceptionItems = [];

if ($isSollIst) {
    foreach ($items as $item) {
        match ($item->deltaStatus) {
            \App\Enums\IrmDeltaStatus::UNAUTHORIZED => $unauthorizedItems[] = $item,
            \App\Enums\IrmDeltaStatus::ORPHAN       => $orphanItems[]       = $item,
            \App\Enums\IrmDeltaStatus::MISSING      => $missingItems[]      = $item,
            \App\Enums\IrmDeltaStatus::CONFORM      => $conformItems[]      = $item,
        };
    }
} else {
    foreach ($items as $item) {
        if ($item->assignmentType === \App\Enums\IrmAssignmentType::DIRECT_EXCEPTION) {
            $exceptionItems[] = $item;
        } else {
            $standardItems[] = $item;
        }
    }
}
?>
<div class="irm-page-toolbar">
    <div>
        <a href="/irm/certification" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> Zurück zur Kampagnenübersicht
        </a>
    </div>
    <div class="action-group">
        <span class="badge <?= e($campaign->campaignType->badgeClass()) ?>"><?= e($campaign->campaignType->label()) ?></span>
        <span class="badge <?= e($campaign->status->badgeClass()) ?>"><?= e($campaign->status->label()) ?></span>
        <span class="text-muted">Frist: <strong><?= e($campaign->deadline) ?></strong></span>
    </div>
</div>

<?php if ($campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED): ?>
    <div class="alert alert-success irm-special-rights-alert mb-lg">
        <?= svg_icon('check-circle', ['class' => 'irm-alert-icon-lg']) ?>
        <div>
            <strong>Rezertifizierungs-Kampagne abgeschlossen</strong><br>
            <span>Alle Berechtigungsprüfungen wurden vollständig durchgeführt. Diese Kampagne ist geschlossen und revisionssicher archiviert. Nachträgliche Änderungen sind nicht mehr zulässig.</span>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-header">
        <h2>Rezertifizierung – Access Review: <?= e($campaign->name) ?></h2>
    </div>
    <div class="card-body">
        <div class="irm-snapshot-meta">
            <div class="text-muted">
                Anwendung / System (CI): <strong><?= e($campaign->ciName) ?></strong> &bull;
                Prüfer: <strong><?= e($campaign->reviewerName) ?></strong>
                <?php if ($campaign->targetSnapshotName): ?>
                    &bull; Ist-Stand-Aufnahme (Snapshot): <strong><?= e($campaign->targetSnapshotName) ?></strong>
                <?php endif; ?>
            </div>
            <div class="text-right">
                <div class="irm-snapshot-kpi-val">
                    <?= (int) ($campaign->totalItems - $campaign->pendingItems) ?> / <?= (int) $campaign->totalItems ?> geprüft
                </div>
                <small class="text-muted"><?= (int) $campaign->pendingItems ?> Entscheidungen ausstehend</small>
            </div>
        </div>
    </div>

    <?php if ($isSollIst): ?>
    <div class="irm-delta-kpi-grid">
        <div class="irm-delta-kpi irm-delta-kpi-danger">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('alert-triangle') ?> Ist ohne Soll (Wildwuchs)
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($unauthorizedItems) ?></div>
            <small>Entzug oder Legitimierung prüfen</small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-danger">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('user-x') ?> Verwaiste Konten (Orphans)
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($orphanItems) ?></div>
            <small>Kein aktiver Mitarbeiter zugeordnet</small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-warning">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('help-circle') ?> Soll ohne Ist (Fehlend)
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($missingItems) ?></div>
            <small>Im Zielsystem nicht vergeben</small>
        </div>

        <div class="irm-delta-kpi irm-delta-kpi-success">
            <div class="irm-delta-kpi-title">
                <?= svg_icon('check-circle') ?> Konform (Soll = Ist)
            </div>
            <div class="irm-delta-kpi-num"><?= (int) count($conformItems) ?></div>
            <small>Durch Stelle oder Ausnahme gedeckt</small>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($isSollIst): ?>
<div class="card irm-card-danger mb-lg">
    <div class="card-header irm-header-danger">
        <h2 class="irm-heading-icon">
            <?= svg_icon('alert-octagon') ?> Unberechtigte Berechtigungen &amp; Wildwuchs (<?= (int) count($unauthorizedItems) ?>)
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter / Konto</th>
                    <th>Zielsystem-Berechtigung</th>
                    <th>Status</th>
                    <th>Entscheidung</th>
                    <th class="irm-col-actions-wide">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($unauthorizedItems)): ?>
                    <tr>
                        <td colspan="5" class="empty-cell">
                            <?= svg_icon('check-circle', ['class' => 'text-success']) ?> Kein Berechtigungs-Wildwuchs festgestellt. Alle Zielsystem-Rechte sind legitimiert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($unauthorizedItems as $item): ?>
                        <?php
                        $rowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED     => 'irm-row-revoked',
                            \App\Enums\IrmDecision::REGULARIZED => 'irm-row-regularized',
                            default                             => '',
                        };
                        ?>
                        <tr class="<?= e($rowClass) ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs">
                                        <em><?= e($item->comment) ?></em>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div class="action-group">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger" title="Sofortigen Entzug über Berechtigungsmanager beauftragen">
                                                    <?= svg_icon('x') ?> Entziehen
                                                </button>
                                            </form>

                                            <button type="button" class="btn btn-xs btn-outline" data-irm-regularize-toggle="<?= (int) $item->id ?>" title="Nachträglich als Sonderrecht legitimieren">
                                                <?= svg_icon('shield') ?> Legitimieren
                                            </button>
                                        </div>

                                        <div id="regularize_form_<?= (int) $item->id ?>" class="irm-regularize-panel d-none">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/regularize">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">

                                                <div class="irm-regularize-title">
                                                    Nachträgliche Ausnahme erfassen (Sonderrecht)
                                                </div>
                                                <div class="irm-regularize-grid">
                                                    <div>
                                                        <label for="reg_valid_until_<?= (int) $item->id ?>" class="irm-label-xs">Befristet bis</label>
                                                        <input type="date" id="reg_valid_until_<?= (int) $item->id ?>" name="valid_until" class="form-control irm-input-xs" value="<?= e(date('Y-m-d', strtotime('+6 months'))) ?>">
                                                    </div>
                                                    <div>
                                                        <label for="reg_justification_<?= (int) $item->id ?>" class="irm-label-xs">Pflicht-Begründung *</label>
                                                        <input type="text" id="reg_justification_<?= (int) $item->id ?>" name="justification" class="form-control irm-input-xs" placeholder="z. B. Temporäres Projekt X genehmigt" required>
                                                    </div>
                                                    <div>
                                                        <button type="submit" class="btn btn-xs btn-secondary">
                                                            Legitimieren
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card irm-card-danger mb-lg">
    <div class="card-header irm-header-danger">
        <h2 class="irm-heading-icon">
            <?= svg_icon('user-x') ?> Verwaiste Konten im Zielsystem (Orphans) (<?= (int) count($orphanItems) ?>)
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Konto-Kennung (Zielsystem)</th>
                    <th>Berechtigung / Rolle</th>
                    <th>Abweichungsstatus</th>
                    <th>Entscheidung</th>
                    <th class="irm-col-actions">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orphanItems)): ?>
                    <tr>
                        <td colspan="5" class="empty-cell">Keine verwaisten Konten im Zielsystem gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orphanItems as $item): ?>
                        <tr class="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'irm-row-revoked' : '' ?>">
                            <td>
                                <code class="text-mono"><?= e($item->userName) ?></code>
                                <?php if ($item->targetAccountName): ?>
                                    <div class="text-muted irm-subtext"><?= e($item->targetAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code class="text-mono"><?= e($item->entitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="revoked">
                                            <button type="submit" class="btn btn-xs btn-danger" title="Konto im Zielsystem löschen oder sperren lassen">
                                                <?= svg_icon('trash') ?> Bereinigen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card irm-card-warning mb-lg">
    <div class="card-header irm-header-warning">
        <h2 class="irm-heading-icon">
            <?= svg_icon('help-circle') ?> Fehlende Berechtigungen (Soll ohne Ist) (<?= (int) count($missingItems) ?>)
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Soll-Berechtigung</th>
                    <th>Abweichungsstatus</th>
                    <th>Entscheidung</th>
                    <th class="irm-col-actions">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($missingItems)): ?>
                    <tr>
                        <td colspan="5" class="empty-cell">Alle Soll-Berechtigungen sind im Zielsystem vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($missingItems as $item): ?>
                        <tr>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-warning"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="confirmed">
                                            <button type="submit" class="btn btn-xs btn-secondary" title="Kenntnisnahme bestätigen">
                                                <?= svg_icon('check') ?> Bestätigen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card irm-card-success">
    <div class="card-header irm-header-success">
        <h2 class="irm-heading-icon">
            <?= svg_icon('check-circle') ?> Konforme Berechtigungen (Soll = Ist) (<?= (int) count($conformItems) ?>)
        </h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Berechtigung</th>
                    <th>Risiko</th>
                    <th>Entscheidung</th>
                    <th class="irm-col-actions">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($conformItems)): ?>
                    <tr>
                        <td colspan="5" class="empty-cell">Keine konformen Berechtigungen.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($conformItems as $item): ?>
                        <?php
                        $conformRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($conformRowClass) ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div class="action-group">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php else: ?>
<div class="card irm-card-warning mb-lg">
    <div class="card-header irm-header-warning">
        <h2 class="irm-heading-icon">
            <?= svg_icon('warning', ['class' => 'text-warning']) ?> Direkte Sonderberechtigungen &amp; Ausnahmen (<?= (int) count($exceptionItems) ?>)
        </h2>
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
                    <th class="irm-col-actions">Prüfaktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exceptionItems)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell">Keine Sonderberechtigungen (Ausnahmen) für diese Anwendung vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($exceptionItems as $item): ?>
                        <?php
                        $excRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($excRowClass) ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td><?= e($item->validUntil ?? 'Unbefristet') ?></td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted irm-subtext-xs"><?= e($item->comment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div class="action-group">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-secondary" title="Zugriff bestätigen"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger" title="Zugriff sofort entziehen"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2>Stellenbasierte Standard-Berechtigungen (Sollkonzept) (<?= (int) count($standardItems) ?>)</h2>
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
                    <th class="irm-col-actions">Prüfaktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($standardItems)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell">Keine stellenbasierten Berechtigungen vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($standardItems as $item): ?>
                        <?php
                        $stdRowClass = match ($item->decision) {
                            \App\Enums\IrmDecision::REVOKED   => 'irm-row-revoked',
                            \App\Enums\IrmDecision::CONFIRMED => 'irm-row-confirmed',
                            default                           => '',
                        };
                        ?>
                        <tr class="<?= e($stdRowClass) ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted irm-subtext"><?= e($item->userEmail) ?></div>
                            </td>
                            <td><?= e($item->sourcePositionName ?? '–') ?></td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono irm-code-sm"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge <?= e($item->riskLevel?->badgeClass() ?? 'badge-neutral') ?>">
                                    <?= e($item->riskLevel?->label() ?? '–') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($item->decision->badgeClass()) ?>">
                                    <?= e($item->decision->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div class="action-group">
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-secondary"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= (int) $campaign->id ?>/decide" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= (int) $item->id ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> Zurücksetzen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
