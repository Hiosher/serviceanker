<?php
declare(strict_types=1);

/**
 * Eigenständige Administrationsansicht für Ticket-Statusübergänge & automatisches Schließen (F-036 / F-099 / F-112).
 *
 * @var \App\DTOs\TicketStateMachineConfigDto|array<string, mixed>|null $stateMachineConfig
 * @var array<string, list<string>>|null $itilStaffTransitions
 * @var array<string, list<string>>|null $itilRequesterTransitions
 * @var array<string, list<string>>|null $flexibleStaffTransitions
 * @var array<string, list<string>>|null $flexibleRequesterTransitions
 * @var \App\DTOs\TicketAutoCloseConfigDto|null $autoCloseConfig
 * @var \App\DTOs\TicketAutoClosePreviewDto|null $autoClosePreview
 * @var \App\DTOs\TicketFollowUpConfigDto|null $followUpConfig
 * @var array{scheduled: int, due: int}|null $followUpPreview
 * @var list<\App\Enums\TicketType>|null $allTicketTypes
 */
$smConfig    = $stateMachineConfig ?? [];
$itilStaffMap = is_array($itilStaffTransitions ?? null) ? $itilStaffTransitions : [];
$itilReqMap   = is_array($itilRequesterTransitions ?? null) ? $itilRequesterTransitions : [];
$flexStaffMap = is_array($flexibleStaffTransitions ?? null) ? $flexibleStaffTransitions : [];
$flexReqMap   = is_array($flexibleRequesterTransitions ?? null) ? $flexibleRequesterTransitions : [];

$smMode = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->mode
    : \App\Enums\StateMachineMode::ITIL;
$smStaffTransitions = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->staffTransitions
    : $itilStaffMap;
$smRequesterTransitions = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requesterTransitions
    : $itilReqMap;
$smReqResolution = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requireResolutionSummary
    : true;
$smReqPending = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requirePendingComment
    : true;
$smReqReopen = ($smConfig instanceof \App\DTOs\TicketStateMachineConfigDto)
    ? $smConfig->requireReopenComment
    : true;

$allTicketStatuses = \App\Enums\TicketStatus::cases();
$isCustomMode      = $smMode === \App\Enums\StateMachineMode::CUSTOM;
$csrfToken         = e(\App\Core\Session::getCsrfToken());

$acConfig = ($autoCloseConfig instanceof \App\DTOs\TicketAutoCloseConfigDto)
    ? $autoCloseConfig
    : new \App\DTOs\TicketAutoCloseConfigDto(
        enabled: true,
        closeAfterDays: 7,
        enabledTypes: ['incident', 'service_request'],
        warningEnabled: true,
        warningDaysBefore: 2,
        sendClosureEmail: true,
        closureComment: '',
    );
$acPreview = ($autoClosePreview instanceof \App\DTOs\TicketAutoClosePreviewDto)
    ? $autoClosePreview
    : new \App\DTOs\TicketAutoClosePreviewDto(0, 0, 0, 0, 0);
$fuConfig = ($followUpConfig instanceof \App\DTOs\TicketFollowUpConfigDto)
    ? $followUpConfig
    : new \App\DTOs\TicketFollowUpConfigDto(
        enabled: true,
        defaultTime: '09:00',
        defaultAutoResume: true,
        defaultCancelOnReply: true,
        mandatoryOnPending: false,
    );
$fuPreview = is_array($followUpPreview ?? null)
    ? [
        'scheduled' => (int) ($followUpPreview['scheduled'] ?? 0),
        'due'       => (int) ($followUpPreview['due'] ?? 0),
    ]
    : ['scheduled' => 0, 'due' => 0];
$ticketTypesList = is_array($allTicketTypes ?? null) && $allTicketTypes !== []
    ? $allTicketTypes
    : \App\Enums\TicketType::cases();
