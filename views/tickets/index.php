<?php
/**
 * @var list<\App\Models\Ticket> $tickets
 * @var array{total: int, open_incidents: int, open_requests: int, pending: int} $stats
 * @var \App\DTOs\TicketFilterDto $filter
 * @var bool $canViewAll
 * @var list<\App\Models\ServiceCenter> $userCenters
 * @var int|null $selectedCenterId
 */
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;

$userCenters = $userCenters ?? [];
$selectedCenterId = $selectedCenterId ?? null;
?>
<div class="grid-stats">
    <div class="card stat-card">
        <div class="stat-label">Tickets gesamt</div>
        <div class="stat-value"><?= e($stats['total']) ?></div>
        <div class="stat-meta"><?= $canViewAll ? 'Systemweite Queue' : 'Ihre gemeldeten Vorgänge' ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Incidents</div>
        <div class="stat-value"><?= e($stats['open_incidents']) ?></div>
        <div class="stat-meta">Störungsbehebung (ITIL Incident Mgmt)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Service Requests</div>
        <div class="stat-value"><?= e($stats['open_requests']) ?></div>
        <div class="stat-meta">Standard-Bestellungen aus Katalog</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">SLA-Uhr pausiert</div>
        <div class="stat-value"><?= e($stats['pending']) ?></div>
        <div class="stat-meta">Warten auf Kunde / Drittanbieter</div>
    </div>
</div>

<section class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Filter &amp; Volltextsuche</h2>
            <p class="text-muted">Strikte Prozesstrennung nach ITIL v4: Incidents vs. Service Requests &amp; Enterprise Service Management</p>
        </div>
        <?php if (\App\Core\Session::hasPermission('ticket.create') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
            <div class="filter-actions">
                <a href="/tickets/create-incident" class="btn btn-primary btn-sm">🚨 Neue Störung (Incident)</a>
                <a href="/tickets/create-request" class="btn btn-outline btn-sm">🛒 Neuer Service Request</a>
            </div>
        <?php endif; ?>
    </div>

    <form method="get" action="/tickets" class="filter-bar">
        <?php if (!empty($userCenters) && count($userCenters) > 1): ?>
            <div class="form-group">
                <label for="filter-center">Service-Center</label>
                <select id="filter-center" name="center_id" class="form-control">
                    <option value="">Alle meine Center</option>
                    <?php foreach ($userCenters as $uc): ?>
                        <option value="<?= e($uc->id) ?>" <?= ($selectedCenterId === $uc->id) ? 'selected' : '' ?>>
                            <?= e($uc->name) ?> (<?= e($uc->codePrefix) ?>)<?= $uc->isConfidential ? ' 🔒' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label for="filter-type">Prozesstyp</label>
            <select id="filter-type" name="type" class="form-control">
                <option value="">Alle Typen</option>
                <?php foreach ([TicketType::INCIDENT, TicketType::SERVICE_REQUEST] as $t): ?>
                    <option value="<?= e($t->value) ?>" <?= $filter->type === $t ? 'selected' : '' ?>>
                        <?= e($t->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" class="form-control">
                <option value="">Alle Status</option>
                <?php foreach (TicketStatus::cases() as $s): ?>
                    <option value="<?= e($s->value) ?>" <?= $filter->status === $s ? 'selected' : '' ?>>
                        <?= e($s->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="filter-priority">Priorität</label>
            <select id="filter-priority" name="priority" class="form-control">
                <option value="">Alle Prioritäten</option>
                <?php foreach (Priority::cases() as $p): ?>
                    <option value="<?= e($p->value) ?>" <?= $filter->priority === $p ? 'selected' : '' ?>>
                        <?= e($p->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="flex:1;min-width:220px;">
            <label for="filter-q">Suchbegriff (Ticket-Nr., Betreff, Beschreibung)</label>
            <input type="text" id="filter-q" name="q" class="form-control"
                   value="<?= e($filter->searchQuery ?? '') ?>"
                   placeholder="z.B. INC-2026, VPN, Laptop...">
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Filtern</button>
            <a href="/tickets" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-header flex-between">
        <h2>Ergebnisliste (<?= e(count($tickets)) ?> Vorgänge)</h2>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Ticket-Nr.</th>
                    <th>Center</th>
                    <th>Typ</th>
                    <th>Betreff &amp; Kategorie</th>
                    <th>Priorität</th>
                    <th>Status</th>
                    <th>Netto-SLA-Ziel</th>
                    <th>Melder</th>
                    <th>Bearbeiter</th>
                    <th>Erstellt (Lokal)</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted" style="padding:2rem;">
                            Keine Tickets für die gewählten Filterkriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <tr>
                            <td class="text-mono">
                                <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-link">
                                    <strong><?= e($ticket->ticketNumber) ?></strong>
                                </a>
                            </td>
                            <td>
                                <span class="badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;" title="Zuständiges Service-Center">
                                    <?= e($ticket->serviceCenterName ?? 'IT') ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($ticket->type->badgeClass()) ?>">
                                    <?= e($ticket->type->shortLabel()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-title-link">
                                    <?= e($ticket->title) ?>
                                </a>
                                <div class="text-muted" style="font-size:0.78rem;">
                                    <?= e($ticket->category) ?>
                                    <?php if ($ticket->catalogItemName !== null): ?>
                                        &bull; Katalog: <strong><?= e($ticket->catalogItemName) ?></strong>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($ticket->priority->badgeClass()) ?>">
                                    <?= e($ticket->priority->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php $status = $ticket->status; require dirname(__DIR__) . '/partials/status_badge.php'; ?>
                            </td>
                            <td class="text-mono" style="font-size:0.78rem;">
                                <?php if ($ticket->slaBreachedAt !== null): ?>
                                    <span class="badge badge-danger">🚨 SLA Verletzt</span>
                                <?php elseif ($ticket->isSlaPaused()): ?>
                                    <span class="badge badge-warning">⏸ SLA Pausiert</span>
                                <?php elseif ($ticket->slaWarningSentAt !== null): ?>
                                    <span class="badge badge-warning">⚠️ &ge;80% Vorwarnung</span>
                                <?php elseif ($ticket->resolutionDueAt !== null): ?>
                                    <?= e(\App\Core\View::formatLocal($ticket->resolutionDueAt, 'd.m.Y H:i')) ?>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($ticket->requesterName) ?>
                                <?php if ($ticket->requesterDepartment !== null): ?>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($ticket->requesterDepartment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ticket->assignedAgentName ?? '– Offen –') ?></td>
                            <td class="text-mono"><?= e(\App\Core\View::formatLocal($ticket->createdAt, 'd.m.Y H:i')) ?></td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm">Öffnen &rarr;</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
