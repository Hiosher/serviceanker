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

// Aufteilung nach Kategorien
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
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <a href="/irm/certification" class="btn btn-sm btn-outline">&larr; Zurück zur Kampagnenübersicht</a>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center;">
        <span class="badge <?= $campaign->campaignType->badgeClass() ?>"><?= e($campaign->campaignType->label()) ?></span>
        <span class="badge <?= $campaign->status->badgeClass() ?>"><?= $campaign->status->label() ?></span>
        <span class="text-muted">Frist: <strong><?= e($campaign->deadline) ?></strong></span>
    </div>
</div>

<?php if ($campaign->status === \App\Enums\IrmCampaignStatus::COMPLETED): ?>
    <div class="alert alert-success" style="margin-bottom: 1.25rem; display: flex; align-items: center; gap: 0.75rem;">
        <?= svg_icon('check-circle', ['style' => 'width: 24px; height: 24px; flex-shrink: 0;']) ?>
        <div>
            <strong>Rezertifizierungs-Kampagne abgeschlossen</strong><br>
            <span style="font-size: 0.85rem;">Alle Berechtigungsprüfungen wurden vollständig durchgeführt. Diese Kampagne ist geschlossen und revisionssicher archiviert. Nachträgliche Änderungen sind nicht mehr zulässig.</span>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Access Review: <?= e($campaign->name) ?></h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Anwendung: <strong><?= e($campaign->ciName) ?></strong> &bull; Prüfer: <?= e($campaign->reviewerName) ?>
                <?php if ($campaign->targetSnapshotName): ?>
                    &bull; Ist-Stand Snapshot: <strong><?= e($campaign->targetSnapshotName) ?></strong>
                <?php endif; ?>
            </p>
        </div>
        <div style="text-align: right;">
            <div style="font-size: 1.15rem; font-weight: 700;">
                <?= $campaign->totalItems - $campaign->pendingItems ?> / <?= $campaign->totalItems ?> geprüft
            </div>
            <small class="text-muted"><?= $campaign->pendingItems ?> Entscheidungen ausstehend</small>
        </div>
    </div>

    <?php if ($isSollIst): ?>
    <!-- Soll-Ist Statistik-Karten -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; padding: 1.25rem; background: var(--bg-body); border-top: 1px solid var(--border-color);">
        <div style="padding: 0.75rem 1rem; border-radius: 6px; background: #fef2f2; border: 1px solid #fecaca;">
            <div style="font-size: 0.8rem; font-weight: 700; color: #991b1b; text-transform: uppercase;">
                <?= svg_icon('alert-triangle') ?> Ist ohne Soll (Wildwuchs)
            </div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #b91c1c;"><?= count($unauthorizedItems) ?></div>
            <small style="color: #991b1b;">Entzug oder Legitimierung prüfen</small>
        </div>

        <div style="padding: 0.75rem 1rem; border-radius: 6px; background: #fff1f2; border: 1px solid #ffe4e6;">
            <div style="font-size: 0.8rem; font-weight: 700; color: #9f1239; text-transform: uppercase;">
                <?= svg_icon('user-x') ?> Verwaiste Konten (Orphans)
            </div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #be123c;"><?= count($orphanItems) ?></div>
            <small style="color: #9f1239;">Kein ServiceAnker-Benutzer</small>
        </div>

        <div style="padding: 0.75rem 1rem; border-radius: 6px; background: #fffbeb; border: 1px solid #fde68a;">
            <div style="font-size: 0.8rem; font-weight: 700; color: #92400e; text-transform: uppercase;">
                <?= svg_icon('help-circle') ?> Soll ohne Ist (Fehlend)
            </div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #b45309;"><?= count($missingItems) ?></div>
            <small style="color: #92400e;">Im Zielsystem nicht vergeben</small>
        </div>

        <div style="padding: 0.75rem 1rem; border-radius: 6px; background: #f0fdf4; border: 1px solid #bbf7d0;">
            <div style="font-size: 0.8rem; font-weight: 700; color: #166534; text-transform: uppercase;">
                <?= svg_icon('check-circle') ?> Konform (Soll = Ist)
            </div>
            <div style="font-size: 1.5rem; font-weight: 800; color: #15803d;"><?= count($conformItems) ?></div>
            <small style="color: #166534;">Durch Stelle oder Ausnahme gedeckt</small>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($isSollIst): ?>
