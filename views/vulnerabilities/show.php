<?php
declare(strict_types=1);
/**
 * @var \App\Models\VulnerabilityFinding $finding
 * @var \App\Models\VulnerabilityAdvisory|null $advisory
 * @var \App\Models\ConfigurationItem|null $ci
 * @var \App\DTOs\Vulnerability\RiskAssessmentDto|null $assessment
 * @var list<\App\Models\VulnerabilityFindingSource> $sources
 * @var list<\App\Models\VulnerabilityException> $exceptions
 * @var list<\App\Models\VulnerabilityComment> $comments
 * @var list<\App\Models\VulnerabilityItsmLink> $itsmLinks
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\User> $staffUsers
 * @var list<\App\Enums\VulnerabilitySeverity> $severities
 * @var list<\App\Enums\VulnerabilityFindingStatus> $statuses
 * @var list<\App\Enums\VulnerabilityExceptionType> $exceptionTypes
 * @var list<\App\Models\VulnerabilityMitigationTemplate> $mitigationTemplates
 * @var int $currentUserId
 * @var bool $canManage
 * @var bool $canTriage
 * @var bool $canReqException
 * @var bool $canDecideException
 * @var bool $canCreateChange
 * @var bool $canCreateTicket
 * @var bool $canCreateProblem
 */
$mitigationTemplates = $mitigationTemplates ?? [];
$isCmdbEnabled = $isCmdbEnabled ?? true;
$isChangeEnabled = $isChangeEnabled ?? true;
$isTicketingEnabled = $isTicketingEnabled ?? true;
$isProblemEnabled = $isProblemEnabled ?? true;
?>
<?php
$canViewAdvisory = \App\Core\Session::hasPermission('vulnerability.view') || \App\Core\Session::hasPermission('vulnerability.triage') || \App\Core\Session::hasPermission('vulnerability.view_all');
$canViewCmdb = \App\Core\Session::hasPermission('cmdb.view') || \App\Core\Session::hasPermission('cmdb.manage');
$hasAnyFindingAction = $canManage || $canTriage || $canCreateChange || $canCreateTicket || $canCreateProblem;
$canCommentFinding = !is_revisor();
?>
<div class="page-toolbar" id="vulnerability-finding-root">
    <div class="page-toolbar-left action-group">
        <a href="/vulnerabilities" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('vulnerabilities.common.back_cockpit') ?></a>
        <span class="badge <?= e($finding->effectiveRisk->badgeClass()) ?>"><?= e($finding->effectiveRisk->label()) ?> (<?= e(format_number($finding->riskScore, 1)) ?>)</span>
        <span class="badge <?= e($finding->status->badgeClass()) ?>"><?= e($finding->status->label()) ?></span>
        <span class="badge <?= e($finding->slaStatus->badgeClass()) ?>"><?= e($finding->slaStatus->label()) ?></span>
        <?php if ($finding->isKev): ?>
            <span class="badge badge-danger">CISA KEV</span>
        <?php endif; ?>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($advisory !== null && $canViewAdvisory): ?>
            <a href="/vulnerabilities/advisories/<?= (int) $advisory->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('globe') ?> <?= e($advisory->advisoryKey) ?></a>
        <?php endif; ?>
        <?php if ($canReqException && $finding->status->isActive()): ?>
            <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-request-exception"><?= svg_icon('clock') ?> <?= _e('vulnerabilities.show.btn_request_exception') ?></button>
        <?php endif; ?>
    </div>
</div>

