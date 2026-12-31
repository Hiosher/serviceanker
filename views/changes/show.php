<?php
declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\CiStatus;
use App\Enums\UserRole;

/**
 * @var \App\Models\ChangeRequest $change
 * @var bool $isRequesterOnly
 * @var bool $canEdit
 * @var bool $canImplement
 * @var list<\App\Models\ChangeApproval> $approvals
 * @var list<int> $decidableApprovalIds
 * @var list<\App\Models\ChangeWorkflowStep> $workflowSteps
 * @var list<\App\Models\ChangeComment> $comments
 * @var list<\App\Models\ChangeAttachment> $attachments
 * @var list<\App\Models\ChangeSubtask> $subtasks
 * @var list<array{id: int, asset_tag: string, name: string, ci_type: string, status: string, owner_user_id: ?int}> $linkedAssets
 * @var list<\App\Models\ChangeEmail> $emails
 * @var bool $ticketingEnabled
 * @var list<array{id: int, ticket_number: string, title: string, status: string, type: string}> $linkedTickets
 * @var bool|null $isCmdbEnabled
 * @var bool|null $isVulnEnabled
 * @var bool|null $canViewVulnerabilities
 * @var list<\App\Models\VulnerabilityFinding>|null $linkedVulnerabilities
 * @var list<\App\Models\VulnerabilityCampaign>|null $linkedVulnerabilityCampaigns
 * @var list<\App\Models\CiChangeAttribute> $plannedCiAttributes
 * @var list<\App\Models\AuditLog> $auditLogs
 * @var list<\App\Models\User> $agents
 * @var list<ChangeOutcome> $outcomes
 */
$isCmdbEnabled = $isCmdbEnabled ?? true;
$isVulnEnabled = $isVulnEnabled ?? false;
$canViewVulnerabilities = $canViewVulnerabilities ?? false;
$linkedVulnerabilities = $linkedVulnerabilities ?? [];
$linkedVulnerabilityCampaigns = $linkedVulnerabilityCampaigns ?? [];
$canEditChange = $canEditChange ?? false;
$conflicts = $conflicts ?? [];
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/changes" class="btn btn-outline btn-sm"><?= svg_icon('chevron-left') ?> <?= _e('changes.show.btn_overview') ?></a>
        <span class="badge badge-neutral"><?= e($change->changeNumber) ?></span>
        <span class="badge <?= e($change->changeCategory->badgeClass()) ?>"><?= e($change->changeCategory->label()) ?></span>
        <span class="badge <?= e($change->riskLevel->badgeClass()) ?>"><?= _e('changes.show.badge_risk', ['risk' => $change->riskLevel->label()]) ?></span>
        <span class="badge <?= e($change->changePhase->badgeClass()) ?>"><?= _e('changes.show.badge_phase', ['phase' => $change->changePhase->label()]) ?></span>
        <?php if ($change->isEmergencyFastTrack): ?>
            <span class="badge badge-danger"><?= _e('changes.show.badge_emergency_fast_track') ?></span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canEditChange): ?>
            <a href="/changes/<?= e($change->id) ?>/edit" class="btn btn-secondary btn-sm">
                <?= svg_icon('edit') ?> <?= $change->changePhase === ChangePhase::DRAFT ? _e('changes.show.btn_edit_draft') : _e('changes.show.btn_edit') ?>
            </a>
        <?php endif; ?>
        <a href="/changes/calendar" class="btn btn-outline btn-sm"><?= svg_icon('calendar') ?> <?= _e('changes.show.btn_calendar') ?></a>
    </div>
</div>

