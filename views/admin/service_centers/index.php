<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\ServiceCenter> $centers
 * @var list<\App\Models\ServiceCenter> $activeCenters
 * @var list<\App\Models\User> $staffUsers
 * @var list<\App\Models\CustomGroup> $customGroups
 * @var list<string> $knownLdapGroups
 * @var array<int, list<int>> $assignedMap
 * @var array<int, list<\App\Models\ServiceCenterGroup>> $assignedGroupsMap
 * @var array<int, list<int>> $assignedCustomGroupMap
 * @var array<int, list<string>> $assignedLdapGroupMap
 * @var bool $isGlobalCsatEnabled
 */
$canManage = \App\Core\Session::hasPermission('service_center.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<?php if (isset($isGlobalCsatEnabled) && !$isGlobalCsatEnabled): ?>
    <div class="adm-sc-csat-banner mb-lg">
        <?= svg_icon('warning', ['class' => 'adm-sc-banner-icon']) ?>
        <span><strong><?= _e('admin.service_centers.csat_disabled_label') ?></strong> <?= _e('admin.service_centers.csat_disabled_prefix') ?> <a href="/admin/settings" class="adm-sc-banner-link"><?= _e('admin.service_centers.csat_disabled_link') ?></a>.</span>
    </div>
<?php endif; ?>

<div data-admin-service-routing="service-centers">
    <section class="card">
        <div class="card-header flex-between">
            <span class="badge badge-neutral"><?= _e('admin.service_centers.count_badge', ['count' => count($centers)]) ?></span>
            <div class="action-group">
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-sm btn-secondary" data-sc-dialog-open="dialog-manage-groups">
                        <?= svg_icon('users') ?> <?= _e('admin.service_centers.btn_manage_groups') ?>
                    </button>
                <?php endif; ?>
                <a href="/tickets" class="btn btn-sm btn-outline"><?= svg_icon('ticket') ?> <?= _e('admin.service_centers.btn_tickets') ?></a>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-service-center">
                        <?= svg_icon('plus') ?> <?= _e('admin.service_centers.btn_new_center') ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th><?= _e('admin.service_centers.th_center') ?></th>
                        <th><?= _e('admin.service_centers.th_prefix') ?></th>
                        <th><?= _e('admin.service_centers.th_type_status') ?></th>
                        <th><?= _e('admin.service_centers.th_contact') ?></th>
                        <th><?= _e('admin.service_centers.th_agents_groups') ?></th>
                        <th><?= _e('admin.service_centers.th_tickets') ?></th>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($centers === []): ?>
                        <tr>
                            <td colspan="7" class="empty-cell"><?= _e('admin.service_centers.empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($centers as $c): ?>
                            <?php
                            $assignedIds = $assignedMap[$c->id] ?? [];
                            $assignedGroups = $assignedGroupsMap[$c->id] ?? [];
                            $totalAgentCount = count($assignedIds);
                            $groupCount = count($assignedGroups);
                            $isDecom = $c->isDecommissioned();
                            ?>
                            <tr class="<?= $isDecom ? 'adm-sc-tr-decom' : '' ?>">
                                <td>
                                    <strong><?= e($c->name) ?></strong>
                                    <div class="text-mono text-muted adm-sc-meta"><?= _e('admin.service_centers.slug_prefix', ['slug' => $c->slug]) ?></div>
                                    <?php if ($c->description !== null && $c->description !== ''): ?>
                                        <div class="text-muted adm-sc-desc"><?= e($c->description) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral text-mono"><?= e($c->codePrefix) ?></span>
                                </td>
                                <td>
                                    <div class="adm-sc-badges">
                                        <?php if ($c->isConfidential): ?>
                                            <span class="badge badge-danger"><?= svg_icon('lock') ?> <?= _e('admin.service_centers.badge_confidential') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('admin.service_centers.badge_open') ?></span>
                                        <?php endif; ?>

                                        <?php if (!$isDecom): ?>
                                            <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-danger"
                                                  title="<?= $c->decommissionReason !== null && $c->decommissionReason !== '' ? _e('admin.service_centers.decom_reason_title', ['reason' => $c->decommissionReason]) : _e('admin.service_centers.decom_default_title') ?>">
                                                <?= svg_icon('slash') ?> <?= _e('admin.service_centers.badge_decommissioned') ?>
                                            </span>
                                        <?php endif; ?>

                                        <?php if ($c->isCsatEnabled): ?>
                                            <span class="badge badge-warning" title="<?= _e('admin.service_centers.badge_csat_title') ?>">
                                                <?= svg_icon('star-filled') ?> <?= _e('admin.service_centers.badge_csat') ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isDecom && $c->decommissionedAt !== null): ?>
                                        <div class="text-muted adm-sc-meta">
                                            <?= _e('admin.service_centers.decom_since', ['date' => format_date($c->decommissionedAt)]) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="adm-sc-contact">
                                    <?= e($c->contactEmail ?? __('admin.service_centers.no_email')) ?>
                                </td>
                                <td>
                                    <?php if ($canManage): ?>
                                        <button type="button" class="btn btn-sm btn-outline"
                                                data-sc-dialog-open="dialog-agents-<?= (int) $c->id ?>">
                                            <?= svg_icon('users') ?> <?= _e('admin.service_centers.agents_count', ['count' => $totalAgentCount]) ?>
                                            <?php if ($groupCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= _e('admin.service_centers.groups_count', ['count' => $groupCount]) ?>
                                                </span>
                                            <?php endif; ?>
                                        </button>
                                    <?php else: ?>
                                        <span class="adm-sc-contact">
                                            <?= svg_icon('users') ?> <?= _e('admin.service_centers.agents_count', ['count' => $totalAgentCount]) ?>
                                            <?php if ($groupCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= _e('admin.service_centers.groups_count', ['count' => $groupCount]) ?>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/tickets?center_id=<?= (int) $c->id ?>" class="text-mono" title="<?= _e('admin.service_centers.filter_tickets_title') ?>">
                                        <?= _e('admin.service_centers.open_tickets_count', ['count' => format_number((int) $c->openTicketCount)]) ?>
                                    </a>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <?php if ($canManage): ?>
                                        <div class="action-group">
                                            <button type="button" class="btn btn-sm btn-outline"
                                                    data-sc-dialog-open="dialog-edit-<?= (int) $c->id ?>"
                                                    title="<?= _e('admin.service_centers.btn_edit_title') ?>">
                                                <?= svg_icon('edit') ?>
                                            </button>

                                            <?php if (!$isDecom): ?>
                                                <button type="button" class="btn btn-sm btn-outline text-danger"
                                                        data-sc-dialog-open="dialog-decom-<?= (int) $c->id ?>"
                                                        title="<?= _e('admin.service_centers.btn_decommission_title') ?>">
                                                    <?= svg_icon('power') ?> <?= _e('admin.service_centers.btn_decommission') ?>
                                                </button>
                                            <?php else: ?>
                                                <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/reactivate" class="inline-form"
                                                      data-confirm="<?= _e('admin.service_centers.confirm_reactivate', ['name' => $c->name]) ?>"
                                                      data-confirm-title="<?= _e('admin.service_centers.confirm_reactivate_title') ?>"
                                                      data-confirm-type="primary"
                                                      data-confirm-btn="<?= _e('admin.service_centers.btn_reactivate') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-success"
                                                            title="<?= _e('admin.service_centers.btn_reactivate_title') ?>">
                                                        <?= svg_icon('check-circle') ?> <?= _e('admin.service_centers.btn_reactivate') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Modal: Neues Service-Center anlegen -->
    <?php if ($canManage): ?>
        <div id="modal-create-service-center" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="createServiceCenterModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="createServiceCenterModalTitle" class="mt-0 mb-0"><?= _e('admin.service_centers.create_modal_title') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-service-center" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post" action="/admin/service-centers" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="slug"><?= _e('admin.service_centers.field_slug') ?></label>
                            <input type="text" id="slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                                   pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.service_centers.field_slug_ph') ?>">
                        </div>

                        <div class="form-group mb-0">
                            <label for="code_prefix"><?= _e('admin.service_centers.field_prefix_create') ?></label>
                            <input type="text" id="code_prefix" name="code_prefix" class="form-control adm-sc-uppercase" required minlength="2" maxlength="10"
                                   placeholder="<?= _e('admin.service_centers.field_prefix_ph') ?>">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="name"><?= _e('admin.service_centers.field_name') ?></label>
                            <input type="text" id="name" name="name" class="form-control" required minlength="2" maxlength="100"
                                   placeholder="<?= _e('admin.service_centers.field_name_ph') ?>">
                        </div>

                        <div class="form-group mb-0">
                            <label for="contact_email"><?= _e('admin.service_centers.field_contact_email') ?></label>
                            <input type="email" id="contact_email" name="contact_email" class="form-control"
                                   placeholder="<?= _e('admin.service_centers.field_contact_email_ph') ?>">
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="description"><?= _e('admin.common.description') ?></label>
                        <textarea id="description" name="description" rows="2" class="form-control"></textarea>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="is_confidential" value="1">
                            <span>
                                <strong><?= svg_icon('lock') ?> <?= _e('admin.service_centers.opt_confidential_title') ?></strong>
                                <span class="d-block adm-sc-check-hint">
                                    <?= _e('admin.service_centers.opt_confidential_hint') ?>
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="radio-inline-label">
                            <input type="checkbox" name="is_active" value="1" checked>
                            <span><?= _e('admin.common.activate') ?></span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="is_csat_enabled" value="1">
                            <span>
                                <strong><?= svg_icon('star') ?> <?= _e('admin.service_centers.opt_csat_title') ?></strong>
                                <span class="d-block adm-sc-check-hint">
                                    <?= _e('admin.service_centers.opt_csat_hint') ?>
                                </span>
                            </span>
                        </label>
                    </div>

                    <div class="form-group mb-0">
                        <label class="adm-sc-check-item">
                            <input type="checkbox" name="ai_enabled" value="1" checked>
                            <span>
                                <strong><?= svg_icon('sparkles') ?> <?= _e('admin.service_centers.opt_ai_title') ?></strong>
                                <span class="d-block adm-sc-check-hint">
                                    <?= _e('admin.service_centers.opt_ai_hint') ?>
                                </span>
                            </span>
                        </label>
                    </div>

                    <?php if ($customGroups !== []): ?>
                        <div class="form-group mb-0">
                            <label for="create_custom_group_ids"><?= _e('admin.service_centers.field_custom_groups') ?></label>
                            <select id="create_custom_group_ids" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_groups_ph') ?>">
                                <?php foreach ($customGroups as $cg): ?>
                                    <option value="<?= (int) $cg->id ?>" data-badge="<?= e($cg->name) ?>">
                                        <?= e($cg->name) ?> (<?= _e('admin.service_centers.members_count', ['count' => (int) $cg->memberCount]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($knownLdapGroups !== []): ?>
                        <div class="form-group mb-0">
                            <label for="create_ldap_groups"><?= _e('admin.service_centers.field_ldap_groups') ?></label>
                            <select id="create_ldap_groups" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_ldap_ph') ?>">
                                <?php foreach ($knownLdapGroups as $lgName): ?>
                                    <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>">
                                        <?= e($lgName) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="adm-sc-ldap-extra">
                                <input type="text" name="new_ldap_group" class="form-control form-control-sm"
                                       placeholder="<?= _e('admin.service_centers.new_ldap_group_ph') ?>">
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="form-group mb-0">
                        <label for="create_agent_user_ids"><?= _e('admin.service_centers.field_agents_create') ?></label>
                        <select id="create_agent_user_ids" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_agents_ph') ?>">
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>">
                                    <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>, <?= e($staff->email) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-create-service-center"><?= _e('admin.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary"><?= _e('admin.service_centers.btn_create_submit') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
    <?php foreach ($centers as $c): ?>
        <?php
        $assignedIds = $assignedMap[$c->id] ?? [];
        $assignedCustomIds = $assignedCustomGroupMap[$c->id] ?? [];
        $assignedLdapNames = $assignedLdapGroupMap[$c->id] ?? [];
        ?>

        <!-- Dialog 1: Bearbeiter & Gruppen zuweisen -->
        <dialog id="dialog-agents-<?= (int) $c->id ?>" class="adm-sc-dialog adm-sc-dialog-md" data-sc-dialog>
            <div class="card-header flex-between">
                <h3><?= _e('admin.service_centers.agents_dialog_title', ['name' => $c->name]) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-agents-<?= (int) $c->id ?>" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/agents" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <div class="adm-sc-label-line">
                        <label for="agents_custom_group_ids_<?= (int) $c->id ?>"><?= _e('admin.service_centers.label_custom_groups') ?></label>
                        <button type="button" class="btn btn-link btn-xs" data-sc-dialog-open="dialog-manage-groups">
                            <?= svg_icon('plus') ?> <?= _e('admin.service_centers.btn_manage_groups') ?>
                        </button>
                    </div>
                    <?php if ($customGroups === []): ?>
                        <div class="text-muted adm-sc-contact"><?= _e('admin.service_centers.no_custom_groups') ?></div>
                    <?php else: ?>
                        <select id="agents_custom_group_ids_<?= (int) $c->id ?>" name="custom_group_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_groups_ph') ?>">
                            <?php foreach ($customGroups as $cg): ?>
                                <?php $isAssignedCg = in_array($cg->id, $assignedCustomIds, true); ?>
                                <option value="<?= (int) $cg->id ?>" data-badge="<?= e($cg->name) ?>" <?= $isAssignedCg ? 'selected' : '' ?>>
                                    <?= e($cg->name) ?> (<?= _e('admin.service_centers.members_count', ['count' => (int) $cg->memberCount]) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="agents_ldap_groups_<?= (int) $c->id ?>"><?= _e('admin.service_centers.label_ldap_groups') ?></label>
                    <?php if ($knownLdapGroups === []): ?>
                        <div class="text-muted adm-sc-contact"><?= _e('admin.service_centers.no_ldap_groups') ?></div>
                    <?php else: ?>
                        <select id="agents_ldap_groups_<?= (int) $c->id ?>" name="ldap_groups[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_ldap_ph') ?>">
                            <?php foreach ($knownLdapGroups as $lgName): ?>
                                <?php $isAssignedLdap = in_array($lgName, $assignedLdapNames, true); ?>
                                <option value="<?= e($lgName) ?>" data-badge="<?= e($lgName) ?>" <?= $isAssignedLdap ? 'selected' : '' ?>>
                                    <?= e($lgName) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>

                    <div class="adm-sc-ldap-extra">
                        <input type="text" name="new_ldap_group" class="form-control form-control-sm"
                               placeholder="<?= _e('admin.service_centers.new_ldap_group_ex_ph') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="agents_user_ids_<?= (int) $c->id ?>"><?= _e('admin.service_centers.label_direct_agents') ?></label>
                    <select id="agents_user_ids_<?= (int) $c->id ?>" name="agent_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.select_agents_ph') ?>">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isAssignedUser = in_array($staff->id, $assignedIds, true); ?>
                            <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isAssignedUser ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>, <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-agents-<?= (int) $c->id ?>"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-secondary"><?= _e('admin.service_centers.btn_save_assignments') ?></button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 2: Service-Center bearbeiten -->
        <dialog id="dialog-edit-<?= (int) $c->id ?>" class="adm-sc-dialog" data-sc-dialog>
            <div class="card-header flex-between">
                <h3><?= _e('admin.service_centers.edit_dialog_title', ['name' => $c->name]) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-edit-<?= (int) $c->id ?>" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label for="edit_name_<?= (int) $c->id ?>"><?= _e('admin.service_centers.field_name') ?></label>
                    <input type="text" id="edit_name_<?= (int) $c->id ?>" name="name" class="form-control" required value="<?= e($c->name) ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit_slug_<?= (int) $c->id ?>"><?= _e('admin.service_centers.field_slug') ?></label>
                        <input type="text" id="edit_slug_<?= (int) $c->id ?>" name="slug" class="form-control" required value="<?= e($c->slug) ?>">
                    </div>
                    <div class="form-group">
                        <label for="edit_code_prefix_<?= (int) $c->id ?>"><?= _e('admin.service_centers.field_prefix_edit') ?></label>
                        <input type="text" id="edit_code_prefix_<?= (int) $c->id ?>" name="code_prefix" class="form-control adm-sc-uppercase" required value="<?= e($c->codePrefix) ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_contact_email_<?= (int) $c->id ?>"><?= _e('admin.service_centers.field_contact_email') ?></label>
                    <input type="email" id="edit_contact_email_<?= (int) $c->id ?>" name="contact_email" class="form-control" value="<?= e($c->contactEmail ?? '') ?>">
                </div>

                <div class="form-group">
                    <label for="edit_desc_<?= (int) $c->id ?>"><?= _e('admin.common.description') ?></label>
                    <textarea id="edit_desc_<?= (int) $c->id ?>" name="description" rows="2" class="form-control"><?= e($c->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="is_confidential" value="1" <?= $c->isConfidential ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('lock') ?> <?= _e('admin.service_centers.opt_confidential_title') ?></strong>
                            <span class="d-block adm-sc-check-hint">
                                <?= _e('admin.service_centers.opt_confidential_hint') ?>
                            </span>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="is_csat_enabled" value="1" <?= $c->isCsatEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('star') ?> <?= _e('admin.service_centers.opt_csat_title') ?></strong>
                            <span class="d-block adm-sc-check-hint">
                                <?= _e('admin.service_centers.opt_csat_hint') ?>
                            </span>
                        </span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-sc-check-item">
                        <input type="checkbox" name="ai_enabled" value="1" <?= $c->aiEnabled ? 'checked' : '' ?>>
                        <span>
                            <strong><?= svg_icon('sparkles') ?> <?= _e('admin.service_centers.opt_ai_title') ?></strong>
                            <span class="d-block adm-sc-check-hint">
                                <?= _e('admin.service_centers.opt_ai_hint') ?>
                            </span>
                        </span>
                    </label>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-edit-<?= (int) $c->id ?>"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-secondary"><?= _e('admin.common.save_changes') ?></button>
                </div>
            </form>
        </dialog>

        <!-- Dialog 3: Service-Center außer Betrieb nehmen -->
        <dialog id="dialog-decom-<?= (int) $c->id ?>" class="adm-sc-dialog adm-sc-dialog-danger" data-sc-dialog>
            <div class="card-header flex-between">
                <h3 class="text-danger adm-sc-heading-icon">
                    <?= svg_icon('power') ?> <?= _e('admin.service_centers.decom_dialog_title', ['name' => $c->name]) ?>
                </h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-decom-<?= (int) $c->id ?>" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/<?= (int) $c->id ?>/decommission" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <p class="adm-sc-decom-intro">
                    <?= _e('admin.service_centers.decom_intro') ?>
                </p>

                <?php if ($c->openTicketCount > 0): ?>
                    <div class="adm-sc-decom-alert">
                        <div class="adm-sc-decom-alert-title">
                            <?= svg_icon('warning') ?> <?= _e('admin.service_centers.decom_open_warning', ['count' => (int) $c->openTicketCount]) ?>
                        </div>
                        <div class="adm-sc-decom-alert-text">
                            <?= _e('admin.service_centers.decom_open_hint') ?>
                        </div>

                        <div class="form-group mb-0">
                            <label for="target_center_<?= (int) $c->id ?>" class="text-danger"><?= _e('admin.service_centers.decom_target_label') ?></label>
                            <select id="target_center_<?= (int) $c->id ?>" name="target_center_id" class="form-control adm-sc-select-danger" required>
                                <option value=""><?= _e('admin.service_centers.decom_target_ph') ?></option>
                                <?php foreach ($activeCenters as $ac): ?>
                                    <?php if ($ac->id !== $c->id): ?>
                                        <option value="<?= (int) $ac->id ?>"><?= e($ac->name) ?> (<?= e($ac->codePrefix) ?>)</option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="decom_reason_<?= (int) $c->id ?>"><?= _e('admin.service_centers.decom_reason_label') ?></label>
                    <textarea id="decom_reason_<?= (int) $c->id ?>" name="reason" rows="2" class="form-control"
                              placeholder="<?= _e('admin.service_centers.decom_reason_ph') ?>"></textarea>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-decom-<?= (int) $c->id ?>"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-danger">
                        <?= svg_icon('power') ?> <?= _e('admin.service_centers.decom_submit_btn') ?>
                    </button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>

    <!-- Dialog 4: Benutzerdefinierte Gruppen verwalten -->
    <dialog id="dialog-manage-groups" class="adm-sc-dialog adm-sc-dialog-lg" data-sc-dialog>
        <div class="card-header flex-between">
            <h3><?= _e('admin.service_centers.groups_dialog_title', ['count' => count($customGroups)]) ?></h3>
            <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-manage-groups" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
        </div>

        <div class="adm-sc-groups-grid">
            <div>
                <h3 class="adm-sc-subhead"><?= _e('admin.service_centers.groups_existing_heading') ?></h3>
                <div class="adm-sc-groups-scroll">
                    <?php if ($customGroups === []): ?>
                        <div class="empty-cell"><?= _e('admin.service_centers.groups_empty') ?></div>
                    <?php else: ?>
                        <table class="table table-hover mb-0">
                            <tbody>
                                <?php foreach ($customGroups as $cg): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($cg->name) ?></strong>
                                            <div class="text-mono text-muted adm-sc-meta"><?= _e('admin.service_centers.slug_prefix', ['slug' => $cg->slug]) ?></div>
                                            <div class="text-muted adm-sc-meta"><?= _e('admin.service_centers.members_count', ['count' => (int) $cg->memberCount]) ?></div>
                                        </td>
                                        <td class="text-right cell-nowrap">
                                            <div class="action-group">
                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-sc-dialog-open="dialog-edit-group-<?= (int) $cg->id ?>"
                                                        title="<?= _e('admin.service_centers.group_edit_title') ?>">
                                                    <?= svg_icon('edit') ?>
                                                </button>
                                                <form method="post" action="/admin/service-centers/groups/<?= (int) $cg->id ?>/delete" class="inline-form"
                                                      data-confirm="<?= _e('admin.service_centers.group_confirm_delete', ['name' => $cg->name]) ?>"
                                                      data-confirm-title="<?= _e('admin.service_centers.group_delete_title') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin.service_centers.group_delete_title') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <div>
                <h3 class="adm-sc-subhead"><?= _e('admin.service_centers.groups_create_heading') ?></h3>
                <form method="post" action="/admin/service-centers/groups" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group">
                        <label for="cg_name"><?= _e('admin.service_centers.group_field_name') ?></label>
                        <input type="text" id="cg_name" name="name" class="form-control" required placeholder="<?= _e('admin.service_centers.group_field_name_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="cg_slug"><?= _e('admin.service_centers.group_field_slug_create') ?></label>
                        <input type="text" id="cg_slug" name="slug" class="form-control" required pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.service_centers.group_field_slug_ph') ?>">
                    </div>

                    <div class="form-group">
                        <label for="cg_desc"><?= _e('admin.common.description') ?></label>
                        <textarea id="cg_desc" name="description" rows="2" class="form-control" placeholder="<?= _e('admin.service_centers.group_field_desc_ph') ?>"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="cg_members"><?= _e('admin.service_centers.group_field_members') ?></label>
                        <select id="cg_members" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.group_members_ph') ?>">
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>">
                                    <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>, <?= e($staff->email) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-secondary btn-block"><?= _e('admin.service_centers.group_btn_create') ?></button>
                </form>
            </div>
        </div>

        <div class="adm-sc-dialog-footer-end">
            <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-manage-groups"><?= _e('admin.common.close') ?></button>
        </div>
    </dialog>

    <!-- Dialoge zum Bearbeiten jeder benutzerdefinierten Gruppe -->
    <?php foreach ($customGroups as $cg): ?>
        <dialog id="dialog-edit-group-<?= (int) $cg->id ?>" class="adm-sc-dialog" data-sc-dialog>
            <div class="card-header flex-between">
                <h3><?= _e('admin.service_centers.group_edit_dialog_title', ['name' => $cg->name]) ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sc-dialog-close="dialog-edit-group-<?= (int) $cg->id ?>" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
            </div>

            <form method="post" action="/admin/service-centers/groups/<?= (int) $cg->id ?>" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label for="edit_cg_name_<?= (int) $cg->id ?>"><?= _e('admin.service_centers.group_field_name') ?></label>
                    <input type="text" id="edit_cg_name_<?= (int) $cg->id ?>" name="name" class="form-control" required value="<?= e($cg->name) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_slug_<?= (int) $cg->id ?>"><?= _e('admin.service_centers.field_slug') ?></label>
                    <input type="text" id="edit_cg_slug_<?= (int) $cg->id ?>" name="slug" class="form-control" required value="<?= e($cg->slug) ?>">
                </div>

                <div class="form-group">
                    <label for="edit_cg_desc_<?= (int) $cg->id ?>"><?= _e('admin.common.description') ?></label>
                    <textarea id="edit_cg_desc_<?= (int) $cg->id ?>" name="description" rows="2" class="form-control"><?= e($cg->description ?? '') ?></textarea>
                </div>

                <div class="form-group">
                    <label for="edit_cg_members_<?= (int) $cg->id ?>"><?= _e('admin.service_centers.group_field_members_ed') ?></label>
                    <select id="edit_cg_members_<?= (int) $cg->id ?>" name="member_user_ids[]" class="form-control" multiple data-searchable="true" data-placeholder="<?= _e('admin.service_centers.group_members_ph') ?>">
                        <?php foreach ($staffUsers as $staff): ?>
                            <?php $isMember = in_array($staff->id, $cg->memberUserIds, true); ?>
                            <option value="<?= (int) $staff->id ?>" data-badge="<?= e($staff->fullName()) ?>" <?= $isMember ? 'selected' : '' ?>>
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>, <?= e($staff->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex-between adm-sc-dialog-footer">
                    <button type="button" class="btn btn-outline" data-sc-dialog-close="dialog-edit-group-<?= (int) $cg->id ?>"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-secondary"><?= _e('admin.service_centers.group_btn_save') ?></button>
                </div>
            </form>
        </dialog>
    <?php endforeach; ?>
<?php endif; ?>
