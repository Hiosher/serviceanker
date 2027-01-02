<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ImportJob> $jobs
 * @var string $selectedDomain
 * @var list<\App\Enums\ImportExportDomain> $domains
 * @var string $activeTab
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <?php require __DIR__ . '/partials/tabs.php'; ?>
    </div>
    <?php
    $canStartNewImport = false;
    if (!is_revisor()) {
        if ((string) \App\Core\Session::get('role_slug', 'requester') === 'admin') {
            $canStartNewImport = true;
        } else {
            foreach (\App\Enums\ImportExportDomain::allImportPermissions() as $pSlug) {
                if (\App\Core\Session::hasPermission($pSlug)) {
                    $canStartNewImport = true;
                    break;
                }
            }
        }
    }
    ?>
    <?php if ($canStartNewImport): ?>
    <div class="page-toolbar-right action-group">
        <a href="/data/import" class="btn btn-primary btn-sm">
            <?= svg_icon('upload') ?> <?= _e('admin_templates.data.history.btn_new_import') ?>
        </a>
    </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/data/history" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="filter_domain"><?= _e('admin_templates.data.common.filter_domain') ?></label>
            <select id="filter_domain" name="domain" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin_templates.data.common.filter_domain_all') ?></option>
                <?php foreach ($domains as $d): ?>
                    <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d->value) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-secondary"><?= svg_icon('search') ?> <?= _e('admin_templates.common.filter') ?></button>
            <?php if ($selectedDomain !== ''): ?>
                <a href="/data/history" class="btn btn-sm btn-outline"><?= _e('admin_templates.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-body">

        <?php if (empty($jobs)): ?>
            <p class="text-muted mb-none"><?= _e('admin_templates.data.history.empty') ?></p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th><?= _e('admin_templates.data.history.th_timestamp') ?></th>
                            <th><?= _e('admin_templates.data.history.th_user') ?></th>
                            <th><?= _e('admin_templates.data.history.th_domain_template') ?></th>
                            <th><?= _e('admin_templates.data.history.th_source_file') ?></th>
                            <th><?= _e('admin_templates.data.history.th_strategy') ?></th>
                            <th><?= _e('admin_templates.common.status') ?></th>
                            <th><?= _e('admin_templates.data.history.th_result') ?></th>
                            <th class="text-right"><?= _e('admin_templates.data.history.th_files') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td>
                                    <strong><?= e(format_datetime($job->createdAt, true)) ?></strong>
                                </td>
                                <td>
                                    <?= $job->userName ? e($job->userName) : _e('admin_templates.data.history.user_fallback', ['id' => (int) $job->userId]) ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e(strtoupper($job->domain)) ?></span>
                                    <div class="text-bold"><?= e($job->templateName ?: $job->entityType) ?></div>
                                </td>
                                <td>
                                    <div class="text-bold"><?= e($job->sourceFilename) ?></div>
                                    <div class="text-muted text-mono" title="<?= _e('admin_templates.data.history.sha256_title', ['hash' => $job->fileHashSha256]) ?>">
                                        <?= e(substr($job->fileHashSha256, 0, 12)) ?>…
                                    </div>
                                </td>
                                <td>
                                    <div><?= e($job->mode->label()) ?></div>
                                    <small class="text-muted"><?= e($job->transactionMode->label()) ?></small>
                                </td>
                                <td>
                                    <span class="badge <?= e($job->status->badgeClass()) ?>"><?= e($job->status->label()) ?></span>
                                </td>
                                <td>
                                    <div>
                                        <strong><?= _e('admin_templates.data.history.rows_total', ['count' => $job->totalRows, 'formatted' => format_number($job->totalRows)]) ?></strong>
                                    </div>
                                    <small class="text-muted">
                                        <?= _e('admin_templates.data.history.result_summary', [
                                            'inserted' => format_number($job->insertedRows),
                                            'updated'  => format_number($job->updatedRows),
                                            'failed'   => format_number($job->failedRows),
                                        ]) ?>
                                    </small>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <a href="/data/history/<?= (int) $job->id ?>/source" class="btn btn-sm btn-ghost" title="<?= _e('admin_templates.data.history.btn_archive_title') ?>">
                                        <?= svg_icon('download') ?> <?= _e('admin_templates.data.history.btn_archive') ?>
                                    </a>
                                    <?php if ($job->errorFilepath !== null): ?>
                                        <a href="/data/history/<?= (int) $job->id ?>/errors" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin_templates.data.history.btn_errors_title') ?>">
                                            <?= svg_icon('warning') ?> <?= _e('admin_templates.data.history.btn_errors') ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php $paginationItemCount = count($jobs); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
