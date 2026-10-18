<?php
/**
 * @var \App\DTOs\Csat\CsatMetricsDto $metrics
 * @var list<\App\Models\TicketFeedback> $feedbacks
 * @var int $totalFeedbacks
 * @var int $currentPage
 * @var int $totalPages
 * @var \App\DTOs\Csat\CsatReportFilterDto $filter
 * @var string $dateFromStr
 * @var string $dateToStr
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 * @var list<\App\Models\User> $agents
 * @var \App\DTOs\Csat\CsatConfigurationDto $globalConfig
 * @var bool $canManage
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Zufriedenheit (CSAT)</h2>
        </div>
        <div style="display:flex;gap:0.5rem;align-items:center;">
            <?php if ($canManage): ?>
                <a href="/admin/settings" class="btn btn-outline btn-sm">
                    <?= svg_icon('edit') ?> Systemeinstellungen
                </a>
            <?php endif; ?>
            <a href="/reports" class="btn btn-primary btn-sm">
                <?= svg_icon('download') ?> Berichtexport
            </a>
        </div>
    </div>
</div>

<?php if (!$globalConfig->enabled): ?>
    <div class="card mb-lg" style="background:#fffbeb;border:1px solid #fde68a;padding:1rem 1.25rem;">
        <div style="display:flex;align-items:center;gap:0.75rem;">
            <span style="color:#d97706;"><?= svg_icon('warning', ['style' => 'width:24px;height:24px;']) ?></span>
            <div style="flex:1;">
                <strong style="color:#92400e;">CSAT ist global deaktiviert</strong>
                <div style="font-size:0.85rem;color:#b45309;margin-top:2px;">
                    Aktuell werden nach dem Lösen oder Schließen von Tickets systemweit keine Feedback-Einladungen versendet.
                </div>
            </div>
            <?php if ($canManage): ?>
                <a href="/admin/settings" class="btn btn-sm btn-outline" style="border-color:#d97706;color:#92400e;">
                    Aktivieren
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- KPI-Kennzahlen -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Durchschnitt</div>
        <div class="stat-value" style="display:flex;align-items:center;gap:0.4rem;">
            <?= e(number_format($metrics->averageRating, 1, ',', '.')) ?>
            <span style="color:#f59e0b;font-size:1.25rem;"><?= svg_icon('star-filled', ['style' => 'width:22px;height:22px;']) ?></span>
        </div>
        <div class="stat-meta">Skala 1,0 bis 5,0 Sterne</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Rücklaufquote</div>
        <div class="stat-value text-info"><?= e($metrics->responseRatePercent) ?>%</div>
        <div class="stat-meta"><?= e($metrics->totalResponses) ?> von <?= e($metrics->totalInvitations) ?> Umfragen</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Zufriedene Melder</div>
        <div class="stat-value text-success"><?= e($metrics->positiveRatePercent) ?>%</div>
        <div class="stat-meta">Bewertungen mit 4 oder 5 Sternen</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Net CSAT Score</div>
        <div class="stat-value <?= $metrics->netCsatScore >= 0 ? 'text-success' : 'text-danger' ?>">
            <?= ($metrics->netCsatScore > 0 ? '+' : '') . e(number_format($metrics->netCsatScore, 1, ',', '.')) ?>%
        </div>
        <div class="stat-meta">% Positiv minus % Negativ</div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <!-- Stern-Verteilung -->
    <div class="card">
        <div class="card-header">
            <h3>Sternverteilung</h3>
        </div>
        <div class="card-body">
            <div style="display:flex;flex-direction:column;gap:0.75rem;">
                <?php for ($s = 5; $s >= 1; $s--): ?>
                    <?php
                    $count = $metrics->ratingBreakdown[$s] ?? 0;
                    $pct = $metrics->totalResponses > 0 ? round(($count / $metrics->totalResponses) * 100, 1) : 0.0;
                    ?>
                    <div style="display:flex;align-items:center;gap:0.75rem;font-size:0.88rem;">
                        <span style="width:70px;display:flex;align-items:center;gap:0.25rem;font-weight:600;">
                            <?= $s ?> <?= svg_icon('star-filled', ['style' => 'width:15px;height:15px;color:#f59e0b;']) ?>
                        </span>
                        <div style="flex:1;background:#e2e8f0;height:12px;border-radius:6px;overflow:hidden;">
                            <div style="background:#f59e0b;height:100%;width:<?= $pct ?>%;border-radius:6px;transition:width 0.3s ease;"></div>
                        </div>
                        <span class="text-mono text-muted" style="width:45px;text-align:right;">
                            <?= $pct ?>%
                        </span>
                        <span class="text-muted" style="width:40px;text-align:right;font-size:0.8rem;">
                            (<?= $count ?>)
                        </span>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    <!-- Filtermaske -->
    <div class="card">
        <div class="card-header">
            <h3>Filter</h3>
        </div>
        <div class="card-body">
            <form method="get" action="/admin/csat" class="form-stack">
                <div class="grid-two-col">
                    <div class="form-group mb-sm">
                        <label for="date_from">Von</label>
                        <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFromStr) ?>">
                    </div>
                    <div class="form-group mb-sm">
                        <label for="date_to">Bis</label>
                        <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateToStr) ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-sm">
                        <label for="service_center_id">Service-Center</label>
                        <select id="service_center_id" name="service_center_id" class="form-control">
                            <option value="">Alle Service-Center</option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                                    <?= e($sc->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-sm">
                        <label for="rating">Bewertung</label>
                        <select id="rating" name="rating" class="form-control">
                            <option value="">Alle Sterne</option>
                            <option value="5" <?= $filter->rating === 5 ? 'selected' : '' ?>>5 Sterne (Sehr zufrieden)</option>
                            <option value="4" <?= $filter->rating === 4 ? 'selected' : '' ?>>4 Sterne (Zufrieden)</option>
                            <option value="3" <?= $filter->rating === 3 ? 'selected' : '' ?>>3 Sterne (Neutral)</option>
                            <option value="2" <?= $filter->rating === 2 ? 'selected' : '' ?>>2 Sterne (Unzufrieden)</option>
                            <option value="1" <?= $filter->rating === 1 ? 'selected' : '' ?>>1 Stern (Sehr unzufrieden)</option>
                        </select>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-sm">
                        <label for="catalog_item_id">Leistung</label>
                        <select id="catalog_item_id" name="catalog_item_id" class="form-control">
                            <option value="">Alle Leistungen</option>
                            <?php foreach ($catalogItems as $item): ?>
                                <option value="<?= e($item->id) ?>" <?= $filter->catalogItemId === $item->id ? 'selected' : '' ?>>
                                    <?= e($item->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-sm">
                        <label for="agent_id">Bearbeiter</label>
                        <select id="agent_id" name="agent_id" class="form-control">
                            <option value="">Alle Bearbeiter</option>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= e($agent->id) ?>" <?= $filter->agentId === $agent->id ? 'selected' : '' ?>>
                                    <?= e($agent->fullName()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div style="display:flex;gap:0.5rem;align-items:center;margin-top:0.75rem;">
                    <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                    <a href="/admin/csat" class="btn btn-outline btn-sm">Zurücksetzen</a>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Einzelergebnisse & Feedback-Tabelle -->
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h3>Kundenfeedback (<?= e($totalFeedbacks) ?>)</h3>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Vorgang</th>
                    <th>Service-Center</th>
                    <th>Leistung</th>
                    <th>Bearbeiter</th>
                    <th>Bewertung</th>
                    <th>Kommentar</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($feedbacks === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding:2.5rem;">
                            Keine Feedback-Einträge für die gewählten Filterkriterien vorhanden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($feedbacks as $fb): ?>
                        <tr>
                            <td class="text-mono" style="font-size:0.8rem;white-space:nowrap;">
                                <?php if ($fb->submittedAt !== null): ?>
                                    <?= e(\App\Core\View::formatLocal($fb->submittedAt, 'd.m.Y H:i')) ?>
                                <?php else: ?>
                                    <span class="text-muted" title="Eingeladen am <?= e(\App\Core\View::formatLocal($fb->createdAt, 'd.m.Y')) ?>">Ausstehend</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($fb->ticketId) ?>" class="text-mono fw-bold">
                                    <?= e($fb->ticketNumber ?? '#' . $fb->ticketId) ?>
                                </a>
                                <?php if ($fb->ticketTitle !== null): ?>
                                    <div class="text-muted" style="font-size:0.78rem;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                        <?= e($fb->ticketTitle) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral" style="font-size:0.75rem;">
                                    <?= e($fb->serviceCenterName ?? '–') ?>
                                </span>
                            </td>
                            <td style="font-size:0.85rem;">
                                <?= e($fb->catalogItemName ?? 'Direktmeldung') ?>
                            </td>
                            <td style="font-size:0.85rem;">
                                <?= e($fb->agentName ?? '– Nicht zugewiesen –') ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if ($fb->rating !== null): ?>
                                    <span style="display:inline-flex;gap:2px;color:#f59e0b;" title="<?= e($fb->rating) ?> von 5 Sternen">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <?= svg_icon($i <= $fb->rating ? 'star-filled' : 'star', ['style' => 'width:16px;height:16px;color:' . ($i <= $fb->rating ? '#f59e0b' : '#cbd5e1') . ';']) ?>
                                        <?php endfor; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Offen</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.85rem;max-width:300px;">
                                <?php if ($fb->comment !== null && $fb->comment !== ''): ?>
                                    <span title="<?= e($fb->comment) ?>">&bdquo;<?= e($fb->comment) ?>&ldquo;</span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Paginierung -->
    <?php if ($totalPages > 1): ?>
        <div class="card-footer flex-between" style="padding:0.75rem 1.25rem;">
            <div class="text-muted" style="font-size:0.85rem;">
                Seite <?= e($currentPage) ?> von <?= e($totalPages) ?>
            </div>
            <div style="display:flex;gap:0.35rem;">
                <?php if ($currentPage > 1): ?>
                    <a href="?page=<?= $currentPage - 1 ?>&date_from=<?= urlencode($dateFromStr) ?>&date_to=<?= urlencode($dateToStr) ?>&service_center_id=<?= urlencode((string)$filter->serviceCenterId) ?>&rating=<?= urlencode((string)$filter->rating) ?>" class="btn btn-outline btn-sm">&larr; Vorherige</a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="?page=<?= $currentPage + 1 ?>&date_from=<?= urlencode($dateFromStr) ?>&date_to=<?= urlencode($dateToStr) ?>&service_center_id=<?= urlencode((string)$filter->serviceCenterId) ?>&rating=<?= urlencode((string)$filter->rating) ?>" class="btn btn-outline btn-sm">Nächste &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
