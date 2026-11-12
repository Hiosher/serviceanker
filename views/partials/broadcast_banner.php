<?php
/**
 * Wiederverwendbares Störungs- & Wartungs-Banner für Ticket-Deflection.
 *
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBanners
 */
$banners = $activeBanners ?? [];
?>
<?php if ($banners !== []): ?>
    <div class="broadcast-banners-container mb-lg">
        <?php foreach ($banners as $banner): ?>
            <div class="alert <?= e($banner->severity->alertClass()) ?> broadcast-banner-card">
                <div class="broadcast-banner-content">
                    <div class="broadcast-banner-header">
                        <span class="broadcast-banner-icon"><?= $banner->severity->icon() ?></span>
                        <strong class="broadcast-banner-title"><?= e($banner->title) ?></strong>
                        <span class="badge <?= e($banner->severity->badgeClass()) ?>"><?= e($banner->severity->label()) ?></span>
                        <span class="badge <?= e($banner->status->badgeClass()) ?>"><?= e($banner->status->label()) ?></span>
                        <?php if ($banner->serviceName !== null): ?>
                            <span class="badge badge-neutral">Dienst: <?= e($banner->serviceName) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="broadcast-banner-text">
                        <?= nl2br(e($banner->message)) ?>
                    </div>
                    <div class="text-muted broadcast-banner-meta">
                        Gemeldet seit: <?= e(\App\Core\View::formatLocal($banner->startTime, 'd.m.Y H:i')) ?> Uhr
                        <?php if ($banner->pauseSla): ?>
                            &bull; <?= svg_icon('pause') ?> <em>Fristen sind während der Wartung pausiert</em>
                        <?php endif; ?>
                        &bull; <a href="/status">Systemstatus öffnen &rarr;</a>
                    </div>
                </div>

                <div class="broadcast-banner-actions">
                    <form method="post" action="/status/subscribe" class="d-inline">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <input type="hidden" name="broadcast_id" value="<?= e($banner->id) ?>">
                        <button type="submit" class="btn btn-sm btn-primary" title="Als Betroffener registrieren und E-Mail-Update bei Lösung erhalten">
                            <?= svg_icon('bell') ?> Ich bin auch betroffen
                        </button>
                    </form>
                    <button type="button" class="alert-dismiss-btn" title="Ausblenden" data-dismiss-alert aria-label="Hinweis schließen">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
