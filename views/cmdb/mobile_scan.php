<?php
/**
 * @var \App\Models\ConfigurationItem $ci
 * @var list<array<string, mixed>> $recentTickets
 * @var list<\App\Enums\CiStatus> $ciStatuses
 */
?>
<div class="container" style="max-width: 640px; margin: 0 auto; padding: 0.5rem;">
    <!-- Header -->
    <div class="mb-3 d-flex justify-content-between align-items-center">
        <div>
            <span class="badge bg-secondary font-monospace">📱 Vor-Ort-Schnellerfassung</span>
            <h2 class="mb-0 mt-1"><?= e($ci->name) ?></h2>
            <div class="text-muted font-monospace small"><?= e($ci->ciNumber) ?></div>
        </div>
        <span class="badge <?= e($ci->status->badgeClass()) ?> fs-6">
            <?= e($ci->status->label()) ?>
        </span>
    </div>

    <!-- Schnellaktionen (Prominent für Smartphone) -->
    <div class="card mb-3" style="border: 2px solid #0284c7; background: #f0f9ff;">
        <div class="card-body text-center p-3">
            <h5 class="mb-2" style="color: #0369a1;">Schnellaktionen für Vor-Ort-Techniker</h5>
            <a href="/tickets/create-incident?ci_id=<?= e($ci->id) ?>&asset_tag=<?= e($ci->assetTag ?? '') ?>" 
               class="btn btn-danger btn-lg w-100 mb-2" style="font-weight: 700; font-size: 1.1rem;">
                🚨 Störung melden (Incident)
            </a>
            <div class="d-flex gap-2">
                <a href="/cmdb/<?= e($ci->id) ?>/label" class="btn btn-outline btn-sm w-50">
                    🏷️ Label anzeigen
                </a>
                <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm w-50">
                    🔍 Vollständiges CI-Profil
                </a>
            </div>
        </div>
    </div>

    <!-- Asset-Stammdaten Übersicht -->
    <div class="card mb-3">
        <div class="card-header">
            <h4>Asset-Details</h4>
        </div>
        <div class="card-body p-3">
            <dl class="row mb-0" style="font-size: 0.95rem;">
                <dt class="col-4 text-muted">Asset-Tag:</dt>
                <dd class="col-8 font-monospace fw-bold"><?= e($ci->assetTag ?? '—') ?></dd>

                <dt class="col-4 text-muted">Typ:</dt>
                <dd class="col-8"><?= e($ci->type->label()) ?></dd>

                <dt class="col-4 text-muted">Standort:</dt>
                <dd class="col-8"><?= e($ci->location ?? '—') ?></dd>

                <dt class="col-4 text-muted">Besitzer:</dt>
                <dd class="col-8"><strong><?= e($ci->ownerName ?? 'Nicht zugewiesen') ?></strong></dd>

                <dt class="col-4 text-muted">IP-Adresse:</dt>
                <dd class="col-8 font-monospace"><?= e($ci->ipAddress ?? '—') ?></dd>

                <?php if ($ci->discoverySource): ?>
                    <dt class="col-4 text-muted">Discovery:</dt>
                    <dd class="col-8 small"><?= e($ci->discoverySource) ?> (<?= e($ci->lastDiscoverySyncAt?->format('d.m.Y H:i') ?? '—') ?>)</dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <!-- Quick Status Update -->
    <div class="card mb-3">
        <div class="card-header">
            <h4>Status vor Ort ändern</h4>
        </div>
        <div class="card-body p-3">
            <form method="post" action="/cmdb/<?= e($ci->id) ?>/status">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="redirect_to" value="/cmdb/scan/<?= e($ci->assetTag ?: $ci->ciNumber) ?>">
                
                <div class="form-group mb-2">
                    <label for="status_select" class="small fw-bold">Neuer Status</label>
                    <select id="status_select" name="status" class="form-control">
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $st === $ci->status ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-3">
                    <label for="reason_input" class="small text-muted">Grund (optional)</label>
                    <input type="text" id="reason_input" name="reason" class="form-control form-control-sm" placeholder="z.B. Zur Wartung übergeben">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm w-100">
                    Status speichern
                </button>
            </form>
        </div>
    </div>

    <!-- Verknüpfte Tickets / Incidents -->
    <div class="card mb-4">
        <div class="card-header flex-between">
            <h4>Zugehörige Tickets</h4>
            <span class="badge bg-secondary"><?= count($recentTickets) ?></span>
        </div>
        <div class="card-body p-0">
            <?php if (empty($recentTickets)): ?>
                <div class="p-3 text-center text-muted small">
                    Keine aktuellen Tickets für dieses Asset hinterlegt.
                </div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentTickets as $ticket): ?>
                        <a href="/tickets/<?= e($ticket['id']) ?>" class="list-group-item list-group-item-action p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="font-monospace fw-bold small">#<?= e($ticket['ticket_number']) ?></span>
                                <span class="badge bg-light text-dark border small"><?= e($ticket['status']) ?></span>
                            </div>
                            <div class="fw-bold mb-1" style="font-size: 0.9rem;"><?= e($ticket['title']) ?></div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span>Typ: <?= e($ticket['type']) ?></span>
                                <span><?= e(substr((string) $ticket['created_at'], 0, 10)) ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
