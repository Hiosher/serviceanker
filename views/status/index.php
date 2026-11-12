<?php
/**
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBroadcasts
 * @var \App\Enums\ServiceHealthStatus $systemHealth
 * @var \DateTimeImmutable $lastUpdated
 * @var bool $isLoggedIn
 */
$heroHeadingTag = $isLoggedIn ? 'h2' : 'h1';
?>
<div class="status-page-container">
    <!-- Status-Header mit Gesamtbetriebszustand -->
    <header class="status-header card status-header-card mb-lg">
        <div class="status-hero-icon">
            <?= $systemHealth->icon() ?>
        </div>
        <<?= $heroHeadingTag ?> class="status-hero-title">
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
        </<?= $heroHeadingTag ?>>
        <p class="text-muted mb-0">
            Stand: <?= e(\App\Core\View::formatLocal($lastUpdated, 'd.m.Y H:i:s')) ?> Uhr
        </p>

        <?php if (!$isLoggedIn): ?>
            <div class="mt-md">
                <a href="/login" class="btn btn-outline btn-sm">Anmelden</a>
            </div>
        <?php endif; ?>
    </header>

    <!-- Aktive Großstörungen & Broadcast-Meldungen (Akkordeon) -->
    <?php if ($activeBroadcasts !== []): ?>
        <section class="card status-broadcast-section mb-lg">
            <div class="card-header">
                <h2>Aktuelle Meldungen &amp; Wartungsarbeiten (<?= e(count($activeBroadcasts)) ?>)</h2>
            </div>
            <div class="status-broadcast-list">
                <?php foreach ($activeBroadcasts as $idx => $broadcast): ?>
                    <details class="broadcast-accordion-item" <?= $idx === 0 ? 'open' : '' ?>>
                        <summary>
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge <?= e($broadcast->severity->badgeClass()) ?>">
                                    <?= $broadcast->severity->icon() ?> <?= e($broadcast->severity->label()) ?>
                                </span>
                                <span class="badge <?= e($broadcast->status->badgeClass()) ?>">
                                    <?= e($broadcast->status->label()) ?>
                                </span>
                                <?php if ($broadcast->serviceName !== null): ?>
                                    <span class="badge badge-neutral">Betrifft: <?= e($broadcast->serviceName) ?></span>
                                <?php endif; ?>
                                <?php if ($broadcast->pauseSla): ?>
                                    <span class="badge badge-info" title="Frist pausiert">Frist pausiert</span>
                                <?php endif; ?>
                                <strong><?= e($broadcast->title) ?></strong>
                            </div>
                            <div class="d-flex align-items-center gap-2 text-muted text-xs">
                                <span>Beginn: <?= e(\App\Core\View::formatLocal($broadcast->startTime, 'd.m.Y H:i')) ?> Uhr</span>
                                <span class="accordion-chevron"><?= svg_icon('chevron-down') ?></span>
                            </div>
                        </summary>

                        <div class="broadcast-accordion-body">
                            <div class="broadcast-accordion-message"><?= nl2br(e($broadcast->message)) ?></div>

                            <div class="broadcast-subscribe-bar">
                                <div class="text-sm text-muted">
                                    <strong>Betroffen von dieser Störung?</strong>
                                    Registriere dich für automatische Updates bei Behebung.
                                    <?php if ($broadcast->subscriberCount > 0): ?>
                                        <span class="text-mono">(<?= e($broadcast->subscriberCount) ?> Abonnent<?= $broadcast->subscriberCount > 1 ? 'en' : '' ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <form method="post" action="/status/subscribe" class="d-flex gap-2 align-items-center">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="broadcast_id" value="<?= e($broadcast->id) ?>">
                                    <?php if (!$isLoggedIn): ?>
                                        <input type="email" name="email" class="form-control form-control-sm" placeholder="Deine E-Mail-Adresse..." required>
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-primary btn-sm">
                                        <?= $isLoggedIn ? 'Ich bin auch betroffen' : 'Benachrichtigen' ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Übersicht der überwachten Dienste -->
    <section class="card mb-lg">
        <div class="card-header flex-between">
            <h2>Systeme &amp; Dienste (<?= e(count($services)) ?>)</h2>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Dienst</th>
                        <th>Zuständigkeit</th>
                        <th>Gerät / System (CI)</th>
                        <th class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($services === []): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-lg">
                                Derzeit sind keine überwachten Dienste konfiguriert.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($services as $srv): ?>
                            <tr>
                                <td>
                                    <strong><?= e($srv->name) ?></strong>
                                    <?php if ($srv->description !== null && $srv->description !== ''): ?>
                                        <div class="text-muted text-xs">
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
                                        <span class="text-mono text-xs">
                                            <?= e($srv->ciNumber ?? '') ?> <?= e($srv->ciName) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted text-xs">–</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= e($srv->currentStatus->badgeClass()) ?>">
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
