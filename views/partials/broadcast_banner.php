<?php
declare(strict_types=1);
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
                            <span class="badge badge-neutral"><?= _e('portal.broadcast.service_prefix', ['name' => $banner->serviceName]) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="broadcast-banner-text">
                        <?= nl2br(e($banner->message)) ?>
                    </div>
                    <div class="text-muted broadcast-banner-meta">
                        <?= _e('portal.broadcast.reported_since', ['time' => format_datetime($banner->startTime)]) ?>
                        <?php if ($banner->pauseSla): ?>
                            &bull; <?= svg_icon('pause') ?> <em><?= _e('portal.broadcast.sla_paused_notice') ?></em>
                        <?php endif; ?>
                        &bull; <a href="/status"><?= _e('portal.broadcast.open_status_page') ?> <?= svg_icon('arrow-right') ?></a>
                    </div>
                </div>

                <div class="broadcast-banner-actions">
                    <?php if (!is_revisor()): ?>
                        <form method="post" action="/status/subscribe" class="inline-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="broadcast_id" value="<?= e($banner->id) ?>">
                            <button type="submit" class="btn btn-sm btn-primary" title="<?= _e('portal.broadcast.affected_title') ?>">
                                <?= svg_icon('bell') ?> <?= _e('portal.broadcast.affected_btn') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <button type="button" class="alert-dismiss-btn" title="<?= _e('portal.broadcast.dismiss_title') ?>" data-dismiss-alert aria-label="<?= _e('portal.broadcast.dismiss_aria') ?>">
                        <?= svg_icon('x') ?>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
