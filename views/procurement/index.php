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
?>

<!-- Filter, Schnellansichten & Aktionen -->
<div class="card mb-4">
    <div class="card-body">
        <div class="proc-toolbar" style="margin-bottom: 0;">
            <!-- Bereich 1 (Links): Filter & Suche -->
            <form method="get" action="/app-procurement" class="proc-toolbar-actions">
                <input type="hidden" name="tab" value="<?= e($activeTab) ?>">

                <select id="f_status" name="status" class="form-control form-control-sm" data-auto-submit="true" aria-label="Status filtern">
                    <option value="">– Alle Status –</option>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $selectedStatus === $st->value ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                       placeholder="z. B. APP-2026, Office ..."
                       aria-label="Beschaffungsverfahren durchsuchen"
                       value="<?= e($searchQuery) ?>">

                <button type="submit" class="btn btn-secondary btn-sm">
                    <?= svg_icon('filter') ?> Filtern
                </button>
                <?php if ($selectedStatus !== '' || $searchQuery !== '' || ($activeTab !== 'all' && $activeTab !== '')): ?>
                    <a href="/app-procurement" class="btn btn-outline btn-sm" title="Filter zurücksetzen">Zurücksetzen</a>
                <?php endif; ?>
            </form>

            <!-- Bereich 2 (Mittig): Schnellansichten / Tabs -->
            <nav class="proc-tabs" aria-label="Schnellansichten">
                <a href="/app-procurement?tab=all<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
                   class="proc-tab-link <?= ($activeTab === 'all' || $activeTab === '') ? 'is-active' : '' ?>">
                    Alle Verfahren
                </a>

                <a href="/app-procurement?tab=pending<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
                   class="proc-tab-link <?= $activeTab === 'pending' ? 'is-active' : '' ?>">
                    <?= svg_icon('zap') ?> Meine offenen Prüfungen
                    <?php if (!empty($pendingCount)): ?>
                        <span class="badge badge-warning"><?= e((string) $pendingCount) ?></span>
                    <?php endif; ?>
                </a>

                <a href="/app-procurement?tab=mine<?= $selectedStatus !== '' ? '&status=' . urlencode($selectedStatus) : '' ?><?= $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '' ?>"
                   class="proc-tab-link <?= $activeTab === 'mine' ? 'is-active' : '' ?>">
                    Nur meine Anträge
                </a>
            </nav>

            <!-- Bereich 3 (Rechts): Auswertung, Vorlagen & Neuer Antrag -->
            <div class="proc-toolbar-actions">
                <?php if (\App\Core\Session::hasPermission('procurement.reporting') || \App\Core\Session::get('role_slug') === 'admin'): ?>
                    <a href="/app-procurement/reporting" class="btn btn-outline btn-sm" title="Frist- &amp; Prozessauswertung">
                        <?= svg_icon('pie-chart') ?> Auswertung
                    </a>
                <?php endif; ?>
                <?php if ($canManageBlueprints): ?>
                    <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm" title="Prozessvorlagen verwalten" aria-label="Prozessvorlagen verwalten">
                        <?= svg_icon('sliders') ?>
                    </a>
                <?php endif; ?>
                <?php if (\App\Core\Session::hasPermission('procurement.create') || \App\Core\Session::get('role_slug') === 'admin'): ?>
                    <a href="/app-procurement/create" class="btn btn-primary btn-sm">
                        <?= svg_icon('plus') ?> Neue Anwendung beantragen
                    </a>
                <?php endif; ?>
            </div>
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
                    <th>Anwendung</th>
                    <th>Antragsteller</th>
                    <th>Bearbeitungsfrist</th>
                    <th>Status</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($requests === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted">
                            Keine Beschaffungsverfahren gefunden. Starte ein neues Verfahren über „Neue Anwendung beantragen“.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($requests as $req): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>">
                                    <code><?= e($req->requestNumber) ?></code>
                                </a>
                            </td>
                            <td>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="ticket-title-link">
                                    <strong><?= e($req->applicationName) ?></strong>
                                    <?php if ($req->targetVersion): ?>
                                        <span class="text-muted small">(<?= e($req->targetVersion) ?>)</span>
                                    <?php endif; ?>
                                </a>
                            </td>
                            <td>
                                <?= e($req->requesterName ?? ('Benutzer #' . $req->requesterUserId)) ?>
                                <?php if ($req->serviceCenterName): ?>
                                    <div class="text-muted small"><?= e($req->serviceCenterName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($req->status === \App\Enums\ProcurementStatus::DRAFT): ?>
                                    <span class="badge badge-neutral">Keine Frist</span>
                                    <div class="text-muted small">Entwurf</div>
                                <?php elseif ($req->isSlaPaused() || $req->status === \App\Enums\ProcurementStatus::CLARIFICATION_NEEDED): ?>
                                    <span class="badge badge-warning">Frist pausiert</span>
                                    <div class="text-muted small">Rückfrage offen</div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::COMPLETED): ?>
                                    <?php
                                    $isBreached = $req->getSlaStatus() === \App\Enums\ProcurementSlaStatus::BREACHED;
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $pct = (int) round($req->getSlaConsumedPercentage());
                                    ?>
                                    <span class="badge <?= $isBreached ? 'badge-danger' : 'badge-success' ?>">
                                        <?= $isBreached ? 'Frist überschritten' : 'Frist eingehalten' ?>
                                    </span>
                                    <div class="text-muted small"><?= e((string) $pct) ?> % ausgeschöpft (<?= e((string) $netDays) ?> Tage)</div>
                                <?php elseif ($req->status === \App\Enums\ProcurementStatus::REJECTED || $req->status === \App\Enums\ProcurementStatus::CANCELLED): ?>
                                    <span class="badge badge-neutral">Beendet</span>
                                <?php else: ?>
                                    <?php
                                    $slaStat = $req->getSlaStatus();
                                    $netDays = (int) ceil($req->calculateNetBusinessMinutes() / 1440);
                                    $targetDays = (int) ceil($req->getSlaTargetMinutes() / 1440);
                                    $pct = min(100, max(0, (int) round($req->getSlaConsumedPercentage())));
                                    $barMod = $slaStat === \App\Enums\ProcurementSlaStatus::BREACHED
                                        ? 'proc-progress-fill-danger'
                                        : ($slaStat === \App\Enums\ProcurementSlaStatus::WARNING ? 'proc-progress-fill-warning' : 'proc-progress-fill-success');
                                    ?>
                                    <span class="badge <?= e($slaStat->badgeClass()) ?>">
                                        <?= e($slaStat->label()) ?>
                                    </span>
                                    <div class="proc-progress-track mt-1" aria-hidden="true">
                                        <div class="proc-progress-fill <?= e($barMod) ?>" style="width: <?= e((string) $pct) ?>%;"></div>
                                    </div>
                                    <?php if ($slaStat === \App\Enums\ProcurementSlaStatus::BREACHED): ?>
                                        <div class="small text-danger">+<?= e((string) max(1, $netDays - $targetDays)) ?> Tage Verzug</div>
                                    <?php else: ?>
                                        <div class="text-muted small">Tag <?= e((string) max(1, $netDays)) ?> von <?= e((string) $targetDays) ?></div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($req->status->badgeClass()) ?>">
                                    <?= e($req->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right" style="white-space: nowrap;">
                                <?php if ($req->status === \App\Enums\ProcurementStatus::DRAFT): ?>
                                    <a href="/app-procurement/<?= e((string) $req->id) ?>/edit" class="btn btn-outline btn-sm" title="Entwurf weiterbearbeiten">
                                        <?= svg_icon('edit') ?> Bearbeiten
                                    </a>
                                <?php endif; ?>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>" class="btn btn-outline btn-sm">
                                    Öffnen
                                </a>
                                <a href="/app-procurement/<?= e((string) $req->id) ?>/pdf" class="btn btn-outline btn-sm" title="Beschaffungs-PDF herunterladen">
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
