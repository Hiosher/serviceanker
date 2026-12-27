<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\VulnerabilityException> $exceptions
 * @var string $selectedStatus
 * @var int $currentUserId
 * @var list<\App\Enums\VulnerabilityExceptionType> $exceptionTypes
 * @var list<\App\Models\VulnerabilityMitigationTemplate> $mitigationTemplates
 * @var bool $canReqException
 * @var bool $canDecideException
 */
$exceptionTypes = $exceptionTypes ?? \App\Enums\VulnerabilityExceptionType::cases();
$mitigationTemplates = $mitigationTemplates ?? [];
$canReqException = $canReqException ?? false;
?>
<div class="page-toolbar" id="vulnerability-exceptions-root">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <span class="badge badge-neutral"><?= _e('vulnerabilities.exceptions.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($exceptions)]) ?></span>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/vulnerabilities/exceptions" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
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

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header">
        <h2><?= _e('vulnerabilities.exceptions.table_heading') ?></h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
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
                            <td class="text-mono text-bold">
                                <a href="/vulnerabilities/findings/<?= (int) $exc->findingId ?>"><?= e($exc->findingNumber ?? ('VUL#' . $exc->findingId)) ?></a>
                            </td>
                            <td><span class="badge badge-neutral"><?= e($exc->exceptionType->label()) ?></span></td>
                            <td>
                                <div><?= e($exc->justification) ?></div>
                                <?php if ($exc->compensatingControls !== null): ?>
                                    <div class="text-muted text-sm"><?= _e('vulnerabilities.exceptions.controls_prefix') ?>: <?= e($exc->compensatingControls) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($exc->requestedByName ?? ('User #' . $exc->requestedByUserId)) ?></td>
                            <td><?= $exc->expiresAt !== null ? e(format_date($exc->expiresAt)) : '–' ?></td>
                            <td>
                                <span class="badge <?= e($exc->status->badgeClass()) ?>"><?= e($exc->status->label()) ?></span>
                                <?php if ($exc->isRenewal()): ?>
                                    <span class="badge badge-info"><?= _e('vulnerabilities.exceptions.badge_renewal_of', ['id' => $exc->renewedFromExceptionId]) ?></span>
                                <?php endif; ?>
                                <?php if ($exc->isSuperseded()): ?>
                                    <span class="badge badge-neutral"><?= _e('vulnerabilities.exceptions.badge_superseded_by', ['id' => $exc->supersededByExceptionId]) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                <?php if ($canDecideException && $exc->status->value === 'pending' && $exc->requestedByUserId !== $currentUserId): ?>
                                    <form method="post" action="/vulnerabilities/exceptions/<?= (int) $exc->id ?>/decide" class="action-group">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <input type="text" name="decision_note" class="form-control form-control-sm" placeholder="<?= _e('vulnerabilities.exceptions.decision_note_ph') ?>" required>
                                        <button type="submit" name="decision" value="approve" class="btn btn-secondary btn-xs"><?= _e('vulnerabilities.exceptions.btn_approve') ?></button>
                                        <button type="submit" name="decision" value="reject" class="btn btn-danger btn-xs"><?= _e('vulnerabilities.exceptions.btn_reject') ?></button>
                                    </form>
                                <?php elseif ($canDecideException && $exc->status->value === 'pending' && $exc->requestedByUserId === $currentUserId): ?>
                                    <span class="badge badge-neutral" title="<?= _e('vulnerabilities.exceptions.self_locked_title') ?>">
                                        <?= svg_icon('lock') ?> <?= _e('vulnerabilities.exceptions.badge_self_locked') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted text-sm"><?= e($exc->approvedByName ?? '–') ?></span>
                                <?php endif; ?>
                                <?php if ($canReqException && $exc->status->value === 'approved' && !$exc->isSuperseded()): ?>
                                    <button type="button"
                                            class="btn btn-outline btn-xs"
                                            data-exception-renew-open="true"
                                            data-target-modal="modal-renew-exception"
                                            data-exception-id="<?= (int) $exc->id ?>"
                                            data-finding-id="<?= (int) $exc->findingId ?>"
                                            data-exception-type="<?= e($exc->exceptionType->value) ?>"
                                            data-justification="<?= e($exc->justification) ?>"
                                            data-controls="<?= e($exc->compensatingControls ?? '') ?>">
                                        <?= svg_icon('refresh') ?> <?= _e('vulnerabilities.exceptions.btn_renew') ?>
                                    </button>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($exceptions); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>

<?php if ($canReqException): ?>
<div id="modal-renew-exception" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('vulnerabilities.exceptions.modal_renew_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-renew-exception" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/vulnerabilities/findings/0/exceptions" class="form-stack" data-exception-modal-form="true">
            <?= \App\Core\Csrf::tokenField() ?>
            <input type="hidden" name="renewed_from_exception_id" id="exc_renewed_from_id" value="">
            <div class="alert alert-warning is-hidden" id="exc-renewal-banner" role="status"></div>
            <div class="form-group mb-none">
                <label for="exc_type"><?= _e('vulnerabilities.exceptions.col_type') ?> *</label>
                <select id="exc_type" name="exception_type" class="form-control" required>
                    <?php foreach ($exceptionTypes as $et): ?>
                        <option value="<?= e($et->value) ?>"><?= e($et->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!empty($mitigationTemplates)): ?>
            <div class="form-group mb-none">
                <label for="exc_renew_tpl"><?= _e('vulnerabilities.mitigations.picker_label') ?></label>
                <select id="exc_renew_tpl" class="form-control" data-mitigation-template-picker="true" data-target-justification="exc_just" data-target-controls="exc_ctrl" data-target-expires="exc_expires">
                    <option value=""><?= _e('vulnerabilities.mitigations.picker_placeholder') ?></option>
                    <?php foreach ($mitigationTemplates as $mt): ?>
                        <option value="<?= (int) $mt->id ?>"
                                data-controls="<?= e($mt->compensatingControls) ?>"
                                data-justification="<?= e($mt->justificationTemplate ?? '') ?>"
                                data-default-days="<?= (int) ($mt->defaultDurationDays ?? 0) ?>">
                            <?= e($mt->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="form-group mb-none">
                <label for="exc_expires"><?= _e('vulnerabilities.exceptions.col_expires') ?> *</label>
                <input type="date" id="exc_expires" name="expires_at" class="form-control" required value="<?= e(gmdate('Y-m-d', strtotime('+30 days'))) ?>">
            </div>
            <div class="form-group mb-none">
                <label for="exc_just"><?= _e('vulnerabilities.exceptions.col_justification') ?> *</label>
                <textarea id="exc_just" name="justification" class="form-control" rows="3" required></textarea>
            </div>
            <div class="form-group mb-none">
                <label for="exc_ctrl"><?= _e('vulnerabilities.exceptions.controls_prefix') ?></label>
                <textarea id="exc_ctrl" name="compensating_controls" class="form-control" rows="2"></textarea>
            </div>
            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-renew-exception"><?= _e('vulnerabilities.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('vulnerabilities.exceptions.btn_renew_submit') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
