<?php
declare(strict_types=1);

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

$baseQuery = [
    'date_from'         => $dateFromStr,
    'date_to'           => $dateToStr,
    'service_center_id' => $filter->serviceCenterId !== null ? (string) $filter->serviceCenterId : '',
    'rating'            => $filter->rating !== null ? (string) $filter->rating : '',
    'catalog_item_id'   => $filter->catalogItemId !== null ? (string) $filter->catalogItemId : '',
    'agent_id'          => $filter->agentId !== null ? (string) $filter->agentId : '',
];
?>
<div id="admin-csat-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= (int) $totalFeedbacks ?> Bewertungen</span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($canManage): ?>
                <a href="/admin/settings" class="btn btn-outline btn-sm">
                    <?= svg_icon('edit') ?> Systemeinstellungen
                </a>
            <?php endif; ?>
            <a href="/reports" class="btn btn-secondary btn-sm">
                <?= svg_icon('download') ?> Berichtexport
            </a>
        </div>
    </div>

    <?php if (!$globalConfig->enabled): ?>
        <div class="adm-csat-disabled-banner mb-lg">
            <div class="adm-csat-disabled-content">
                <span class="adm-csat-disabled-icon"><?= svg_icon('warning', ['class' => 'adm-csat-icon-lg']) ?></span>
                <div class="adm-csat-disabled-text">
                    <strong>CSAT ist global deaktiviert</strong>
                    <div class="adm-csat-disabled-sub">
                        Aktuell werden nach dem Lösen oder Schließen von Tickets systemweit keine Feedback-Einladungen versendet.
                    </div>
                </div>
                <?php if ($canManage): ?>
                    <a href="/admin/settings" class="btn btn-sm btn-outline">
                        Aktivieren
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid-stats mb-lg">
        <div class="card stat-card">
            <div class="stat-label">Durchschnitt</div>
            <div class="stat-value adm-csat-avg-value">
                <?= e((string) number_format($metrics->averageRating, 1, ',', '.')) ?>
                <span class="adm-csat-star-hero"><?= svg_icon('star-filled', ['class' => 'adm-csat-icon-md']) ?></span>
            </div>
            <div class="stat-meta">Skala 1,0 bis 5,0 Sterne</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Rücklaufquote</div>
            <div class="stat-value text-primary"><?= e((string) $metrics->responseRatePercent) ?>%</div>
            <div class="stat-meta"><?= (int) $metrics->totalResponses ?> von <?= (int) $metrics->totalInvitations ?> Umfragen</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Zufriedene Melder</div>
            <div class="stat-value text-success"><?= e((string) $metrics->positiveRatePercent) ?>%</div>
            <div class="stat-meta">Bewertungen mit 4 oder 5 Sternen</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Net CSAT Score</div>
            <div class="stat-value <?= $metrics->netCsatScore >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= ($metrics->netCsatScore > 0 ? '+' : '') . e((string) number_format($metrics->netCsatScore, 1, ',', '.')) ?>%
            </div>
            <div class="stat-meta">% Positiv minus % Negativ</div>
        </div>
    </div>

    <div class="grid-two-col mb-lg">
        <div class="card">
            <div class="card-header">
                <h2>Sternverteilung</h2>
            </div>
            <div class="card-body">
                <div class="adm-csat-breakdown">
                    <?php for ($s = 5; $s >= 1; $s--): ?>
                        <?php
                        $count = (int) ($metrics->ratingBreakdown[$s] ?? 0);
                        $pct = $metrics->totalResponses > 0 ? round(($count / $metrics->totalResponses) * 100, 1) : 0.0;
                        ?>
                        <div class="adm-csat-breakdown-row">
                            <span class="adm-csat-star-label">
                                <?= (int) $s ?> <?= svg_icon('star-filled', ['class' => 'adm-csat-star-filled']) ?>
                            </span>
                            <div class="adm-csat-bar-track">
                                <div class="adm-csat-bar-fill" data-progress-width="<?= e((string) $pct) ?>"></div>
                            </div>
                            <span class="text-mono text-muted adm-csat-pct">
                                <?= e((string) $pct) ?>%
                            </span>
                            <span class="text-muted adm-csat-count">
                                (<?= (int) $count ?>)
                            </span>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2>Filter</h2>
            </div>
            <div class="card-body">
                <form method="get" action="/admin/csat" class="form-stack">
                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="date_from">Von</label>
                            <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e((string) $dateFromStr) ?>">
                        </div>
                        <div class="form-group mb-0">
                            <label for="date_to">Bis</label>
                            <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e((string) $dateToStr) ?>">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="service_center_id">Service-Center</label>
                            <select id="service_center_id" name="service_center_id" class="form-control">
                                <option value="">Alle Service-Center</option>
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                                        <?= e((string) $sc->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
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
                        <div class="form-group mb-0">
                            <label for="catalog_item_id">Leistung</label>
                            <select id="catalog_item_id" name="catalog_item_id" class="form-control">
                                <option value="">Alle Leistungen</option>
                                <?php foreach ($catalogItems as $item): ?>
                                    <option value="<?= (int) $item->id ?>" <?= $filter->catalogItemId === $item->id ? 'selected' : '' ?>>
                                        <?= e((string) $item->name) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="agent_id">Bearbeiter</label>
                            <select id="agent_id" name="agent_id" class="form-control">
                                <option value="">Alle Bearbeiter</option>
                                <?php foreach ($agents as $agent): ?>
                                    <option value="<?= (int) $agent->id ?>" <?= $filter->agentId === $agent->id ? 'selected' : '' ?>>
                                        <?= e((string) $agent->fullName()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="action-group">
                        <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('search') ?> Filtern</button>
                        <a href="/admin/csat" class="btn btn-outline btn-sm">Zurücksetzen</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h2>Kundenfeedback (<?= (int) $totalFeedbacks ?>)</h2>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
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
                            <td colspan="7" class="empty-cell">
                                Keine Feedback-Einträge für die gewählten Filterkriterien vorhanden.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($feedbacks as $fb): ?>
                            <tr>
                                <td class="text-mono adm-csat-date-cell">
                                    <?php if ($fb->submittedAt !== null): ?>
                                        <?= e(format_local($fb->submittedAt, 'd.m.Y H:i')) ?>
                                    <?php else: ?>
                                        <span class="text-muted" title="Eingeladen am <?= e(format_local($fb->createdAt, 'd.m.Y')) ?>">Ausstehend</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/tickets/<?= (int) $fb->ticketId ?>" class="text-mono fw-bold">
                                        <?= e((string) ($fb->ticketNumber ?? '#' . $fb->ticketId)) ?>
                                    </a>
                                    <?php if ($fb->ticketTitle !== null): ?>
                                        <div class="text-muted adm-csat-ticket-title">
                                            <?= e((string) $fb->ticketTitle) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral">
                                        <?= e((string) ($fb->serviceCenterName ?? '–')) ?>
                                    </span>
                                </td>
                                <td class="adm-csat-meta-cell">
                                    <?= e((string) ($fb->catalogItemName ?? 'Direktmeldung')) ?>
                                </td>
                                <td class="adm-csat-meta-cell">
                                    <?= e((string) ($fb->agentName ?? '– Nicht zugewiesen –')) ?>
                                </td>
                                <td class="adm-csat-stars-cell">
                                    <?php if ($fb->rating !== null): ?>
                                        <span class="adm-csat-stars-inline" title="<?= (int) $fb->rating ?> von 5 Sternen">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <?= svg_icon($i <= $fb->rating ? 'star-filled' : 'star', [
                                                    'class' => $i <= $fb->rating ? 'adm-csat-star-filled' : 'adm-csat-star-empty',
                                                ]) ?>
                                            <?php endfor; ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Offen</span>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-csat-comment-cell">
                                    <?php if ($fb->comment !== null && $fb->comment !== ''): ?>
                                        <span title="<?= e((string) $fb->comment) ?>">„<?= e((string) $fb->comment) ?>“</span>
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

        <?php if ($totalPages > 1): ?>
            <div class="adm-csat-pagination flex-between">
                <div class="text-muted adm-csat-page-info">
                    Seite <?= (int) $currentPage ?> von <?= (int) $totalPages ?>
                </div>
                <div class="action-group">
                    <?php if ($currentPage > 1): ?>
                        <?php $prevUrl = '?' . http_build_query(array_merge(['page' => $currentPage - 1], $baseQuery)); ?>
                        <a href="<?= e($prevUrl) ?>" class="btn btn-outline btn-sm">
                            <?= svg_icon('chevron-left') ?> Vorherige
                        </a>
                    <?php endif; ?>
                    <?php if ($currentPage < $totalPages): ?>
                        <?php $nextUrl = '?' . http_build_query(array_merge(['page' => $currentPage + 1], $baseQuery)); ?>
                        <a href="<?= e($nextUrl) ?>" class="btn btn-outline btn-sm">
                            Nächste <?= svg_icon('chevron-right') ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