<?php if (!empty($decidableApprovalIds)): ?>
    <div class="card mb-md focus-action-card" id="change-cab-focus-banner">
        <div class="card-body flex-between">
            <div class="action-group">
                <?= svg_icon('zap') ?>
                <div>
                    <strong><?= _e('changes.show.cab_focus_title') ?></strong>
                    <div class="text-muted text-sm"><?= _e('changes.show.cab_focus_desc', ['count' => count($decidableApprovalIds)]) ?></div>
                </div>
            </div>
            <a href="#change-approvals-section" class="btn btn-secondary btn-sm">
                <?= svg_icon('check-circle') ?> <?= _e('changes.show.cab_focus_cta') ?>
            </a>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($conflicts)): ?>
    <div class="alert alert-warning mb-md" id="change-conflicts-banner" role="alert">
        <div>
            <strong><?= svg_icon('alert-triangle') ?> <?= _e('changes.show.conflicts_banner_title', ['count' => count($conflicts)]) ?></strong>
            <ul class="mb-none mt-xs">
                <?php foreach ($conflicts as $conf): ?>
                    <li>
                        <a href="/changes/<?= e((int) ($conf['change_id'] ?? 0)) ?>" class="text-bold">
                            <?= e((string) ($conf['change_number'] ?? '')) ?> – <?= e((string) ($conf['title'] ?? '')) ?>
                        </a>
                        <?php if (!empty($conf['reason'])): ?>
                            <span class="text-sm text-muted">(<?= e((string) $conf['reason']) ?>)</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<!-- Stammdaten & Pläne -->
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= e($change->title) ?></h3>
    </div>
    <div class="card-body">
        <div class="grid-2 mb-md">
            <div>
                <div><strong><?= _e('changes.show.label_requester') ?></strong> <?= e($change->requesterName ?? __('changes.common.user_fallback', ['id' => $change->requesterId])) ?></div>
                <div><strong><?= _e('changes.show.label_assignee') ?></strong> <?= e($change->assignedUserName ?? __('changes.common.unassigned')) ?></div>
                <?php if ($change->serviceCenterName !== null): ?>
                    <div><strong><?= _e('changes.show.label_service_center') ?></strong> <?= e($change->serviceCenterName) ?></div>
                <?php endif; ?>
                <?php if ($change->templateName !== null): ?>
                    <div><strong><?= _e('changes.show.label_template') ?></strong> <?= e($change->templateName) ?></div>
                <?php endif; ?>
                <div>
                    <strong><?= _e('changes.show.label_priority') ?></strong>
                    <?= _e('changes.show.priority_detail', [
                        'priority' => $change->priority->label(),
                        'impact'   => $change->impact->label(),
                        'urgency'  => $change->urgency->label(),
                    ]) ?>
                </div>
            </div>
            <div>
                <div>
                    <strong><?= _e('changes.show.label_planned_window') ?></strong>
                    <?= _e('changes.show.window_range', [
                        'start' => format_datetime($change->plannedStartAt),
                        'end'   => format_datetime($change->plannedEndAt),
                    ]) ?>
                </div>
                <?php if ($change->actualStartAt !== null): ?>
                    <div>
                        <strong><?= _e('changes.show.label_actual_window') ?></strong>
                        <?php if ($change->actualEndAt !== null): ?>
                            <?= _e('changes.show.window_range', [
                                'start' => format_datetime($change->actualStartAt),
                                'end'   => format_datetime($change->actualEndAt),
                            ]) ?>
                        <?php else: ?>
                            <?= _e('changes.show.actual_running', [
                                'start' => format_datetime($change->actualStartAt),
                            ]) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div>
                    <strong><?= _e('changes.show.label_target') ?></strong>
                    <?php if ($change->targetsDeploymentType()): ?>
                        <?= e($change->deploymentTypeName ?? __('changes.common.deployment_type_fallback')) ?>
                    <?php else: ?>
                        <?= _e('changes.common.cmdb_assets_count', ['count' => count($linkedAssets)]) ?>
                    <?php endif; ?>
                </div>
                <?php if ($change->requiresDowntime): ?>
                    <div>
                        <strong><?= _e('changes.show.label_downtime') ?></strong>
                        <?= _e('changes.show.downtime_minutes', ['minutes' => (int) $change->estimatedDowntimeMinutes]) ?>
                    </div>
                <?php endif; ?>
                <?php if ($change->relatedProblemId !== null): ?>
                    <div>
                        <strong><?= _e('changes.show.label_related_problem') ?></strong>
                        <a href="/problems/<?= e($change->relatedProblemId) ?>"><?= e($change->relatedProblemNumber ?? ('#' . $change->relatedProblemId)) ?></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($change->isEmergencyFastTrack && $change->emergencyJustification !== null): ?>
            <div class="alert alert-warning mb-md">
                <strong><?= _e('changes.show.label_emergency_justification') ?></strong> <?= nl2br(e($change->emergencyJustification)) ?>
            </div>
        <?php endif; ?>

        <div class="mb-md">
            <strong><?= _e('changes.show.heading_description') ?></strong>
            <p><?= nl2br(e($change->description)) ?></p>
        </div>

        <div class="grid-2 mb-md">
            <div>
                <strong><?= _e('changes.show.heading_implementation_plan') ?></strong>
                <p><?= nl2br(e($change->implementationPlan)) ?></p>
            </div>
            <div>
                <strong><?= _e('changes.show.heading_rollback_plan') ?></strong>
                <p><?= nl2br(e($change->rollbackPlan)) ?></p>
            </div>
        </div>

        <?php if ($change->testPlan !== null || $change->communicationPlan !== null): ?>
            <div class="grid-2 mb-md">
                <?php if ($change->testPlan !== null): ?>
                    <div>
                        <strong><?= _e('changes.show.heading_test_plan') ?></strong>
                        <p><?= nl2br(e($change->testPlan)) ?></p>
                    </div>
                <?php endif; ?>
                <?php if ($change->communicationPlan !== null): ?>
                    <div>
                        <strong><?= _e('changes.show.heading_communication_plan') ?></strong>
                        <p><?= nl2br(e($change->communicationPlan)) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($change->customFields)): ?>
            <div class="mb-md table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="change_custom_fields" data-fs-title="<?= _e('changes.common.template_custom_fields') ?>">
                <strong><?= _e('changes.common.template_custom_fields') ?></strong>
                <div class="table-responsive">
                    <table class="table">
                        <tbody>
                            <?php foreach ($change->customFields as $k => $v): ?>
                                <tr>
                                    <th><?= e((string) $k) ?></th>
                                    <td><?= e(is_array($v) ? (json_encode($v, JSON_UNESCAPED_UNICODE) ?: '') : (string) $v) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($change->customFields);
                $tableFooterKey = 'change_custom_fields';
                require __DIR__ . '/../partials/table_footer.php';
                ?>
            </div>
        <?php endif; ?>

        <?php if ($change->outcome !== null || $change->pirSummary !== null): ?>
            <div class="card mt-md">
                <div class="card-header">
                    <h3><?= _e('changes.show.pir_heading') ?></h3>
                </div>
                <div class="card-body">
                    <?php if ($change->outcome !== null): ?>
                        <div class="mb-sm">
                            <span class="badge <?= e($change->outcome->badgeClass()) ?>"><?= e($change->outcome->label()) ?></span>
                        </div>
                    <?php endif; ?>
                    <?php if ($change->pirSummary !== null): ?>
                        <p><?= nl2br(e($change->pirSummary)) ?></p>
                    <?php endif; ?>
                    <?php if ($change->pirCompletedByUserName !== null && $change->pirCompletedAt !== null): ?>
                        <div class="text-muted text-sm">
                            <?= _e('changes.show.pir_documented_by', [
                                'user'     => $change->pirCompletedByUserName,
                                'datetime' => format_datetime($change->pirCompletedAt),
                            ]) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Zuständigkeit & Phasensteuerung -->
