<?php
declare(strict_types=1);
/**
 * @var array<string, mixed>|null $details
 */
http_response_code(503);
header('Retry-After: 300');
$_brandAppName        = (string) ($brandAppName ?? 'ServiceAnker');
$_brandLogoLightUrl   = (string) ($brandLogoLightUrl ?? '');
$_brandLogoDarkUrl    = (string) ($brandLogoDarkUrl ?? '');
$_brandHasCustomLight = (bool) ($brandHasCustomLogoLight ?? ($_brandLogoLightUrl !== ''));
$_brandHasCustomDark  = (bool) ($brandHasCustomLogoDark ?? ($_brandLogoDarkUrl !== ''));
$_brandHasAnyLogo     = $_brandHasCustomLight || $_brandHasCustomDark;
?>
<div class="card guest-feedback-card guest-feedback-card-center maintenance-card">
    <?php if ($_brandHasAnyLogo): ?>
        <div class="auth-logo auth-logo-custom mb-sm">
            <?php if ($_brandHasCustomLight && $_brandHasCustomDark): ?>
                <img src="<?= e($_brandLogoLightUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img auth-logo-for-light">
                <img src="<?= e($_brandLogoDarkUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img auth-logo-for-dark">
            <?php else: ?>
                <img src="<?= e($_brandHasCustomLight ? $_brandLogoLightUrl : $_brandLogoDarkUrl) ?>" alt="<?= e($_brandAppName) ?>" class="auth-logo-img">
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="text-warning mb-sm">
        <?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:48px;height:48px;']) ?>
    </div>
    <h1 class="guest-feedback-title"><?= _e('errors.maintenance.heading') ?></h1>

    <p class="text-muted mb-md">
        <?= _e('errors.maintenance.description') ?>
    </p>

    <?php if (!empty($details['reason'])): ?>
        <div class="maintenance-reason-box">
            <strong><?= _e('errors.maintenance.reason_label') ?></strong> <?= e($details['reason']) ?>
        </div>
    <?php endif; ?>

    <div class="maintenance-actions">
        <button type="button" data-reload-page class="btn btn-primary">
            <?= svg_icon('refresh-cw', ['class' => 'icon']) ?> <?= _e('errors.maintenance.reload_btn') ?>
        </button>
        <a href="/status" class="btn btn-outline">
            <?= svg_icon('activity', ['class' => 'icon']) ?> <?= _e('errors.maintenance.status_btn') ?>
        </a>
    </div>

    <div class="text-sm text-muted mt-md">
        <?= _e('errors.maintenance.eta_note') ?>
    </div>
</div>
