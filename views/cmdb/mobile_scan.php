<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<array<string, mixed>> $recentTickets
 * @var list<\App\Enums\CiStatus> $ciStatuses
 */
?>
<div class="mobile-scan-wrap">
    <div class="flex-between">
        <div>
            <span class="badge badge-neutral text-mono">Vor-Ort-Erfassung</span>
            <h2 class="mt-0 mb-0"><?= e($ci->name) ?></h2>
            <div class="text-muted text-mono"><?= e($ci->ciNumber) ?></div>
        </div>
        <span class="badge <?= e($ci->status->badgeClass()) ?>">
            <?= e($ci->status->label()) ?>
        </span>
    </div>

    <div class="card mobile-scan-hero">
        <div class="card-body">
            <a href="/tickets/create-incident?ci_id=<?= (int) $ci->id ?>&amp;asset_tag=<?= e(urlencode($ci->assetTag ?? '')) ?>"
               class="btn btn-danger btn-block">
                <?= svg_icon('warning') ?> Störung melden
            </a>
            <div class="mobile-scan-actions">
                <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-sm btn-block">
                    <?= svg_icon('tag') ?> Etikett anzeigen
                </a>
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm btn-block">
                    Gerätedetails
                </a>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Gerätedaten</h3>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt>Inventarnummer:</dt>
                <dd class="text-mono fw-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt>Typ:</dt>
                <dd><?= e($ci->type->label()) ?></dd>

                <dt>Standort:</dt>
                <dd><?= e($ci->location ?? '–') ?></dd>

                <dt>Besitzer:</dt>
                <dd><strong><?= e($ci->ownerName ?? 'Nicht zugewiesen') ?></strong></dd>

                <dt>IP-Adresse:</dt>
                <dd class="text-mono"><?= e($ci->ipAddress ?? '–') ?></dd>

                <?php if ($ci->discoverySource): ?>
                    <dt>Quelle:</dt>
                    <dd><small><?= e($ci->discoverySource) ?> (<?= e($ci->lastDiscoverySyncAt ? \App\Core\View::formatLocal($ci->lastDiscoverySyncAt, 'd.m.Y H:i') : '–') ?>)</small></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Status ändern</h3>
        </div>
        <div class="card-body">
            <form method="post" action="/cmdb/<?= (int) $ci->id ?>/status" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="redirect_to" value="/cmdb/scan/<?= e($ci->assetTag ?: $ci->ciNumber) ?>">

                <div class="form-group mb-0">
                    <label for="status_select">Neuer Status</label>
                    <select id="status_select" name="status" class="form-control">
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $st === $ci->status ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="reason_input">Grund (optional)</label>
                    <input type="text" id="reason_input" name="reason" class="form-control form-control-sm" placeholder="Grund der Änderung…">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm btn-block">
                    Speichern
                </button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <h3>Zugehörige Tickets</h3>
            <span class="badge badge-neutral"><?= (int) count($recentTickets) ?></span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($recentTickets)): ?>
                <div class="empty-cell">Keine aktuellen Tickets vorhanden.</div>
            <?php else: ?>
                <div class="mobile-ticket-list">
                    <?php foreach ($recentTickets as $ticket): ?>
                        <a href="/tickets/<?= (int) $ticket['id'] ?>" class="mobile-ticket-item">
                            <div class="flex-between">
                                <span class="text-mono fw-bold">#<?= e($ticket['ticket_number']) ?></span>
                                <span class="badge badge-neutral"><?= e($ticket['status']) ?></span>
                            </div>
                            <div class="fw-bold"><?= e($ticket['title']) ?></div>
                            <div class="flex-between text-muted">
                                <small>Typ: <?= e($ticket['type']) ?></small>
                                <small><?= e(substr((string) $ticket['created_at'], 0, 10)) ?></small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
