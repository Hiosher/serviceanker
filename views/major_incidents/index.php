<?php
/**
 * @var list<\App\Models\MajorIncident> $incidents
 * @var int $totalCount
 * @var array<string, int> $statusCounts
 * @var string $statusFilter
 * @var ?float $avgMttr
 * @var int $currentPage
 * @var int $totalPages
 */
?>
<div class="content-header flex-between mb-lg">
    <div>
        <h1 style="display:flex;align-items:center;gap:0.5rem;font-size:1.5rem;margin:0 0 0.25rem 0;">
            <span style="color:var(--danger);"><?= svg_icon('zap') ?></span>
            Major Incident Management (MIM)
        </h1>
        <p class="text-muted" style="margin:0;font-size:0.9rem;">
            Krisen-Workflow für Großstörungen (P1), Incident-Swarming, Stakeholder-Broadcasts und Live-War-Room.
        </p>
    </div>
</div>

<!-- KPI Tiles -->
<div class="grid-stats mb-lg" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:1rem;">
    <div class="card" style="padding:1rem;border-left:4px solid var(--danger);">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Aktive Krisen</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--danger);margin-top:0.25rem;">
            <?= e($statusCounts['active'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;">Operativer War-Room aktiv</div>
    </div>

    <div class="card" style="padding:1rem;border-left:4px solid var(--warning);">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">In Überwachung</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--warning);margin-top:0.25rem;">
            <?= e($statusCounts['monitoring'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;">Fix appliziert, Testphase</div>
    </div>

    <div class="card" style="padding:1rem;border-left:4px solid var(--info);">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Eingedämmt / Workaround</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--info);margin-top:0.25rem;">
            <?= e($statusCounts['mitigated'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;">Auswirkung gemindert</div>
    </div>

    <div class="card" style="padding:1rem;border-left:4px solid var(--success);">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;">Ø Wiederherstellung (MTTR)</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--success);margin-top:0.25rem;">
            <?= $avgMttr !== null ? e($avgMttr) . ' <span style="font-size:1rem;font-weight:400;">Min.</span>' : '–' ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;">Historischer Schnitt</div>
    </div>
</div>

<!-- Filter Tabs -->
<div class="card mb-lg">
    <div style="padding:0.75rem 1rem;border-bottom:1px solid var(--border-color);display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <span style="font-size:0.85rem;font-weight:600;margin-right:0.5rem;">Statusfilter:</span>
        <a href="/major-incidents?status=active_only" class="btn btn-sm <?= $statusFilter === 'active_only' ? 'btn-primary' : 'btn-outline' ?>">
            Aktive Krisen &amp; Monitoring (<?= e(($statusCounts['active'] ?? 0) + ($statusCounts['monitoring'] ?? 0)) ?>)
        </a>
        <a href="/major-incidents?status=active" class="btn btn-sm <?= $statusFilter === 'active' ? 'btn-primary' : 'btn-outline' ?>">
            Aktiv (<?= e($statusCounts['active'] ?? 0) ?>)
        </a>
        <a href="/major-incidents?status=monitoring" class="btn btn-sm <?= $statusFilter === 'monitoring' ? 'btn-primary' : 'btn-outline' ?>">
            Überwachung (<?= e($statusCounts['monitoring'] ?? 0) ?>)
        </a>
        <a href="/major-incidents?status=mitigated" class="btn btn-sm <?= $statusFilter === 'mitigated' ? 'btn-primary' : 'btn-outline' ?>">
            Eingedämmt (<?= e($statusCounts['mitigated'] ?? 0) ?>)
        </a>
        <a href="/major-incidents?status=resolved" class="btn btn-sm <?= $statusFilter === 'resolved' ? 'btn-primary' : 'btn-outline' ?>">
            Behoben (<?= e($statusCounts['resolved'] ?? 0) ?>)
        </a>
        <a href="/major-incidents?status=closed" class="btn btn-sm <?= $statusFilter === 'closed' ? 'btn-primary' : 'btn-outline' ?>">
            Abgeschlossen (<?= e($statusCounts['closed'] ?? 0) ?>)
        </a>
        <a href="/major-incidents?status=all" class="btn btn-sm <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline' ?>">
            Alle (<?= e($statusCounts['total'] ?? 0) ?>)
        </a>
    </div>

    <!-- Incidents Table -->
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th style="width:130px;">Basis-Ticket</th>
                    <th>Titel &amp; Geschäftsauswirkung</th>
                    <th style="width:140px;">Status</th>
                    <th style="width:160px;">Krisenleitung</th>
                    <th style="width:150px;">Beginn / Dauer</th>
                    <th style="width:150px;">Nächster Broadcast</th>
                    <th style="width:150px;text-align:right;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($incidents)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:2.5rem 1rem;" class="text-muted">
                            <div style="font-size:1.1rem;margin-bottom:0.3rem;">Keine Major Incidents für diesen Filter gefunden.</div>
                            <div style="font-size:0.85rem;">Großstörungen können direkt aus jedem P1-Incident-Ticket ausgerufen werden.</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($incidents as $mi): ?>
                        <tr style="<?= $mi->isActive() ? 'background:rgba(239, 68, 68, 0.04);' : '' ?>">
                            <td>
                                <a href="/tickets/<?= e($mi->ticketId) ?>" class="text-mono" style="font-weight:600;color:var(--primary);">
                                    <?= e($mi->ticketNumber ?? 'Ticket #' . $mi->ticketId) ?>
                                </a>
                            </td>
                            <td>
                                <div style="font-weight:600;font-size:0.95rem;margin-bottom:0.2rem;">
                                    <a href="/major-incidents/<?= e($mi->id) ?>/war-room" style="color:inherit;text-decoration:none;">
                                        <?= e($mi->ticketTitle ?? 'Großstörung #' . $mi->id) ?>
                                    </a>
                                </div>
                                <div class="text-muted" style="font-size:0.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:450px;">
                                    <?= e($mi->businessImpact) ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>">
                                    <?= e($mi->currentStatus->label()) ?>
                                </span>
                            </td>
                            <td>
                                <div style="font-size:0.85rem;font-weight:600;"><?= e($mi->commanderName ?? 'User #' . $mi->commanderUserId) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">Incident Commander</div>
                            </td>
                            <td>
                                <div style="font-size:0.82rem;"><?= e(\App\Core\View::formatLocal($mi->startedAt, 'd.m.Y H:i')) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?php if ($mi->isResolved() || $mi->isClosed()): ?>
                                        MTTR: <?= e($mi->getMttrMinutes() ?? 0) ?> Min.
                                    <?php else: ?>
                                        Laufzeit: <?= e($mi->getDurationMinutes()) ?> Min.
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($mi->isClosed()): ?>
                                    <span class="text-muted" style="font-size:0.8rem;">–</span>
                                <?php elseif ($mi->nextBroadcastDueAt !== null): ?>
                                    <?php $isOverdue = $mi->isBroadcastOverdue(new DateTimeImmutable('now')); ?>
                                    <span style="font-size:0.82rem;font-weight:<?= $isOverdue ? '700;color:var(--danger);' : '500;' ?>">
                                        <?= e(\App\Core\View::formatLocal($mi->nextBroadcastDueAt, 'H:i')) ?> Uhr
                                        <?php if ($isOverdue): ?>
                                            (überfällig!)
                                        <?php endif; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.8rem;">Nicht terminiert</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex;gap:0.3rem;">
                                    <a href="/major-incidents/<?= e($mi->id) ?>/war-room" class="btn <?= $mi->isActive() ? 'btn-danger' : 'btn-outline' ?> btn-xs" title="Live-War-Room öffnen">
                                        <?= svg_icon('zap') ?> War-Room
                                    </a>
                                    <a href="/major-incidents/<?= e($mi->id) ?>/pir" class="btn btn-outline btn-xs" title="Post-Incident Review">
                                        <?= svg_icon('file-text') ?> PIR
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div style="padding:0.75rem 1rem;border-top:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;">
            <div class="text-muted" style="font-size:0.8rem;">
                Seite <?= e($currentPage) ?> von <?= e($totalPages) ?> (Gesamt: <?= e($totalCount) ?>)
            </div>
            <div style="display:flex;gap:0.25rem;">
                <?php if ($currentPage > 1): ?>
                    <a href="/major-incidents?status=<?= e($statusFilter) ?>&page=<?= e($currentPage - 1) ?>" class="btn btn-outline btn-xs">&larr; Zurück</a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="/major-incidents?status=<?= e($statusFilter) ?>&page=<?= e($currentPage + 1) ?>" class="btn btn-outline btn-xs">Weiter &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
