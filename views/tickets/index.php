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
        <div class="stat-meta"><?= $canViewAll ? 'Alle Tickets' : 'Ihre Tickets' ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Störungen</div>
        <div class="stat-value"><?= e($stats['open_incidents']) ?></div>
        <div class="stat-meta">In Bearbeitung</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Anfragen</div>
        <div class="stat-value"><?= e($stats['open_requests']) ?></div>
        <div class="stat-meta">Serviceanfragen</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Frist pausiert</div>
        <div class="stat-value"><?= e($stats['pending']) ?></div>
        <div class="stat-meta">Warten auf Rückmeldung</div>
    </div>
</div>

<section class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Filter &amp; Suche</h2>
        </div>
        <?php if (\App\Core\Session::hasPermission('ticket.create') && \App\Core\Session::get('role_slug') !== 'revisor'): ?>
            <div class="filter-actions">
                <a href="/tickets/create-incident" class="btn btn-primary btn-sm">Störung melden</a>
                <a href="/tickets/create-request" class="btn btn-outline btn-sm">Anfrage stellen</a>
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
            </select>
        </div>

        <?php if (!empty($filter->activityFilter)): ?>
            <input type="hidden" name="activity" value="<?= e($filter->activityFilter) ?>">
        <?php endif; ?>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Filtern</button>
            <a href="/tickets" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</section>

<?php
$currentParams = [];
if (!empty($selectedCenterId)) $currentParams['center_id'] = $selectedCenterId;
if (!empty($filter->type)) $currentParams['type'] = $filter->type->value;
if (!empty($filter->status)) $currentParams['status'] = $filter->status->value;
if (!empty($filter->priority)) $currentParams['priority'] = $filter->priority->value;
if (!empty($filter->searchQuery)) $currentParams['q'] = $filter->searchQuery;
if (!empty($filter->sortBy)) $currentParams['sort_by'] = $filter->sortBy;
if (!empty($filter->sortOrder)) $currentParams['sort_order'] = $filter->sortOrder;
?>

<div class="activity-quick-filters mb-md" style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
    <span class="text-muted" style="font-size:0.85rem;font-weight:600;margin-right:0.25rem;">Ansicht:</span>
    <a href="/tickets<?= !empty($currentParams) ? '?' . http_build_query($currentParams) : '' ?>" 
       class="btn btn-sm <?= empty($filter->activityFilter) ? 'btn-primary' : 'btn-outline' ?>">
        Alle Tickets
    </a>
    <a href="/tickets?<?= http_build_query(array_merge($currentParams, ['activity' => 'needs_attention'])) ?>" 
       class="btn btn-sm <?= $filter->activityFilter === 'needs_attention' ? 'btn-primary' : 'btn-outline' ?>"
       title="Tickets mit neuen Antworten oder ungelesenen Aktivitäten">
        <?= \App\Core\IconHelper::render('zap', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Aktion erforderlich
    </a>
    <a href="/tickets?<?= http_build_query(array_merge($currentParams, ['activity' => 'waiting_on_others'])) ?>" 
       class="btn btn-sm <?= $filter->activityFilter === 'waiting_on_others' ? 'btn-primary' : 'btn-outline' ?>"
       title="Tickets im Status Warten auf... ohne neue Kundenantwort">
        <?= \App\Core\IconHelper::render('hourglass', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Warten auf Rückmeldung
    </a>
    <a href="/tickets?<?= http_build_query(array_merge($currentParams, ['activity' => 'unread'])) ?>" 
       class="btn btn-sm <?= $filter->activityFilter === 'unread' ? 'btn-primary' : 'btn-outline' ?>"
       title="Vom Bearbeiter noch ungelesene Änderungen">
        <?= \App\Core\IconHelper::render('inbox', ['style' => 'width:13px;height:13px;vertical-align:-2px;margin-right:4px;']) ?>Ungelesen
    </a>
</div>

<section class="card">
    <div class="card-header flex-between">
        <h2>Tickets (<?= e(count($tickets)) ?>)</h2>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Nummer</th>
                    <th>Center</th>
                    <th>Typ</th>
                    <th>Betreff &amp; Kategorie</th>
                    <th>Priorität</th>
                    <th>Status &amp; Aktivität</th>
                    <th>Frist</th>
                    <th>Melder</th>
                    <th>Bearbeiter</th>
                    <th>Aktualisiert</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tickets === []): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted" style="padding:2rem;">
                            Keine Tickets gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($tickets as $ticket): ?>
                        <tr class="<?= $ticket->hasUnreadUpdate ? 'ticket-row-unread' : '' ?>" style="<?= $ticket->hasUnreadUpdate ? 'background-color:rgba(2,132,199,0.03);' : '' ?>">
                            <td class="text-mono">
                                <div style="display:flex;align-items:center;gap:6px;">
                                    <?php if ($ticket->hasUnreadUpdate): ?>
                                        <span class="unread-dot" title="Ungelesene neue Aktivität" style="width:8px;height:8px;border-radius:50%;background:#0284c7;display:inline-block;flex-shrink:0;"></span>
                                    <?php endif; ?>
                                    <a href="/tickets/<?= e($ticket->id) ?>" class="ticket-link">
                                        <strong><?= e($ticket->ticketNumber) ?></strong>
                                    </a>
                                </div>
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
                                <?php if ($ticket->slaBreachedAt !== null): ?>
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
                                <?= e($ticket->requesterName) ?>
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
