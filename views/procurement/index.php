<?php
/**
 * @var list<\App\Models\AppProcurementRequest> $requests
 * @var string $selectedStatus
 * @var string $searchQuery
 * @var string $activeTab
 * @var int $pendingCount
 * @var list<\App\Enums\ProcurementStatus> $statuses
 * @var bool $canViewAll
 * @var bool $canManageBlueprints
 */

$countInReview = 0;
$countApproved = 0;
$countTransitioned = 0;
$totalAnnualBudget = 0.0;

foreach ($requests as $r) {
    if ($r->status === \App\Enums\ProcurementStatus::IN_REVIEW || $r->status === \App\Enums\ProcurementStatus::SUBMITTED) {
        $countInReview++;
    } elseif ($r->status === \App\Enums\ProcurementStatus::APPROVED || $r->status === \App\Enums\ProcurementStatus::APPROVED_WITH_CONDITIONS) {
        $countApproved++;
    } elseif ($r->status === \App\Enums\ProcurementStatus::COMPLETED) {
        $countTransitioned++;
    }
    if ($r->estimatedAnnualCost !== null) {
        $totalAnnualBudget += $r->estimatedAnnualCost;
    }
}
?>
<div class="mb-4">
    <h1 class="h2 mb-1">Anwendungsbeschaffung &amp; Software-Onboarding</h1>
    <p class="text-muted mb-0">
        Mehrstufiges Prüf-, Compliance- und Einführungsverfahren für neue Anwendungen &amp; Cloud-/SaaS-Lösungen inkl. KI-Dokumentenanalyse (TOMs/AVV) und Revisions-PDF.
    </p>
</div>

<!-- KPI-Übersicht -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Verfahren in Fachprüfung</div>
        <div class="stat-value"><?= e((string) $countInReview) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Freigegeben (Vor Go-Live)</div>
        <div class="stat-value"><?= e((string) $countApproved) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">In Betrieb überführt (CMDB/SAM)</div>
        <div class="stat-value"><?= e((string) $countTransitioned) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Geschätztes Jahresvolumen (p. a.)</div>
        <div class="stat-value"><?= e(number_format($totalAnnualBudget, 2, ',', '.')) ?> &euro;</div>
    </div>
</div>

