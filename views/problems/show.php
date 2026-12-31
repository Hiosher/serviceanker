<?php
declare(strict_types=1);

$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
$canEdit = !is_revisor() && (\App\Core\Session::hasPermission('problem.edit') || $roleSlug === 'admin');
$canBroadcast = !is_revisor() && (\App\Core\Session::hasPermission('problem.broadcast') || $roleSlug === 'admin');
$canLeadProblem = isset($canLeadProblemCenter) ? (bool) $canLeadProblemCenter : true;
$canClose = !is_revisor() && ($roleSlug === 'admin' || ($canLeadProblem && \App\Core\Session::hasPermission('problem.close')));
$canLinkIncident = !is_revisor() && (\App\Core\Session::hasPermission('problem.link_incident') || $roleSlug === 'admin');
$canDelete = !is_revisor() && (\App\Core\Session::hasPermission('problem.delete') || $roleSlug === 'admin');
?>
<!-- Kopfzeile mit Metadaten -->
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/problems" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('problems.common.back_to_overview') ?></a>
        <span class="text-mono text-bold"><?= e($problem->problemNumber) ?></span>
        <span class="badge <?= e($problem->status->badgeClass()) ?>"><?= e($problem->status->label()) ?></span>
        <span class="badge <?= e($problem->priority->badgeClass()) ?>"><?= e($problem->priority->label()) ?></span>
        <span class="badge badge-neutral"><?= e($problem->serviceCenterName ?? __('problems.common.service_center')) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
            <?php if ($canEdit && !$problem->status->isClosed()): ?>
                <div style="display:inline-flex;gap:0.3rem;">
                    <!-- Schneller Statuswechsel -->
                    <form method="post" action="/problems/<?= e($problem->id) ?>/status" style="display:inline;">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <select name="status" class="form-control form-control-sm" data-submit-on-change="true" style="font-size:0.8rem;padding:0.25rem 0.5rem;">
                            <option value=""><?= _e('problems.show.status_change_placeholder') ?></option>
                            <?php foreach ($statuses as $st): ?>
                                <?php if ($st !== $problem->status): ?>
                                    <?php if (!$canClose && in_array($st, [\App\Enums\ProblemStatus::RESOLVED, \App\Enums\ProblemStatus::CLOSED], true)) { continue; } ?>
                                    <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($canDelete): ?>
                <form method="post" action="/problems/<?= e($problem->id) ?>/delete" data-confirm="<?= _e('problems.show.delete_confirm') ?>" data-confirm-title="<?= _e('problems.show.delete_title') ?>" style="display:inline;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-outline btn-sm text-danger" title="<?= _e('problems.show.delete_title') ?>">
                        <?= svg_icon('trash') ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
</div>

<!-- Schnelle Infoleiste -->
<div class="card mb-md" style="background:var(--bg-surface);padding:0.75rem 1rem;">
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:0.75rem;font-size:0.85rem;">
        <div>
            <span class="text-muted"><?= _e('problems.show.meta_assigned_to') ?></span><br>
            <strong><?= e($problem->assignedUserName ?? __('problems.common.unassigned')) ?></strong>
        </div>
        <div>
            <span class="text-muted"><?= _e('problems.show.meta_created_by') ?></span><br>
            <strong><?= e($problem->createdByUserName ?? '–') ?></strong> (<?= e(format_datetime($problem->createdAt)) ?>)
        </div>
        <div>
            <span class="text-muted"><?= _e('problems.show.meta_linked_incidents') ?></span><br>
            <a href="/problems/<?= e($problem->id) ?>?tab=incidents" style="text-decoration:none;">
                <span class="badge badge-info"><?= _e('problems.show.meta_incidents_count', ['count' => count($linkedIncidents)]) ?></span>
            </a>
        </div>
        <div>
            <span class="text-muted"><?= _e('problems.show.meta_linked_assets') ?></span><br>
            <a href="/problems/<?= e($problem->id) ?>?tab=assets" style="text-decoration:none;">
                <span class="badge badge-neutral"><?= _e('problems.show.meta_assets_count', ['count' => count($linkedAssets)]) ?></span>
            </a>
        </div>
        <?php if ($problem->kedbNumber !== null || $problem->kedbArticleId !== null): ?>
            <div>
                <span class="text-muted"><?= _e('problems.show.meta_kedb') ?></span><br>
                <a href="#problem-kedb-card" class="badge badge-info text-bold">
                    <?= e($problem->kedbNumber ?? ('KEDB #' . $problem->kedbArticleId)) ?>
                </a>
            </div>
        <?php endif; ?>
        <?php if ($problem->changeTicketNumber !== null || $problem->changeTicketId !== null): ?>
            <div>
                <span class="text-muted"><?= _e('problems.show.meta_change') ?></span><br>
                <a href="/changes/<?= e($problem->changeTicketId) ?>" class="text-mono" style="font-weight:600;">
                    <?= e($problem->changeTicketNumber ?? ('CHG #' . $problem->changeTicketId)) ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tabs Navigation -->
