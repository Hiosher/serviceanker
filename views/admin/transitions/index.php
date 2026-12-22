<?php
declare(strict_types=1);

/**
 * Eigenständige Administrationsansicht für Ticket-Statusübergänge (F-036 / F-099).
 *
 * @var \App\DTOs\TicketStateMachineConfigDto|array<string, mixed>|null $stateMachineConfig
 * @var array<string, list<string>>|null $itilStaffTransitions
 * @var array<string, list<string>>|null $itilRequesterTransitions
 * @var array<string, list<string>>|null $flexibleStaffTransitions
 * @var array<string, list<string>>|null $flexibleRequesterTransitions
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
                <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">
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
        <input type="hidden" name="_csrf_token" value="<?= $csrfToken ?>">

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

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table adm-set-matrix-table mb-0">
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

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table adm-set-matrix-table mb-0">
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

        <div class="form-actions-end">
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('check-circle') ?> <?= _e('admin_settings.transitions.save_btn') ?>
            </button>
        </div>
    </form>
</div>
