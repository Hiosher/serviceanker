<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\ServiceIncidentBroadcast> $activeBroadcasts
 * @var \App\Enums\ServiceHealthStatus $systemHealth
 * @var \DateTimeImmutable $lastUpdated
 * @var bool $isLoggedIn
 */
$heroHeadingTag = $isLoggedIn ? 'h2' : 'h1';
$_brandAppName        = (string) ($brandAppName ?? 'ServiceAnker');
$_brandLogoLightUrl   = (string) ($brandLogoLightUrl ?? '');
$_brandLogoDarkUrl    = (string) ($brandLogoDarkUrl ?? '');
$_brandHasCustomLight = (bool) ($brandHasCustomLogoLight ?? ($_brandLogoLightUrl !== ''));
$_brandHasCustomDark  = (bool) ($brandHasCustomLogoDark ?? ($_brandLogoDarkUrl !== ''));
$_brandHasAnyLogo     = $_brandHasCustomLight || $_brandHasCustomDark;
?>
<div class="status-page-container">
    <!-- Status-Header mit Gesamtbetriebszustand -->
    <header class="status-header card status-header-card mb-lg">
        <?php if (!$isLoggedIn && $_brandHasAnyLogo): ?>
            <div class="auth-logo auth-logo-custom mb-sm">
                <?php if ($_brandHasCustomLight && $_brandHasCustomDark): ?>
                    <img src="<?= e($_brandLogoLightUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img auth-logo-for-light">
                    <img src="<?= e($_brandLogoDarkUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img auth-logo-for-dark">
                <?php else: ?>
                    <img src="<?= e($_brandHasCustomLight ? $_brandLogoLightUrl : $_brandLogoDarkUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img">
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="status-hero-icon">
            <?= $systemHealth->icon() ?>
        </div>
        <<?= $heroHeadingTag ?> class="status-hero-title">
            <?php if ($systemHealth->isOperational()): ?>
                <?= _e('portal.status_page.hero_operational') ?>
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::MAJOR_OUTAGE): ?>
                <?= _e('portal.status_page.hero_major_outage') ?>
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::PARTIAL_OUTAGE): ?>
                <?= _e('portal.status_page.hero_partial_outage') ?>
            <?php elseif ($systemHealth === \App\Enums\ServiceHealthStatus::DEGRADED): ?>
                <?= _e('portal.status_page.hero_degraded') ?>
            <?php else: ?>
                <?= _e('portal.status_page.hero_maintenance') ?>
            <?php endif; ?>
        </<?= $heroHeadingTag ?>>
        <p class="text-muted mb-none">
            <?= _e('portal.status_page.as_of', ['datetime' => format_datetime($lastUpdated, true)]) ?>
        </p>

        <?php if (!$isLoggedIn): ?>
            <div class="mt-md">
                <a href="/login" class="btn btn-outline btn-sm"><?= _e('portal.status_page.btn_login') ?></a>
            </div>
        <?php endif; ?>
    </header>

    <!-- Aktive Großstörungen & Broadcast-Meldungen (Akkordeon) -->
    <?php if ($activeBroadcasts !== []): ?>
        <section class="card status-broadcast-section mb-lg">
            <div class="card-header">
                <h2><?= _e('portal.status_page.broadcasts_heading', ['count' => count($activeBroadcasts)]) ?></h2>
            </div>
            <div class="status-broadcast-list">
                <?php foreach ($activeBroadcasts as $idx => $broadcast): ?>
                    <details class="broadcast-accordion-item" <?= $idx === 0 ? 'open' : '' ?>>
                        <summary>
                            <div class="inline-cluster">
                                <span class="badge <?= e($broadcast->severity->badgeClass()) ?>">
                                    <?= $broadcast->severity->icon() ?> <?= e($broadcast->severity->label()) ?>
                                </span>
                                <span class="badge <?= e($broadcast->status->badgeClass()) ?>">
                                    <?= e($broadcast->status->label()) ?>
                                </span>
                                <?php if ($broadcast->serviceName !== null): ?>
                                    <span class="badge badge-neutral"><?= _e('portal.status_page.affects_badge', ['service' => $broadcast->serviceName]) ?></span>
                                <?php endif; ?>
                                <?php if ($broadcast->pauseSla): ?>
                                    <span class="badge badge-info" title="<?= _e('portal.status_page.sla_paused_badge') ?>"><?= _e('portal.status_page.sla_paused_badge') ?></span>
                                <?php endif; ?>
                                <strong><?= e($broadcast->title) ?></strong>
                            </div>
                            <div class="inline-cluster text-muted text-xs">
                                <span><?= _e('portal.status_page.started_on', ['datetime' => format_datetime($broadcast->startTime)]) ?></span>
                                <span class="accordion-chevron"><?= svg_icon('chevron-down') ?></span>
                            </div>
                        </summary>

                        <div class="broadcast-accordion-body">
                            <div class="broadcast-accordion-message"><?= nl2br(e($broadcast->message)) ?></div>

                            <div class="broadcast-subscribe-bar">
                                <div class="text-sm text-muted">
                                    <strong><?= _e('portal.status_page.affected_question') ?></strong>
                                    <?= _e('portal.status_page.affected_hint') ?>
                                    <?php if ($broadcast->subscriberCount > 0): ?>
                                        <span class="text-mono"><?= _e('portal.status_page.subscribers_count', ['count' => $broadcast->subscriberCount]) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$isLoggedIn || !is_revisor()): ?>
                                    <form method="post" action="/status/subscribe" class="action-group">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <input type="hidden" name="broadcast_id" value="<?= e($broadcast->id) ?>">
                                        <?php if (!$isLoggedIn): ?>
                                            <input type="email" name="email" class="form-control form-control-sm" placeholder="<?= _e('portal.status_page.email_placeholder') ?>" required>
                                        <?php endif; ?>
                                        <button type="submit" class="btn btn-primary btn-sm">
                                            <?= $isLoggedIn ? _e('portal.status_page.btn_me_too') : _e('portal.status_page.btn_notify') ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Übersicht der überwachten Dienste -->
    <section class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="status_services">
        <div class="card-header flex-between">
            <h2><?= _e('portal.status_page.services_heading', ['count' => count($services)]) ?></h2>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th><?= _e('portal.status_page.th_service') ?></th>
                        <th><?= _e('portal.status_page.th_responsibility') ?></th>
                        <th><?= _e('portal.status_page.th_ci') ?></th>
                        <th class="text-center"><?= _e('portal.status_page.th_status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($services === []): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-lg">
                                <?= _e('portal.status_page.services_empty') ?>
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
                                        <?= e($srv->serviceCenterName ?? __('portal.status_page.center_fallback')) ?>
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
        <?php
        $tableFooterTotal = count($services);
        $tableFooterKey = 'status_services';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </section>
</div>