<div class="tabs-container mb-md">
    <div class="tabs" style="display:flex;gap:0.5rem;border-bottom:2px solid var(--border-color);">
        <a href="/problems/<?= e($problem->id) ?>?tab=rca" class="tab-link <?= $activeTab === 'rca' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'rca' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'rca' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('alert-octagon') ?> <?= _e('problems.show.tab_rca') ?>
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=incidents" class="tab-link <?= $activeTab === 'incidents' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'incidents' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'incidents' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('ticket') ?> <?= _e('problems.show.tab_incidents', ['count' => count($linkedIncidents)]) ?>
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=assets" class="tab-link <?= $activeTab === 'assets' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'assets' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'assets' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('database') ?> <?= _e('problems.show.tab_assets', ['count' => count($linkedAssets)]) ?>
        </a>
        <a href="/problems/<?= e($problem->id) ?>?tab=audit" class="tab-link <?= $activeTab === 'audit' ? 'active' : '' ?>" style="padding:0.6rem 1rem;text-decoration:none;font-weight:600;border-bottom:2px solid <?= $activeTab === 'audit' ? 'var(--primary)' : 'transparent' ?>;margin-bottom:-2px;color:<?= $activeTab === 'audit' ? 'var(--primary)' : 'var(--text-muted)' ?>;display:inline-flex;align-items:center;gap:0.4rem;">
            <?= svg_icon('clock') ?> <?= _e('problems.show.tab_audit') ?>
        </a>
    </div>
</div>

