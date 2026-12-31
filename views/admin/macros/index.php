<?php
declare(strict_types=1);

use App\Enums\Impact;
use App\Enums\MacroActionType;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Models\CannedResponse;
use App\Models\ServiceCenter;
use App\Models\TicketMacro;
use App\Models\User;

/**
 * @var list<TicketMacro> $macros
 * @var list<CannedResponse> $cannedResponses
 * @var list<ServiceCenter> $serviceCenters
 * @var list<User> $assignableStaff
 * @var list<MacroActionType> $actionTypes
 * @var list<TicketStatus> $statuses
 * @var list<Impact> $impacts
 * @var list<Urgency> $urgencies
 * @var array<string, string> $placeholders
 * @var ?TicketMacro $editMacro
 * @var ?int $selectedCenterId
 * @var bool $canManage
 */

$macros           = $macros ?? [];
$cannedResponses  = $cannedResponses ?? [];
$serviceCenters   = $serviceCenters ?? [];
$assignableStaff  = $assignableStaff ?? [];
$actionTypes      = $actionTypes ?? MacroActionType::cases();
$statuses         = $statuses ?? TicketStatus::cases();
$impacts          = $impacts ?? Impact::cases();
$urgencies        = $urgencies ?? Urgency::cases();
$placeholders     = $placeholders ?? [];
$editMacro        = $editMacro ?? null;
$selectedCenterId = $selectedCenterId ?? null;
$canManage           = ($canManage ?? false) && !is_revisor();
$isSystemAdmin       = $isSystemAdmin ?? (\App\Core\Session::get('role_slug') === 'admin');
$manageableCenterIds = $manageableCenterIds ?? null;
$manageableCenters   = $isSystemAdmin
    ? $serviceCenters
    : array_values(array_filter(
        $serviceCenters,
        static fn(ServiceCenter $sc): bool => is_array($manageableCenterIds) && in_array($sc->id, $manageableCenterIds, true)
    ));
$canCreateNew        = $canManage && ($isSystemAdmin || $manageableCenters !== []);
$canViewCanned       = \App\Core\Session::hasPermission('canned_response.view') || \App\Core\Session::hasPermission('canned_response.manage');
$csrfToken           = \App\Core\Session::getCsrfToken();

$initialActions = [];
if ($editMacro !== null && $editMacro->actions !== []) {
    foreach ($editMacro->actions as $act) {
        $initialActions[] = [
            'action_type'  => $act->actionType->value,
            'action_value' => $act->actionValue,
            'sort_order'   => $act->sortOrder,
        ];
    }
} else {
    $initialActions = [
        [
            'action_type'  => MacroActionType::SET_STATUS->value,
            'action_value' => ['status' => TicketStatus::PENDING_CUSTOMER->value],
            'sort_order'   => 0,
        ],
        [
            'action_type'  => MacroActionType::ASSIGN_USER->value,
            'action_value' => ['assign_to' => 'current_user'],
            'sort_order'   => 1,
        ],
        [
            'action_type'  => MacroActionType::ADD_COMMENT->value,
            'action_value' => ['body' => __('admin_templates.macros.default_comment_body'), 'is_internal' => false],
            'sort_order'   => 2,
        ],
    ];
}

