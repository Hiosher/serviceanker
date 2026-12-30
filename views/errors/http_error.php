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
 * @var string|null $errorReferenceId
 * @var bool|null $canSearchSystemLogs
 */
$severityClass = ($errorSeverity ?? 'danger') === 'danger' ? 'http-error-danger' : 'http-error-warning';
$badgeClass = ($errorSeverity ?? 'danger') === 'danger' ? 'badge-danger' : 'badge-warning';
$showLoginPrimary = !$isLoggedIn || (int) $statusCode === 401;
$refId = is_string($errorReferenceId ?? null) ? trim($errorReferenceId) : '';
$showLogSearch = !empty($canSearchSystemLogs) && (int) $statusCode === 500;
$logSearchUrl = $refId !== ''
    ? '/admin/settings/system?tab=logs&file=php_error.log&q=' . rawurlencode($refId)
    : '/admin/settings/system?tab=logs&file=php_error.log';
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

        <?php if ($refId !== ''): ?>
            <div class="http-error-ref">
                <div class="http-error-ref-row">
                    <span class="text-xs text-muted"><?= _e('errors.http.reference_label') ?></span>
                    <code class="http-error-ref-code text-mono"><?= e($refId) ?></code>
                    <button type="button" class="btn btn-outline btn-xs" data-copy-text="<?= e($refId) ?>">
                        <?= svg_icon('copy') ?> <?= _e('errors.http.reference_copy') ?>
                    </button>
                </div>
                <div class="http-error-ref-hint text-xs text-muted">
                    <?= _e('errors.http.reference_hint') ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="http-error-actions">
            <?php if ($showLoginPrimary): ?>
                <a href="/login" class="btn btn-primary">
                    <?= svg_icon('lock') ?> <?= _e('errors.back_to_login') ?>
                </a>
                <a href="/" class="btn btn-secondary">
                    <?= svg_icon('arrow-left') ?> <?= _e('errors.back_to_home') ?>
                </a>
            <?php elseif ($showLogSearch): ?>
                <a href="<?= safe_href($logSearchUrl) ?>" class="btn btn-primary">
                    <?= svg_icon('terminal') ?> <?= _e('errors.http.search_in_logs') ?>
                </a>
                <button type="button" class="btn btn-secondary" data-history-back="true">
                    <?= svg_icon('arrow-left') ?> <?= _e('errors.go_back') ?>
                </button>
                <a href="/" class="btn btn-outline">
                    <?= _e('errors.back_to_home') ?>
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
