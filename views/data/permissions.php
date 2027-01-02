<?php
declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Role;

/**
 * @var list<Role> $roles
 * @var Role|null $selectedRole
 * @var array<string, array{
 *     domain: \App\Enums\ImportExportDomain,
 *     module_enabled: bool,
 *     has_domain_import: bool,
 *     has_domain_export: bool,
 *     has_templates_perm: bool,
 *     is_granular: bool,
 *     entities: list<array{
 *         entity_type: string,
 *         label: string,
 *         can_import: bool,
 *         can_export: bool,
 *         can_manage_templates: bool,
 *         effective_import: bool,
 *         effective_export: bool,
 *         effective_templates: bool
 *     }>
 * }> $matrix
 * @var bool $canEditPolicies
 * @var string $activeTab
 */

$isSelectedAdmin = $selectedRole !== null && $selectedRole->slug === 'admin';
$isSelectedRevisor = $selectedRole !== null && $selectedRole->baseRole === UserRole::REVISOR;
$canModifySelectedRole = $canEditPolicies && $selectedRole !== null && !$isSelectedAdmin;
$canOpenRolesAdmin = \App\Core\Session::hasPermission('role.manage')
    || (string) \App\Core\Session::get('role_slug', 'requester') === 'admin';
?>
<div data-data-mgmt-root="true" data-data-policies-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <?php require __DIR__ . '/partials/tabs.php'; ?>
        </div>
        <?php if ($canOpenRolesAdmin): ?>
            <div class="page-toolbar-right action-group">
                <a href="/admin/roles" class="btn btn-outline btn-sm">
                    <?= svg_icon('shield') ?> <?= _e('admin_templates.data.policies.link_roles_admin') ?>
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/data/permissions" class="filter-bar">
            <div class="form-group filter-field">
                <label for="policy_role_id"><?= _e('admin_templates.data.policies.select_role_label') ?></label>
                <select id="policy_role_id" name="role_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= (int) $role->id ?>" <?= ($selectedRole !== null && $selectedRole->id === $role->id) ? 'selected' : '' ?>>
                            <?= e($role->name) ?> (<?= e($role->slug) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-sm btn-secondary"><?= svg_icon('search') ?> <?= _e('admin_templates.data.policies.btn_load_role') ?></button>
            </div>
        </form>
    </div>

    <?php if ($selectedRole === null): ?>
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-none"><?= _e('admin_templates.data.policies.no_roles') ?></p>
            </div>
        </div>
    <?php else: ?>
        <div class="card mb-lg">
            <div class="card-body">
                <div class="flex-between mb-sm">
                    <div class="inline-cluster gap-sm">
                        <strong><?= e($selectedRole->name) ?></strong>
                        <code class="text-mono"><?= e($selectedRole->slug) ?></code>
                        <?php if ($isSelectedAdmin): ?>
                            <span class="badge badge-info"><?= _e('admin_templates.data.policies.badge_admin_locked') ?></span>
                        <?php elseif ($isSelectedRevisor): ?>
                            <span class="badge badge-warning"><?= _e('admin_templates.data.policies.badge_revisor_readonly') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($canOpenRolesAdmin): ?>
                        <a href="<?= safe_href('/admin/access-overview?tab=entity&entity_type=role&entity_id=' . (int) $selectedRole->id) ?>" class="btn btn-ghost btn-sm">
                            <?= _e('admin_templates.data.policies.link_role_impact') ?>
                        </a>
                    <?php endif; ?>
                </div>
                <p class="form-hint mb-none"><?= _e('admin_templates.data.policies.hybrid_explanation') ?></p>
            </div>
        </div>

        <?php if ($canModifySelectedRole): ?>
            <?php foreach ($matrix as $domainKey => $domainData): ?>
                <?php if ($domainData['is_granular']): ?>
                    <form id="reset-policy-<?= e($domainKey) ?>"
                          method="post"
                          action="/data/permissions/reset"
                          class="is-hidden"
                          data-confirm="<?= _e('admin_templates.data.policies.reset_confirm', ['domain' => $domainData['domain']->label()]) ?>"
                          data-confirm-title="<?= _e('admin_templates.data.policies.reset_confirm_title') ?>">
                        <?= \App\Core\Csrf::fields() ?>
                        <input type="hidden" name="role_id" value="<?= (int) $selectedRole->id ?>">
                        <input type="hidden" name="domain" value="<?= e($domainKey) ?>">
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>

        <form method="post" action="/data/permissions" id="data-policies-form">
            <?= \App\Core\Csrf::fields() ?>
            <input type="hidden" name="role_id" value="<?= (int) $selectedRole->id ?>">

            <?php foreach ($matrix as $domainKey => $domainData): ?>
                <?php
                $domain = $domainData['domain'];
                $isGranular = (bool) $domainData['is_granular'];
                $domainEnabledForEdit = $canModifySelectedRole && $isGranular;
                ?>
                <div class="data-policy-domain-card"
                     data-policy-domain-card="<?= e($domainKey) ?>"
                     data-table-fullscreen-card="true"
                     data-fs-key="data_policy_<?= e($domainKey) ?>">
                    <div class="data-policy-domain-head">
                        <div class="inline-cluster gap-sm">
                            <strong><?= e($domain->label()) ?></strong>
                            <?php if (!$domainData['module_enabled']): ?>
                                <span class="badge badge-danger"><?= _e('admin_templates.data.policies.badge_module_disabled') ?></span>
                            <?php endif; ?>
                            <?php if ($isSelectedAdmin): ?>
                                <span class="badge badge-success"><?= _e('admin_templates.data.policies.mode_admin_full') ?></span>
                            <?php elseif ($isGranular): ?>
                                <span class="badge badge-warning" data-policy-mode-badge="true"><?= _e('admin_templates.data.policies.mode_granular') ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral" data-policy-mode-badge="true"><?= _e('admin_templates.data.policies.mode_default') ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="inline-cluster gap-sm">
                            <span class="badge <?= $domainData['has_domain_import'] ? 'badge-success' : 'badge-neutral' ?>">
                                <?= _e('admin_templates.data.policies.rbac_import') ?>: <?= $domainData['has_domain_import'] ? _e('common.yes') : _e('common.no') ?>
                            </span>
                            <span class="badge <?= $domainData['has_domain_export'] ? 'badge-success' : 'badge-neutral' ?>">
                                <?= _e('admin_templates.data.policies.rbac_export') ?>: <?= $domainData['has_domain_export'] ? _e('common.yes') : _e('common.no') ?>
                            </span>
                            <span class="badge <?= $domainData['has_templates_perm'] ? 'badge-info' : 'badge-neutral' ?>">
                                <?= _e('admin_templates.data.policies.rbac_templates') ?>: <?= $domainData['has_templates_perm'] ? _e('common.yes') : _e('common.no') ?>
                            </span>
                            <?php if ($canModifySelectedRole && $isGranular): ?>
                                <button type="submit" form="reset-policy-<?= e($domainKey) ?>" class="btn btn-xs btn-outline">
                                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_templates.data.policies.btn_reset_domain') ?>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($canModifySelectedRole): ?>
                        <div class="data-policy-toggle-bar">
                            <label class="irm-checkbox-label">
                                <input type="checkbox"
                                       name="configured_domains[]"
                                       value="<?= e($domainKey) ?>"
                                       data-policy-domain-toggle="<?= e($domainKey) ?>"
                                       <?= $isGranular ? 'checked' : '' ?>>
                                <span><?= _e('admin_templates.data.policies.toggle_granular_label') ?></span>
                            </label>
                        </div>
                    <?php endif; ?>

                    <div class="table-responsive">
                        <table class="table table-hover table-sm mb-none">
                            <thead>
                                <tr>
                                    <th><?= _e('admin_templates.data.policies.th_entity') ?></th>
                                    <th class="text-center"><?= _e('admin_templates.data.policies.th_import') ?></th>
                                    <th class="text-center"><?= _e('admin_templates.data.policies.th_export') ?></th>
                                    <th class="text-center"><?= _e('admin_templates.data.policies.th_templates') ?></th>
                                    <th><?= _e('admin_templates.data.policies.th_effective') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($domainData['entities'] as $ent): ?>
                                    <?php
                                    $entKey = $ent['entity_type'];
                                    $importDisabled = !$domainEnabledForEdit || $isSelectedRevisor || !$domainData['has_domain_import'];
                                    $exportDisabled = !$domainEnabledForEdit || !$domainData['has_domain_export'];
                                    $tplDisabled = !$domainEnabledForEdit || $isSelectedRevisor || !$domainData['has_templates_perm'] || (!$domainData['has_domain_import'] && !$domainData['has_domain_export']);
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($ent['label']) ?></strong>
                                            <div><code class="text-mono text-xs"><?= e($entKey) ?></code></div>
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   name="policies[<?= e($domainKey) ?>][<?= e($entKey) ?>][import]"
                                                   value="1"
                                                   data-policy-flag="import"
                                                   data-policy-rbac-allowed="<?= (!$isSelectedRevisor && $domainData['has_domain_import']) ? '1' : '0' ?>"
                                                   <?= $ent['can_import'] ? 'checked' : '' ?>
                                                   <?= $importDisabled ? 'disabled' : '' ?>
                                                   aria-label="<?= e($ent['label'] . ' – ' . __('admin_templates.data.policies.th_import')) ?>">
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   name="policies[<?= e($domainKey) ?>][<?= e($entKey) ?>][export]"
                                                   value="1"
                                                   data-policy-flag="export"
                                                   data-policy-rbac-allowed="<?= $domainData['has_domain_export'] ? '1' : '0' ?>"
                                                   <?= $ent['can_export'] ? 'checked' : '' ?>
                                                   <?= $exportDisabled ? 'disabled' : '' ?>
                                                   aria-label="<?= e($ent['label'] . ' – ' . __('admin_templates.data.policies.th_export')) ?>">
                                        </td>
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   name="policies[<?= e($domainKey) ?>][<?= e($entKey) ?>][templates]"
                                                   value="1"
                                                   data-policy-flag="templates"
                                                   data-policy-rbac-allowed="<?= (!$isSelectedRevisor && $domainData['has_templates_perm'] && ($domainData['has_domain_import'] || $domainData['has_domain_export'])) ? '1' : '0' ?>"
                                                   <?= $ent['can_manage_templates'] ? 'checked' : '' ?>
                                                   <?= $tplDisabled ? 'disabled' : '' ?>
                                                   aria-label="<?= e($ent['label'] . ' – ' . __('admin_templates.data.policies.th_templates')) ?>">
                                        </td>
                                        <td>
                                            <div class="inline-cluster gap-xs">
                                                <?php if ($ent['effective_import']): ?>
                                                    <span class="badge badge-success"><?= _e('admin_templates.data.policies.eff_import') ?></span>
                                                <?php endif; ?>
                                                <?php if ($ent['effective_export']): ?>
                                                    <span class="badge badge-info"><?= _e('admin_templates.data.policies.eff_export') ?></span>
                                                <?php endif; ?>
                                                <?php if ($ent['effective_templates']): ?>
                                                    <span class="badge badge-neutral"><?= _e('admin_templates.data.policies.eff_templates') ?></span>
                                                <?php endif; ?>
                                                <?php if (!$ent['effective_import'] && !$ent['effective_export'] && !$ent['effective_templates']): ?>
                                                    <span class="text-muted text-sm"><?= _e('admin_templates.data.policies.eff_none') ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                    $tableFooterTotal = count($domainData['entities']);
                    $tableFooterKey = 'data_policy_' . $domainKey;
                    require dirname(__DIR__) . '/partials/table_footer.php';
                    ?>
                </div>
            <?php endforeach; ?>

            <?php if ($canModifySelectedRole): ?>
                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= _e('admin_templates.data.policies.btn_save') ?>
                    </button>
                </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