<?php if (!$isRequesterOnly && ($canEdit || $canImplement) && !$change->isTerminal()): ?>
<div class="grid-2 mb-lg">
    <?php if ($canEdit && !empty($agents)): ?>
        <div class="card">
            <div class="card-header">
                <h3><?= _e('changes.show.section_assignment') ?></h3>
            </div>
            <div class="card-body">
                <form method="post" action="/changes/<?= e($change->id) ?>/assign" class="filter-bar">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="chg_assign"><?= _e('changes.show.field_assignee') ?></label>
                        <select id="chg_assign" name="assigned_user_id" class="form-control form-control-sm">
                            <option value="0"><?= _e('changes.show.assignee_none') ?></option>
                            <?php foreach ($agents as $ag): ?>
                                <option value="<?= e($ag->id) ?>" <?= $change->assignedUserId === $ag->id ? 'selected' : '' ?>>
                                    <?= e($ag->fullName()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-secondary btn-sm"><?= _e('changes.show.btn_assign') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($canImplement): ?>
        <div class="card">
            <div class="card-header">
                <h3><?= _e('changes.show.section_phase_control') ?></h3>
            </div>
            <div class="card-body">
                <form method="post" action="/changes/<?= e($change->id) ?>/phase">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group">
                        <label for="chg_next_phase"><?= _e('changes.show.field_next_phase') ?></label>
                        <select id="chg_next_phase" name="target_phase" class="form-control form-control-sm" required>
                            <?php if ($change->changePhase === ChangePhase::DRAFT): ?>
                                <option value="submitted"><?= _e('changes.show.phase_opt_submit') ?></option>
                            <?php elseif (in_array($change->changePhase, [ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW], true)): ?>
                                <option value="scheduled"><?= _e('changes.show.phase_opt_schedule') ?></option>
                                <option value="implementing"><?= _e('changes.show.phase_opt_implement_direct') ?></option>
                            <?php elseif ($change->changePhase === ChangePhase::SCHEDULED): ?>
                                <option value="implementing"><?= _e('changes.show.phase_opt_implement') ?></option>
                            <?php elseif ($change->changePhase === ChangePhase::IMPLEMENTING): ?>
                                <option value="pir_review"><?= _e('changes.show.phase_opt_pir') ?></option>
                                <option value="completed"><?= _e('changes.show.phase_opt_complete_direct') ?></option>
                            <?php elseif ($change->changePhase === ChangePhase::PIR_REVIEW): ?>
                                <option value="completed"><?= _e('changes.show.phase_opt_complete_pir') ?></option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <?php if (in_array($change->changePhase, [ChangePhase::IMPLEMENTING, ChangePhase::PIR_REVIEW], true)): ?>
                        <div class="form-group">
                            <label for="chg_outcome"><?= _e('changes.show.field_outcome') ?></label>
                            <select id="chg_outcome" name="outcome" class="form-control form-control-sm">
                                <?php foreach ($outcomes as $co): ?>
                                    <option value="<?= e($co->value) ?>"><?= e($co->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="chg_pir"><?= _e('changes.show.field_pir_summary') ?></label>
                            <textarea id="chg_pir" name="pir_summary" class="form-control form-control-sm" rows="2"
                                      placeholder="<?= _e('changes.show.field_pir_summary_ph') ?>"></textarea>
                        </div>
                    <?php endif; ?>

                    <button type="submit" class="btn <?= empty($decidableApprovalIds) ? 'btn-primary' : 'btn-secondary' ?> btn-sm"><?= _e('changes.show.btn_update_phase') ?></button>
                </form>

                <form method="post" action="/changes/<?= e($change->id) ?>/phase" class="mt-sm"
                      data-confirm="<?= _e('changes.show.cancel_change_confirm') ?>"
                      data-confirm-title="<?= _e('changes.show.cancel_change_title') ?>"
                      data-confirm-type="danger">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <input type="hidden" name="target_phase" value="cancelled">
                    <button type="submit" class="btn btn-outline btn-sm text-danger">
                        <?= svg_icon('x') ?> <?= _e('changes.show.btn_cancel_change') ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- CAB-Genehmigungen & DAG-Workflow -->
<?php if (!empty($approvals) || !empty($workflowSteps)): ?>
<div class="card mb-lg" id="change-approvals-section">
    <div class="card-header">
        <h3><?= svg_icon('check-circle') ?> <?= _e('changes.show.section_approvals_workflow') ?></h3>
    </div>
    <div class="card-body">
        <?php if (!empty($workflowSteps)): ?>
            <div class="table-fs-subpanel mb-md" data-table-fullscreen-card="true" data-fs-key="change_workflow_steps" data-fs-title="<?= _e('changes.show.section_approvals_workflow') ?>">
            <div class="table-responsive">
                <table class="table mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('changes.show.th_step') ?></th>
                            <th><?= _e('changes.show.th_type') ?></th>
                            <th><?= _e('changes.show.th_status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($workflowSteps as $ws): ?>
                            <tr>
                                <td><?= e($ws->name) ?></td>
                                <td><span class="badge <?= e($ws->stepType->badgeClass()) ?>"><?= e($ws->stepType->label()) ?></span></td>
                                <td><span class="badge <?= e($ws->status->badgeClass()) ?>"><?= e($ws->status->label()) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($workflowSteps);
            $tableFooterKey = 'change_workflow_steps';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php endif; ?>

        <?php foreach ($approvals as $appr): ?>
            <?php
            $approverLabel = $appr->approverName;
            if ($approverLabel === null) {
                if ($appr->approverRole !== null) {
                    $resolvedRole = UserRole::tryFrom($appr->approverRole)?->label() ?? $appr->approverRole;
                    $approverLabel = __('changes.show.approver_role', ['role' => $resolvedRole]);
                } else {
                    $approverLabel = __('changes.show.approver_cab');
                }
            }
            ?>
            <div class="card mb-sm">
                <div class="card-body">
                    <div>
                        <strong><?= _e('changes.show.approval_stage_heading', ['order' => (int) $appr->stepOrder, 'name' => $appr->stepName]) ?></strong>
                        <span class="badge <?= $appr->status === ApprovalStatus::APPROVED ? 'badge-success' : ($appr->status === ApprovalStatus::REJECTED ? 'badge-danger' : 'badge-warning') ?>">
                            <?= e($appr->status->label()) ?>
                        </span>
                        <?php if ($appr->isOverride): ?>
                            <span class="badge badge-warning">
                                <?= svg_icon('shield') ?> <?= _e('changes.show.approval_override_badge') ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="text-muted text-sm">
                        <?= _e('changes.show.approver_responsible', ['approver' => $approverLabel]) ?>
                        <?php if ($appr->decidedByName !== null && $appr->decidedAt !== null): ?>
                            · <?= _e('changes.show.approval_decided_by', [
                                'user'     => $appr->decidedByName,
                                'datetime' => format_datetime($appr->decidedAt),
                            ]) ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($appr->decisionComment !== null): ?>
                        <p class="mt-xs"><?= nl2br(e($appr->decisionComment)) ?></p>
                    <?php endif; ?>

                    <?php if ($appr->status === ApprovalStatus::PENDING && in_array($appr->id, $decidableApprovalIds, true)): ?>
                        <?php $isThisChangeOverride = !empty(($overrideApprovalIds ?? [])[$appr->id]); ?>
                        <?php if ($isThisChangeOverride): ?>
                            <div class="alert alert-warning mt-sm" role="status">
                                <?= svg_icon('shield') ?>
                                <strong><?= _e('changes.show.approval_override_badge') ?>:</strong>
                                <?= _e('changes.show.approval_override_notice') ?>
                            </div>
                        <?php endif; ?>
                        <form method="post" action="/changes/<?= e($change->id) ?>/approvals/decide" class="mt-sm">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="approval_id" value="<?= e($appr->id) ?>">
                            <div class="form-group">
                                <label for="appr_comment_<?= e($appr->id) ?>"><?= $isThisChangeOverride ? _e('changes.show.field_approval_comment_override') : _e('changes.show.field_approval_comment') ?></label>
                                <textarea id="appr_comment_<?= e($appr->id) ?>" name="comment" class="form-control form-control-sm" rows="2"<?= $isThisChangeOverride ? ' required' : '' ?>></textarea>
                            </div>
                            <div class="action-group">
                                <button type="submit" name="decision" value="approved" class="btn btn-primary btn-sm"><?= svg_icon('check') ?> <?= _e('changes.show.btn_approve') ?></button>
                                <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm" data-require-comment="appr_comment_<?= e($appr->id) ?>" data-require-comment-msg="<?= _e('changes.show.reject_comment_required') ?>"><?= svg_icon('x') ?> <?= _e('changes.show.btn_reject') ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- CMDB-Assets, SACM-Attribute & Optionale Ticket-Links -->
<div class="grid-2 mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('database') ?> <?= _e('changes.show.section_assets', ['count' => count($linkedAssets)]) ?></h3>
        </div>
        <div class="card-body">
            <?php if (empty($linkedAssets)): ?>
                <p class="text-muted"><?= _e('changes.show.assets_empty') ?></p>
            <?php else: ?>
                <ul>
                    <?php foreach ($linkedAssets as $asset): ?>
                        <?php $assetStatus = CiStatus::tryFrom((string) $asset['status']); ?>
                        <li>
                            <?php if ($isCmdbEnabled): ?>
                                <a href="/cmdb/<?= e($asset['id']) ?>"><?= e($asset['name']) ?></a>
                            <?php else: ?>
                                <span class="text-bold"><?= e($asset['name']) ?></span>
                            <?php endif; ?>
                            <span class="badge badge-neutral"><?= e($asset['asset_tag']) ?></span>
                            <span class="badge <?= e($assetStatus?->badgeClass() ?? 'badge-info') ?>"><?= e($assetStatus?->label() ?? (string) $asset['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($isCmdbEnabled && !empty($plannedCiAttributes) && $canEdit): ?>
                <div class="mt-md">
                    <strong><?= _e('changes.show.sacm_heading') ?></strong>
                    <form method="post" action="/cmdb/changes/<?= e($change->id) ?>/apply-attributes" class="mt-xs">
                        <?= \App\Core\Csrf::tokenField() ?>
                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('changes.show.btn_apply_ci_attributes') ?></button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($ticketingEnabled && !$isRequesterOnly): ?>
        <div class="card">
            <div class="card-header">
                <h3><?= svg_icon('ticket') ?> <?= _e('changes.show.section_tickets', ['count' => count($linkedTickets)]) ?></h3>
            </div>
            <div class="card-body">
                <?php if (empty($linkedTickets)): ?>
                    <p class="text-muted"><?= _e('changes.show.tickets_empty') ?></p>
                <?php else: ?>
                    <ul>
                        <?php foreach ($linkedTickets as $lt): ?>
                            <li>
                                <a href="/tickets/<?= e($lt['id']) ?>"><?= e($lt['ticket_number']) ?> – <?= e($lt['title']) ?></a>
                                <?php if ($canEdit): ?>
                                    <form method="post" action="/changes/<?= e($change->id) ?>/tickets/unlink" class="inline-form">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <input type="hidden" name="ticket_id" value="<?= e($lt['id']) ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm"><?= _e('changes.show.btn_unlink_ticket') ?></button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($canEdit): ?>
                    <form method="post" action="/changes/<?= e($change->id) ?>/tickets/link" class="filter-bar mt-sm">
                        <?= \App\Core\Csrf::tokenField() ?>
                        <div class="form-group filter-field-search">
                            <label for="link_ticket_ref"><?= _e('changes.show.field_ticket_ref') ?></label>
                            <input type="text" id="link_ticket_ref" name="ticket_ref" class="form-control form-control-sm" placeholder="<?= _e('changes.show.field_ticket_ref_ph') ?>">
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-outline btn-sm"><?= _e('changes.show.btn_link_ticket') ?></button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canViewVulnerabilities && (!empty($linkedVulnerabilities) || !empty($linkedVulnerabilityCampaigns))): ?>
<div class="card mb-lg" id="change-linked-vulnerabilities">
    <div class="card-header flex-between">
        <h3><?= svg_icon('shield-check') ?> <?= _e('changes.show.section_vulnerabilities', ['count' => count($linkedVulnerabilities) + count($linkedVulnerabilityCampaigns)]) ?></h3>
        <div class="action-group">
            <a href="/vulnerabilities" class="btn btn-outline btn-xs"><?= _e('changes.show.btn_open_vuln_cockpit') ?></a>
        </div>
    </div>
    <div class="card-body">
        <?php if (!empty($linkedVulnerabilityCampaigns)): ?>
            <div class="table-fs-subpanel mb-lg" data-table-fullscreen-card="true" data-fs-key="change_linked_vuln_campaigns" data-fs-title="<?= _e('changes.show.vuln_campaigns_heading', ['count' => count($linkedVulnerabilityCampaigns)]) ?>">
            <h4><?= _e('changes.show.vuln_campaigns_heading', ['count' => count($linkedVulnerabilityCampaigns)]) ?></h4>
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('changes.show.vuln_col_number') ?></th>
                            <th><?= _e('changes.show.vuln_col_title') ?></th>
                            <th><?= _e('changes.show.vuln_col_progress') ?></th>
                            <th><?= _e('changes.show.vuln_col_status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($linkedVulnerabilityCampaigns as $vcamp): ?>
                            <tr>
                                <td><a href="/vulnerabilities/campaigns/<?= (int) $vcamp->id ?>" class="text-mono text-bold"><?= e($vcamp->campaignNumber) ?></a></td>
                                <td><a href="/vulnerabilities/campaigns/<?= (int) $vcamp->id ?>"><?= e($vcamp->title) ?></a></td>
                                <td><span class="badge badge-info"><?= (int) $vcamp->resolvedFindings ?> / <?= (int) $vcamp->totalFindings ?> (<?= e(format_number($vcamp->progressPercent(), 0)) ?>%)</span></td>
                                <td><span class="badge <?= e($vcamp->status->badgeClass()) ?>"><?= e($vcamp->status->label()) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($linkedVulnerabilityCampaigns);
            $tableFooterKey = 'change_linked_vuln_campaigns';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($linkedVulnerabilities)): ?>
            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="change_linked_vuln_findings" data-fs-title="<?= _e('changes.show.vuln_findings_heading', ['count' => count($linkedVulnerabilities)]) ?>">
            <h4><?= _e('changes.show.vuln_findings_heading', ['count' => count($linkedVulnerabilities)]) ?></h4>
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('changes.show.vuln_col_number') ?></th>
                            <th><?= _e('changes.show.vuln_col_title') ?></th>
                            <th><?= _e('changes.show.vuln_col_risk') ?></th>
                            <th><?= _e('changes.show.vuln_col_status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($linkedVulnerabilities as $vf): ?>
                            <tr>
                                <td><a href="/vulnerabilities/findings/<?= (int) $vf->id ?>" class="text-mono text-bold"><?= e($vf->findingNumber) ?></a></td>
                                <td>
                                    <a href="/vulnerabilities/findings/<?= (int) $vf->id ?>"><?= e($vf->title) ?></a>
                                    <?php if ($vf->isKev): ?>
                                        <span class="badge badge-danger">KEV</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge <?= e($vf->effectiveRisk->badgeClass()) ?>"><?= e($vf->effectiveRisk->label()) ?></span></td>
                                <td><span class="badge <?= e($vf->status->badgeClass()) ?>"><?= e($vf->status->label()) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($linkedVulnerabilities);
            $tableFooterKey = 'change_linked_vuln_findings';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Teilaufgaben & Dateianhänge -->
<div class="grid-2 mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('check-square') ?> <?= _e('changes.show.section_subtasks', ['count' => count($subtasks)]) ?></h3>
        </div>
        <div class="card-body">
            <?php if (empty($subtasks)): ?>
                <p class="text-muted"><?= _e('changes.show.subtasks_empty') ?></p>
            <?php else: ?>
                <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="change_subtasks" data-fs-title="<?= _e('changes.show.section_subtasks', ['count' => count($subtasks)]) ?>">
                <div class="table-responsive">
                    <table class="table mb-none">
                        <tbody>
                            <?php foreach ($subtasks as $st): ?>
                                <tr>
                                    <td>
                                        <?php if ($canEdit || $canImplement): ?>
                                            <form method="post" action="/changes/<?= e($change->id) ?>/subtasks/<?= e($st->id) ?>/toggle" class="inline-form">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm">
                                                    <?= $st->isCompleted ? svg_icon('check-circle') : svg_icon('clock') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <span><?= e($st->title) ?></span>
                                        <?php if ($st->assignedUserName !== null): ?>
                                            <span class="badge badge-neutral"><?= e($st->assignedUserName) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($canEdit): ?>
                                            <form method="post" action="/changes/<?= e($change->id) ?>/subtasks/<?= e($st->id) ?>/delete" class="inline-form">
                                                <?= \App\Core\Csrf::tokenField() ?>
                                                <button type="submit" class="btn btn-ghost btn-sm"><?= _e('changes.show.btn_remove_subtask') ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($subtasks);
                $tableFooterKey = 'change_subtasks';
                require __DIR__ . '/../partials/table_footer.php';
                ?>
                </div>
            <?php endif; ?>

            <?php if ($canEdit || $canImplement): ?>
                <form method="post" action="/changes/<?= e($change->id) ?>/subtasks" class="filter-bar mt-sm">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="st_title"><?= _e('changes.show.field_subtask_title') ?></label>
                        <input type="text" id="st_title" name="title" class="form-control form-control-sm" required placeholder="<?= _e('changes.show.field_subtask_title_ph') ?>">
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('changes.show.btn_add_subtask') ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= svg_icon('paperclip') ?> <?= _e('changes.show.section_attachments', ['count' => count($attachments)]) ?></h3>
        </div>
        <div class="card-body">
            <?php if (empty($attachments)): ?>
                <p class="text-muted"><?= _e('changes.show.attachments_empty') ?></p>
            <?php else: ?>
                <ul>
                    <?php foreach ($attachments as $att): ?>
                        <li>
                            <a href="/changes/<?= e($change->id) ?>/attachments/<?= e($att->id) ?>">
                                <?= e($att->originalFilename) ?>
                            </a>
                            <span class="text-muted text-sm">
                                <?= _e('changes.show.attachment_meta', [
                                    'size' => (int) round($att->fileSizeBytes / 1024),
                                    'user' => $att->uploadedByUserName,
                                ]) ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php
            $canUploadAttachment = !is_revisor()
                && !$change->isTerminal()
                && ($canEdit || $canImplement || \App\Core\Session::hasPermission('change.create'));
            ?>
            <?php if ($canUploadAttachment): ?>
                <form method="post" action="/changes/<?= e($change->id) ?>/attachments" enctype="multipart/form-data" class="filter-bar mt-sm">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="form-group filter-field-search">
                        <label for="att_file"><?= _e('changes.show.field_upload_file') ?></label>
                        <input type="file" id="att_file" name="attachment" class="form-control form-control-sm" required>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-outline btn-sm"><?= _e('changes.show.btn_upload') ?></button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bidirektionale E-Mail-Kommunikation (nur Bearbeiter) -->
<?php if (!$isRequesterOnly && ($canEdit || $canImplement)): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('mail') ?> <?= _e('changes.show.section_emails', ['count' => count($emails)]) ?></h3>
    </div>
    <div class="card-body">
        <?php if (!empty($emails)): ?>
            <div class="table-fs-subpanel mb-md" data-table-fullscreen-card="true" data-fs-key="change_emails" data-fs-title="<?= _e('changes.show.section_emails', ['count' => count($emails)]) ?>">
            <div class="table-responsive">
                <table class="table mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('changes.show.th_direction') ?></th>
                            <th><?= _e('changes.show.th_from_to') ?></th>
                            <th><?= _e('changes.show.th_subject') ?></th>
                            <th><?= _e('changes.show.th_timestamp') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($emails as $em): ?>
                            <tr>
                                <td>
                                    <span class="badge badge-info"><?= e($em->direction->label()) ?></span>
                                    <?php if ($em->isInternal): ?>
                                        <span class="badge badge-warning"><?= _e('emails.admin.queue.badge_internal_third_party') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($em->fromEmail) ?> / <?= e($em->toEmail) ?></td>
                                <td>
                                    <div class="text-bold"><?= e($em->subject) ?></div>
                                    <?php if (trim($em->bodyText) !== ''): ?>
                                        <details class="mt-xs">
                                            <summary class="text-sm text-muted"><?= _e('changes.show.email_show_body') ?></summary>
                                            <div class="mt-xs text-pre-wrap text-sm"><?= e($em->bodyText) ?></div>
                                        </details>
                                    <?php endif; ?>
                                </td>
                                <td><?= _e('changes.common.datetime_display', ['datetime' => format_datetime($em->createdAt)]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($emails);
            $tableFooterKey = 'change_emails';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/changes/<?= e($change->id) ?>/emails/send">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="grid-2">
                <div class="form-group">
                    <label for="em_to"><?= _e('changes.show.field_email_to') ?></label>
                    <input type="email" id="em_to" name="to_email" class="form-control form-control-sm"
                           value="<?= e($change->requesterEmail ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label for="em_cc"><?= _e('changes.show.field_email_cc') ?></label>
                    <input type="text" id="em_cc" name="cc_emails" class="form-control form-control-sm" placeholder="a@example.org, b@example.org">
                </div>
            </div>
            <div class="form-group">
                <label for="em_subject"><?= _e('changes.show.field_email_subject') ?></label>
                <input type="text" id="em_subject" name="subject" class="form-control form-control-sm"
                       value="[<?= e($change->changeNumber) ?>] <?= e($change->title) ?>">
            </div>
            <div class="form-group">
                <label for="em_body"><?= _e('changes.show.field_email_body') ?></label>
                <textarea id="em_body" name="body_text" class="form-control form-control-sm" rows="3" required></textarea>
            </div>
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('mail') ?> <?= _e('changes.show.btn_send_email') ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Kommentare & Verlauf -->
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('message-square') ?> <?= _e('changes.show.section_comments', ['count' => count($comments)]) ?></h3>
    </div>
    <div class="card-body">
        <?php if (empty($comments)): ?>
            <p class="text-muted"><?= _e('changes.show.comments_empty') ?></p>
        <?php else: ?>
            <?php foreach ($comments as $c): ?>
                <div class="card mb-sm">
                    <div class="card-body">
                        <div>
                            <strong><?= e($c->authorName) ?></strong>
                            <span class="text-muted text-sm"><?= _e('changes.common.datetime_display', ['datetime' => format_datetime($c->createdAt)]) ?></span>
                            <?php if ($c->isInternal): ?>
                                <span class="badge badge-warning"><?= _e('changes.show.badge_internal') ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('changes.show.badge_public') ?></span>
                            <?php endif; ?>
                        </div>
                        <p class="mt-xs"><?= nl2br(e($c->body)) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php
        $canPostChangeComment = !is_revisor()
            && !$change->isTerminal()
            && ($canEdit || $canImplement || \App\Core\Session::hasPermission('change.view') || \App\Core\Session::hasPermission('change.create'));
        ?>
        <?php if ($canPostChangeComment): ?>
            <form method="post" action="/changes/<?= e($change->id) ?>/comments" class="mt-md">
                <?= \App\Core\Csrf::tokenField() ?>
                <div class="form-group">
                    <label for="chg_comment_body"><?= _e('changes.show.field_comment_body') ?></label>
                    <textarea id="chg_comment_body" name="body" class="form-control" rows="3" required></textarea>
                </div>
                <?php if (!$isRequesterOnly): ?>
                    <div class="form-group">
                        <label>
                            <input type="checkbox" name="is_internal" value="1">
                            <?= _e('changes.show.field_comment_internal') ?>
                        </label>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-secondary btn-sm"><?= _e('changes.show.btn_save_comment') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($auditLogs) && (\App\Core\Session::hasPermission('audit.view') || !$isRequesterOnly)): ?>
<details class="card card-collapsible mb-lg">
    <summary class="card-header cursor-pointer flex-between">
        <div class="card-summary-left">
            <span class="collapse-chevron"><?= svg_icon('chevron-right') ?></span>
            <strong><?= svg_icon('clock') ?> <?= _e('changes.show.section_audit') ?></strong>
        </div>
        <div class="card-summary-right">
            <span class="badge badge-neutral"><?= (int) count($auditLogs) ?></span>
        </div>
    </summary>
    <div class="card-collapsible-content">
        <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="change_audit_logs" data-fs-title="<?= _e('changes.show.section_audit') ?>">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('changes.show.audit_th_timestamp') ?></th>
                        <th><?= _e('changes.show.audit_th_actor') ?></th>
                        <th><?= _e('changes.show.audit_th_action') ?></th>
                        <th><?= _e('changes.show.audit_th_details') ?></th>
                        <th><?= _e('changes.show.audit_th_ip') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td class="text-mono text-sm"><?= e(format_datetime($log->createdAt, true)) ?></td>
                            <td><?= e($log->actorFullName ?? ($log->actorUsername ?? __('changes.show.audit_system'))) ?></td>
                            <td><code><?= e($log->action) ?></code></td>
                            <td class="text-sm">
                                <?php if (!empty($log->newValues)): ?>
                                    <?php foreach ($log->newValues as $k => $v): ?>
                                        <div><strong><?= e((string) $k) ?>:</strong> <?= is_scalar($v) ? e((string) $v) : e((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td class="text-mono text-sm">
                                <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                    <?= e($log->ipAddress ?? '–') ?>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('changes.show.audit_ip_hidden') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($auditLogs);
        $tableFooterKey = 'change_audit_logs';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
        </div>
    </div>
</details>
<?php endif; ?>
