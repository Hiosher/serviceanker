<?php
declare(strict_types=1);

/**
 * @var string $activeTab
 * @var list<\App\Models\ServiceCenter> $centers
 * @var list<\App\Models\ServiceCenter> $activeCenters
 * @var list<\App\Models\User> $staffUsers
 * @var list<\App\Models\CustomGroup> $customGroups
 * @var list<string> $knownLdapGroups
 * @var array<int, list<int>> $assignedMap
 * @var array<int, list<int>> $directAssignedMap
 * @var array<int, list<\App\Models\ServiceCenterGroup>> $assignedGroupsMap
 * @var array<int, list<int>> $assignedCustomGroupMap
 * @var array<int, list<string>> $assignedLdapGroupMap
 * @var array<int, list<string>> $customGroupUsageMap
 * @var array<int, \App\Models\MailCenterProfile> $mailProfilesByCenterId
 * @var bool $canManageMail
 * @var bool $isGlobalCsatEnabled
 * @var array<string, mixed> $frontendState
 */
$canManage = \App\Core\Session::hasPermission('service_center.manage')
    && !is_revisor();
$csrfToken = \App\Core\Session::getCsrfToken();
$activeTab = ($activeTab ?? 'centers') === 'groups' ? 'groups' : 'centers';
$stateJson = (string) json_encode(
    $frontendState ?? [],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>

<?php if (isset($isGlobalCsatEnabled) && !$isGlobalCsatEnabled): ?>
    <div class="adm-sc-csat-banner mb-lg">
        <?= svg_icon('warning', ['class' => 'adm-sc-banner-icon']) ?>
        <span><strong><?= _e('admin.service_centers.csat_disabled_label') ?></strong> <?= _e('admin.service_centers.csat_disabled_prefix') ?> <a href="/admin/csat?tab=settings" class="adm-sc-banner-link"><?= _e('admin.service_centers.csat_disabled_link') ?></a>.</span>
    </div>
<?php endif; ?>

<div data-admin-service-routing="service-centers" data-sc-state="<?= e($stateJson) ?>">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral" id="adm-sc-toolbar-count">
                <?= $activeTab === 'groups'
                    ? _e('admin.service_centers.groups_count_badge', ['count' => count($customGroups)])
                    : _e('admin.service_centers.count_badge', ['count' => count($centers)]) ?>
            </span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($canManageMail): ?>
                <a href="/admin/mail?tab=center-profiles" class="btn btn-sm btn-outline">
                    <?= svg_icon('mail') ?> <?= _e('admin.service_centers.btn_mail_profiles') ?>
                </a>
            <?php endif; ?>
            <a href="/tickets" class="btn btn-sm btn-outline"><?= svg_icon('ticket') ?> <?= _e('admin.service_centers.btn_tickets') ?></a>
            <?php if ($canManage): ?>
                <button type="button"
                        id="btn-sc-toolbar-new-center"
                        class="btn btn-primary btn-sm<?= $activeTab === 'centers' ? '' : ' is-hidden' ?>"
                        data-sc-create-center="true">
                    <?= svg_icon('plus') ?> <?= _e('admin.service_centers.btn_new_center') ?>
                </button>
                <button type="button"
                        id="btn-sc-toolbar-new-group"
                        class="btn btn-primary btn-sm<?= $activeTab === 'groups' ? '' : ' is-hidden' ?>"
                        data-sc-create-group="true">
                    <?= svg_icon('plus') ?> <?= _e('admin.service_centers.group_btn_new') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <section class="card adm-sc-card-shell">
        <div class="adm-sc-tab-nav" role="tablist">
            <button type="button"
                    role="tab"
                    aria-selected="<?= $activeTab === 'centers' ? 'true' : 'false' ?>"
                    class="adm-sc-tab-btn<?= $activeTab === 'centers' ? ' active' : '' ?>"
                    data-sc-page-tab="centers">
                <?= svg_icon('layers') ?> <?= _e('admin.service_centers.tab_centers') ?>
                <span class="badge badge-neutral"><?= (int) count($centers) ?></span>
            </button>
            <button type="button"
                    role="tab"
                    aria-selected="<?= $activeTab === 'groups' ? 'true' : 'false' ?>"
                    class="adm-sc-tab-btn<?= $activeTab === 'groups' ? ' active' : '' ?>"
                    data-sc-page-tab="groups">
                <?= svg_icon('users') ?> <?= _e('admin.service_centers.tab_groups') ?>
                <span class="badge badge-neutral"><?= (int) count($customGroups) ?></span>
            </button>
        </div>

        <!-- Tab 1: Service-Center -->
        <div id="tab-sc-centers" class="adm-sc-tab-panel<?= $activeTab === 'centers' ? ' active' : '' ?>" role="tabpanel">
            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="admin_service_centers" data-fs-title="<?= _e('admin.service_centers.tab_centers') ?>">
            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('admin.service_centers.th_center') ?></th>
                            <th><?= _e('admin.service_centers.th_prefix') ?></th>
                            <th><?= _e('admin.service_centers.th_type_status') ?></th>
                            <th><?= _e('admin.service_centers.th_mail_profile') ?></th>
                            <th><?= _e('admin.service_centers.th_leads') ?></th>
                            <th><?= _e('admin.service_centers.th_agents_groups') ?></th>
                            <th><?= _e('admin.service_centers.th_tickets') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($centers === []): ?>
                            <tr>
                                <td colspan="8" class="empty-cell"><?= _e('admin.service_centers.empty') ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($centers as $c): ?>
                                <?php
                                $effectiveIds = $assignedMap[$c->id] ?? [];
                                $directIds = $directAssignedMap[$c->id] ?? [];
                                $effectiveLeadIds = $effectiveLeadMap[$c->id] ?? [];
                                $assignedGroups = $assignedGroupsMap[$c->id] ?? [];
                                $effectiveCount = count($effectiveIds);
                                $directCount = count($directIds);
                                $groupCount = count($assignedGroups);
                                $leadCount = count($effectiveLeadIds);
                                $isDecom = $c->isDecommissioned();
                                $mailProfile = $mailProfilesByCenterId[$c->id] ?? null;
                                $transferMode = $mailProfile?->transferNotificationMode ?? \App\Enums\TransferNotificationMode::AGENTS;
                                $primaryMailbox = $mailProfile?->inboundAccountEmail
                                    ?: ($mailProfile?->outboundAccountEmail ?: null);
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
                                            <span class="badge <?= e($c->supportLevel->badgeClass()) ?>" title="<?= e($c->supportLevel->label()) ?>">
                                                <?= e($c->supportLevel->shortLabel()) ?>
                                            </span>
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
                                    <td class="adm-sc-mail-cell">
                                        <div class="adm-sc-mail-primary">
                                            <?php if ($primaryMailbox !== null): ?>
                                                <span class="text-mono adm-sc-mail-addr"><?= e($primaryMailbox) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('admin.service_centers.mail_default_badge') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="adm-sc-mail-meta">
                                            <span class="badge <?= e($transferMode->badgeClass()) ?>"
                                                  title="<?= $transferMode === \App\Enums\TransferNotificationMode::DISTRIBUTION_EMAIL && !empty($mailProfile?->transferNotificationEmail) ? e($mailProfile->transferNotificationEmail) : e($transferMode->description()) ?>">
                                                <?= e($transferMode->label()) ?>
                                            </span>
                                            <?php if ($canManageMail): ?>
                                                <a href="<?= safe_href('/admin/mail/center-profiles/' . (int) $c->id . '/edit') ?>"
                                                   class="adm-sc-mail-link"
                                                   title="<?= _e('admin.service_centers.mail_profile_link_title') ?>">
                                                    <?= svg_icon('mail') ?> <?= _e('admin.service_centers.mail_profile_link') ?>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="adm-sc-leads-cell">
                                        <?php if ($leadCount === 0): ?>
                                            <span class="badge badge-warning" title="<?= _e('admin.service_centers.no_lead_title') ?>">
                                                <?= svg_icon('alert-triangle') ?> <?= _e('admin.service_centers.no_lead_badge') ?>
                                            </span>
                                        <?php else: ?>
                                            <div class="adm-sc-badges">
                                                <?php
                                                $shownLeads = 0;
                                                foreach ($effectiveLeadIds as $leadUid):
                                                    $leadObj = $staffById[$leadUid] ?? null;
                                                    if ($leadObj === null) {
                                                        continue;
                                                    }
                                                    $shownLeads++;
                                                    if ($shownLeads <= 2):
                                                ?>
                                                    <span class="badge badge-primary" title="<?= e($leadObj->email) ?>">
                                                        <?= svg_icon('shield') ?> <?= e($leadObj->fullName()) ?>
                                                    </span>
                                                <?php
                                                    endif;
                                                endforeach;
                                                if ($leadCount > 2):
                                                ?>
                                                    <span class="badge badge-info">
                                                        <?= _e('admin.service_centers.leads_more_count', ['count' => $leadCount - 2]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $agentsTooltip = __('admin.service_centers.agents_breakdown_title', [
                                            'direct' => $directCount,
                                            'groups' => $groupCount,
                                        ]);
                                        ?>
                                        <?php if ($canManage): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline"
                                                    data-sc-open-agents="<?= (int) $c->id ?>"
                                                    title="<?= e($agentsTooltip) ?>">
                                                <?= svg_icon('users') ?> <?= _e('admin.service_centers.agents_count', ['count' => $effectiveCount]) ?>
                                                <?php if ($groupCount > 0): ?>
                                                    <span class="badge badge-info">
                                                        <?= _e('admin.service_centers.groups_count', ['count' => $groupCount]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </button>
                                        <?php else: ?>
                                            <span class="adm-sc-contact" title="<?= e($agentsTooltip) ?>">
                                                <?= svg_icon('users') ?> <?= _e('admin.service_centers.agents_count', ['count' => $effectiveCount]) ?>
                                                <?php if ($groupCount > 0): ?>
                                                    <span class="badge badge-info">
                                                        <?= _e('admin.service_centers.groups_count', ['count' => $groupCount]) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?= safe_href('/tickets?center_id=' . (int) $c->id) ?>" class="text-mono" title="<?= _e('admin.service_centers.filter_tickets_title') ?>">
                                            <?= _e('admin.service_centers.open_tickets_count', ['count' => format_number((int) $c->openTicketCount)]) ?>
                                        </a>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php if ($canManage): ?>
                                            <div class="action-group">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline"
                                                        data-sc-edit-center="<?= (int) $c->id ?>"
                                                        title="<?= _e('admin.service_centers.btn_edit_title') ?>">
                                                    <?= svg_icon('edit') ?>
                                                </button>

                                                <?php if (!$isDecom): ?>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline text-danger"
                                                            data-sc-decom-center="<?= (int) $c->id ?>"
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
            <?php
            $tableFooterTotal = count($centers);
            $tableFooterKey = 'admin_service_centers';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
            </div>
        </div>

        <!-- Tab 2: Benutzerdefinierte Gruppen -->
        <div id="tab-sc-groups" class="adm-sc-tab-panel<?= $activeTab === 'groups' ? ' active' : '' ?>" role="tabpanel">
            <div class="adm-sc-groups-toolbar" data-fs-filter-target="admin_sc_groups">
                <div class="adm-sc-groups-search">
                    <input type="search"
                           id="sc-groups-filter-input"
                           class="form-control form-control-sm"
                           placeholder="<?= _e('admin.service_centers.groups_search_ph') ?>"
                           aria-label="<?= _e('admin.service_centers.groups_search_ph') ?>">
                </div>
            </div>

            <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="admin_sc_groups" data-fs-title="<?= _e('admin.service_centers.tab_groups') ?>" data-table-live-count="true">
            <div class="table-responsive">
                <table class="table table-hover mb-none" id="sc-groups-table">
                    <thead>
                        <tr>
                            <th><?= _e('admin.service_centers.th_group_name') ?></th>
                            <th><?= _e('admin.service_centers.th_group_members') ?></th>
                            <th><?= _e('admin.service_centers.th_group_usage') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($customGroups === []): ?>
                            <tr>
                                <td colspan="4" class="empty-cell"><?= _e('admin.service_centers.groups_empty') ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($customGroups as $cg): ?>
                                <?php
                                $usedCenters = $customGroupUsageMap[$cg->id] ?? [];
                                $searchKey = mb_strtolower($cg->name . ' ' . $cg->slug . ' ' . ($cg->description ?? '') . ' ' . implode(' ', $usedCenters));
                                ?>
                                <tr data-sc-group-row="<?= e($searchKey) ?>">
                                    <td>
                                        <strong><?= e($cg->name) ?></strong>
                                        <div class="text-mono text-muted adm-sc-meta"><?= _e('admin.service_centers.slug_prefix', ['slug' => $cg->slug]) ?></div>
                                        <?php if ($cg->description !== null && $cg->description !== ''): ?>
                                            <div class="text-muted adm-sc-desc"><?= e($cg->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-info">
                                            <?= _e('admin.service_centers.members_count', ['count' => (int) $cg->memberCount]) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($usedCenters === []): ?>
                                            <span class="text-muted"><?= _e('admin.service_centers.group_unused') ?></span>
                                        <?php else: ?>
                                            <div class="adm-sc-badges">
                                                <?php foreach ($usedCenters as $centerName): ?>
                                                    <span class="badge badge-neutral"><?= e($centerName) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php if ($canManage): ?>
                                            <div class="action-group">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline"
                                                        data-sc-edit-group="<?= (int) $cg->id ?>"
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
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="sc-groups-no-match-row" class="is-hidden" data-empty-row="true">
                                <td colspan="4" class="empty-cell"><?= _e('admin.service_centers.groups_no_match') ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $tableFooterTotal = count($customGroups);
            $tableFooterKey = 'admin_sc_groups';
            $tableFooterLiveCount = true;
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
            </div>
        </div>
    </section>

    <?php if ($canManage): ?>
        <!-- Modal 1: Service-Center anlegen / bearbeiten -->
        <div id="modal-sc-center" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="sc-center-modal-title">
            <div class="app-modal-dialog adm-sc-modal adm-sc-modal-md">
                <div class="adm-sc-modal-header">
                    <h3 id="sc-center-modal-title"><?= _e('admin.service_centers.create_modal_title') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-sc-center" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="form-sc-center" method="post" action="/admin/service-centers" class="adm-sc-modal-form">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-sc-modal-body">
                        <div class="adm-sc-form-stack">
                            <div class="form-group mb-none">
                                <label for="sc_center_name"><?= _e('admin.service_centers.field_name') ?></label>
                                <input type="text" id="sc_center_name" name="name" class="form-control" required minlength="2" maxlength="100"
                                       placeholder="<?= _e('admin.service_centers.field_name_ph') ?>">
                            </div>

                            <div class="adm-sc-grid-two">
                                <div class="form-group mb-none">
                                    <label for="sc_center_slug"><?= _e('admin.service_centers.field_slug') ?></label>
                                    <input type="text" id="sc_center_slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                                           pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.service_centers.field_slug_ph') ?>">
                                </div>

                                <div class="form-group mb-none">
                                    <label for="sc_center_prefix"><?= _e('admin.service_centers.field_prefix_create') ?></label>
                                    <input type="text" id="sc_center_prefix" name="code_prefix" class="form-control adm-sc-uppercase" required minlength="1" maxlength="10"
                                           placeholder="<?= _e('admin.service_centers.field_prefix_ph') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-none">
                                <label for="sc_center_support_level"><?= _e('admin.service_centers.field_support_level') ?></label>
                                <select id="sc_center_support_level" name="support_level" class="form-control">
                                    <?php foreach (\App\Enums\ServiceCenterSupportLevel::cases() as $lvl): ?>
                                        <option value="<?= e($lvl->value) ?>"><?= e($lvl->label()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-hint text-muted"><?= _e('admin.service_centers.field_support_level_hint') ?></small>
                            </div>

                            <div class="form-group mb-none">
                                <label for="sc_center_desc"><?= _e('admin.common.description') ?></label>
                                <textarea id="sc_center_desc" name="description" rows="2" class="form-control"></textarea>
                            </div>

                            <div id="sc-center-active-wrap" class="form-group mb-none">
                                <label class="radio-inline-label">
                                    <input type="checkbox" id="sc_center_active" name="is_active" value="1" checked>
                                    <span><?= _e('admin.common.activate') ?></span>
                                </label>
                            </div>

                            <div class="adm-sc-options-group">
                                <label class="adm-sc-check-item">
                                    <input type="checkbox" id="sc_center_confidential" name="is_confidential" value="1">
                                    <span>
                                        <strong><?= svg_icon('lock') ?> <?= _e('admin.service_centers.opt_confidential_title') ?></strong>
                                        <span class="adm-sc-check-hint"><?= _e('admin.service_centers.opt_confidential_hint') ?></span>
                                    </span>
                                </label>

                                <label class="adm-sc-check-item">
                                    <input type="hidden" name="allow_requester_co_requesters_present" value="1">
                                    <input type="checkbox" id="sc_center_allow_co_requesters" name="allow_requester_co_requesters" value="1" checked>
                                    <span>
                                        <strong><?= svg_icon('users') ?> <?= _e('admin.service_centers.opt_allow_co_requesters_title') ?></strong>
                                        <span class="adm-sc-check-hint"><?= _e('admin.service_centers.opt_allow_co_requesters_hint') ?></span>
                                    </span>
                                </label>

                                <label class="adm-sc-check-item">
                                    <input type="checkbox" id="sc_center_csat" name="is_csat_enabled" value="1">
                                    <span>
                                        <strong><?= svg_icon('star') ?> <?= _e('admin.service_centers.opt_csat_title') ?></strong>
                                        <span class="adm-sc-check-hint"><?= _e('admin.service_centers.opt_csat_hint') ?></span>
                                    </span>
                                </label>

                                <label class="adm-sc-check-item">
                                    <input type="checkbox" id="sc_center_ai" name="ai_enabled" value="1" checked>
                                    <span>
                                        <strong><?= svg_icon('sparkles') ?> <?= _e('admin.service_centers.opt_ai_title') ?></strong>
                                        <span class="adm-sc-check-hint"><?= _e('admin.service_centers.opt_ai_hint') ?></span>
                                    </span>
                                </label>
                            </div>

                            <div id="sc-center-mail-link-box" class="adm-sc-mail-hint-box is-hidden">
                                <div class="adm-sc-mail-hint-text">
                                    <?= svg_icon('mail') ?>
                                    <span><?= _e('admin.service_centers.mail_settings_hint') ?></span>
                                </div>
                                <?php if ($canManageMail): ?>
                                    <a id="sc-center-mail-link" href="/admin/mail?tab=center-profiles" class="btn btn-sm btn-outline">
                                        <?= svg_icon('external-link') ?> <?= _e('admin.service_centers.mail_profile_open_btn') ?>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="adm-sc-modal-footer">
                        <div class="form-actions">
                            <button type="button" class="btn btn-outline" data-modal-close="modal-sc-center"><?= _e('admin.common.cancel') ?></button>
                            <button type="submit" id="sc-center-submit-btn" class="btn btn-primary"><?= _e('admin.service_centers.btn_create_submit') ?></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 2: Teamleitung, Bearbeiter & Gruppen zuweisen (4 Tabs, F-080 / F-095) -->
        <div id="modal-sc-agents" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="sc-agents-modal-title">
            <div class="app-modal-dialog adm-sc-modal adm-sc-modal-xl">
                <div class="adm-sc-modal-header">
                    <h3 id="sc-agents-modal-title"><?= _e('admin.service_centers.agents_dialog_title', ['name' => '']) ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-sc-agents" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="form-sc-agents" method="post" action="/admin/service-centers/0/agents" class="adm-sc-modal-form">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-sc-modal-tabs" role="tablist">
                        <button type="button" role="tab" aria-selected="true" class="adm-sc-modal-tab-btn active" data-sc-agents-tab="leads">
                            <?= svg_icon('shield') ?> <?= _e('admin.service_centers.assign_tab_leads') ?>
                            <span class="badge badge-primary" id="sc-tab-count-leads">0</span>
                        </button>
                        <button type="button" role="tab" aria-selected="false" class="adm-sc-modal-tab-btn" data-sc-agents-tab="direct">
                            <?= svg_icon('user') ?> <?= _e('admin.service_centers.assign_tab_direct') ?>
                            <span class="badge badge-neutral" id="sc-tab-count-direct">0</span>
                        </button>
                        <button type="button" role="tab" aria-selected="false" class="adm-sc-modal-tab-btn" data-sc-agents-tab="groups">
                            <?= svg_icon('users') ?> <?= _e('admin.service_centers.assign_tab_groups') ?>
                            <span class="badge badge-neutral" id="sc-tab-count-groups">0</span>
                        </button>
                        <button type="button" role="tab" aria-selected="false" class="adm-sc-modal-tab-btn" data-sc-agents-tab="effective">
                            <?= svg_icon('check-circle') ?> <?= _e('admin.service_centers.assign_tab_effective') ?>
                            <span class="badge badge-info" id="sc-tab-count-effective">0</span>
                        </button>
                    </div>

                    <div class="adm-sc-modal-body">
                        <!-- Sub-Tab 1: Direkte Teamleitung (Dual-List, F-095) -->
                        <div id="sc-agents-panel-leads" class="adm-sc-modal-panel active" role="tabpanel">
                            <div id="sc-direct-leads-dual-list"></div>
                        </div>

                        <!-- Sub-Tab 2: Direkte Bearbeiter (Dual-List) -->
                        <div id="sc-agents-panel-direct" class="adm-sc-modal-panel" role="tabpanel">
                            <div id="sc-direct-agents-dual-list"></div>
                        </div>

                        <!-- Sub-Tab 2: Benutzerdefinierte Gruppen & LDAP-Gruppen -->
                        <div id="sc-agents-panel-groups" class="adm-sc-modal-panel" role="tabpanel">
                            <div class="adm-sc-groups-assign-grid">
                                <div class="adm-sc-checklist-card">
                                    <div class="adm-sc-checklist-head">
                                        <strong><?= _e('admin.service_centers.label_custom_groups') ?></strong>
                                        <span class="badge badge-neutral" id="sc-custom-groups-selected-count">0</span>
                                    </div>
                                    <div class="adm-sc-checklist-search">
                                        <input type="search"
                                               id="sc-assign-custom-group-search"
                                               class="form-control form-control-sm"
                                               placeholder="<?= _e('admin.service_centers.search_custom_groups_ph') ?>"
                                               aria-label="<?= _e('admin.service_centers.search_custom_groups_ph') ?>">
                                    </div>
                                    <div id="sc-assign-custom-groups-list" class="adm-sc-checklist-body"></div>
                                </div>

                                <div class="adm-sc-checklist-card">
                                    <div class="adm-sc-checklist-head">
                                        <strong><?= _e('admin.service_centers.label_ldap_groups') ?></strong>
                                        <span class="badge badge-neutral" id="sc-ldap-groups-selected-count">0</span>
                                    </div>
                                    <div class="adm-sc-checklist-search">
                                        <input type="search"
                                               id="sc-assign-ldap-group-search"
                                               class="form-control form-control-sm"
                                               placeholder="<?= _e('admin.service_centers.search_ldap_groups_ph') ?>"
                                               aria-label="<?= _e('admin.service_centers.search_ldap_groups_ph') ?>">
                                    </div>
                                    <div id="sc-assign-ldap-groups-list" class="adm-sc-checklist-body"></div>
                                    <div class="adm-sc-ldap-add-bar">
                                        <input type="text"
                                               id="sc-assign-new-ldap-input"
                                               class="form-control form-control-sm"
                                               placeholder="<?= _e('admin.service_centers.new_ldap_group_ex_ph') ?>"
                                               aria-label="<?= _e('admin.service_centers.new_ldap_group_ex_ph') ?>">
                                        <button type="button" id="sc-assign-add-ldap-btn" class="btn btn-sm btn-outline">
                                            <?= svg_icon('plus') ?> <?= _e('admin.service_centers.btn_add_ldap_group') ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sub-Tab 3: Effektiv zugewiesen (Live Read-Only Übersicht) -->
                        <div id="sc-agents-panel-effective" class="adm-sc-modal-panel" role="tabpanel">
                            <div class="adm-sc-effective-controls">
                                <input type="search"
                                       id="sc-effective-search"
                                       class="form-control form-control-sm"
                                       placeholder="<?= _e('admin.service_centers.effective_search_ph') ?>"
                                       aria-label="<?= _e('admin.service_centers.effective_search_ph') ?>">
                            </div>
                            <div id="sc-effective-ldap-note" class="adm-sc-effective-note is-hidden"></div>
                            <div id="sc-effective-list" class="adm-sc-effective-list"></div>
                        </div>
                    </div>

                    <div class="adm-sc-modal-footer">
                        <div class="form-actions">
                            <button type="button" class="btn btn-outline" data-modal-close="modal-sc-agents"><?= _e('admin.common.cancel') ?></button>
                            <button type="submit" class="btn btn-primary"><?= _e('admin.service_centers.btn_save_assignments') ?></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 3: Service-Center außer Betrieb nehmen -->
        <div id="modal-sc-decom" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="sc-decom-modal-title">
            <div class="app-modal-dialog adm-sc-modal adm-sc-modal-md adm-sc-modal-danger">
                <div class="adm-sc-modal-header">
                    <h3 id="sc-decom-modal-title" class="text-danger adm-sc-heading-icon">
                        <?= svg_icon('power') ?> <span id="sc-decom-modal-title-text"><?= _e('admin.service_centers.decom_dialog_title', ['name' => '']) ?></span>
                    </h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-sc-decom" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="form-sc-decom" method="post" action="/admin/service-centers/0/decommission" class="adm-sc-modal-form">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-sc-modal-body">
                        <div class="adm-sc-form-stack">
                            <p class="adm-sc-decom-intro"><?= _e('admin.service_centers.decom_intro') ?></p>

                            <div id="sc-decom-open-alert" class="adm-sc-decom-alert is-hidden">
                                <div class="adm-sc-decom-alert-title">
                                    <?= svg_icon('warning') ?> <span id="sc-decom-open-warning-text"></span>
                                </div>
                                <div class="adm-sc-decom-alert-text"><?= _e('admin.service_centers.decom_open_hint') ?></div>

                                <div class="form-group mb-none">
                                    <label for="sc_decom_target_center" class="text-danger"><?= _e('admin.service_centers.decom_target_label') ?></label>
                                    <select id="sc_decom_target_center" name="target_center_id" class="form-control adm-sc-select-danger" data-no-search="true">
                                        <option value=""><?= _e('admin.service_centers.decom_target_ph') ?></option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-group mb-none">
                                <label for="sc_decom_reason"><?= _e('admin.service_centers.decom_reason_label') ?></label>
                                <textarea id="sc_decom_reason" name="reason" rows="2" class="form-control"
                                          placeholder="<?= _e('admin.service_centers.decom_reason_ph') ?>"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="adm-sc-modal-footer">
                        <div class="form-actions">
                            <button type="button" class="btn btn-outline" data-modal-close="modal-sc-decom"><?= _e('admin.common.cancel') ?></button>
                            <button type="submit" class="btn btn-danger">
                                <?= svg_icon('power') ?> <?= _e('admin.service_centers.decom_submit_btn') ?>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 4: Benutzerdefinierte Gruppe anlegen / bearbeiten (mit Dual-List) -->
        <div id="modal-sc-group" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="sc-group-modal-title">
            <div class="app-modal-dialog adm-sc-modal adm-sc-modal-xl">
                <div class="adm-sc-modal-header">
                    <h3 id="sc-group-modal-title"><?= _e('admin.service_centers.groups_create_heading') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-sc-group" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="form-sc-group" method="post" action="/admin/service-centers/groups" class="adm-sc-modal-form">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-sc-modal-body">
                        <div class="adm-sc-form-stack">
                            <div class="adm-sc-grid-two">
                                <div class="form-group mb-none">
                                    <label for="sc_group_name"><?= _e('admin.service_centers.group_field_name') ?></label>
                                    <input type="text" id="sc_group_name" name="name" class="form-control" required minlength="2" maxlength="100"
                                           placeholder="<?= _e('admin.service_centers.group_field_name_ph') ?>">
                                </div>

                                <div class="form-group mb-none">
                                    <label for="sc_group_slug"><?= _e('admin.service_centers.group_field_slug_create') ?></label>
                                    <input type="text" id="sc_group_slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                                           pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.service_centers.group_field_slug_ph') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-none">
                                <label for="sc_group_desc"><?= _e('admin.common.description') ?></label>
                                <textarea id="sc_group_desc" name="description" rows="2" class="form-control"
                                          placeholder="<?= _e('admin.service_centers.group_field_desc_ph') ?>"></textarea>
                            </div>

                            <div class="form-group mb-none">
                                <label><?= _e('admin.service_centers.group_field_members_ed') ?></label>
                                <div id="sc-group-members-dual-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="adm-sc-modal-footer">
                        <div class="form-actions">
                            <button type="button" class="btn btn-outline" data-modal-close="modal-sc-group"><?= _e('admin.common.cancel') ?></button>
                            <button type="submit" id="sc-group-submit-btn" class="btn btn-primary"><?= _e('admin.service_centers.group_btn_create') ?></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