<div class="<?= $hasAnyFindingAction ? 'grid-two-col' : '' ?> mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <h2><?= e($finding->findingNumber) ?></h2>
            <span class="text-muted text-mono text-sm"><?= e($finding->cveId ?? $finding->advisoryKey ?? '–') ?></span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt><?= _e('vulnerabilities.col.asset_host') ?></dt>
                <dd>
                    <?php if ($ci !== null): ?>
                        <?php if ($isCmdbEnabled && $canViewCmdb): ?>
                            <a href="/cmdb/<?= (int) $ci->id ?>" class="text-bold"><?= e($ci->ciNumber) ?> – <?= e($ci->name) ?></a>
                        <?php else: ?>
                            <span class="text-bold"><?= e($ci->ciNumber) ?> – <?= e($ci->name) ?></span>
                            <?php if (!$isCmdbEnabled): ?>
                                <span class="badge badge-neutral"><?= _e('vulnerabilities.common.module_disabled_badge') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <span class="badge <?= e($ci->securityCriticality->badgeClass()) ?>"><?= e($ci->securityCriticality->label()) ?></span>
                        <span class="badge <?= e($ci->networkExposure->badgeClass()) ?>"><?= e($ci->networkExposure->label()) ?></span>
                    <?php else: ?>
                        <span class="text-mono"><?= e($finding->hostIdentifier ?? '–') ?></span>
                    <?php endif; ?>
                </dd>

                <dt><?= _e('vulnerabilities.col.service_center') ?></dt>
                <dd><?= e($finding->serviceCenterName ?? ('SC #' . $finding->serviceCenterId)) ?></dd>

                <dt><?= _e('vulnerabilities.show.assigned_to') ?></dt>
                <dd><?= e($finding->assignedUserName ?? '–') ?></dd>

                <dt><?= _e('vulnerabilities.form.package_name') ?></dt>
                <dd class="text-mono">
                    <?= e($finding->packageName ?? '–') ?>
                    <?php if ($finding->packageVersion !== null): ?>
                        @ <?= e($finding->packageVersion) ?>
                    <?php endif; ?>
                    <?php if ($finding->fixedVersion !== null): ?>
                        (Fix: <?= e($finding->fixedVersion) ?>)
                    <?php endif; ?>
                </dd>

                <dt><?= _e('vulnerabilities.show.endpoint') ?></dt>
                <dd class="text-mono">
                    <?= e($finding->port !== null ? (($finding->protocol ?? 'tcp') . '/' . $finding->port) : '–') ?>
                </dd>

                <dt><?= _e('vulnerabilities.show.first_last_detected') ?></dt>
                <dd><?= e(format_datetime($finding->firstSeenAt)) ?> / <?= e(format_datetime($finding->lastSeenAt)) ?></dd>

                <dt><?= _e('vulnerabilities.show.sla_due') ?></dt>
                <dd><?= $finding->slaDueAt !== null ? e(format_datetime($finding->slaDueAt)) : '–' ?></dd>

                <dt><?= _e('vulnerabilities.show.reopened_count') ?></dt>
                <dd><?= (int) $finding->reopenedCount ?></dd>
            </dl>

            <?php if ($assessment !== null): ?>
                <hr class="section-divider">
                <h4><?= _e('vulnerabilities.show.risk_breakdown_title') ?></h4>
                <dl class="meta-list">
                    <dt><?= _e('vulnerabilities.show.final_score') ?></dt>
                    <dd class="text-mono text-bold"><?= e(format_number($assessment->riskScore, 2)) ?> (<?= e($assessment->effectiveRisk->label()) ?>)</dd>
                    <?php if (!empty($assessment->factors)): ?>
                        <dt><?= _e('vulnerabilities.show.base_score') ?></dt>
                        <dd class="text-sm"><?= e(implode(' · ', $assessment->factors)) ?></dd>
                    <?php endif; ?>
                    <?php if ($assessment->isOverridden && $finding->riskOverrideReason !== null): ?>
                        <dt><?= _e('vulnerabilities.show.override_reason') ?></dt>
                        <dd><?= e($finding->riskOverrideReason) ?></dd>
                    <?php endif; ?>
                </dl>
            <?php endif; ?>

            <?php if ($advisory !== null && !empty($advisory->description)): ?>
                <hr class="section-divider">
                <h4><?= _e('vulnerabilities.show.advisory_context_title') ?></h4>
                <div class="text-sm text-pre-wrap"><?= e($advisory->description) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($hasAnyFindingAction): ?>
    <div class="card">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.show.actions_title') ?></h3>
        </div>
        <div class="card-body form-stack">
            <?php if ($canManage): ?>
                <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/status" class="form-stack">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="st_status"><?= _e('vulnerabilities.col.status') ?></label>
                            <select id="st_status" name="status" class="form-control">
                                <?php foreach ($statuses as $st): ?>
                                    <?php if (in_array($st, [\App\Enums\VulnerabilityFindingStatus::RISK_ACCEPTED, \App\Enums\VulnerabilityFindingStatus::FALSE_POSITIVE], true)) { continue; } ?>
                                    <option value="<?= e($st->value) ?>" <?= $finding->status === $st ? 'selected' : '' ?>><?= e($st->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <label for="st_notes"><?= _e('vulnerabilities.show.remediation_notes') ?></label>
                            <input type="text" id="st_notes" name="remediation_notes" class="form-control" value="<?= e($finding->remediationNotes ?? '') ?>">
                        </div>
                    </div>
                    <div><button type="submit" class="btn btn-primary btn-sm"><?= _e('vulnerabilities.show.btn_update_status') ?></button></div>
                </form>

                <hr class="section-divider">

                <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/assign" class="form-stack">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="as_user"><?= _e('vulnerabilities.show.assigned_to') ?></label>
                            <select id="as_user" name="assigned_user_id" class="form-control" data-searchable="true">
                                <option value=""><?= _e('vulnerabilities.show.unassigned') ?></option>
                                <?php foreach ($staffUsers as $u): ?>
                                    <option value="<?= (int) $u->id ?>" <?= $finding->assignedUserId === $u->id ? 'selected' : '' ?>><?= e($u->fullName()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <label for="as_sc"><?= _e('vulnerabilities.filter.service_center') ?></label>
                            <select id="as_sc" name="service_center_id" class="form-control">
                                <?php foreach ($serviceCenters as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>" <?= $finding->serviceCenterId === $sc->id ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div><button type="submit" class="btn btn-secondary btn-sm"><?= _e('vulnerabilities.show.btn_assign') ?></button></div>
                </form>
            <?php endif; ?>

            <?php if ($canManage || $canTriage): ?>
                <hr class="section-divider">
                <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/risk-override" class="form-stack">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="ov_risk"><?= _e('vulnerabilities.show.risk_override_label') ?></label>
                            <select id="ov_risk" name="effective_risk" class="form-control">
                                <?php foreach ($severities as $sev): ?>
                                    <option value="<?= e($sev->value) ?>" <?= $finding->effectiveRisk === $sev ? 'selected' : '' ?>><?= e($sev->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-none">
                            <label for="ov_reason"><?= _e('vulnerabilities.show.override_reason') ?> *</label>
                            <input type="text" id="ov_reason" name="reason" class="form-control" required placeholder="<?= _e('vulnerabilities.show.override_reason_ph') ?>">
                        </div>
                    </div>
                    <div><button type="submit" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.show.btn_override_risk') ?></button></div>
                </form>
            <?php endif; ?>

            <?php if ($canCreateChange || $canCreateTicket || $canCreateProblem): ?>
                <hr class="section-divider">
                <h4><?= _e('vulnerabilities.show.itsm_actions_title') ?></h4>
                <div class="action-group">
                    <?php if ($canCreateChange): ?>
                        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/itsm" class="inline-form">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="target_kind" value="change">
                            <button type="submit" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.show.btn_create_change') ?></button>
                        </form>
                        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/itsm" class="inline-form">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="target_kind" value="emergency_patch">
                            <button type="submit" class="btn btn-danger btn-sm"><?= _e('vulnerabilities.show.btn_create_emergency') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canCreateTicket): ?>
                        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/itsm" class="inline-form">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="target_kind" value="incident">
                            <button type="submit" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.show.btn_create_incident') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canCreateProblem): ?>
                        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/itsm" class="inline-form">
                            <?= \App\Core\Csrf::tokenField() ?>
                            <input type="hidden" name="target_kind" value="problem">
                            <button type="submit" class="btn btn-outline btn-sm"><?= _e('vulnerabilities.show.btn_create_problem') ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="grid-two-col mb-lg">
    <div class="card" data-table-fullscreen-card="true" data-fs-key="vuln_finding_sources">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.show.sources_title', ['count' => count($sources)]) ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.show.source_col_type') ?></th>
                        <th><?= _e('vulnerabilities.show.source_col_ref') ?></th>
                        <th><?= _e('vulnerabilities.show.source_col_status') ?></th>
                        <th><?= _e('vulnerabilities.show.source_col_last_seen') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($sources)): ?>
                        <tr><td colspan="4" class="empty-cell"><?= _e('vulnerabilities.show.sources_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($sources as $src): ?>
                            <?php $srcActive = ($src->sourceStatus === 'active'); ?>
                            <tr>
                                <td><?= e($src->sourceType) ?></td>
                                <td class="text-mono text-sm"><?= e($src->externalFindingId ?? $src->scannerPluginId ?? '–') ?></td>
                                <td><span class="badge <?= $srcActive ? 'badge-warning' : 'badge-success' ?>"><?= $srcActive ? _e('vulnerabilities.show.source_active') : _e('vulnerabilities.show.source_resolved') ?></span></td>
                                <td><?= e(format_datetime($src->lastSeenAt)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($sources);
        $tableFooterKey = 'vuln_finding_sources';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <div class="card" data-table-fullscreen-card="true" data-fs-key="vuln_finding_itsm_links">
        <div class="card-header">
            <h3><?= _e('vulnerabilities.show.itsm_links_title', ['count' => count($itsmLinks)]) ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('vulnerabilities.show.itsm_col_type') ?></th>
                        <th><?= _e('vulnerabilities.show.itsm_col_target') ?></th>
                        <th><?= _e('vulnerabilities.show.itsm_col_created') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($itsmLinks)): ?>
                        <tr><td colspan="3" class="empty-cell"><?= _e('vulnerabilities.show.itsm_links_empty') ?></td></tr>
                    <?php else: ?>
                        <?php foreach ($itsmLinks as $lnk): ?>
                            <?php
                            $targetUrl = match ($lnk->targetType->value) {
                                'change'   => '/changes/' . $lnk->targetId,
                                'ticket'   => '/tickets/' . $lnk->targetId,
                                'problem'  => '/problems/' . $lnk->targetId,
                                'campaign' => '/vulnerabilities/campaigns/' . $lnk->targetId,
                                default    => '/vulnerabilities',
                            };
                            $targetModuleActive = match ($lnk->targetType->value) {
                                'change'  => $isChangeEnabled,
                                'ticket'  => $isTicketingEnabled,
                                'problem' => $isProblemEnabled,
                                default   => true,
                            };
                            ?>
                            <tr>
                                <td><span class="badge badge-info"><?= e($lnk->targetType->label()) ?></span></td>
                                <td>
                                    <?php if ($targetModuleActive): ?>
                                        <a href="<?= safe_href($lnk->targetUrl ?? $targetUrl) ?>" class="text-mono text-bold"><?= e($lnk->targetLabel ?? ('#' . $lnk->targetId)) ?></a>
                                    <?php else: ?>
                                        <span class="text-mono text-bold"><?= e($lnk->targetLabel ?? ('#' . $lnk->targetId)) ?></span>
                                        <span class="badge badge-neutral"><?= _e('vulnerabilities.common.module_disabled_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(format_datetime($lnk->createdAt)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($itsmLinks);
        $tableFooterKey = 'vuln_finding_itsm_links';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
</div>

<div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="vuln_finding_exceptions">
    <div class="card-header">
        <h3><?= _e('vulnerabilities.show.exceptions_title', ['count' => count($exceptions)]) ?></h3>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('vulnerabilities.exceptions.col_type') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_justification') ?></th>
                    <th><?= _e('vulnerabilities.exceptions.col_expires') ?></th>
                    <th><?= _e('vulnerabilities.col.status') ?></th>
                    <th><?= _e('vulnerabilities.common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($exceptions)): ?>
                    <tr><td colspan="5" class="empty-cell"><?= _e('vulnerabilities.exceptions.empty') ?></td></tr>
                <?php else: ?>
                    <?php foreach ($exceptions as $exc): ?>
                        <tr>
                            <td><span class="badge badge-neutral"><?= e($exc->exceptionType->label()) ?></span></td>
                            <td>
                                <div><?= e($exc->justification) ?></div>
                                <?php if ($exc->compensatingControls !== null): ?>
                                    <div class="text-muted text-sm"><?= _e('vulnerabilities.exceptions.controls_prefix') ?>: <?= e($exc->compensatingControls) ?></div>
                                <?php endif; ?>
                            </td>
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
                                <?php else: ?>
                                    <span class="text-muted text-sm"><?= e($exc->approvedByName ?? '–') ?></span>
                                <?php endif; ?>
                                <?php if ($canReqException && $exc->status->value === 'approved' && !$exc->isSuperseded()): ?>
                                    <button type="button"
                                            class="btn btn-outline btn-xs"
                                            data-exception-renew-open="true"
                                            data-target-modal="modal-request-exception"
                                            data-exception-id="<?= (int) $exc->id ?>"
                                            data-finding-id="<?= (int) $finding->id ?>"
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
    <?php
    $tableFooterTotal = count($exceptions);
    $tableFooterKey = 'vuln_finding_exceptions';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</div>

<div class="card mb-lg">
    <div class="card-header">
        <h3><?= _e('vulnerabilities.show.comments_title', ['count' => count($comments)]) ?></h3>
    </div>
    <div class="card-body form-stack">
        <?php foreach ($comments as $cm): ?>
            <div class="card">
                <div class="card-body">
                    <div class="flex-between mb-sm">
                        <strong><?= e($cm->authorName ?? ('User #' . $cm->authorId)) ?></strong>
                        <span class="text-muted text-sm"><?= e(format_datetime($cm->createdAt)) ?></span>
                    </div>
                    <div><?= nl2br(e($cm->body)) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($canCommentFinding): ?>
        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/comments" class="form-stack">
            <?= \App\Core\Csrf::tokenField() ?>
            <div class="form-group mb-none">
                <label for="cm_body"><?= _e('vulnerabilities.show.comment_label') ?></label>
                <textarea id="cm_body" name="body" class="form-control" rows="3" required></textarea>
            </div>
            <div><button type="submit" class="btn btn-secondary btn-sm"><?= _e('vulnerabilities.show.btn_add_comment') ?></button></div>
        </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($canReqException): ?>
<div id="modal-request-exception" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-none mb-none"><?= _e('vulnerabilities.show.modal_exception_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-request-exception" aria-label="<?= _e('vulnerabilities.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/vulnerabilities/findings/<?= (int) $finding->id ?>/exceptions" class="form-stack" data-exception-modal-form="true">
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
                <label for="exc_template_picker"><?= _e('vulnerabilities.mitigations.picker_label') ?></label>
                <select id="exc_template_picker" class="form-control" data-mitigation-template-picker="true" data-target-justification="exc_just" data-target-controls="exc_ctrl" data-target-expires="exc_expires">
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
                <button type="button" class="btn btn-outline" data-modal-close="modal-request-exception"><?= _e('vulnerabilities.common.cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('vulnerabilities.show.btn_request_exception') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
