<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\VulnerabilityException> $exceptions
 * @var string $selectedStatus
 * @var int $currentUserId
 * @var bool $canDecideException
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <span class="badge badge-neutral"><?= _e('vulnerabilities.exceptions.count_badge', ['count' => count($exceptions)]) ?></span>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/vulnerabilities/exceptions" class="filter-bar">
        <div class="form-group filter-field">
            <label for="exc-st"><?= _e('vulnerabilities.col.status') ?></label>
            <select id="exc-st" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('vulnerabilities.filter.all') ?></option>
                <option value="pending" <?= $selectedStatus === 'pending' ? 'selected' : '' ?>><?= _e('enums.vulnerability_exception_status.label.pending') ?></option>
                <option value="approved" <?= $selectedStatus === 'approved' ? 'selected' : '' ?>><?= _e('enums.vulnerability_exception_status.label.approved') ?></option>
                <option value="rejected" <?= $selectedStatus === 'rejected' ? 'selected' : '' ?>><?= _e('enums.vulnerability_exception_status.label.rejected') ?></option>
                <option value="expired" <?= $selectedStatus === 'expired' ? 'selected' : '' ?>><?= _e('enums.vulnerability_exception_status.label.expired') ?></option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= _e('vulnerabilities.filter.btn_apply') ?></button>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header">
        <h2><?= _e('vulnerabilities.exceptions.table_heading') ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.col.number') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_type') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_justification') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_requester') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_expires') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exceptions)): ?>
                    <tr><td colspan="7" class="empty-cell"><?= _e('vulnerabilities.exceptions.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($exceptions as $exc): ?>
                        <tr>
                            <td class="text-mono fw-bold">
                                <a href="/vulnerabilities/findings/<?= (int) $exc->findingId ?>"><?= e($exc->findingNumber ?? ('VUL#' . $exc->findingId)) ?></a>
                            </td>
                            <td><span class="badge badge-neutral"><?= e($exc->exceptionType->label()) ?></span></td>
                            <td>
                                <div><?= e($exc->justification) ?></div>
                                <?php if ($exc->compensatingControls !== null): ?>
                                    <div class="text-muted small"><?= _e('vulnerabilities.exceptions.controls_prefix') ?>: <?= e($exc->compensatingControls) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($exc->requestedByName ?? ('User #' . $exc->requestedByUserId)) ?></td>
                            <td><?= $exc->expiresAt !== null ? e(format_date($exc->expiresAt)) : '–' ?></td>
                            <td><span class="badge <?= e($exc->status->badgeClass()) ?>"><?= e($exc->status->label()) ?></span></td>
                            <td>
                                <?php if ($canDecideException && $exc->status->value === 'pending' && $exc->requestedByUserId !== $currentUserId): ?>
                                    <form method="post" action="/vulnerabilities/exceptions/<?= (int) $exc->id ?>/decide" class="action-group">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <input type="text" name="decision_note" class="form-control form-control-sm" placeholder="<?= _e('vulnerabilities.exceptions.decision_note_ph') ?>" required>
                                        <button type="submit" name="decision" value="approve" class="btn btn-secondary btn-xs"><?= _e('vulnerabilities.exceptions.btn_approve') ?></button>
                                        <button type="submit" name="decision" value="reject" class="btn btn-danger btn-xs"><?= _e('vulnerabilities.exceptions.btn_reject') ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small"><?= e($exc->approvedByName ?? '–') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
