<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\CustomGroup> $customGroups
 * @var array<int, array{
 *     service_centers: list<array{id: int, name: string, member_role: string}>,
 *     ticket_templates: list<array{id: int, name: string}>,
 *     change_templates: list<array{id: int, name: string}>,
 *     irm_entitlements: list<array{id: int, name: string, ci_name: string}>,
 *     active_collaborations: int,
 *     total_references: int,
 *     has_warning: bool
 * }> $usageSummary
 * @var bool $canManage
 * @var array<string, mixed> $frontendState
 */

$csrfToken = \App\Core\Session::getCsrfToken();
$stateJson = (string) json_encode(
    $frontendState ?? [],
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<div data-admin-custom-groups="true" data-groups-state="<?= e($stateJson) ?>">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral">
                <?= _e('admin.service_centers.groups_count_badge', ['count' => count($customGroups)]) ?>
            </span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/admin/access-overview?tab=impact&entity=group" class="btn btn-sm btn-outline">
                <?= svg_icon('git-branch') ?> <?= _e('navigation.items.access_overview') ?>
            </a>
            <?php if (\App\Core\Session::hasPermission('service_center.manage')): ?>
                <a href="/admin/service-centers" class="btn btn-sm btn-outline">
                    <?= svg_icon('layers') ?> <?= _e('navigation.items.service_centers') ?>
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-primary btn-sm" data-group-create="true">
                    <?= svg_icon('plus') ?> <?= _e('admin.service_centers.group_btn_new') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <section class="card" data-table-fullscreen-card="true" data-fs-key="admin_custom_groups" data-fs-title="<?= _e('admin.groups.page_title') ?>" data-table-live-count="true">
        <div class="adm-sc-groups-toolbar" data-fs-filter-target="admin_custom_groups">
            <div class="adm-sc-groups-search">
                <input type="search"
                       id="custom-groups-filter-input"
                       class="form-control form-control-sm"
                       placeholder="<?= _e('admin.service_centers.groups_search_ph') ?>"
                       aria-label="<?= _e('admin.service_centers.groups_search_ph') ?>">
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover mb-none" id="custom-groups-table">
                <thead>
                    <tr>
                        <th><?= _e('admin.service_centers.th_group_name') ?></th>
                        <th><?= _e('admin.common.status') ?></th>
                        <th><?= _e('admin.service_centers.th_group_members') ?></th>
                        <th><?= _e('admin.groups.th_usage_cross_domain') ?></th>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($customGroups === []): ?>
                        <tr>
                            <td colspan="5" class="empty-cell"><?= _e('admin.service_centers.groups_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customGroups as $cg): ?>
                            <?php
                            $uInfo = $usageSummary[$cg->id] ?? [
                                'service_centers'       => [],
                                'ticket_templates'      => [],
                                'change_templates'      => [],
                                'irm_entitlements'      => [],
                                'active_collaborations' => 0,
                                'total_references'      => 0,
                                'has_warning'           => false,
                            ];
                            $scNames = array_map(static fn(array $sc): string => $sc['name'], $uInfo['service_centers']);
                            $searchKey = mb_strtolower($cg->name . ' ' . $cg->slug . ' ' . ($cg->description ?? '') . ' ' . implode(' ', $scNames));
                            $wfCount = count($uInfo['ticket_templates']) + count($uInfo['change_templates']);
                            $irmCount = count($uInfo['irm_entitlements']);
                            ?>
                            <tr data-custom-group-row="<?= e($searchKey) ?>">
                                <td>
                                    <strong><?= e($cg->name) ?></strong>
                                    <div class="text-mono text-muted adm-sc-meta"><?= _e('admin.service_centers.slug_prefix', ['slug' => $cg->slug]) ?></div>
                                    <?php if ($cg->description !== null && $cg->description !== ''): ?>
                                        <div class="text-muted adm-sc-desc"><?= e($cg->description) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="cell-nowrap">
                                    <?php if ($cg->isActive): ?>
                                        <span class="badge badge-success"><?= _e('admin.common.active') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('admin.common.disabled') ?></span>
                                    <?php endif; ?>
                                    <?php if ($uInfo['has_warning']): ?>
                                        <div class="mt-xs">
                                            <span class="badge badge-warning" title="<?= _e('admin.groups.warning_referenced_hint') ?>">
                                                <?= svg_icon('alert-triangle') ?> <?= _e('admin.groups.badge_check_impact') ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="cell-nowrap">
                                    <span class="badge <?= $cg->memberCount > 0 ? 'badge-info' : 'badge-neutral' ?>">
                                        <?= _e('admin.service_centers.members_count', ['count' => (int) $cg->memberCount]) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($uInfo['total_references'] === 0): ?>
                                        <span class="text-muted"><?= _e('admin.service_centers.group_unused') ?></span>
                                    <?php else: ?>
                                        <div class="adm-sc-badges">
                                            <?php foreach ($uInfo['service_centers'] as $scRef): ?>
                                                <?php $isLeadRef = $scRef['member_role'] === \App\Enums\ServiceCenterMemberRole::LEAD->value; ?>
                                                <span class="badge <?= $isLeadRef ? 'badge-primary' : 'badge-neutral' ?>">
                                                    <?= svg_icon('layers') ?> <?= e($scRef['name']) ?>
                                                </span>
                                            <?php endforeach; ?>
                                            <?php if ($wfCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= svg_icon('sliders') ?> <?= _e('admin.groups.usage_workflows', ['count' => $wfCount]) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($irmCount > 0): ?>
                                                <span class="badge badge-info">
                                                    <?= svg_icon('shield') ?> <?= _e('admin.groups.usage_irm', ['count' => $irmCount]) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($uInfo['active_collaborations'] > 0): ?>
                                                <span class="badge badge-neutral">
                                                    <?= _e('admin.groups.usage_collaborations', ['count' => $uInfo['active_collaborations']]) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right cell-nowrap">
                                    <div class="action-group">
                                        <a href="<?= safe_href('/admin/access-overview?tab=impact&entity=group&id=' . (int) $cg->id) ?>"
                                           class="btn btn-sm btn-outline"
                                           title="<?= _e('admin.access_overview.inline.btn_impact_title') ?>">
                                            <?= svg_icon('git-branch') ?>
                                        </a>
                                        <?php if ($canManage): ?>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline"
                                                    data-group-edit="<?= (int) $cg->id ?>"
                                                    title="<?= _e('admin.service_centers.group_edit_title') ?>">
                                                <?= svg_icon('edit') ?>
                                            </button>
                                            <form method="post" action="/admin/groups/<?= (int) $cg->id ?>/delete" class="inline-form"
                                                  data-confirm="<?= _e($uInfo['total_references'] > 0 ? 'admin.groups.confirm_delete_referenced' : 'admin.service_centers.group_confirm_delete', ['name' => $cg->name, 'refs' => $uInfo['total_references']]) ?>"
                                                  data-confirm-title="<?= _e('admin.service_centers.group_delete_title') ?>">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin.service_centers.group_delete_title') ?>">
                                                    <?= svg_icon('trash') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="custom-groups-no-match-row" class="is-hidden" data-empty-row="true">
                            <td colspan="5" class="empty-cell"><?= _e('admin.service_centers.groups_no_match') ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($customGroups);
        $tableFooterKey = 'admin_custom_groups';
        $tableFooterLiveCount = true;
        require __DIR__ . '/../../partials/table_footer.php';
        ?>
    </section>

    <?php if ($canManage): ?>
        <!-- Modal: Benutzerdefinierte Gruppe anlegen / bearbeiten -->
        <div id="modal-custom-group" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="custom-group-modal-title">
            <div class="app-modal-dialog adm-sc-modal adm-sc-modal-xl">
                <div class="adm-sc-modal-header">
                    <h3 id="custom-group-modal-title"><?= _e('admin.service_centers.groups_create_heading') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-custom-group" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="form-custom-group" method="post" action="/admin/groups" class="adm-sc-modal-form">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="is_active_present" value="1">

                    <div class="adm-sc-modal-body">
                        <div class="adm-sc-form-stack">
                            <div class="adm-sc-grid-two">
                                <div class="form-group mb-none">
                                    <label for="cg_name"><?= _e('admin.service_centers.group_field_name') ?></label>
                                    <input type="text" id="cg_name" name="name" class="form-control" required minlength="2" maxlength="100"
                                           placeholder="<?= _e('admin.service_centers.group_field_name_ph') ?>">
                                </div>

                                <div class="form-group mb-none">
                                    <label for="cg_slug"><?= _e('admin.service_centers.group_field_slug_create') ?></label>
                                    <input type="text" id="cg_slug" name="slug" class="form-control" required minlength="2" maxlength="50"
                                           pattern="^[a-z0-9_-]+$" placeholder="<?= _e('admin.service_centers.group_field_slug_ph') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-none">
                                <label for="cg_desc"><?= _e('admin.common.description') ?></label>
                                <textarea id="cg_desc" name="description" rows="2" class="form-control"
                                          placeholder="<?= _e('admin.service_centers.group_field_desc_ph') ?>"></textarea>
                            </div>

                            <div class="form-group mb-none">
                                <label class="radio-inline-label">
                                    <input type="checkbox" id="cg_is_active" name="is_active" value="1" checked>
                                    <span><?= _e('admin.common.activate') ?></span>
                                </label>
                            </div>

                            <div class="form-group mb-none">
                                <label><?= _e('admin.service_centers.group_field_members_ed') ?></label>
                                <div id="custom-group-members-dual-list"></div>
                            </div>
                        </div>
                    </div>

                    <div class="adm-sc-modal-footer">
                        <div class="form-actions">
                            <button type="button" class="btn btn-outline" data-modal-close="modal-custom-group"><?= _e('admin.common.cancel') ?></button>
                            <button type="submit" id="custom-group-submit-btn" class="btn btn-primary"><?= _e('admin.service_centers.group_btn_create') ?></button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
