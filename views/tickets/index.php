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

$hasActiveFilters = !empty($filter->searchQuery)
    || !empty($filter->type)
    || !empty($filter->status)
    || !empty($filter->priority)
    || !empty($selectedCenterId)
    || (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at');

$activeFiltersCount = 0;
if (!empty($filter->searchQuery)) $activeFiltersCount++;
if (!empty($filter->type)) $activeFiltersCount++;
if (!empty($filter->status)) $activeFiltersCount++;
if (!empty($filter->priority)) $activeFiltersCount++;
if (!empty($selectedCenterId)) $activeFiltersCount++;
if (!empty($filter->sortBy) && $filter->sortBy !== 'updated_at') $activeFiltersCount++;

$baseCenterParams = !empty($selectedCenterId) ? ['center_id' => $selectedCenterId] : [];
$drillAllUrl = '/tickets?' . http_build_query(array_merge(['reset' => 1], $baseCenterParams));
$drillIncidentsUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['type' => TicketType::INCIDENT->value]));
$drillRequestsUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['type' => TicketType::SERVICE_REQUEST->value]));
$drillPendingUrl = '/tickets?' . http_build_query(array_merge($baseCenterParams, ['activity' => 'waiting_on_others']));
?>

<!-- 1. Einzeilige Kennzahlen-Leiste mit direktem 1-Klick-Drilldown -->
<div class="card stat-bar mb-md">
    <a href="<?= e($drillAllUrl) ?>" class="stat-bar-item <?= (empty($filter->type) && empty($filter->activityFilter) && empty($filter->status)) ? 'active' : '' ?>" title="Alle Tickets anzeigen (Filter aufheben)">
        <span class="stat-bar-label">Tickets gesamt</span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value"><?= e($stats['total']) ?></span>
            <span class="stat-bar-meta"><?= $canViewAll ? 'Alle Tickets' : 'Deine Tickets' ?></span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillIncidentsUrl) ?>" class="stat-bar-item <?= ($filter->type === TicketType::INCIDENT) ? 'active' : '' ?>" title="Klick: Nur Störungen anzeigen">
        <span class="stat-bar-label">Offene Störungen</span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-danger"><?= e($stats['open_incidents']) ?></span>
            <span class="stat-bar-meta">In Bearbeitung</span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillRequestsUrl) ?>" class="stat-bar-item <?= ($filter->type === TicketType::SERVICE_REQUEST) ? 'active' : '' ?>" title="Klick: Nur Serviceanfragen anzeigen">
        <span class="stat-bar-label">Offene Anfragen</span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-primary"><?= e($stats['open_requests']) ?></span>
            <span class="stat-bar-meta">Serviceanfragen</span>
        </div>
    </a>
    <div class="stat-bar-divider"></div>
    <a href="<?= e($drillPendingUrl) ?>" class="stat-bar-item <?= ($filter->activityFilter === 'waiting_on_others') ? 'active' : '' ?>" title="Klick: Tickets mit pausierter Frist anzeigen">
        <span class="stat-bar-label">Frist pausiert</span>
        <div class="stat-bar-metric">
            <span class="stat-bar-value stat-bar-value-warning"><?= e($stats['pending']) ?></span>
            <span class="stat-bar-meta">Warten auf Rückmeldung</span>
        </div>
    </a>
</div>

