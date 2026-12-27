<?php
declare(strict_types=1);
/**
 * @var int $statusCode
 * @var string $errorTitle
 * @var string $errorBadge
 * @var string $errorIcon
 * @var string $errorSeverity
 * @var string $errorMessage
 * @var bool $isLoggedIn
 */
$severityClass = ($errorSeverity ?? 'danger') === 'danger' ? 'http-error-danger' : 'http-error-warning';
$badgeClass = ($errorSeverity ?? 'danger') === 'danger' ? 'badge-danger' : 'badge-warning';
$showLoginPrimary = !$isLoggedIn || (int) $statusCode === 401;
?>
<div class="http-error-wrap">
    <div class="card http-error-card <?= e($severityClass) ?>">
        <div class="http-error-icon <?= e($severityClass) ?>">
            <?= svg_icon((string) ($errorIcon ?? 'warning')) ?>
        </div>

        <div class="http-error-badge-wrap">
            <span class="badge <?= e($badgeClass) ?>"><?= e((string) ($errorBadge ?? ('HTTP ' . $statusCode))) ?></span>
        </div>

        <h2 class="http-error-title"><?= e((string) ($errorTitle ?? __('errors.http.generic_title'))) ?></h2>

        <p class="http-error-message">
            <?= e((string) ($errorMessage ?? __('errors.http.generic_message'))) ?>
        </p>

        <div class="http-error-actions">
            <?php if ($showLoginPrimary): ?>
                <a href="/login" class="btn btn-primary">
                    <?= svg_icon('lock') ?> <?= _e('errors.back_to_login') ?>
                </a>
                <a href="/" class="btn btn-secondary">
                    <?= svg_icon('arrow-left') ?> <?= _e('errors.back_to_home') ?>
                </a>
            <?php else: ?>
                <button type="button" class="btn btn-secondary" data-history-back="true">
                    <?= svg_icon('arrow-left') ?> <?= _e('errors.go_back') ?>
                </button>
                <a href="/" class="btn btn-primary">
                    <?= _e('errors.back_to_home') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>