<!-- ========================================================================= -->
<!-- SOLL-IST REVIEW: 4 KATEGORIEN MIT FOKUS AUF WILDWUCHS & VERWAIST -->
<!-- ========================================================================= -->

<!-- 1. Unberechtigt / Wildwuchs (Ist ohne Soll) – HÖCHSTE PRIORITÄT -->
<div class="card" style="margin-bottom: 1.5rem; border-left: 5px solid var(--danger);">
    <div class="card-header" style="background: #fef2f2;">
        <h2 style="color: #991b1b; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('alert-octagon') ?> Unberechtigte Berechtigungen &amp; Wildwuchs (<?= count($unauthorizedItems) ?>)
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem; color: #b91c1c;">
            Diese Berechtigungen existieren im Zielsystem, sind aber <strong>weder durch eine organisatorische Stelle noch durch eine dokumentierte Ausnahme genehmigt</strong>!
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter / Konto</th>
                    <th>Zielsystem-Berechtigung</th>
                    <th>Status</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; min-width: 250px;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($unauthorizedItems)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted" style="padding: 1.5rem;">
                            <?= svg_icon('check-circle', ['class' => 'icon text-success']) ?> Kein Berechtigungs-Wildwuchs festgestellt. Alle Zielsystem-Rechte sind legitimiert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($unauthorizedItems as $item): ?>
                        <tr style="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'background: #fee2e2;' : ($item->decision === \App\Enums\IrmDecision::REGULARIZED ? 'background: #e0f2fe;' : '') ?>">
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                                <?php if ($item->comment): ?>
                                    <div class="text-muted" style="font-size: 0.72rem; margin-top: 0.25rem;">
                                        <em><?= e($item->comment) ?></em>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div style="display: flex; gap: 0.35rem; justify-content: flex-end; align-items: center;">
                                            <!-- Entziehen -->
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger" title="Sofortigen Entzug über Berechtigungsmanager beauftragen">
                                                    <?= svg_icon('x') ?> Entziehen
                                                </button>
                                            </form>

                                            <!-- Legitimieren (Ausnahme anlegen) -->
                                            <button type="button" class="btn btn-xs btn-outline" onclick="toggleRegularizeForm(<?= e($item->id) ?>)" title="Nachträglich als Sonderrecht legitimieren">
                                                <?= svg_icon('shield') ?> Legitimieren
                                            </button>
                                        </div>

                                        <!-- Inline-Formular zur Regularisierung -->
                                        <div id="regularize_form_<?= e($item->id) ?>" style="display: none; margin-top: 0.75rem; padding: 0.75rem; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 6px; text-align: left;">
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/regularize">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                
                                                <div style="font-size: 0.8rem; font-weight: 700; color: #0369a1; margin-bottom: 0.35rem;">
                                                    Nachträgliche Ausnahme erfassen (Direct Exception)
                                                </div>
                                                <div style="display: grid; grid-template-columns: 140px 1fr 100px; gap: 0.5rem; align-items: end;">
                                                    <div>
                                                        <label style="font-size: 0.75rem; margin: 0;">Befristet bis</label>
                                                        <input type="date" name="valid_until" class="form-control" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;" value="<?= date('Y-m-d', strtotime('+6 months')) ?>">
                                                    </div>
                                                    <div>
                                                        <label style="font-size: 0.75rem; margin: 0;">Pflicht-Begründung *</label>
                                                        <input type="text" name="justification" class="form-control" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;" placeholder="z. B. Temporäres Projekt X genehmigt" required>
                                                    </div>
                                                    <div>
                                                        <button type="submit" class="btn btn-xs btn-primary" style="width: 100%; height: 28px;">
                                                            Legitimieren
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 2. Verwaiste Konten (Orphans) – HÖCHSTE PRIORITÄT -->
<div class="card" style="margin-bottom: 1.5rem; border-left: 5px solid #be123c;">
    <div class="card-header" style="background: #fff1f2;">
        <h2 style="color: #9f1239; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('user-x') ?> Verwaiste Konten im Zielsystem (<?= count($orphanItems) ?>)
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem; color: #be123c;">
            Diese Konten existieren in der Zielanwendung, können aber <strong>keinem aktiven Mitarbeiter in ServiceAnker zugeordnet werden</strong> (z. B. ehemalige Mitarbeiter, Testkonten, Altlasten).
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Konto-Kennung (Zielsystem)</th>
                    <th>Berechtigung / Rolle</th>
                    <th>Delta-Status</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; width: 220px;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($orphanItems)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted" style="padding: 1.5rem;">Keine verwaisten Konten im Zielsystem gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($orphanItems as $item): ?>
                        <tr style="<?= $item->decision === \App\Enums\IrmDecision::REVOKED ? 'background: #fee2e2;' : '' ?>">
                            <td>
                                <code><?= e($item->userName) ?></code>
                                <?php if ($item->targetAccountName): ?>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->targetAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code><?= e($item->entitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <span class="badge badge-danger"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="revoked">
                                            <button type="submit" class="btn btn-xs btn-danger" title="Konto im Zielsystem löschen / sperren lassen">
                                                <?= svg_icon('trash') ?> Bereinigen / Löschen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 3. Soll ohne Ist (Fehlend) -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header" style="background: #fffbeb;">
        <h2 style="color: #92400e; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('help-circle') ?> Fehlende Berechtigungen (Soll ohne Ist) (<?= count($missingItems) ?>)
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem; color: #b45309;">
            Laut Sollkonzept der Stelle oder Ausnahme genehmigt, im Zielsystem jedoch nicht auffindbar.
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Soll-Berechtigung</th>
                    <th>Delta-Status</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; width: 180px;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($missingItems)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted" style="padding: 1.5rem;">Alle Soll-Berechtigungen sind im Zielsystem vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($missingItems as $item): ?>
                        <tr>
                            <td>
                                <strong><?= e($item->userName) ?></strong>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= e($item->userEmail) ?></div>
                            </td>
                            <td>
                                <strong><?= e($item->entitlementName) ?></strong>
                                <div><code class="text-mono" style="font-size: 0.75rem;"><?= e($item->entitlementIdentifier) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-warning"><?= e($item->deltaStatus->label()) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="confirmed">
                                            <button type="submit" class="btn btn-xs btn-outline" title="Kenntnisnahme">
                                                <?= svg_icon('check') ?> Bestätigen
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 4. Konform (Soll = Ist) -->
<div class="card">
    <div class="card-header" style="background: #f0fdf4;">
        <h2 style="color: #166534; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('check-circle') ?> Konforme Berechtigungen (Soll = Ist) (<?= count($conformItems) ?>)
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem; color: #15803d;">
            Diese Berechtigungen stimmen exakt mit dem Sollkonzept oder einer aktiven Ausnahmegenehmigung überein.
        </p>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Mitarbeiter</th>
                    <th>Berechtigung</th>
                    <th>Risiko</th>
                    <th>Entscheidung</th>
                    <th style="text-align: right; width: 220px;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($conformItems)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted" style="padding: 1.5rem;">Keine konformen Berechtigungen.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($conformItems as $item): ?>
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
                            <td>
                                <span class="badge <?= $item->decision->badgeClass() ?>">
                                    <?= $item->decision->label() ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canReview): ?>
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-primary"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleRegularizeForm(itemId) {
    var el = document.getElementById('regularize_form_' + itemId);
    if (!el) return;
    el.style.display = (el.style.display === 'none' || el.style.display === '') ? 'block' : 'none';
}
</script>