<!-- Tab Inhalt 1: RCA & Workaround -->
<?php if ($activeTab === 'rca'): ?>
    <div class="problem-rca-grid">
        <!-- Linke Spalte: Fehlerbild, Grundursache, 5-Why Kette -->
        <div class="form-stack">
            <!-- Fehlerbeschreibung -->
            <div class="card">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;"><?= _e('problems.show.rca_symptoms_title') ?></h2>
                </div>
                <div class="card-body">
                    <div style="white-space:pre-wrap;line-height:1.6;font-size:0.92rem;"><?= e($problem->description) ?></div>
                </div>
            </div>

            <!-- Formular Ursachenanalyse (RCA) -->
            <div class="card">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('search') ?> <?= _e('problems.show.rca_card_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if ($canEdit): ?>
                        <form method="post" action="/problems/<?= e($problem->id) ?>/rca" class="form-stack">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                            <details class="mb-md">
                                <summary class="btn btn-outline btn-sm">
                                    <?= svg_icon('edit') ?> <?= _e('problems.show.master_edit_toggle') ?>
                                </summary>
                                <div class="mt-sm form-stack">
                                    <div class="form-group">
                                        <label for="problem-edit-title"><?= _e('problems.show.field_title') ?></label>
                                        <input type="text" id="problem-edit-title" name="title" class="form-control" required maxlength="255"
                                               value="<?= e($problem->title) ?>">
                                    </div>
                                    <div class="grid-2">
                                        <div class="form-group">
                                            <label for="problem-edit-priority"><?= _e('problems.show.field_priority') ?></label>
                                            <select id="problem-edit-priority" name="priority" class="form-control form-control-sm">
                                                <?php foreach ($priorities as $prio): ?>
                                                    <option value="<?= e($prio->value) ?>" <?= $problem->priority === $prio ? 'selected' : '' ?>>
                                                        <?= e($prio->label()) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label for="problem-edit-assignee"><?= _e('problems.show.field_assignee') ?></label>
                                            <select id="problem-edit-assignee" name="assigned_user_id" class="form-control form-control-sm">
                                                <option value="0"><?= _e('problems.common.unassigned') ?></option>
                                                <?php foreach ($assignableStaff as $staff): ?>
                                                    <option value="<?= e($staff->id) ?>" <?= $problem->assignedUserId === $staff->id ? 'selected' : '' ?>>
                                                        <?= e($staff->fullName()) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="problem-edit-desc"><?= _e('problems.show.field_description') ?></label>
                                        <textarea id="problem-edit-desc" name="description" rows="4" class="form-control" required><?= e($problem->description) ?></textarea>
                                    </div>
                                </div>
                            </details>

                            <div class="form-group">
                                <label for="rca-root-cause" style="font-weight:600;font-size:0.85rem;">
                                    <?= _e('problems.show.rca_root_cause_label') ?>
                                </label>
                                <textarea id="rca-root-cause" name="root_cause" rows="4" class="form-control"
                                          placeholder="<?= _e('problems.show.rca_root_cause_placeholder') ?>"><?= e($problem->rootCause ?? '') ?></textarea>
                            </div>

                            <!-- 5-Why Methodik -->
                            <div style="margin-top:1rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px solid var(--border-color);">
                                <div style="display:flex;align-items:center;gap:0.4rem;margin-bottom:0.75rem;">
                                    <strong><?= _e('problems.show.rca_five_whys_title') ?></strong>
                                    <span class="text-muted" style="font-size:0.8rem;"><?= _e('problems.show.rca_five_whys_subtitle') ?></span>
                                </div>

                                <?php
                                $whys = $problem->fiveWhys ?? [];
                                for ($i = 0; $i < 5; $i++):
                                    $stepNum = $i + 1;
                                    $val = $whys[$i] ?? '';
                                ?>
                                    <div class="form-group" style="margin-bottom:0.6rem;">
                                        <label for="why_<?= $i ?>" style="font-size:0.8rem;font-weight:600;color:var(--text-muted);">
                                            <?= _e('problems.show.rca_why_step', ['step' => $stepNum]) ?>
                                        </label>
                                        <input type="text" id="why_<?= $i ?>" name="five_whys[]" class="form-control form-control-sm"
                                               placeholder="<?= _e('problems.show.rca_why_placeholder') ?>" value="<?= e($val) ?>">
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <div style="display:flex;justify-content:flex-end;margin-top:1rem;">
                                <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                                    <?= svg_icon('check') ?> <?= _e('problems.show.rca_btn_save') ?>
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <!-- Schreibgeschützte Ansicht -->
                        <div style="margin-bottom:1rem;">
                            <strong><?= _e('problems.show.rca_root_cause_readonly_label') ?></strong>
                            <p style="white-space:pre-wrap;margin-top:0.25rem;"><?= !empty($problem->rootCause) ? e($problem->rootCause) : '<span class="text-muted">' . _e('problems.show.rca_root_cause_empty') . '</span>' ?></p>
                        </div>
                        <?php if (!empty($problem->fiveWhys)): ?>
                            <div style="background:var(--bg-body);padding:1rem;border-radius:var(--radius);">
                                <strong><?= _e('problems.show.rca_five_whys_readonly_label') ?></strong>
                                <ol style="margin:0.5rem 0 0 1.25rem;padding:0;">
                                    <?php foreach ($problem->fiveWhys as $whyText): ?>
                                        <li style="margin-bottom:0.35rem;"><?= e($whyText) ?></li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Rechte Spalte: Workaround & Resolution Boxen, KEDB & Change Verknüpfung -->
        <div class="form-stack">
            <!-- Workaround-Bereich -->
            <div class="card" style="border-top:3px solid var(--warning);">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;color:var(--warning);">
                        <?= svg_icon('tool', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?> <?= _e('problems.show.workaround_title') ?>
                    </h2>
                    <?php if ($problem->workaroundPublishedAt !== null): ?>
                        <span class="text-muted" style="font-size:0.75rem;">
                            <?= e(format_datetime($problem->workaroundPublishedAt)) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (!empty($problem->workaround)): ?>
                        <div style="background:var(--bg-body);padding:0.75rem;border-radius:var(--radius);font-size:0.88rem;white-space:pre-wrap;margin-bottom:1rem;border-left:3px solid var(--warning);">
                            <?= e($problem->workaround) ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 1rem 0;">
                            <?= _e('problems.show.workaround_empty') ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($canBroadcast && !$problem->status->isClosed()): ?>
                        <details>
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:0.3rem;">
                                <?= svg_icon('megaphone') ?> <?= _e('problems.show.workaround_broadcast_toggle') ?>
                            </summary>
                            <form method="post" action="/problems/<?= e($problem->id) ?>/broadcast-workaround" class="form-stack" style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border-color);"
                                  data-confirm="<?= _e('problems.show.workaround_broadcast_confirm', ['count' => count($linkedIncidents)]) ?>"
                                  data-confirm-title="<?= _e('problems.show.workaround_broadcast_toggle') ?>">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                                <div class="form-group">
                                    <label for="broadcast-workaround-text" style="font-size:0.82rem;font-weight:600;"><?= _e('problems.show.workaround_text_label') ?></label>
                                    <textarea id="broadcast-workaround-text" name="workaround" rows="3" class="form-control" required
                                              placeholder="<?= _e('problems.show.workaround_text_placeholder') ?>"><?= e($problem->workaround ?? '') ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label style="font-size:0.82rem;display:flex;align-items:center;gap:0.4rem;cursor:pointer;">
                                        <input type="checkbox" name="notify_incidents" value="1">
                                        <strong><?= _e('problems.show.workaround_notify_prefix') ?></strong> <?= _e('problems.show.workaround_notify_text', ['count' => count($linkedIncidents)]) ?>
                                    </label>
                                    <div class="form-text text-muted"><?= _e('problems.show.workaround_notify_warning') ?></div>
                                </div>

                                <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">
                                    <?= svg_icon('send') ?> <?= _e('problems.show.workaround_btn_publish') ?>
                                </button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Endgültige Lösung (Resolution) -->
            <div class="card" style="border-top:3px solid var(--success);">
                <div class="card-header flex-between">
                    <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;color:var(--success);">
                        <?= svg_icon('check-circle', ['class' => 'icon', 'style' => 'width:16px;height:16px;']) ?> <?= _e('problems.show.resolution_title') ?>
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (!empty($problem->resolution)): ?>
                        <div style="background:var(--bg-body);padding:0.75rem;border-radius:var(--radius);font-size:0.88rem;white-space:pre-wrap;margin-bottom:1rem;border-left:3px solid var(--success);">
                            <?= e($problem->resolution) ?>
                        </div>
                        <?php if ($problem->resolvedAt !== null): ?>
                            <div class="text-muted" style="font-size:0.75rem;margin-bottom:0.75rem;">
                                <?= _e('problems.show.resolved_at', ['datetime' => format_datetime($problem->resolvedAt)]) ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted" style="font-size:0.85rem;margin:0 0 1rem 0;">
                            <?= _e('problems.show.resolution_empty') ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($canClose && !$problem->status->isClosed()): ?>
                        <details>
                            <summary class="btn btn-outline btn-sm" style="cursor:pointer;display:inline-flex;align-items:center;gap:0.3rem;">
                                <?= svg_icon('check-circle') ?> <?= _e('problems.show.resolution_toggle') ?>
                            </summary>
                            <form method="post" action="/problems/<?= e($problem->id) ?>/resolve" class="form-stack" style="margin-top:0.75rem;padding-top:0.75rem;border-top:1px solid var(--border-color);"
                                  data-confirm="<?= _e('problems.show.resolution_confirm', ['count' => count($linkedIncidents)]) ?>"
                                  data-confirm-title="<?= _e('problems.show.resolution_toggle') ?>">
                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                                <div class="form-group">
                                    <label for="resolve-text" style="font-size:0.82rem;font-weight:600;"><?= _e('problems.show.resolution_text_label') ?></label>
                                    <textarea id="resolve-text" name="resolution" rows="3" class="form-control" required
                                              placeholder="<?= _e('problems.show.resolution_text_placeholder') ?>"><?= e($problem->resolution ?? '') ?></textarea>
                                </div>

                                <div class="form-group">
                                    <label style="font-size:0.82rem;display:flex;align-items:center;gap:0.4rem;cursor:pointer;">
                                        <input type="checkbox" name="close_linked_incidents" value="1">
                                        <?= _e('problems.show.resolution_close_incidents', ['count' => count($linkedIncidents)]) ?>
                                    </label>
                                    <div class="form-text text-muted"><?= _e('problems.show.resolution_close_warning') ?></div>
                                </div>

                                <button type="submit" class="btn btn-secondary btn-sm" style="width:100%;">
                                    <?= svg_icon('check') ?> <?= _e('problems.show.resolution_btn_submit') ?>
                                </button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ITIL Verknüpfungen (KEDB & Change Management) -->
            <div class="card">
                <div class="card-header">
                    <h2 style="font-size:0.95rem;margin:0;"><?= _e('problems.show.itil_coupling_title') ?></h2>
                </div>
                <div class="card-body form-stack">
                    <!-- KEDB Button -->
                    <div id="problem-kedb-card">
                        <div style="font-size:0.82rem;font-weight:600;margin-bottom:0.25rem;"><?= _e('problems.show.kedb_heading') ?></div>
                        <?php if ($problem->kedbArticleId !== null): ?>
                            <div class="alert alert-info" style="padding:0.5rem 0.75rem;font-size:0.85rem;margin:0;">
                                <div class="flex-between">
                                    <span><?= _e('problems.show.kedb_recorded_label') ?> <strong><?= e($problem->kedbNumber ?? ('ID #' . $problem->kedbArticleId)) ?></strong></span>
                                    <?php if (isset($knownError) && $knownError instanceof \App\Models\KnownError): ?>
                                        <span class="badge <?= e($knownError->status->badgeClass()) ?>"><?= e($knownError->status->label()) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (isset($knownError) && $knownError instanceof \App\Models\KnownError): ?>
                                    <details class="mt-xs">
                                        <summary class="text-sm"><?= _e('problems.show.kedb_show_details') ?></summary>
                                        <div class="mt-xs text-sm">
                                            <div><strong><?= _e('problems.show.rca_root_cause_readonly_label') ?></strong></div>
                                            <div class="text-pre-wrap mb-xs"><?= e($knownError->rootCause) ?></div>
                                            <div><strong><?= _e('problems.show.workaround_title') ?>:</strong></div>
                                            <div class="text-pre-wrap"><?= e($knownError->workaround) ?></div>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php if ($canEdit): ?>
                                <form method="post" action="/problems/<?= e($problem->id) ?>/publish-kedb">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <button type="submit" class="btn btn-outline btn-sm btn-block" style="display:inline-flex;align-items:center;justify-content:center;gap:0.3rem;"
                                            data-confirm="<?= _e('problems.show.kedb_publish_confirm') ?>" data-confirm-title="<?= _e('problems.show.kedb_btn_publish') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('problems.show.kedb_publish_confirm_btn') ?>">
                                        <?= svg_icon('book-open') ?> <?= _e('problems.show.kedb_btn_publish') ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.82rem;"><?= _e('problems.show.kedb_none') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Change Management (RFC) -->
                    <div>
                        <div style="font-size:0.82rem;font-weight:600;margin-bottom:0.25rem;"><?= _e('problems.show.change_heading') ?></div>
                        <?php if ($problem->changeTicketId !== null): ?>
                            <div class="alert alert-info" style="padding:0.5rem 0.75rem;font-size:0.85rem;margin:0;">
                                <?= _e('problems.show.change_linked_label') ?>
                                <a href="/changes/<?= e($problem->changeTicketId) ?>" class="text-mono" style="font-weight:600;">
                                    <?= e($problem->changeTicketNumber ?? ('CHG #' . $problem->changeTicketId)) ?>
                                </a>
                            </div>
                        <?php else: ?>
                            <?php if ($canEdit && is_module_enabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT)): ?>
                                <a href="/changes/create?problem_id=<?= e($problem->id) ?>" class="btn btn-outline btn-sm btn-block" style="text-align:center;display:inline-flex;align-items:center;justify-content:center;gap:0.3rem;">
                                    <?= svg_icon('calendar') ?> <?= _e('problems.show.change_btn_create') ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted" style="font-size:0.82rem;"><?= _e('problems.show.change_none') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Tab Inhalt 2: Verknüpfte Incidents -->
