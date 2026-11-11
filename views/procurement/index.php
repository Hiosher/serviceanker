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
<div class="mb-4 flex-between">
    <div>
        <h1 class="h2 mb-1">Anwendungsbeschaffung &amp; Software-Onboarding</h1>
        <p class="text-muted mb-0">
            Mehrstufiges Prüf-, Compliance- und Einführungsverfahren für neue Anwendungen &amp; Cloud-/SaaS-Lösungen inkl. KI-Dokumentenanalyse (TOMs/AVV) und Revisions-PDF.
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if (\App\Core\Session::hasPermission('procurement.reporting') || \App\Core\Session::get('role_slug') === 'admin'): ?>
            <a href="/app-procurement/reporting" class="btn btn-outline btn-sm">
                <?= svg_icon('activity') ?> SLA- &amp; Prozess-Reporting
            </a>
        <?php endif; ?>
        <?php if ($canManageBlueprints): ?>
            <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm">
                <?= svg_icon('sliders') ?> Prozess-Blueprints konfigurieren
            </a>
        <?php endif; ?>
        <?php if (\App\Core\Session::hasPermission('procurement.create') || \App\Core\Session::get('role_slug') === 'admin'): ?>
            <a href="/app-procurement/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Neue Anwendung beantragen
            </a>
        <?php endif; ?>
    </div>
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

<!-- Schnellauswahl Tabs -->
<div class="d-flex gap-2 mb-3 flex-wrap align-items-center">
    <a href="/app-procurement?tab=all" class="btn btn-sm <?= ($activeTab === 'all' || $activeTab === '') ? 'btn-primary' : 'btn-outline' ?>">
        Alle Verfahren
    </a>
    <a href="/app-procurement?tab=pending" class="btn btn-sm <?= $activeTab === 'pending' ? 'btn-primary' : 'btn-outline' ?>">
        ⚡ Meine offenen Prüfungen
        <?php if (!empty($pendingCount)): ?>
            <span class="badge badge-warning ml-1" style="font-size:0.75rem;"><?= e((string) $pendingCount) ?></span>
        <?php endif; ?>
    </a>
    <a href="/app-procurement?tab=mine" class="btn btn-sm <?= $activeTab === 'mine' ? 'btn-primary' : 'btn-outline' ?>">
        Nur meine Anträge
    </a>
</div>

<!-- Filter & Suche -->
<div class="card mb-4">
    <div class="card-body">
        <form method="get" action="/app-procurement" class="d-flex gap-3 align-items-end flex-wrap">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">

            <div class="form-group mb-0">
                <label for="f_status" class="form-label-sm">Verfahrensstatus</label>
                <select id="f_status" name="status" class="form-control form-control-sm" onchange="this.form.submit()">
                    <option value="">– Alle Status –</option>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0 flex-grow-1">
                <label for="f_q" class="form-label-sm">Suche (Vorgangs-Nr., Anwendung, Hersteller)</label>
                <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                       placeholder="z. B. APP-2026, Miro, Atlassian, SAP..."
                       value="<?= e($searchQuery) ?>">
            </div>

            <button type="submit" class="btn btn-secondary btn-sm">Filtern</button>
            <?php if ($selectedStatus !== '' || $searchQuery !== '' || $activeTab !== 'all'): ?>
                <a href="/app-procurement?tab=all" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </form>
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
                    <th>Betriebsmodell</th>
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
                                <span class="badge badge-secondary"><?= e($req->deploymentModel->label()) ?></span>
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