<!-- Filter, Schnellansichten & Aktionen -->
<div class="card mb-4" style="padding: 0.85rem 1.25rem;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
        <!-- Bereich 1 (Links): Filter & Suche -->
        <form method="get" action="/app-procurement" style="display: flex; align-items: center; gap: 0.5rem; margin: 0; flex-wrap: nowrap; flex-shrink: 0;">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">

            <select id="f_status" name="status" class="form-control form-control-sm" onchange="this.form.submit()" style="height: 34px; width: 160px; flex-shrink: 0; margin: 0;">
                <option value="">– Alle Status –</option>
                <?php foreach ($statuses as $st): ?>
                    <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                        <?= e($st->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                   placeholder="z. B. APP-2026, Office, ..."
                   value="<?= e($searchQuery) ?>"
                   style="height: 34px; width: 200px; flex-shrink: 0; margin: 0;">

            <button type="submit" class="btn btn-secondary btn-sm" style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.85rem; margin: 0; white-space: nowrap; flex-shrink: 0;">
                Filtern
            </button>
            <?php if ($selectedStatus !== '' || $searchQuery !== '' || $activeTab !== 'all'): ?>
                <a href="/app-procurement?tab=<?= e($activeTab) ?>" class="btn btn-outline btn-sm" style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.75rem; margin: 0; white-space: nowrap; flex-shrink: 0;" title="Filter zurücksetzen">Zurücksetzen</a>
            <?php endif; ?>
        </form>

        <!-- Bereich 2 (Mittig): Schnellansichten / Tabs -->
        <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: nowrap; justify-content: center;">
            <a href="/app-procurement?tab=all<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="btn btn-sm <?= ($activeTab === 'all' || $activeTab === '') ? 'btn-primary' : 'btn-outline' ?>"
               style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.85rem; margin: 0; white-space: nowrap;">
                Alle Verfahren
            </a>

            <a href="/app-procurement?tab=pending<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="btn btn-sm <?= $activeTab === 'pending' ? 'btn-primary' : 'btn-outline' ?>"
               style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.85rem; margin: 0; white-space: nowrap;">
                ⚡ Meine offenen Prüfungen
                <?php if (!empty($pendingCount)): ?>
                    <span class="badge badge-warning" style="font-size: 0.75rem; margin-left: 0.35rem; padding: 0.15rem 0.45rem; line-height: 1;"><?= e((string) $pendingCount) ?></span>
                <?php endif; ?>
            </a>

            <a href="/app-procurement?tab=mine<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
               class="btn btn-sm <?= $activeTab === 'mine' ? 'btn-primary' : 'btn-outline' ?>"
               style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.85rem; margin: 0; white-space: nowrap;">
                Nur meine Anträge
            </a>
        </div>

        <!-- Bereich 3 (Rechts): Reporting, Konfiguration & Neuer Antrag -->
        <div style="display: flex; align-items: center; gap: 0.5rem; justify-content: flex-end; flex-wrap: nowrap; flex-shrink: 0;">
            <?php if (\App\Core\Session::hasPermission('procurement.reporting') || \App\Core\Session::get('role_slug') === 'admin'): ?>
                <a href="/app-procurement/reporting" class="btn btn-outline btn-sm" style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.85rem; margin: 0; white-space: nowrap;" title="SLA- &amp; Prozess-Reporting">
                    <?= svg_icon('pie-chart', ['style' => 'width:15px;height:15px;vertical-align:-2px;margin-right:4px;']) ?> SLA- &amp; Prozess-Reporting
                </a>
            <?php endif; ?>
            <?php if ($canManageBlueprints): ?>
                <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm" style="height: 34px; width: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0; margin: 0;" title="Prozess-Blueprints verwalten">
                    <?= svg_icon('sliders', ['style' => 'width:15px;height:15px;']) ?>
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('procurement.create') || \App\Core\Session::get('role_slug') === 'admin'): ?>
                <a href="/app-procurement/create" class="btn btn-primary btn-sm" style="height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 0.95rem; margin: 0; white-space: nowrap;">
                    <?= svg_icon('plus', ['style' => 'width:15px;height:15px;vertical-align:-2px;margin-right:4px;']) ?> Neue Anwendung beantragen
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Verfahrenstabelle -->
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Vorgangs-Nr.</th>
                    <th>Anwendung &amp; Hersteller</th>
                    <th>SLA-Einhaltung</th>
                    <th>Antragsteller</th>
                    <th>Schätzkosten (3J-TCO)</th>
                    <th>Status</th>
                    <th class="text-right">Dossier &amp; PDF</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($requests === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">
                            Keine Beschaffungsverfahren gefunden. Starten Sie ein neues Onboarding-Verfahren über „Neue Anwendung beantragen“.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="font-weight-bold">
                                    <code><?= e($req->requestNumber) ?></code>
                                </a>
                                <div class="text-muted small"><?= e($req->createdAt->format('Y-m-d')) ?></div>
                            </td>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="font-weight-bold">
                                    <?= e($req->applicationName) ?>
                                    <?php if ($req->targetVersion): ?>
                                        <span class="text-muted small">(<?= e($req->targetVersion) ?>)</span>
                                    <?php endif; ?>
                                </a>
                                <div class="text-muted small">
                                    Hersteller: <strong><?= e($req->vendorName) ?></strong> &middot; <?= e($req->title) ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($req->status === \App\Enums\ProcurementStatus::DRAFT): ?>
                                    <span class="badge badge-light text-muted">Keine Frist</span>
                                    <div class="text-muted small">Entwurf</div>
                                <?php elseif ($req->isSlaPaused() || $req->status === \App\Enums\ProcurementStatus::CLARIFICATION_NEEDED): ?>
                                    <span class="badge badge-warning">Pausiert</span>
                                    <div class="text-muted small">Rückfrage offen</div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::COMPLETED): ?>
                                    <?php
                                    $isBreached = $req->getSlaStatus() === \App\Enums\ProcurementSlaStatus::BREACHED;
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $pct = $req->getSlaConsumedPercentage();
                                    ?>
                                    <span class="badge <?= $isBreached ? 'badge-danger' : 'badge-success' ?>">
                                        <?= $isBreached ? 'Frist überschritten' : 'Eingehalten' ?>
                                    </span>
                                    <div class="text-muted small"><?= $pct ?>% verbraucht (<?= $netDays ?> d)</div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::REJECTED || $req->status === \App\Enums\ProcurementStatus::CANCELLED): ?>
                                    <span class="badge badge-secondary">Beendet</span>
                                <?php else: ?>
                                    <?php
                                    $slaStat = $req->getSlaStatus();
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $targetDays = (int) ceil($req->getSlaTargetMinutes() / 1440);
                                    ?>
                                    <span class="badge <?= e($slaStat->badgeClass()) ?>">
                                        <?= e($slaStat->label()) ?>
                                    </span>
                                    <?php if ($slaStat === \App\Enums\ProcurementSlaStatus::BREACHED): ?>
                                        <div class="text-muted small text-danger font-weight-bold">+<?= max(1, $netDays - $targetDays) ?> d Verzug</div>
                                    <?php else: ?>
                                        <div class="text-muted small">Tag <?= max(1, $netDays) ?> / <?= $targetDays ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($req->requesterName ?? ('User #' . $req->requesterUserId)) ?>
                                <?php if ($req->serviceCenterName): ?>
                                    <div class="text-muted small"><?= e($req->serviceCenterName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= e(number_format($req->calculateThreeYearTco(), 2, ',', '.')) ?> <?= e($req->currency) ?></strong>
                                <?php if ($req->estimatedUsersCount !== null): ?>
                                    <div class="text-muted small">ca. <?= e((string) $req->estimatedUsersCount) ?> Nutzer</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($req->status->badgeClass()) ?>">
                                    <?= e($req->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right" style="white-space:nowrap;">
                                <?php if ($req->status === \App\Enums\ProcurementStatus::DRAFT): ?>
                                    <a href="/app-procurement/<?= e((string) $req->id) ?>/edit" class="btn btn-primary btn-sm" title="Entwurf bearbeiten & einreichen">
                                        ✏️ Bearbeiten
                                    </a>
                                <?php endif; ?>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="btn btn-outline btn-sm">
                                    Dossier öffnen
                                </a>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>/pdf" class="btn btn-outline btn-sm" title="Vollständiges Beschaffungs-PDF herunterladen">
                                    <?= svg_icon('file-text') ?> PDF
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