<!-- 2. Einklappbare Filter & Suche (standardmäßig eingeklappt) -->
<details class="card card-collapsible mb-md" id="ticket-filter-details">
    <summary class="card-header cursor-pointer flex-between">
        <div class="card-summary-left">
            <span class="collapse-chevron"><?= svg_icon('chevron-right', ['style' => 'width:16px;height:16px;']) ?></span>
            <span style="font-weight:600;font-size:0.95rem;">Filter &amp; Suche</span>
            <?php if ($hasActiveFilters): ?>
                <span class="badge badge-primary" style="font-size:0.72rem;padding:0.15rem 0.5rem;font-weight:600;">
                    <?= e($activeFiltersCount) ?> aktiv
                </span>
            <?php endif; ?>
        </div>
        <div class="card-summary-right" onclick="event.stopPropagation();">
            <?php if ($hasActiveFilters): ?>
                <a href="/tickets?reset=1" class="btn btn-outline btn-sm" style="font-size:0.8rem;margin-right:0.5rem;" title="Alle Filter zurücksetzen">Filter zurücksetzen</a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('ticket.create')): ?>
                <div class="filter-actions" style="display:inline-flex;gap:0.5rem;">
                    <a href="/tickets/create-incident" class="btn btn-primary btn-sm">Störung melden</a>
                    <a href="/tickets/create-request" class="btn btn-outline btn-sm">Anfrage stellen</a>
                </div>
            <?php endif; ?>
        </div>
    </summary>

    <div class="card-collapsible-content">
        <form method="get" action="/tickets" class="filter-bar">
            <?php if (!empty($userCenters) && count($userCenters) > 1): ?>
                <div class="form-group">
                    <label for="filter-center">Service-Center</label>
                    <select id="filter-center" name="center_id" class="form-control">
                        <option value="">Alle meine Center</option>
                        <?php foreach ($userCenters as $uc): ?>
                            <option value="<?= e($uc->id) ?>" <?= ($selectedCenterId === $uc->id) ? 'selected' : '' ?>>
                                <?= e($uc->name) ?> (<?= e($uc->codePrefix) ?>)<?= $uc->isConfidential ? ' (Vertraulich)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <label for="filter-type">Typ</label>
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
                <label for="filter-q">Suche</label>
                <input type="text" id="filter-q" name="q" class="form-control"
                       value="<?= e($filter->searchQuery ?? '') ?>"
                       placeholder="Suchbegriff oder Nummer...">
            </div>

            <div class="form-group">
                <label for="filter-sort">Sortierung</label>
                <select id="filter-sort" name="sort_by" class="form-control">
                    <option value="updated_at" <?= ($filter->sortBy ?? 'updated_at') === 'updated_at' ? 'selected' : '' ?>>Zuletzt aktualisiert</option>
                    <option value="created_at" <?= ($filter->sortBy ?? '') === 'created_at' ? 'selected' : '' ?>>Erstelldatum</option>
                    <option value="priority" <?= ($filter->sortBy ?? '') === 'priority' ? 'selected' : '' ?>>Priorität</option>
                    <option value="due_date" <?= ($filter->sortBy ?? '') === 'due_date' ? 'selected' : '' ?>>Lösungsfrist</option>
                    <option value="number" <?= ($filter->sortBy ?? '') === 'number' ? 'selected' : '' ?>>Ticketnummer</option>
                </select>
            </div>

            <?php if (!empty($filter->activityFilter)): ?>
                <input type="hidden" name="activity" value="<?= e($filter->activityFilter) ?>">
            <?php endif; ?>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Filtern</button>
                <a href="/tickets?reset=1" class="btn btn-outline">Zurücksetzen</a>
            </div>
        </form>
    </div>
</details>

<?php
$currentParams = [];
if (!empty($selectedCenterId)) $currentParams['center_id'] = $selectedCenterId;
if (!empty($filter->type)) $currentParams['type'] = $filter->type->value;
if (!empty($filter->status)) $currentParams['status'] = $filter->status->value;
if (!empty($filter->priority)) $currentParams['priority'] = $filter->priority->value;
if (!empty($filter->searchQuery)) $currentParams['q'] = $filter->searchQuery;
if (!empty($filter->sortBy)) $currentParams['sort_by'] = $filter->sortBy;
if (!empty($filter->sortOrder)) $currentParams['sort_order'] = $filter->sortOrder;

$currentParamsWithoutActivity = $currentParams;
if (!empty($filter->activityFilter)) $currentParams['activity'] = $filter->activityFilter;

$searchBaseParams = $currentParams;
unset($searchBaseParams['q']);

// Helper für klickbare Tabellen-Sortierung
$buildSortUrl = function(string $column) use ($currentParams, $filter): string {
    $params = $currentParams;
    $currentSort = $filter->sortBy ?? 'updated_at';
    $currentOrder = strtolower($filter->sortOrder ?? 'desc');

    if ($currentSort === $column) {
        $params['sort_order'] = ($currentOrder === 'asc') ? 'desc' : 'asc';
    } else {
        $params['sort_order'] = in_array($column, ['updated_at', 'created_at', 'due_date'], true) ? 'desc' : 'asc';
    }
    $params['sort_by'] = $column;
    return '/tickets?' . http_build_query($params);
};
?>

