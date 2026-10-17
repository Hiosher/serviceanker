<?php
/**
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBroadcasts
 * @var \App\Enums\ServiceHealthStatus $systemHealth
 * @var \DateTimeImmutable $lastUpdated
 * @var bool $isLoggedIn
 */
?>
<div class="status-page-container" style="max-width:960px;margin:0 auto;padding:1.5rem 0;">
    <!-- Status-Header mit Gesamtbetriebszustand -->
    <header class="status-header card mb-lg" style="text-align:center;padding:2rem;">
        <div style="font-size:2.5rem;margin-bottom:0.5rem;">
            <?= $systemHealth->icon() ?>
        </div>
        <h1 style="margin:0 0 0.5rem;font-size:1.75rem;">
            <?php if ($systemHealth->isOperational()): ?>
                Alle Systeme laufen einwandfrei
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::MAJOR_OUTAGE): ?>
                Kritische Großstörung aktiv
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::PARTIAL_OUTAGE): ?>
                Teilausfall einzelner Systeme
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::DEGRADED): ?>
                Eingeschränkte Verfügbarkeit
            <?php else: ?>
                Geplante Wartungsarbeiten
            <?php endif; ?>
        </h1>
        <p class="text-muted" style="margin:0;font-size:0.95rem;">
            Zentraler ITIL-Betriebszustand der IT- &amp; Unternehmensservices &bull; Stand: <?= e(\App\Core\View::formatLocal($lastUpdated, 'd.m.Y H:i:s')) ?> Uhr
        </p>

        <?php if (!$isLoggedIn): ?>
            <div style="margin-top:1rem;">
                <a href="/login" class="btn btn-outline btn-sm">🔐 Zum ServiceAnker Login</a>
            </div>
        <?php endif; ?>
    </header>

    <!-- Aktive Großstörungen & Broadcast-Meldungen -->
    <?php if ($activeBroadcasts !== []): ?>
        <section class="card mb-lg" style="border-left: 4px solid var(--color-warning, #f59e0b);">
            <div class="card-header">
                <h2 style="font-size:1.2rem;display:flex;align-items:center;gap:0.5rem;">
                    📢 Aktuelle Meldungen &amp; Wartungsarbeiten (<?= count($activeBroadcasts) ?>)
                </h2>
            </div>
            <div class="form-stack">
                <?php foreach ($activeBroadcasts as $broadcast): ?>
                    <div class="card" style="background:var(--bg-subtle, #f8fafc);border:1px solid var(--border-color, #e2e8f0);padding:1.25rem;">
                        <div class="flex-between" style="margin-bottom:0.5rem;align-items:flex-start;">
                            <div>
                                <span class="badge <?= e($broadcast->severity->badgeClass()) ?>" style="margin-right:0.4rem;">
                                    <?= $broadcast->severity->icon() ?> <?= e($broadcast->severity->label()) ?>
                                </span>
                                <span class="badge <?= e($broadcast->status->badgeClass()) ?>" style="margin-right:0.4rem;">
                                    <?= e($broadcast->status->label()) ?>
                                </span>
                                <?php if ($broadcast->serviceName !== null): ?>
                                    <span class="badge badge-neutral">Betrifft: <?= e($broadcast->serviceName) ?></span>
                                <?php endif; ?>
                                <?php if ($broadcast->pauseSla): ?>
                                    <span class="badge badge-info" title="SLA-Fristen für Tickets sind während dieser Wartung eingefroren">
                                        ⏸ SLA pausiert
                                    </span>
                                <?php endif; ?>
                                <h3 style="margin:0.5rem 0 0.25rem;font-size:1.15rem;"><?= e($broadcast->title) ?></h3>
                            </div>
                            <span class="text-muted" style="font-size:0.8rem;white-space:nowrap;">
                                Beginn: <?= e(\App\Core\View::formatLocal($broadcast->startTime, 'd.m.Y H:i')) ?> Uhr
                            </span>
                        </div>

                        <div style="font-size:0.92rem;line-height:1.5;color:var(--text-main, #1e293b);margin-bottom:1rem;">
                            <?= nl2br(e($broadcast->message)) ?>
                        </div>

                        <!-- Button / Form: Mich benachrichtigen / Ich bin auch betroffen -->
                        <div style="background:var(--bg-card, #ffffff);padding:0.75rem 1rem;border-radius:6px;border:1px solid var(--border-color, #e2e8f0);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.5rem;">
                            <div style="font-size:0.85rem;color:var(--text-muted, #64748b);">
                                <strong>Betroffen von dieser Störung?</strong>
                                Registrieren Sie sich für automatische Updates bei Behebung.
                                <?php if ($broadcast->subscriberCount > 0): ?>
                                    <span class="text-mono">(<?= e($broadcast->subscriberCount) ?> Abonnent<?= $broadcast->subscriberCount > 1 ? 'en' : '' ?>)</span>
                                <?php endif; ?>
                            </div>
                            <form method="post" action="/status/subscribe" style="display:flex;gap:0.5rem;align-items:center;">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                <input type="hidden" name="broadcast_id" value="<?= e($broadcast->id) ?>">
                                <?php if (!$isLoggedIn): ?>
                                    <input type="email" name="email" class="form-control form-control-sm" placeholder="Ihre E-Mail-Adresse..." required style="max-width:220px;">
                                <?php endif; ?>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    🔔 <?= $isLoggedIn ? 'Ich bin auch betroffen' : 'Mich benachrichtigen' ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Übersicht der überwachten Services -->
    <section class="card mb-lg">
        <div class="card-header flex-between">
            <div>
                <h2 style="font-size:1.2rem;margin:0;">Betriebszustand der Services (<?= count($services) ?>)</h2>
                <p class="text-muted" style="margin:0.25rem 0 0;font-size:0.88rem;">
                    Status aller zentralen IT- &amp; Unternehmensanwendungen.
                </p>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Zuständigkeit</th>
                        <th>Verknüpftes CI</th>
                        <th style="text-align:right;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($services === []): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted" style="padding:2rem;">
                                Derzeit sind keine überwachten Services konfiguriert.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($services as $srv): ?>
                            <tr>
                                <td>
                                    <strong><?= e($srv->name) ?></strong>
                                    <?php if ($srv->description !== null && $srv->description !== ''): ?>
                                        <div class="text-muted" style="font-size:0.8rem;margin-top:2px;">
                                            <?= e($srv->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral">
                                        <?= e($srv->serviceCenterName ?? 'Allgemein') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($srv->ciName !== null): ?>
                                        <span class="text-mono" style="font-size:0.8rem;">
                                            <?= e($srv->ciNumber ?? '') ?> <?= e($srv->ciName) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size:0.8rem;">–</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;">
                                    <span class="badge <?= e($srv->currentStatus->badgeClass()) ?>" style="font-size:0.85rem;padding:0.3rem 0.6rem;">
                                        <?= $srv->currentStatus->icon() ?> <?= e($srv->currentStatus->label()) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