?>
<div id="admin-transitions-root" data-admin-settings>
    <div class="page-toolbar">
        <div class="page-toolbar-left action-group">
            <span class="badge <?= $isCustomMode ? 'badge-primary' : 'badge-success' ?>">
                <?= e($smMode->label()) ?>
            </span>
        </div>
        <div class="page-toolbar-right action-group">
            <form method="post" action="/admin/settings/transitions/reset" class="inline-form"
                  data-confirm="<?= _e('admin_settings.transitions.reset_confirm') ?>"
                  data-confirm-title="<?= _e('admin_settings.transitions.reset_confirm_title') ?>"
                  data-confirm-type="warning"
                  data-confirm-btn="<?= _e('admin_settings.common.reset') ?>">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.transitions.reset_btn') ?>
                </button>
            </form>
        </div>
    </div>

    <form method="post" action="/admin/settings/transitions" id="form-state-machine-settings"
          data-preset-itil-staff="<?= e((string) json_encode($itilStaffMap)) ?>"
          data-preset-itil-req="<?= e((string) json_encode($itilReqMap)) ?>"
          data-preset-flex-staff="<?= e((string) json_encode($flexStaffMap)) ?>"
          data-preset-flex-req="<?= e((string) json_encode($flexReqMap)) ?>">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

        <div class="grid-two-col mb-lg">
            <label class="card adm-set-mode-card <?= !$isCustomMode ? 'is-selected' : '' ?>" id="card-mode-itil">
                <input type="radio" name="mode" value="itil" <?= !$isCustomMode ? 'checked' : '' ?>>
                <div>
                    <div class="adm-set-mode-title"><?= _e('admin_settings.transitions.mode_itil_title') ?></div>
                    <div class="adm-set-mode-desc">
                        <?= _e('admin_settings.transitions.mode_itil_desc') ?>
                    </div>
                </div>
            </label>

            <label class="card adm-set-mode-card <?= $isCustomMode ? 'is-selected' : '' ?>" id="card-mode-custom">
                <input type="radio" name="mode" value="custom" <?= $isCustomMode ? 'checked' : '' ?>>
                <div>
                    <div class="adm-set-mode-title"><?= _e('admin_settings.transitions.mode_custom_title') ?></div>
                    <div class="adm-set-mode-desc">
                        <?= _e('admin_settings.transitions.mode_custom_desc') ?>
                    </div>
                </div>
            </label>
        </div>

        <div class="adm-set-toolbar-bar mb-lg">
            <div>
                <strong><?= _e('admin_settings.transitions.presets_label') ?></strong>
                <span class="text-muted"><?= _e('admin_settings.transitions.presets_hint') ?></span>
            </div>
            <div class="action-group">
                <button type="button" class="btn btn-outline btn-sm" data-sm-preset="flexible">
                    <?= svg_icon('zap') ?> <?= _e('admin_settings.transitions.preset_flexible_btn') ?>
                </button>
                <button type="button" class="btn btn-outline btn-sm" data-sm-preset="itil">
                    <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.preset_itil_btn') ?>
                </button>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header flex-between">
                <h2 class="adm-set-card-title"><?= _e('admin_settings.transitions.staff_matrix_heading') ?></h2>
                <span class="badge badge-info" id="matrix-mode-hint-badge">
                    <?= $isCustomMode ? _e('admin_settings.transitions.matrix_mode_custom') : _e('admin_settings.transitions.matrix_mode_itil') ?>
                </span>
            </div>

            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table adm-set-matrix-table mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.transitions.matrix_from') ?> <?= svg_icon('arrow-down') ?> / <?= _e('admin_settings.transitions.matrix_to') ?> <?= svg_icon('arrow-right') ?></th>
                                <?php foreach ($allTicketStatuses as $toStatus): ?>
                                    <th>
                                        <span class="badge <?= e($toStatus->badgeClass()) ?>">
                                            <?= e($toStatus->label()) ?>
                                        </span>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                <?php
                                $fromKey = $fromStatus->value;
                                $activeTargets = $isCustomMode
                                    ? ($smStaffTransitions[$fromKey] ?? [])
                                    : ($itilStaffMap[$fromKey] ?? []);
                                ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= e($fromStatus->badgeClass()) ?>">
                                            <?= e($fromStatus->label()) ?>
                                        </span>
                                    </td>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <?php
                                        $toKey = $toStatus->value;
                                        $isSame = ($fromKey === $toKey);
                                        $isChecked = !$isSame && in_array($toKey, $activeTargets, true);
                                        ?>
                                        <td class="<?= $isSame ? 'adm-set-matrix-same' : '' ?>">
                                            <?php if ($isSame): ?>
                                                <span title="<?= _e('admin_settings.transitions.matrix_same_status_title') ?>">&mdash;</span>
                                            <?php else: ?>
                                                <input type="checkbox"
                                                       class="sm-staff-checkbox adm-set-matrix-cb"
                                                       data-from="<?= e($fromKey) ?>"
                                                       data-to="<?= e($toKey) ?>"
                                                       name="staff_transitions[<?= e($fromKey) ?>][]"
                                                       value="<?= e($toKey) ?>"
                                                       <?= $isChecked ? 'checked' : '' ?>
                                                       title="<?= _e('admin_settings.transitions.staff_cb_title', ['from' => $fromStatus->label(), 'to' => $toStatus->label()]) ?>">
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2 class="adm-set-card-title"><?= _e('admin_settings.transitions.requester_matrix_heading') ?></h2>
            </div>

            <div class="card-body p-none">
                <div class="table-responsive">
                    <table class="table adm-set-matrix-table mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_settings.transitions.matrix_from') ?> <?= svg_icon('arrow-down') ?> / <?= _e('admin_settings.transitions.matrix_to') ?> <?= svg_icon('arrow-right') ?></th>
                                <?php foreach ($allTicketStatuses as $toStatus): ?>
                                    <th>
                                        <span class="badge <?= e($toStatus->badgeClass()) ?>">
                                            <?= e($toStatus->label()) ?>
                                        </span>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTicketStatuses as $fromStatus): ?>
                                <?php
                                $fromKey = $fromStatus->value;
                                $activeReqTargets = $isCustomMode
                                    ? ($smRequesterTransitions[$fromKey] ?? [])
                                    : ($itilReqMap[$fromKey] ?? []);
                                ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= e($fromStatus->badgeClass()) ?>">
                                            <?= e($fromStatus->label()) ?>
                                        </span>
                                    </td>
                                    <?php foreach ($allTicketStatuses as $toStatus): ?>
                                        <?php
                                        $toKey = $toStatus->value;
                                        $isSame = ($fromKey === $toKey);
                                        $isChecked = !$isSame && in_array($toKey, $activeReqTargets, true);
                                        ?>
                                        <td class="<?= $isSame ? 'adm-set-matrix-same' : '' ?>">
                                            <?php if ($isSame): ?>
                                                <span title="<?= _e('admin_settings.transitions.matrix_same_status_title') ?>">&mdash;</span>
                                            <?php else: ?>
                                                <input type="checkbox"
                                                       class="sm-req-checkbox adm-set-matrix-cb"
                                                       data-from="<?= e($fromKey) ?>"
                                                       data-to="<?= e($toKey) ?>"
                                                       name="requester_transitions[<?= e($fromKey) ?>][]"
                                                       value="<?= e($toKey) ?>"
                                                       <?= $isChecked ? 'checked' : '' ?>
                                                       title="<?= _e('admin_settings.transitions.requester_cb_title', ['from' => $fromStatus->label(), 'to' => $toStatus->label()]) ?>">
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mb-lg">
            <div class="card-header">
                <h2 class="adm-set-card-title"><?= _e('admin_settings.transitions.mandatory_heading') ?></h2>
            </div>
            <div class="card-body">
                <div class="adm-set-stack">
                    <label class="adm-set-check-option">
                        <input type="checkbox" id="sm-req-resolution" name="require_resolution_summary" value="1" <?= $smReqResolution ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.transitions.req_resolution_title') ?></strong>
                            <?= _e('admin_settings.transitions.req_resolution_before') ?><code>resolution_summary</code><?= _e('admin_settings.transitions.req_resolution_after') ?>
                        </span>
                    </label>

                    <label class="adm-set-check-option">
                        <input type="checkbox" id="sm-req-pending" name="require_pending_comment" value="1" <?= $smReqPending ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.transitions.req_pending_title') ?></strong>
                            <?= _e('admin_settings.transitions.req_pending_desc') ?>
                        </span>
                    </label>

                    <label class="adm-set-check-option">
                        <input type="checkbox" id="sm-req-reopen" name="require_reopen_comment" value="1" <?= $smReqReopen ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.transitions.req_reopen_title') ?></strong>
                            <?= _e('admin_settings.transitions.req_reopen_desc') ?>
                        </span>
                    </label>
                </div>

                <div class="adm-set-note-box">
                    <strong><?= _e('admin_settings.transitions.role_invariant_prefix') ?></strong> <?= _e('admin_settings.transitions.role_invariant_part1') ?> <strong><?= _e('admin_settings.transitions.role_invariant_revisor') ?> (<code>revisor</code>)</strong> <?= _e('admin_settings.transitions.role_invariant_part2') ?> <strong><?= _e('admin_settings.transitions.role_invariant_approver') ?> (<code>approver</code>)</strong> <?= _e('admin_settings.transitions.role_invariant_part3') ?>
                </div>
            </div>
        </div>

        <div class="form-actions-end mb-lg">
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.save_btn') ?>
            </button>
        </div>
    </form>

    <form method="post" action="/admin/settings/transitions/auto-close" id="form-ticket-auto-close-settings">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

        <div class="card mb-lg" id="card-ticket-auto-close">
            <div class="card-header flex-between">
                <h2 class="adm-set-card-title">
                    <?= svg_icon('clock') ?> <?= _e('admin_settings.transitions.auto_close.heading') ?>
                </h2>
                <span class="badge <?= $acConfig->enabled ? 'badge-success' : 'badge-neutral' ?>">
                    <?= $acConfig->enabled
                        ? _e('admin_settings.transitions.auto_close.status_active')
                        : _e('admin_settings.transitions.auto_close.status_inactive') ?>
                </span>
            </div>

            <div class="card-body">
                <div class="adm-set-queue-summary mb-lg">
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.auto_close.preview_total_resolved') ?>:</span>
                        <strong><?= e(format_number($acPreview->totalResolvedCount)) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.auto_close.preview_due_warning') ?>:</span>
                        <strong><?= e(format_number($acPreview->dueForWarningCount)) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.auto_close.preview_due_close') ?>:</span>
                        <strong><?= e(format_number($acPreview->dueForCloseCount)) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.auto_close.preview_blocked') ?>:</span>
                        <strong><?= e(format_number($acPreview->blockedCount)) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.auto_close.preview_exempt') ?>:</span>
                        <strong><?= e(format_number($acPreview->exemptCount)) ?></strong>
                    </div>
                </div>

                <div class="adm-set-stack mb-lg">
                    <label class="adm-set-check-option">
                        <input type="checkbox" id="ac-enabled" name="enabled" value="1" <?= $acConfig->enabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.transitions.auto_close.enable_label') ?></strong>
                            <?= _e('admin_settings.transitions.auto_close.enable_desc') ?>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col mb-lg" id="ac-fields-wrapper">
                    <div class="form-group">
                        <label for="ac-close-after-days"><?= _e('admin_settings.transitions.auto_close.close_after_days_label') ?></label>
                        <input type="number"
                               id="ac-close-after-days"
                               name="close_after_days"
                               class="form-control"
                               min="1"
                               max="365"
                               required
                               value="<?= (int) $acConfig->closeAfterDays ?>">
                        <small class="text-muted"><?= _e('admin_settings.transitions.auto_close.close_after_days_hint') ?></small>
                    </div>

                    <div class="form-group">
                        <label><?= _e('admin_settings.transitions.auto_close.types_label') ?></label>
                        <div class="adm-set-autoclose-types">
                            <?php foreach ($ticketTypesList as $ticketType): ?>
                                <?php $typeActive = in_array($ticketType->value, $acConfig->enabledTypes, true); ?>
                                <label class="adm-set-check-option">
                                    <input type="checkbox"
                                           name="enabled_types[]"
                                           value="<?= e($ticketType->value) ?>"
                                           <?= $typeActive ? 'checked' : '' ?>>
                                    <span>
                                        <span class="badge <?= e($ticketType->badgeClass()) ?>"><?= e($ticketType->label()) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted"><?= _e('admin_settings.transitions.auto_close.types_hint') ?></small>
                    </div>
                </div>

                <div class="grid-two-col mb-lg">
                    <div class="form-group">
                        <label class="adm-set-check-option mb-sm">
                            <input type="checkbox" id="ac-warning-enabled" name="warning_enabled" value="1" <?= $acConfig->warningEnabled ? 'checked' : '' ?>>
                            <span>
                                <strong><?= _e('admin_settings.transitions.auto_close.warning_enable_label') ?></strong>
                                <?= _e('admin_settings.transitions.auto_close.warning_enable_desc') ?>
                            </span>
                        </label>
                        <label for="ac-warning-days-before"><?= _e('admin_settings.transitions.auto_close.warning_days_label') ?></label>
                        <input type="number"
                               id="ac-warning-days-before"
                               name="warning_days_before"
                               class="form-control"
                               min="1"
                               max="<?= max(1, (int) $acConfig->closeAfterDays - 1) ?>"
                               value="<?= (int) $acConfig->warningDaysBefore ?>"
                               <?= !$acConfig->warningEnabled ? 'disabled' : '' ?>>
                        <small class="text-muted"><?= _e('admin_settings.transitions.auto_close.warning_days_hint') ?></small>
                    </div>

                    <div class="form-group">
                        <label class="adm-set-check-option mb-sm">
                            <input type="checkbox" id="ac-send-closure-email" name="send_closure_email" value="1" <?= $acConfig->sendClosureEmail ? 'checked' : '' ?>>
                            <span>
                                <strong><?= _e('admin_settings.transitions.auto_close.send_closure_email_label') ?></strong>
                                <?= _e('admin_settings.transitions.auto_close.send_closure_email_desc') ?>
                            </span>
                        </label>
                        <label for="ac-closure-comment"><?= _e('admin_settings.transitions.auto_close.closure_comment_label') ?></label>
                        <textarea id="ac-closure-comment"
                                  name="closure_comment"
                                  class="form-control"
                                  rows="3"
                                  maxlength="2000"
                                  placeholder="<?= _e('admin_settings.transitions.auto_close.closure_comment_placeholder') ?>"><?= e($acConfig->closureComment) ?></textarea>
                        <small class="text-muted"><?= _e('admin_settings.transitions.auto_close.closure_comment_hint') ?></small>
                    </div>
                </div>

                <div class="adm-set-note-box mb-lg">
                    <strong><?= _e('admin_settings.transitions.auto_close.note_prefix') ?></strong>
                    <?= _e('admin_settings.transitions.auto_close.note_body') ?>
                </div>

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.auto_close.save_btn') ?>
                    </button>
                </div>
            </div>
        </div>
    </form>

    <form method="post" action="/admin/settings/transitions/follow-up" id="form-ticket-follow-up-settings">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

        <div class="card mb-lg" id="card-ticket-follow-up">
            <div class="card-header flex-between">
                <h2 class="adm-set-card-title">
                    <?= svg_icon('calendar') ?> <?= _e('admin_settings.transitions.follow_up.heading') ?>
                </h2>
                <span class="badge <?= $fuConfig->enabled ? 'badge-success' : 'badge-neutral' ?>">
                    <?= $fuConfig->enabled
                        ? _e('admin_settings.transitions.follow_up.status_active')
                        : _e('admin_settings.transitions.follow_up.status_inactive') ?>
                </span>
            </div>

            <div class="card-body">
                <div class="adm-set-queue-summary mb-lg">
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.follow_up.preview_due') ?>:</span>
                        <strong class="<?= $fuPreview['due'] > 0 ? 'text-danger' : '' ?>"><?= e(format_number($fuPreview['due'])) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted"><?= _e('admin_settings.transitions.follow_up.preview_scheduled') ?>:</span>
                        <strong><?= e(format_number($fuPreview['scheduled'])) ?></strong>
                    </div>
                </div>

                <div class="adm-set-stack mb-lg">
                    <label class="adm-set-check-option">
                        <input type="checkbox" id="fu-enabled" name="enabled" value="1" <?= $fuConfig->enabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= _e('admin_settings.transitions.follow_up.enable_label') ?></strong>
                            <?= _e('admin_settings.transitions.follow_up.enable_desc') ?>
                        </span>
                    </label>
                </div>

                <div class="grid-two-col mb-lg" id="fu-fields-wrapper">
                    <div class="form-group">
                        <label for="fu-default-time"><?= _e('admin_settings.transitions.follow_up.default_time_label') ?></label>
                        <input type="time"
                               id="fu-default-time"
                               name="default_time"
                               class="form-control"
                               required
                               value="<?= e($fuConfig->defaultTime) ?>">
                        <small class="text-muted"><?= _e('admin_settings.transitions.follow_up.default_time_hint') ?></small>
                    </div>

                    <div class="form-group">
                        <div class="adm-set-stack">
                            <label class="adm-set-check-option">
                                <input type="checkbox" id="fu-default-auto-resume" name="default_auto_resume" value="1" <?= $fuConfig->defaultAutoResume ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= _e('admin_settings.transitions.follow_up.default_auto_resume_label') ?></strong>
                                    <?= _e('admin_settings.transitions.follow_up.default_auto_resume_desc') ?>
                                </span>
                            </label>
                            <label class="adm-set-check-option">
                                <input type="checkbox" id="fu-default-cancel-on-reply" name="default_cancel_on_reply" value="1" <?= $fuConfig->defaultCancelOnReply ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= _e('admin_settings.transitions.follow_up.default_cancel_on_reply_label') ?></strong>
                                    <?= _e('admin_settings.transitions.follow_up.default_cancel_on_reply_desc') ?>
                                </span>
                            </label>
                            <label class="adm-set-check-option">
                                <input type="checkbox" id="fu-mandatory-on-pending" name="mandatory_on_pending" value="1" <?= $fuConfig->mandatoryOnPending ? 'checked' : '' ?>>
                                <span>
                                    <strong><?= _e('admin_settings.transitions.follow_up.mandatory_on_pending_label') ?></strong>
                                    <?= _e('admin_settings.transitions.follow_up.mandatory_on_pending_desc') ?>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="adm-set-note-box mb-lg">
                    <strong><?= _e('admin_settings.transitions.follow_up.note_prefix') ?></strong>
                    <?= _e('admin_settings.transitions.follow_up.note_body') ?>
                </div>

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.follow_up.save_btn') ?>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
