<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\GdprCleanupLog> $logs
 */
?>
<div class="grid-two-col mb-lg">
    <!-- Bereinigung starten -->
    <div class="card">
        <div class="card-header">
            <h2><?= _e('admin.gdpr.run_heading') ?></h2>
        </div>
        <div class="card-body">
            <form method="post" action="/admin/gdpr/run" class="form-stack"
                  data-confirm="<?= _e('admin.gdpr.confirm_run_msg') ?>"
                  data-confirm-title="<?= _e('admin.gdpr.confirm_run_title') ?>"
                  data-confirm-type="danger"
                  data-confirm-btn="<?= _e('admin.gdpr.btn_start_cleanup') ?>">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="retention_days"><?= _e('admin.gdpr.field_retention') ?></label>
                    <input type="number" id="retention_days" name="retention_days" class="form-control" value="365" min="30" max="3650" required>
                    <small class="text-muted"><?= _e('admin.gdpr.field_retention_hint') ?></small>
                </div>

                <div class="form-group">
                    <label class="adm-gdpr-check-label">
                        <input type="checkbox" name="dry_run" value="1" checked>
                        <span><strong><?= _e('admin.gdpr.field_dry_run_label') ?></strong> <?= _e('admin.gdpr.field_dry_run_desc') ?></span>
                    </label>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('play') ?> <?= _e('admin.gdpr.btn_start_cleanup') ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Schutzprinzipien -->
    <div class="card">
        <div class="card-header">
            <h2><?= _e('admin.gdpr.rules_heading') ?></h2>
        </div>
        <div class="card-body">
            <ul class="adm-gdpr-rules-list">
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('user') ?></span>
                    <div>
                        <strong><?= _e('admin.gdpr.rule_users_title') ?></strong>
                        <?= _e('admin.gdpr.rule_users_desc') ?>
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('ticket') ?></span>
                    <div>
                        <strong><?= _e('admin.gdpr.rule_tickets_title') ?></strong>
                        <?= _e('admin.gdpr.rule_tickets_desc') ?>
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('paperclip') ?></span>
                    <div>
                        <strong><?= _e('admin.gdpr.rule_attach_title') ?></strong>
                        <?= _e('admin.gdpr.rule_attach_desc') ?>
                    </div>
                </li>
                <li class="adm-gdpr-rule-item">
                    <span class="adm-gdpr-rule-icon"><?= svg_icon('chart') ?></span>
                    <div>
                        <strong><?= _e('admin.gdpr.rule_stats_title') ?></strong>
                        <?= _e('admin.gdpr.rule_stats_desc') ?>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Protokoll vergangener Bereinigungsläufe -->
<div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'admin_gdpr_logs') ?>">
    <div class="card-header">
        <h2><?= _e('admin.gdpr.history_heading') ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('admin.gdpr.th_timestamp') ?></th>
                    <th><?= _e('admin.gdpr.th_retention') ?></th>
                    <th class="text-right"><?= _e('admin.gdpr.th_users_anon') ?></th>
                    <th class="text-right"><?= _e('admin.gdpr.th_tickets_scrubbed') ?></th>
                    <th class="text-right"><?= _e('admin.gdpr.th_attach_deleted') ?></th>
                    <th><?= _e('admin.common.status') ?></th>
                    <th><?= _e('admin.gdpr.th_details') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">
                            <?= _e('admin.gdpr.empty') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-mono"><?= e(format_datetime($log->executedAt, true)) ?></td>
                            <td class="text-mono"><?= _e('admin.gdpr.retention_days', ['days' => (int) $log->retentionDays]) ?></td>
                            <td class="text-right text-bold"><?= e(format_number((int) $log->usersAnonymized)) ?></td>
                            <td class="text-right text-bold"><?= e(format_number((int) $log->ticketsScrubbed)) ?></td>
                            <td class="text-right text-bold"><?= e(format_number((int) $log->attachmentsDeleted)) ?></td>
                            <td>
                                <span class="badge <?= $log->status === 'completed' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $log->status === 'completed' ? _e('admin.gdpr.status_completed') : e((string) $log->status) ?>
                                </span>
                            </td>
                            <td class="text-muted"><?= e((string) ($log->details ?? '–')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($logs);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