<!-- Quick-Filter & Direkte Inline-Schnellsuche -->
<div class="activity-quick-filters mb-md" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;justify-content:space-between;">
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <span class="text-muted" style="font-size:0.85rem;font-weight:600;margin-right:0.25rem;">Ansicht:</span>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => ''])) ?>" 
           class="btn btn-sm <?= empty($filter->activityFilter) ? 'btn-primary' : 'btn-outline' ?>"
           title="Alle Tickets anzeigen (Ansichtsfilter aufheben)">
            Alle Tickets
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'needs_attention'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'needs_attention' ? 'btn-primary' : 'btn-outline' ?>"
           title="Tickets mit neuen Antworten oder ungelesenen Aktivitäten">
            <?= \App\Core\IconHelper::render('zap', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Aktion erforderlich
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'waiting_on_others'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'waiting_on_others' ? 'btn-primary' : 'btn-outline' ?>"
           title="Tickets im Status Warten auf... ohne neue Kundenantwort">
            <?= \App\Core\IconHelper::render('hourglass', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Warten auf Rückmeldung
        </a>
        <a href="/tickets?<?= http_build_query(array_merge($currentParamsWithoutActivity, ['activity' => 'unread'])) ?>" 
           class="btn btn-sm <?= $filter->activityFilter === 'unread' ? 'btn-primary' : 'btn-outline' ?>"
           title="Vom Bearbeiter noch ungelesene Änderungen">
            <?= \App\Core\IconHelper::render('inbox', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Ungelesen
        </a>
    </div>

    <!-- Inline-Schnellsuche direkt über der Tabelle -->
    <form method="get" action="/tickets" class="table-inline-search" style="margin-left:auto;">
        <?php foreach ($searchBaseParams as $key => $val): ?>
            <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) $val) ?>">
        <?php endforeach; ?>
        <div class="inline-search-input-wrapper">
            <span class="inline-search-icon">
                <?= \App\Core\IconHelper::render('search', ['style' => 'width:13px;height:13px;color:var(--text-muted);']) ?>
            </span>
            <input type="text" name="q" id="table-quick-search-input" class="inline-search-input"
                   placeholder="Schnellsuche ( / )" value="<?= e($filter->searchQuery ?? '') ?>"
                   autocomplete="off" aria-label="Schnellsuche nach Nummer oder Betreff"
                   list="recent-ticket-searches">
            <datalist id="recent-ticket-searches"></datalist>
            <?php if (!empty($filter->searchQuery)): ?>
                <a href="/tickets?<?= http_build_query(array_merge($searchBaseParams, ['q' => ''])) ?>"
                   class="inline-search-clear" title="Suche zurücksetzen">&times;</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- 3. Haupt-Tabelle mit Click-to-Sort, Zeilen-Navigation & Dringlichkeitsindikator -->
<section class="card">
    <div class="card-header flex-between">
        <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
            <h2>Tickets (<?= e(count($tickets)) ?>)</h2>
            <?php if (!empty($filter->searchQuery)): ?>
                <span class="text-muted" style="font-size:0.85rem;display:inline-flex;align-items:center;gap:0.4rem;">
                    Suche: <strong>&ldquo;<?= e($filter->searchQuery) ?>&rdquo;</strong>
                    <a href="/tickets?<?= http_build_query(array_merge($searchBaseParams, ['q' => ''])) ?>"
                       class="inline-search-clear" style="position:static;font-size:1.05rem;" title="Suche leeren">&times;</a>
                </span>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover ticket-table-main">
            <thead>
                <tr>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('number')) ?>" class="th-sort-link <?= ($filter->sortBy === 'number') ? 'active' : '' ?>" title="Nach Ticketnummer sortieren">
                            Nummer &amp; Center
                            <span class="sort-indicator"><?= ($filter->sortBy === 'number') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th>Typ</th>
                    <th>Betreff &amp; Kategorie</th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('priority')) ?>" class="th-sort-link <?= ($filter->sortBy === 'priority') ? 'active' : '' ?>" title="Nach Priorität sortieren">
                            Priorität
                            <span class="sort-indicator"><?= ($filter->sortBy === 'priority') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('status')) ?>" class="th-sort-link <?= ($filter->sortBy === 'status') ? 'active' : '' ?>" title="Nach Status sortieren">
                            Status &amp; Aktivität
                            <span class="sort-indicator"><?= ($filter->sortBy === 'status') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('due_date')) ?>" class="th-sort-link <?= ($filter->sortBy === 'due_date') ? 'active' : '' ?>" title="Nach Lösungsfrist sortieren">
                            Frist
                            <span class="sort-indicator"><?= ($filter->sortBy === 'due_date') ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th>Melder</th>
                    <th>Bearbeiter</th>
                    <th class="th-sortable">
                        <a href="<?= e($buildSortUrl('updated_at')) ?>" class="th-sort-link <?= ($filter->sortBy === 'updated_at' || empty($filter->sortBy)) ? 'active' : '' ?>" title="Nach Aktualisierung sortieren">
                            Aktualisiert
                            <span class="sort-indicator"><?= ($filter->sortBy === 'updated_at' || empty($filter->sortBy)) ? ($filter->sortOrder === 'asc' ? svg_icon('arrow-up') : svg_icon('arrow-down')) : svg_icon('chevrons-up-down') ?></span>
                        </a>
                    </th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr>
                        <td colspan="10" class="text-center text-muted" style="padding:2.5rem 1rem;">
                            <div style="font-size:1.05rem;margin-bottom:0.35rem;">Keine Tickets gefunden.</div>
                            <div style="font-size:0.85rem;">Passe die Filter an oder setze diese zurück.</div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <?php
                        $urgencyClass = '';
                        if ($ticket->slaBreachedAt !== null) {
                            $urgencyClass = 'urgency-breached';
                        } elseif ($ticket->priority === Priority::P1_CRITICAL) {
                            $urgencyClass = 'urgency-critical';
                        } elseif ($ticket->slaWarningSentAt !== null) {
                            $urgencyClass = 'urgency-warning';
                        } elseif ($ticket->isSlaPaused()) {
                            $urgencyClass = 'urgency-paused';
                        }
                        ?>
                        <tr class="ticket-table-row <?= $urgencyClass ?> <?= $ticket->hasUnreadUpdate ? 'ticket-row-unread' : '' ?>"
                            data-href="/tickets/<?= e($ticket->id) ?>"
                            tabindex="0"
                            role="link"
                            aria-label="Ticket <?= e($ticket->ticketNumber) ?>: <?= e($ticket->title) ?>"
                            style="<?= $ticket->hasUnreadUpdate ? 'background-color:rgba(2,132,199,0.03);' : '' ?>">
                            <td class="text-mono">
                                <div style="display:flex;flex-direction:column;gap:3px;">
                                    <div style="display:flex;align-items:center;gap:6px;">
                                        <?php if ($ticket->hasUnreadUpdate): ?>
                                            <span class="unread-dot" title="Ungelesene neue Aktivität" style="width:8px;height:8px;border-radius:50%;background:#0284c7;display:inline-block;flex-shrink:0;"></span>
                                        <?php endif; ?>
                                        <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-link">
                                            <strong><?= e($ticket->ticketNumber) ?></strong>
                                        </a>
                                    </div>
                                    <div>
                                        <span class="badge-center" title="Service-Center: <?= e($ticket->serviceCenterName ?? 'IT') ?>">
                                            <?= e($ticket->serviceCenterName ?? 'IT') ?>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($ticket->type->badgeClass()) ?>">
                                    <?= e($ticket->type->shortLabel()) ?>
                                </span>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-title-link" style="<?= $ticket->hasUnreadUpdate ? 'font-weight:600;' : '' ?>">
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
                                <?php if ($ticket->hasCustomerResponse()): ?>
                                    <div style="margin-top:4px;">
                                        <span class="badge badge-success" style="font-size:0.70rem;letter-spacing:0.02em;" title="Letzte Rückmeldung vom Melder oder extern per E-Mail">
                                            <?= \App\Core\IconHelper::render('check', ['style' => 'width:11px;height:11px;vertical-align:-1px;margin-right:2px;']) ?>Kundenantwort
                                        </span>
                                    </div>
                                <?php elseif ($ticket->isWaitingForResponse()): ?>
                                    <div style="margin-top:4px;">
                                        <span class="badge badge-warning" style="font-size:0.70rem;letter-spacing:0.02em;" title="Warten auf Rückmeldung des Melders">
                                            <?= \App\Core\IconHelper::render('hourglass', ['style' => 'width:11px;height:11px;vertical-align:-1px;margin-right:2px;']) ?>Warten auf Antwort
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-mono" style="font-size:0.78rem;">
                                <?php if ($ticket->isSlaExempt): ?>
                                    <span class="text-muted" title="Fristfrei (keine SLA-Frist)">–</span>
                                <?php elseif ($ticket->slaBreachedAt !== null): ?>
                                    <span class="badge badge-danger">Frist überschritten</span>
                                <?php elseif ($ticket->isSlaPaused()): ?>
                                    <span class="badge badge-warning">Pausiert</span>
                                <?php elseif ($ticket->slaWarningSentAt !== null): ?>
                                    <span class="badge badge-warning">Bald fällig</span>
                                <?php elseif ($ticket->resolutionDueAt !== null): ?>
                                    <?= e(\App\Core\View::formatLocal($ticket->resolutionDueAt, 'd.m.Y H:i')) ?>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($ticket->requesterName) ?></div>
                                <?php if ($ticket->requesterDepartment !== null): ?>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= e($ticket->requesterDepartment) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ticket->assignedAgentName ?? '– Offen –') ?></td>
                            <td class="text-mono" style="font-size:0.78rem;">
                                <div><?= e(\App\Core\View::formatLocal($ticket->effectiveLastActivityAt(), 'd.m.Y H:i')) ?></div>
                                <?php if ($ticket->lastActivityAuthorName !== null): ?>
                                    <div class="text-muted" style="font-size:0.72rem;">
                                        <?= $ticket->lastActivityIsRequester ? 'Melder' : 'Support' ?>: <?= e($ticket->lastActivityAuthorName) ?>
                                    </div>
                                <?php else: ?>
                                    <div class="text-muted" style="font-size:0.72rem;">
                                        Erstellt: <?= e(\App\Core\View::formatLocal($ticket->createdAt, 'd.m.Y')) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($ticket->id) ?>" class="btn btn-outline btn-sm">Öffnen</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Interaktive Skripte: Schnellsuche-Shortcut, Such-Historie & Zeilen-Klick-Navigation -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    // 1. Tastatur-Shortcut '/' oder 'Ctrl+K' / 'Cmd+K' für Schnellsuche
    window.addEventListener('keydown', (e) => {
        if ((e.key === '/' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
            e.preventDefault();
            const searchInput = document.getElementById('table-quick-search-input');
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
    });

    // 2. Zuletzt gewählte Inline-Schnellsuche im Browser merken (LocalStorage & Datalist)
    const RECENT_KEY = 'serviceanker_recent_ticket_searches';
    const LAST_SEARCH_KEY = 'serviceanker_last_ticket_search';
    const searchInput = document.getElementById('table-quick-search-input');
    const datalist = document.getElementById('recent-ticket-searches');

    function loadRecentSearches() {
        try {
            return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
        } catch {
            return [];
        }
    }

    function saveSearchTerm(term) {
        if (!term || !term.trim()) {
            localStorage.removeItem(LAST_SEARCH_KEY);
            return;
        }
        term = term.trim();
        localStorage.setItem(LAST_SEARCH_KEY, term);
        let list = loadRecentSearches().filter(s => s.toLowerCase() !== term.toLowerCase());
        list.unshift(term);
        if (list.length > 6) list = list.slice(0, 6);
        try {
            localStorage.setItem(RECENT_KEY, JSON.stringify(list));
        } catch {}
    }

    function renderDatalist() {
        if (!datalist) return;
        datalist.innerHTML = '';
        const list = loadRecentSearches();
        list.forEach(term => {
            const opt = document.createElement('option');
            opt.value = term;
            datalist.appendChild(opt);
        });
    }

    renderDatalist();

    if (searchInput) {
        if (searchInput.value && searchInput.value.trim()) {
            saveSearchTerm(searchInput.value.trim());
            renderDatalist();
        }

        searchInput.form?.addEventListener('submit', () => {
            saveSearchTerm(searchInput.value);
        });
    }

    // Wenn der Nutzer auf "Suche leeren" (x) oder "Zurücksetzen" klickt, LocalStorage bereinigen
    const LAST_ACTIVITY_KEY = 'serviceanker_last_ticket_activity';
    document.querySelectorAll('.inline-search-clear, a[href*="reset=1"]').forEach(btn => {
        btn.addEventListener('click', () => {
            localStorage.removeItem(LAST_SEARCH_KEY);
            if (btn.matches('a[href*="reset=1"]')) {
                localStorage.removeItem(LAST_ACTIVITY_KEY);
            }
        });
    });

    // Klick auf Ansichts-Buttons merkt Auswahl im Browser
    document.querySelectorAll('.activity-quick-filters a[href*="activity="]').forEach(link => {
        link.addEventListener('click', () => {
            const url = new URL(link.href, window.location.origin);
            const act = url.searchParams.get('activity') || '';
            if (act) {
                localStorage.setItem(LAST_ACTIVITY_KEY, act);
            } else {
                localStorage.removeItem(LAST_ACTIVITY_KEY);
            }
        });
    });

    // 3. Ganze Zeile klickbar (ausgenommen Text-Markierung oder Klick auf Buttons/Links)
    const table = document.querySelector('.ticket-table-main');
    if (table) {
        table.addEventListener('click', (e) => {
            if (e.target.closest('a, button, input, select, textarea, label')) {
                return;
            }
            const row = e.target.closest('tr[data-href]');
            if (row && row.dataset.href) {
                const selection = window.getSelection();
                if (selection && selection.toString().trim().length > 0) {
                    return;
                }
                window.location.href = row.dataset.href;
            }
        });
        table.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                const row = e.target.closest('tr[data-href]');
                if (row && row.dataset.href && e.target === row) {
                    window.location.href = row.dataset.href;
                }
            }
        });
    }
});
</script>
