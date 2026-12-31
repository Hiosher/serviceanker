<?php
declare(strict_types=1);

use App\Core\Session;
use App\Enums\Priority;
use App\Enums\TicketType;

/**
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<string> $categories
 * @var TicketType|null $selectedType
 * @var string $selectedStatus
 * @var string $selectedCategory
 */

$canManage = Session::hasPermission('template.manage') && !is_revisor();
$canManageChangeTemplates = is_module_enabled('change_management') && Session::hasPermission('change.manage') && !is_revisor();
$csrfToken = Session::getCsrfToken();
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('admin_templates.templates.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($templates)]) ?></span>
    </div>
    <?php if ($canManage || $canManageChangeTemplates): ?>
        <div class="page-toolbar-right action-group">
            <?php if ($canManageChangeTemplates): ?>
                <a href="/admin/change-templates" class="btn btn-outline btn-sm">
                    <?= svg_icon('calendar') ?> <?= _e('navigation.items.change_configuration') ?>
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a href="/admin/templates/create?type=incident" class="btn btn-outline btn-sm">
                    <?= svg_icon('plus') ?> <?= _e('admin_templates.templates.index.btn_new_incident') ?>
                </a>
                <a href="/admin/templates/create?type=service_request" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> <?= _e('admin_templates.templates.index.btn_new_request') ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/admin/templates" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="filter_type"><?= _e('admin_templates.templates.index.filter_type_label') ?></label>
            <select id="filter_type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin_templates.templates.index.filter_type_all') ?></option>
                <option value="incident" <?= ($selectedType === TicketType::INCIDENT) ? 'selected' : '' ?>><?= _e('admin_templates.templates.index.filter_type_incidents') ?></option>
                <option value="service_request" <?= ($selectedType === TicketType::SERVICE_REQUEST) ? 'selected' : '' ?>><?= _e('admin_templates.templates.index.filter_type_requests') ?></option>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_status"><?= _e('admin_templates.common.status') ?></label>
            <select id="filter_status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin_templates.templates.index.filter_status_all') ?></option>
                <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>><?= _e('admin_templates.common.active') ?></option>
                <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>><?= _e('admin_templates.common.disabled') ?></option>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_category"><?= _e('admin_templates.common.category') ?></label>
            <select id="filter_category" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('admin_templates.templates.index.filter_category_all') ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e((string) $cat) ?>" <?= ($selectedCategory === $cat) ? 'selected' : '' ?>><?= e((string) $cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-secondary">
                <?= svg_icon('search') ?> <?= _e('admin_templates.common.filter') ?>
            </button>
            <?php if ($selectedType !== null || $selectedStatus !== '' || $selectedCategory !== ''): ?>
                <a href="/admin/templates" class="btn btn-sm btn-outline"><?= _e('admin_templates.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th class="adm-tpl-th-sort"><?= _e('admin_templates.common.sort_short') ?></th>
                        <th><?= _e('admin_templates.templates.index.th_template') ?></th>
                        <th><?= _e('admin_templates.templates.index.th_type') ?></th>
                        <th><?= _e('admin_templates.common.category') ?></th>
                        <th><?= _e('admin_templates.templates.index.th_default_priority') ?></th>
                        <th><?= _e('admin_templates.templates.index.th_custom_fields') ?></th>
                        <th><?= _e('admin_templates.templates.index.th_visibility') ?></th>
                        <th><?= _e('admin_templates.common.status') ?></th>
                        <?php if ($canManage): ?>
                            <th class="text-right"><?= _e('admin_templates.common.actions') ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($templates === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? 9 : 8 ?>" class="empty-cell">
                                <?= _e('admin_templates.templates.index.empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($templates as $t): ?>
                            <?php
                            $priorityBadgeClass = match ($t->defaultPriority) {
                                Priority::P1_CRITICAL => 'badge-priority-p1',
                                Priority::P2_HIGH     => 'badge-priority-p2',
                                Priority::P3_MEDIUM   => 'badge-priority-p3',
                                Priority::P4_LOW      => 'badge-priority-p4',
                            };
                            ?>
                            <tr class="<?= !$t->isActive ? 'adm-tpl-tr-inactive' : '' ?>">
                                <td class="text-mono text-muted"><?= (int) $t->sortOrder ?></td>
                                <td>
                                    <div class="adm-tpl-title-line">
                                        <strong><?= e((string) $t->name) ?></strong>
                                        <?php if ($t->getWorkflowSteps() !== []): ?>
                                            <span class="badge badge-info" title="<?= _e('admin_templates.templates.index.badge_workflow_title') ?>"><?= _e('admin_templates.templates.index.badge_workflow') ?></span>
                                        <?php elseif ($t->requiresApproval): ?>
                                            <span class="badge badge-warning" title="<?= _e('admin_templates.templates.index.badge_approval_title') ?>"><?= _e('admin_templates.templates.index.badge_approval') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="adm-tpl-meta-line">
                                        <code class="adm-tpl-slug"><?= e((string) $t->slug) ?></code>
                                        <?php if ($t->defaultTitlePrefix !== null && $t->defaultTitlePrefix !== ''): ?>
                                            <small class="text-muted" title="<?= _e('admin_templates.templates.index.prefix_title') ?>"><?= _e('admin_templates.templates.index.prefix_label') ?> <em><?= e((string) $t->defaultTitlePrefix) ?></em></small>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($t->description !== ''): ?>
                                        <div class="text-muted adm-tpl-desc-truncate">
                                            <?= e((string) $t->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->templateType === TicketType::INCIDENT): ?>
                                        <span class="badge badge-danger"><?= _e('admin_templates.templates.index.type_incident') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-info"><?= _e('admin_templates.templates.index.type_request') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e((string) $t->category) ?></span>
                                </td>
                                <td>
                                    <div>
                                        <span class="badge <?= e($priorityBadgeClass) ?>"><?= e($t->defaultPriority->label()) ?></span>
                                        <div class="text-muted adm-tpl-prio-meta">
                                            <?= _e('admin_templates.templates.index.priority_meta', [
                                                'impact'  => $t->defaultImpact->label(),
                                                'urgency' => $t->defaultUrgency->label(),
                                            ]) ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($t->formSchema !== []): ?>
                                        <span class="badge badge-info" title="<?= _e('admin_templates.templates.index.fields_count_title', ['count' => count($t->formSchema)]) ?>">
                                            <?= _e('admin_templates.templates.index.fields_count_badge', ['count' => count($t->formSchema)]) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted"><?= _e('admin_templates.templates.index.fields_none') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->isPublic): ?>
                                        <span class="badge badge-success" title="<?= _e('admin_templates.templates.index.visibility_portal_title') ?>"><?= _e('admin_templates.templates.index.visibility_portal') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral" title="<?= _e('admin_templates.templates.index.visibility_internal_title') ?>"><?= _e('admin_templates.templates.index.visibility_internal') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->isActive): ?>
                                        <span class="badge badge-success"><?= _e('admin_templates.common.active') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('admin_templates.common.disabled') ?></span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <?php
                                    $canManageRow = (!isset($manageableCenterIds) || $manageableCenterIds === null)
                                        || in_array((int) $t->defaultServiceCenterId, $manageableCenterIds, true);
                                    ?>
                                    <td class="text-right">
                                        <?php if ($canManageRow): ?>
                                            <div class="action-group">
                                                <a href="/admin/templates/<?= (int) $t->id ?>/edit" class="btn btn-sm btn-outline" title="<?= _e('admin_templates.common.edit') ?>">
                                                    <?= svg_icon('edit') ?>
                                                </a>

                                                <form method="post" action="/admin/templates/<?= (int) $t->id ?>/toggle" class="inline-form">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline" title="<?= $t->isActive ? _e('admin_templates.templates.index.action_deactivate_title') : _e('admin_templates.templates.index.action_activate_title') ?>">
                                                        <?= $t->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                    </button>
                                                </form>

                                                <form method="post" action="/admin/templates/<?= (int) $t->id ?>/delete" class="inline-form"
                                                      data-confirm="<?= _e('admin_templates.templates.index.delete_confirm', ['name' => (string) $t->name]) ?>"
                                                      data-confirm-title="<?= _e('admin_templates.templates.index.delete_confirm_title') ?>"
                                                      data-confirm-type="danger"
                                                      data-confirm-btn="<?= _e('admin_templates.common.delete') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin_templates.common.delete') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="badge badge-neutral"><?= _e('admin_templates.templates.index.read_only_other_center') ?></span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    $paginationItemCount = count($templates);
    require __DIR__ . '/../../partials/pagination.php';
    ?>
</div>