<?php if ($activeTab === 'incidents'): ?>
    <div class="card mb-md" data-table-fullscreen-card="true" data-fs-key="problem_linked_incidents">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;">
                <?= _e('problems.show.incidents_heading', ['count' => count($linkedIncidents)]) ?>
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($linkedIncidents)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;"><?= _e('problems.show.incidents_empty') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th style="width:140px;"><?= _e('problems.show.incidents_th_number') ?></th>
                                <th><?= _e('problems.show.incidents_th_title') ?></th>
                                <th style="width:120px;"><?= _e('problems.show.incidents_th_status') ?></th>
                                <th style="width:110px;"><?= _e('problems.show.incidents_th_priority') ?></th>
                                <th><?= _e('problems.show.incidents_th_requester') ?></th>
                                <th><?= _e('problems.show.incidents_th_linked_by') ?></th>
                                <th style="width:130px;"><?= _e('problems.show.incidents_th_linked_at') ?></th>
                                <th style="width:80px;text-align:right;"><?= _e('problems.show.incidents_th_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($linkedIncidents as $link): ?>
                                <tr>
                                    <td>
                                        <a href="/tickets/<?= e($link->incidentId) ?>" class="text-mono" style="font-weight:600;">
                                            <?= e($link->ticketNumber ?? ('#' . $link->incidentId)) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <a href="/tickets/<?= e($link->incidentId) ?>" style="text-decoration:none;color:inherit;">
                                            <?= e($link->ticketTitle ?? '–') ?>
                                        </a>
                                    </td>
                                    <td>
                                        <?php if ($link->ticketStatus !== null): ?>
                                            <span class="badge <?= e($link->ticketStatus->badgeClass()) ?>">
                                                <?= e($link->ticketStatus->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($link->ticketPriority !== null): ?>
                                            <span class="badge <?= e($link->ticketPriority->badgeClass()) ?>">
                                                <?= e($link->ticketPriority->label()) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="font-size:0.85rem;"><?= e($link->requesterName ?? '–') ?></td>
                                    <td style="font-size:0.85rem;"><?= e($link->linkedByName ?? '–') ?></td>
                                    <td class="text-muted" style="font-size:0.8rem;">
                                        <?= e(format_datetime($link->createdAt)) ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($canLinkIncident): ?>
                                            <form method="post" action="/problems/<?= e($problem->id) ?>/unlink-incident/<?= e($link->incidentId) ?>" data-confirm="<?= _e('problems.show.incidents_unlink_confirm') ?>" data-confirm-title="<?= _e('problems.show.incidents_unlink_title') ?>" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger" title="<?= _e('problems.show.btn_unlink_title') ?>">
                                                    <?= svg_icon('x') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $tableFooterTotal = count($linkedIncidents);
        $tableFooterKey = 'problem_linked_incidents';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <!-- Incident manuell verknüpfen -->
    <?php if ($canLinkIncident): ?>
        <div class="card" style="max-width:600px;">
            <div class="card-header">
                <h3 style="font-size:0.9rem;margin:0;"><?= _e('problems.show.incidents_link_heading') ?></h3>
            </div>
            <div class="card-body">
                <form method="post" action="/problems/<?= e($problem->id) ?>/link-incident" style="display:flex;gap:0.5rem;align-items:center;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="text" name="ticket_number" class="form-control form-control-sm" placeholder="<?= _e('problems.show.incidents_link_placeholder') ?>" required style="flex:1;">
                    <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                        <?= svg_icon('plus') ?> <?= _e('problems.show.incidents_link_btn') ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Tab Inhalt 3: CMDB-Assets -->
<?php if ($activeTab === 'assets'): ?>
    <div class="card mb-md" data-table-fullscreen-card="true" data-fs-key="problem_linked_assets">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;">
                <?= _e('problems.show.assets_heading', ['count' => count($linkedAssets)]) ?>
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($linkedAssets)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;"><?= _e('problems.show.assets_empty') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th><?= _e('problems.show.assets_th_name') ?></th>
                                <th><?= _e('problems.show.assets_th_type') ?></th>
                                <th><?= _e('problems.show.assets_th_status') ?></th>
                                <th><?= _e('problems.show.assets_th_tag') ?></th>
                                <th style="width:130px;"><?= _e('problems.show.assets_th_linked_at') ?></th>
                                <th style="width:80px;text-align:right;"><?= _e('problems.show.assets_th_action') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($linkedAssets as $al): ?>
                                <tr>
                                    <td>
                                        <a href="/cmdb/<?= e($al->ciItemId) ?>" style="font-weight:600;text-decoration:none;">
                                            <?= e($al->ciName ?? ('CI #' . $al->ciItemId)) ?>
                                        </a>
                                    </td>
                                    <td><?= e($al->ciType?->label() ?? '–') ?></td>
                                    <td><?= e($al->ciStatus?->label() ?? '–') ?></td>
                                    <td class="text-mono"><?= e($al->assetTag ?? '–') ?></td>
                                    <td class="text-muted" style="font-size:0.8rem;">
                                        <?= e(format_datetime($al->createdAt)) ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <?php if ($canEdit): ?>
                                            <form method="post" action="/problems/<?= e($problem->id) ?>/unlink-asset/<?= e($al->ciItemId) ?>" data-confirm="<?= _e('problems.show.assets_unlink_confirm') ?>" data-confirm-title="<?= _e('problems.show.assets_unlink_title') ?>" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-outline btn-xs text-danger" title="<?= _e('problems.show.btn_unlink_title') ?>">
                                                    <?= svg_icon('x') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $tableFooterTotal = count($linkedAssets);
        $tableFooterKey = 'problem_linked_assets';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <?php if ($canEdit && !empty($allAssets)): ?>
        <div class="card" style="max-width:600px;">
            <div class="card-header">
                <h3 style="font-size:0.9rem;margin:0;"><?= _e('problems.show.assets_link_heading') ?></h3>
            </div>
            <div class="card-body">
                <form method="post" action="/problems/<?= e($problem->id) ?>/link-asset" style="display:flex;gap:0.5rem;align-items:center;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <select name="ci_item_id" class="form-control form-control-sm" data-searchable="true" required style="flex:1;">
                        <option value=""><?= _e('problems.show.assets_select_placeholder') ?></option>
                        <?php foreach ($allAssets as $ast): ?>
                            <option value="<?= e($ast->id) ?>">
                                <?= e($ast->name) ?> (<?= e($ast->type->label()) ?>)<?= $ast->assetTag ? ' – ' . e($ast->assetTag) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                        <?= svg_icon('plus') ?> <?= _e('problems.show.assets_link_btn') ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Tab Inhalt 4: Audit-Trail -->
<?php if ($activeTab === 'audit'): ?>
    <div class="card" data-table-fullscreen-card="true" data-fs-key="problem_audit_logs">
        <div class="card-header flex-between">
            <h2 style="font-size:0.95rem;margin:0;display:flex;align-items:center;gap:0.4rem;">
                <?= svg_icon('clock') ?> <?= _e('problems.show.audit_heading') ?>
            </h2>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($auditLogs)): ?>
                <div style="padding:2rem;text-align:center;" class="text-muted">
                    <p style="margin:0;"><?= _e('problems.show.audit_empty') ?></p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover" style="width:100%;">
                        <thead>
                            <tr>
                                <th style="width:140px;"><?= _e('problems.show.audit_th_timestamp') ?></th>
                                <th><?= _e('problems.show.audit_th_actor') ?></th>
                                <th><?= _e('problems.show.audit_th_action') ?></th>
                                <th><?= _e('problems.show.audit_th_details') ?></th>
                                <th style="width:100px;"><?= _e('problems.show.audit_th_ip') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($auditLogs as $log): ?>
                                <tr>
                                    <td class="text-mono" style="font-size:0.8rem;">
                                        <?= e(format_datetime($log->createdAt, true)) ?>
                                    </td>
                                    <td style="font-size:0.85rem;">
                                        <?= e($log->actorFullName ?? ($log->actorUsername ?? __('problems.common.system'))) ?>
                                    </td>
                                    <td>
                                        <code><?= e($log->action) ?></code>
                                    </td>
                                    <td style="font-size:0.8rem;">
                                        <?php if (!empty($log->newValues)): ?>
                                            <div style="max-height:80px;overflow-y:auto;">
                                                <?php foreach ($log->newValues as $k => $v): ?>
                                                    <div><strong><?= e($k) ?>:</strong> <?= is_scalar($v) ? e((string)$v) : e((string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            –
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-mono">
                                        <?php if (\App\Core\Session::hasPermission('audit.view_ip')): ?>
                                            <?= e($log->ipAddress ?? '–') ?>
                                        <?php else: ?>
                                            <span class="text-muted" title="<?= _e('problems.show.audit_ip_hidden_title') ?>"><?= _e('problems.show.audit_ip_hidden') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $tableFooterTotal = count($auditLogs);
        $tableFooterKey = 'problem_audit_logs';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
<?php endif; ?>
