<?php
declare(strict_types=1);

/**
 * Teilansicht: Tab „System-Logs“ unter Systembetrieb & Technik (F-128).
 *
 * @var list<\App\DTOs\LogFileInfoDto> $logFiles
 * @var array<string, mixed> $logSummary
 * @var \App\DTOs\LogDirectoryDiagnosticDto|null $logDiagnostic
 * @var string $logInitialFile
 * @var string $logInitialQuery
 * @var string $logInitialSeverity
 * @var bool $canRotateLogs
 * @var string $activeTab
 */
$logFilesList = is_array($logFiles ?? null) ? $logFiles : [];
$summaryData = is_array($logSummary ?? null) ? $logSummary : [
    'total_human'   => '0 B',
    'active_count'  => 0,
    'archive_count' => 0,
    'status'        => 'ok',
];

$activeLogFiles = [];
$archiveLogFiles = [];
foreach ($logFilesList as $lf) {
    if ($lf->isArchive) {
        $archiveLogFiles[] = $lf;
    } else {
        $activeLogFiles[] = $lf;
    }
}

$selectedInitialFile = trim((string) ($logInitialFile ?? ''));
$validFileNames = array_map(static fn($f): string => $f->name, $logFilesList);
if ($selectedInitialFile === '' || !in_array($selectedInitialFile, $validFileNames, true)) {
    $selectedInitialFile = $validFileNames[0] ?? '';
}