$statusOptionsJson = json_encode(
    array_map(static fn(TicketStatus $s): array => ['value' => $s->value, 'label' => $s->label()], $statuses),
    JSON_UNESCAPED_UNICODE
);
$staffOptionsJson = json_encode(
    array_map(static fn(User $u): array => ['id' => $u->id, 'name' => $u->fullName()], $assignableStaff),
    JSON_UNESCAPED_UNICODE
);
$scOptionsJson = json_encode(
    array_map(static fn(ServiceCenter $sc): array => ['id' => $sc->id, 'name' => $sc->name], $serviceCenters),
    JSON_UNESCAPED_UNICODE
);
$crOptionsJson = json_encode(
    array_map(static fn(CannedResponse $cr): array => ['id' => $cr->id, 'title' => $cr->title, 'shortcut' => $cr->shortcut], $cannedResponses),
    JSON_UNESCAPED_UNICODE
);
$initialActionsJson = json_encode($initialActions, JSON_UNESCAPED_UNICODE);
?>
<div id="admin-macros-root">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('admin_templates.macros.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($macros)]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <?php if ($canViewCanned): ?>
                <a href="/admin/canned-responses" class="btn btn-outline btn-sm">
                    <?= svg_icon('file-text') ?> <?= _e('admin_templates.macros.index.link_canned_responses') ?> <?= svg_icon('arrow-right') ?>
                </a>
            <?php endif; ?>
            <?php if ($canCreateNew): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-macro-form">
                    <?= svg_icon('plus') ?> <?= _e('admin_templates.macros.index.btn_new') ?>
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card filter-card mb-lg">
        <form method="get" action="/admin/macros" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>
            <div class="form-group filter-field">
                <label for="filter-macro-sc"><?= _e('admin_templates.macros.index.filter_sc_label') ?></label>
                <select id="filter-macro-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('admin_templates.macros.index.filter_sc_all') ?></option>
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= (int) $sc->id ?>" <?= $selectedCenterId === $sc->id ? 'selected' : '' ?>>
                            <?= e((string) $sc->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('admin_templates.common.filter') ?></button>
                <?php if ($selectedCenterId !== null): ?>
                    <a href="/admin/macros" class="btn btn-outline btn-sm"><?= _e('admin_templates.common.reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <section class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('admin_templates.macros.index.th_name_desc') ?></th>
                                <th><?= _e('admin_templates.macros.index.th_scope') ?></th>
                                <th><?= _e('admin_templates.macros.index.th_action_chain') ?></th>
                                <th><?= _e('admin_templates.common.status') ?></th>
                                <?php if ($canManage): ?>
                                    <th class="text-right"><?= _e('admin_templates.common.actions') ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($macros === []): ?>
                                <tr>
                                    <td colspan="<?= $canManage ? 5 : 4 ?>" class="empty-cell">
                                        <?= _e('admin_templates.macros.index.empty') ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($macros as $macro): ?>
                                    <tr>
                                        <td class="adm-macro-name-cell">
                                            <div class="text-bold"><?= e((string) $macro->name) ?></div>
                                            <?php if ($macro->description !== null): ?>
                                                <div class="text-muted adm-macro-desc"><?= e((string) $macro->description) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-neutral">
                                                <?php if ($macro->isGlobal()): ?>
                                                    <?= svg_icon('globe', ['class' => 'adm-macro-scope-icon']) ?> <?= _e('admin_templates.common.global') ?>
                                                <?php else: ?>
                                                    <?= svg_icon('building', ['class' => 'adm-macro-scope-icon']) ?> <?= $macro->serviceCenterName !== null ? e((string) $macro->serviceCenterName) : _e('admin_templates.common.center_fallback', ['id' => (int) $macro->serviceCenterId]) ?>
                                                <?php endif; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="adm-macro-badge-list">
                                                <?php foreach ($macro->actions as $idx => $act): ?>
                                                    <span class="badge <?= e((string) $act->actionType->badgeClass()) ?>">
                                                        <?= (int) ($idx + 1) ?>. <?= e((string) $act->summary()) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if ($macro->isActive): ?>
                                                <span class="badge badge-success"><?= _e('admin_templates.common.active') ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-neutral"><?= _e('admin_templates.common.inactive') ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($canManage): ?>
                                            <?php
                                            $canManageRow = $isSystemAdmin
                                                || ($macro->serviceCenterId !== null && is_array($manageableCenterIds) && in_array($macro->serviceCenterId, $manageableCenterIds, true));
                                            ?>
                                            <td class="text-right adm-macro-actions-cell">
                                                <?php if ($canManageRow): ?>
                                                    <div class="action-group">
                                                        <a href="/admin/macros?edit=<?= (int) $macro->id ?>" class="btn btn-outline btn-xs">
                                                            <?= svg_icon('edit') ?> <?= _e('admin_templates.common.edit') ?>
                                                        </a>
                                                        <form method="post" action="/admin/macros/<?= (int) $macro->id ?>/toggle" class="inline-form">
                                                            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                            <input type="hidden" name="is_active" value="<?= $macro->isActive ? '0' : '1' ?>">
                                                            <button type="submit" class="btn btn-outline btn-xs">
                                                                <?= $macro->isActive ? _e('admin_templates.common.deactivate') : _e('admin_templates.common.activate') ?>
                                                            </button>
                                                        </form>
                                                        <form method="post" action="/admin/macros/<?= (int) $macro->id ?>/delete" class="inline-form"
                                                              data-confirm="<?= _e('admin_templates.macros.index.delete_confirm') ?>"
                                                              data-confirm-title="<?= _e('admin_templates.macros.index.delete_confirm_title') ?>"
                                                              data-confirm-type="danger"
                                                              data-confirm-btn="<?= _e('admin_templates.common.delete') ?>">
                                                            <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                                                            <button type="submit" class="btn btn-outline btn-xs text-danger" title="<?= _e('admin_templates.common.delete') ?>">
                                                                <?= svg_icon('trash') ?>
                                                            </button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">–</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
        </div>
        <?php
        $paginationItemCount = count($macros);
        require __DIR__ . '/../../partials/pagination.php';
        ?>
    </section>

    <?php if ($canCreateNew): ?>
        <div id="modal-macro-form"
             class="app-modal-overlay"
             data-modal-overlay="true"<?= $editMacro !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/macros"' : '' ?>
             role="dialog"
             aria-modal="true"
             aria-labelledby="macroModalTitle">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="macroModalTitle" class="mt-none mb-none"><?= $editMacro !== null ? _e('admin_templates.macros.modal.title_edit') : _e('admin_templates.macros.modal.title_create') ?></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-macro-form" aria-label="<?= _e('admin_templates.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form method="post"
                      id="macro-builder-form"
                      action="<?= $editMacro !== null ? '/admin/macros/' . (int) $editMacro->id : '/admin/macros' ?>"
                      class="form-stack"
                      data-initial-actions="<?= e((string) $initialActionsJson) ?>"
                      data-status-options="<?= e((string) $statusOptionsJson) ?>"
                      data-staff-options="<?= e((string) $staffOptionsJson) ?>"
                      data-sc-options="<?= e((string) $scOptionsJson) ?>"
                      data-cr-options="<?= e((string) $crOptionsJson) ?>">
                    <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="macro-name"><?= _e('admin_templates.macros.modal.field_name') ?></label>
                        <input type="text" id="macro-name" name="name" class="form-control" required maxlength="150"
                               value="<?= e((string) ($editMacro?->name ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.macros.modal.field_name_ph') ?>">
                    </div>

                    <div class="form-group mb-none">
                        <label for="macro-desc"><?= _e('admin_templates.macros.modal.field_desc') ?></label>
                        <input type="text" id="macro-desc" name="description" class="form-control" maxlength="255"
                               value="<?= e((string) ($editMacro?->description ?? '')) ?>"
                               placeholder="<?= _e('admin_templates.macros.modal.field_desc_ph') ?>">
                    </div>

                    <div class="form-group mb-none">
                        <label for="macro-sc"><?= _e('admin_templates.macros.modal.field_scope') ?></label>
                        <select id="macro-sc" name="service_center_id" class="form-control" data-searchable="true"<?= $isSystemAdmin ? '' : ' required' ?>>
                            <?php if ($isSystemAdmin): ?>
                                <option value=""><?= _e('admin_templates.canned_responses.modal.scope_global_full') ?></option>
                            <?php endif; ?>
                            <?php foreach ($manageableCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>" <?= ($editMacro?->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                    <?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-none">
                        <div class="flex-between adm-macro-chain-head">
                            <label class="mb-none"><?= _e('admin_templates.macros.modal.field_actions') ?></label>
                            <button type="button" class="btn btn-outline btn-xs" id="btn-add-macro-step">
                                <?= svg_icon('plus') ?> <?= _e('admin_templates.macros.modal.btn_add_step') ?>
                            </button>
                        </div>
                        <div id="macro-steps-container" class="adm-macro-steps"></div>
                    </div>

                    <?php if ($placeholders !== []): ?>
                        <details class="cmdb-extra-details">
                            <summary><?= _e('admin_templates.canned_responses.modal.placeholders_summary') ?></summary>
                            <div class="adm-cr-placeholder-list mt-sm">
                                <?php foreach ($placeholders as $phKey => $phDesc): ?>
                                    <div class="adm-cr-placeholder-item">
                                        <button type="button" class="btn btn-outline btn-xs text-mono"
                                                data-macro-insert-placeholder="<?= e((string) $phKey) ?>">
                                            <?= e((string) $phKey) ?>
                                        </button>
                                        <span class="text-muted adm-cr-placeholder-desc"><?= e((string) $phDesc) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>

                    <div class="form-group mb-none">
                        <label class="adm-macro-check-label">
                            <input type="checkbox" name="is_active" value="1" <?= ($editMacro === null || $editMacro->isActive) ? 'checked' : '' ?>>
                            <span><?= _e('admin_templates.macros.modal.field_active') ?></span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-macro-form"><?= _e('admin_templates.common.cancel') ?></button>
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= $editMacro !== null ? _e('admin_templates.macros.modal.btn_save_edit') : _e('admin_templates.macros.modal.btn_save_create') ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