<?php else: ?>
<!-- ========================================================================= -->
<!-- SOLL-SOLL REVIEW (STANDARDFALL OHNE ZIELSYSTEM-SNAPSHOT) -->
<!-- ========================================================================= -->

<!-- 1. Direkte Sonderberechtigungen (Ausnahmen) -->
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
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-primary" title="Zugriff bestätigen"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger" title="Zugriff sofort entziehen"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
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
                                    <?php if ($item->decision === \App\Enums\IrmDecision::PENDING): ?>
                                        <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="confirmed">
                                                <button type="submit" class="btn btn-xs btn-primary"><?= svg_icon('check') ?> Bestätigen</button>
                                            </form>
                                            <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                                <input type="hidden" name="decision" value="revoked">
                                                <button type="submit" class="btn btn-xs btn-danger"><?= svg_icon('x') ?> Entziehen</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" action="/irm/certification/<?= e($campaign->id) ?>/decide" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <input type="hidden" name="item_id" value="<?= e($item->id) ?>">
                                            <input type="hidden" name="decision" value="pending">
                                            <button type="submit" class="btn btn-xs btn-outline" style="font-size: 0.75rem;" title="Entscheidung zur Korrektur zurücksetzen">
                                                <?= svg_icon('rotate-ccw') ?> In Bearbeitung nehmen
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.75rem;">–</span>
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