$usageBadgeClass = match ((string) ($summaryData['status'] ?? 'ok')) {
    'danger'  => 'badge-danger',
    'warning' => 'badge-warning',
    default   => 'badge-neutral',
};
$csrfTokenLogs = \App\Core\Session::getCsrfToken();
?>
<div id="tab-logs"
     class="tab-content adm-set-panel <?= ($activeTab ?? '') === 'logs' ? 'active' : '' ?>"
     data-system-logs="true"
     data-initial-file="<?= e($selectedInitialFile) ?>"
     data-initial-query="<?= e((string) ($logInitialQuery ?? '')) ?>"
     data-initial-severity="<?= e((string) ($logInitialSeverity ?? '')) ?>"
     data-can-rotate="<?= !empty($canRotateLogs) ? '1' : '0' ?>"
     data-api-files="/api/admin/logs/files"
     data-api-entries="/api/admin/logs/entries"
     data-api-tail="/api/admin/logs/tail"
     data-download-url="/admin/settings/system/logs/download"
     data-rotate-url="/admin/settings/system/logs/rotate">

    <?php if ($logDiagnostic !== null && $logDiagnostic->showWarning && !$logDiagnostic->hiddenInDemo): ?>
        <div class="alert alert-warning mb-md" id="syslog-php-ini-warning">
            <div class="flex-row items-center gap-xs mb-xs">
                <?= svg_icon('warning') ?>
                <strong><?= _e('admin_settings.logs.php_ini_warning_title') ?></strong>
            </div>
            <div class="text-sm mb-xs">
                <?= _e('admin_settings.logs.php_ini_warning_current') ?>
                <code class="text-mono"><?= $logDiagnostic->errorLogSetting !== '' ? e($logDiagnostic->errorLogSetting) : _e('admin_settings.logs.php_ini_warning_not_set') ?></code>
            </div>
            <div class="text-sm mb-xs"><?= _e('admin_settings.logs.php_ini_warning_hint') ?></div>
            <div class="syslog-php-ini-code-row">
                <code class="syslog-php-ini-code text-mono"><?= e($logDiagnostic->recommendedDirective) ?></code>
                <button type="button" class="btn btn-outline btn-sm" data-copy-text="<?= e($logDiagnostic->recommendedDirective) ?>">
                    <?= svg_icon('copy') ?> <?= _e('admin_settings.common.copy') ?>
                </button>
            </div>
        </div>
    <?php endif; ?>

    <div class="syslog-workspace" id="syslog-workspace">
        <div class="syslog-header-bar">
            <div class="syslog-file-picker">
                <label for="syslog-file-select" class="text-xs text-muted text-bold"><?= _e('admin_settings.logs.file_label') ?></label>
                <select id="syslog-file-select" class="form-control form-control-sm syslog-file-select" data-no-search="true">
                    <?php if ($logFilesList === []): ?>
                        <option value=""><?= _e('admin_settings.logs.no_files_option') ?></option>
                    <?php else: ?>
                        <?php if ($activeLogFiles !== []): ?>
                            <optgroup label="<?= _e('admin_settings.logs.group_active') ?>" id="syslog-optgroup-active">
                                <?php foreach ($activeLogFiles as $lf): ?>
                                    <option value="<?= e($lf->name) ?>"
                                            data-is-archive="0"
                                            data-size="<?= e($lf->sizeHuman) ?>"
                                            data-modified="<?= e($lf->modifiedAtUtc) ?>"
                                            <?= $selectedInitialFile === $lf->name ? 'selected' : '' ?>>
                                        <?= e($lf->name) ?> (<?= e($lf->sizeHuman) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if ($archiveLogFiles !== []): ?>
                            <optgroup label="<?= _e('admin_settings.logs.group_archives') ?>" id="syslog-optgroup-archives">
                                <?php foreach ($archiveLogFiles as $lf): ?>
                                    <option value="<?= e($lf->name) ?>"
                                            data-is-archive="1"
                                            data-size="<?= e($lf->sizeHuman) ?>"
                                            data-modified="<?= e($lf->modifiedAtUtc) ?>"
                                            <?= $selectedInitialFile === $lf->name ? 'selected' : '' ?>>
                                        <?= e($lf->name) ?> (<?= e($lf->sizeHuman) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="syslog-meta-row" id="syslog-meta-row">
                <span class="syslog-meta-item text-xs text-muted">
                    <?= _e('admin_settings.logs.size_label') ?>
                    <strong id="syslog-meta-size" class="text-mono">–</strong>
                </span>
                <span class="syslog-meta-item text-xs text-muted">
                    <?= _e('admin_settings.logs.modified_label') ?>
                    <strong id="syslog-meta-modified" class="text-mono">–</strong>
                </span>
                <span class="badge <?= e($usageBadgeClass) ?>" id="syslog-total-usage-badge">
                    <?= _e('admin_settings.logs.total_usage_label') ?>
                    <span id="syslog-total-usage-value"><?= e((string) ($summaryData['total_human'] ?? '0 B')) ?></span>
                    &middot;
                    <span id="syslog-counts-value"><?= _e('admin_settings.logs.counts_summary', [
                        'active'   => (string) ($summaryData['active_count'] ?? 0),
                        'archives' => (string) ($summaryData['archive_count'] ?? 0),
                    ]) ?></span>
                </span>
            </div>

            <div class="syslog-header-actions">
                <button type="button" class="btn btn-outline btn-sm" id="syslog-refresh-btn">
                    <?= svg_icon('refresh-cw') ?> <?= _e('admin_settings.logs.refresh_btn') ?>
                </button>
                <?php if (!empty($canRotateLogs)): ?>
                    <form method="post" action="/admin/settings/system/logs/rotate" id="syslog-rotate-form" class="inline-form">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfTokenLogs) ?>">
                        <button type="submit"
                                class="btn btn-secondary btn-sm"
                                id="syslog-rotate-btn"
                                data-rotate-confirm="<?= e(__('admin_settings.logs.rotate_confirm')) ?>">
                            <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.logs.rotate_btn') ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="syslog-toolbar">
            <div class="syslog-search-box">
                <span class="syslog-search-icon"><?= svg_icon('search') ?></span>
                <input type="text"
                       id="syslog-search-input"
                       class="form-control form-control-sm syslog-search-input"
                       value="<?= e((string) ($logInitialQuery ?? '')) ?>"
                       placeholder="<?= _e('admin_settings.logs.search_placeholder') ?>"
                       aria-label="<?= _e('admin_settings.logs.search_aria') ?>"
                       maxlength="200">
                <button type="button"
                        id="syslog-search-clear-btn"
                        class="syslog-search-clear <?= trim((string) ($logInitialQuery ?? '')) === '' ? 'is-hidden' : '' ?>"
                        aria-label="<?= _e('admin_settings.logs.search_clear_aria') ?>"
                        title="<?= _e('admin_settings.logs.search_clear_aria') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <div class="syslog-toolbar-group">
                <select id="syslog-severity-select" class="form-control form-control-sm" aria-label="<?= _e('admin_settings.logs.severity_aria') ?>" data-no-search="true">
                    <option value=""><?= _e('admin_settings.logs.severity_all') ?></option>
                    <?php foreach (\App\Enums\LogSeverity::cases() as $sevCase): ?>
                        <option value="<?= e($sevCase->value) ?>" <?= strtolower((string) ($logInitialSeverity ?? '')) === $sevCase->value ? 'selected' : '' ?>>
                            <?= e($sevCase->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="syslog-limit-select" class="form-control form-control-sm" aria-label="<?= _e('admin_settings.logs.limit_aria') ?>" data-no-search="true">
                    <option value="100"><?= _e('admin_settings.logs.limit_lines_option', ['count' => '100']) ?></option>
                    <option value="200" selected><?= _e('admin_settings.logs.limit_lines_option', ['count' => '200']) ?></option>
                    <option value="500"><?= _e('admin_settings.logs.limit_lines_option', ['count' => '500']) ?></option>
                    <option value="1000"><?= _e('admin_settings.logs.limit_lines_option', ['count' => '1000']) ?></option>
                </select>

                <select id="syslog-sort-select" class="form-control form-control-sm" aria-label="<?= _e('admin_settings.logs.sort_aria') ?>" data-no-search="true">
                    <option value="desc" selected><?= _e('admin_settings.logs.sort_desc') ?></option>
                    <option value="asc"><?= _e('admin_settings.logs.sort_asc') ?></option>
                </select>
            </div>

            <div class="syslog-toolbar-group">
                <div class="syslog-segmented" role="group" aria-label="<?= _e('admin_settings.logs.mode_structured') ?>">
                    <button type="button" class="syslog-seg-btn is-active" id="syslog-mode-structured" data-view-mode="structured" aria-pressed="true">
                        <?= svg_icon('layers') ?> <?= _e('admin_settings.logs.mode_structured') ?>
                    </button>
                    <button type="button" class="syslog-seg-btn" id="syslog-mode-raw" data-view-mode="raw" aria-pressed="false">
                        <?= svg_icon('code') ?> <?= _e('admin_settings.logs.mode_raw') ?>
                    </button>
                </div>

                <button type="button" class="btn btn-outline btn-sm" id="syslog-toggle-stacks-btn">
                    <?= svg_icon('chevron-down') ?> <?= _e('admin_settings.logs.toggle_stacks_btn') ?>
                </button>

                <button type="button" class="btn btn-outline btn-sm" id="syslog-wrap-toggle" aria-pressed="true">
                    <?= svg_icon('list') ?> <?= _e('admin_settings.logs.wrap_btn') ?>
                </button>

                <button type="button"
                        class="btn btn-outline btn-sm syslog-live-btn"
                        id="syslog-live-toggle"
                        aria-pressed="false"
                        title="<?= _e('admin_settings.logs.live_tail_title') ?>">
                    <span class="syslog-live-dot" aria-hidden="true"></span>
                    <span id="syslog-live-label"><?= _e('admin_settings.logs.live_tail_btn') ?></span>
                </button>

                <button type="button" class="btn btn-outline btn-sm" id="syslog-fullscreen-toggle" aria-pressed="false">
                    <?= svg_icon('maximize-2') ?>
                    <span id="syslog-fullscreen-label"><?= _e('admin_settings.logs.fullscreen_btn') ?></span>
                </button>
            </div>

            <div class="syslog-toolbar-group">
                <button type="button" class="btn btn-outline btn-sm" id="syslog-copy-all-btn">
                    <?= svg_icon('copy') ?> <?= _e('admin_settings.logs.copy_visible_btn') ?>
                </button>
                <a href="#" class="btn btn-outline btn-sm is-hidden" id="syslog-download-filtered-btn">
                    <?= svg_icon('filter') ?> <?= _e('admin_settings.logs.download_filtered_btn') ?>
                </a>
                <a href="#" class="btn btn-outline btn-sm is-hidden" id="syslog-download-full-btn">
                    <?= svg_icon('download') ?> <?= _e('admin_settings.logs.download_full_btn') ?>
                </a>
            </div>
        </div>

        <div class="syslog-status-strip">
            <div class="syslog-status-left">
                <span id="syslog-result-summary" class="text-xs text-muted text-mono">–</span>
            </div>
            <div class="syslog-status-right">
                <span class="badge badge-neutral" title="<?= _e('admin_settings.logs.redaction_title') ?>">
                    <?= svg_icon('shield-check') ?> <?= _e('admin_settings.logs.redaction_badge') ?>
                </span>
                <span class="badge badge-info is-hidden" id="syslog-redacted-count-badge"></span>
            </div>
        </div>

        <div class="alert alert-warning mb-sm is-hidden" id="syslog-scan-warning"></div>

        <div class="syslog-viewport is-wrapped" id="syslog-viewport">
            <div class="syslog-entries" id="syslog-content-structured"></div>
            <div class="syslog-raw-list is-hidden" id="syslog-content-raw"></div>
            <div class="syslog-empty <?= $logFilesList !== [] ? 'is-hidden' : '' ?>" id="syslog-empty-state">
                <div class="syslog-empty-icon"><?= svg_icon('file-text') ?></div>
                <strong id="syslog-empty-title"><?= _e('admin_settings.logs.empty_no_files_title') ?></strong>
                <p id="syslog-empty-body" class="text-sm text-muted mb-none"><?= _e('admin_settings.logs.empty_no_files_body') ?></p>
            </div>
        </div>

        <div class="syslog-load-older is-hidden" id="syslog-load-older-wrap">
            <button type="button" class="btn btn-outline btn-sm" id="syslog-load-older-btn">
                <?= svg_icon('arrow-up') ?> <?= _e('admin_settings.logs.load_older_btn') ?>
            </button>
        </div>
    </div>
</div>
