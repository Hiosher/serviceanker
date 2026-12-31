<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\MonitoredService> $services
 * @var list<\App\Models\ServiceIncidentBroadcast> $broadcasts
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var bool $canManage
 */
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ServiceHealthStatus;

$serviceCenters = $serviceCenters ?? [];
$cis = $cis ?? [];
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<div class="form-stack" data-admin-service-routing="services">
    <!-- 1. Meldungen & Wartungsfenster -->
    <section class="card" data-table-fullscreen-card="true" data-fs-key="admin_services_broadcasts">
        <div class="card-header flex-between">
            <h2><?= svg_icon('megaphone') ?> <?= _e('admin.services.broadcasts.heading', ['count' => count($broadcasts)]) ?></h2>
            <div class="action-group">
                <a href="/status" target="_blank" rel="noopener" class="btn btn-sm btn-outline"><?= svg_icon('globe') ?> <?= _e('admin.services.broadcasts.btn_status_page') ?></a>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-create-broadcast="true">
                        <?= svg_icon('plus') ?> <?= _e('admin.services.broadcasts.btn_new') ?>
                    </button>
                <?php endif; ?>
            </div>
        </div>

            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('admin.services.broadcasts.th_broadcast') ?></th>
                            <th><?= _e('admin.services.broadcasts.th_severity') ?></th>
                            <th><?= _e('admin.common.status') ?></th>
                            <th><?= _e('admin.services.broadcasts.th_window') ?></th>
                            <th><?= _e('admin.services.broadcasts.th_options') ?></th>
                            <th><?= _e('admin.services.broadcasts.th_subscribers') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($broadcasts === []): ?>
                            <tr>
                                <td colspan="7" class="empty-cell"><?= _e('admin.services.broadcasts.empty') ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($broadcasts as $bc): ?>
                                <?php
                                $sevIcon = match ($bc->severity) {
                                    BroadcastSeverity::INFO     => 'info',
                                    BroadcastSeverity::WARNING  => 'warning',
                                    BroadcastSeverity::CRITICAL => 'critical',
                                };
                                $sevBadgeSuffix = match ($bc->severity) {
                                    BroadcastSeverity::INFO     => 'info',
                                    BroadcastSeverity::WARNING  => 'warning',
                                    BroadcastSeverity::CRITICAL => 'danger',
                                };
                                $bcStatusSuffix = match ($bc->status) {
                                    BroadcastStatus::SCHEDULED     => 'info',
                                    BroadcastStatus::INVESTIGATING => 'danger',
                                    BroadcastStatus::IDENTIFIED    => 'warning',
                                    BroadcastStatus::MONITORING    => 'info',
                                    BroadcastStatus::RESOLVED      => 'success',
                                };
                                $excerpt = mb_strlen($bc->message) > 70
                                    ? mb_substr($bc->message, 0, 67) . '…'
                                    : $bc->message;
                                $bcJson = json_encode([
                                    'id'                 => $bc->id,
                                    'serviceId'          => $bc->serviceId,
                                    'title'              => $bc->title,
                                    'message'            => $bc->message,
                                    'severity'           => $bc->severity->value,
                                    'status'             => $bc->status->value,
                                    'startTime'          => format_local($bc->startTime, 'Y-m-d\TH:i'),
                                    'endTime'            => $bc->endTime !== null ? format_local($bc->endTime, 'Y-m-d\TH:i') : '',
                                    'pauseSla'           => $bc->pauseSla,
                                    'showBannerInPortal' => $bc->showBannerInPortal,
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($bc->title) ?></strong>
                                        <?php if ($bc->serviceName !== null): ?>
                                            <div class="text-muted adm-svc-meta"><?= _e('admin.services.broadcasts.service_prefix', ['name' => $bc->serviceName]) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted adm-svc-excerpt"><?= e($excerpt) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($sevBadgeSuffix) ?>">
                                            <?= svg_icon($sevIcon) ?> <?= e($bc->severity->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($bcStatusSuffix) ?>">
                                            <?= e($bc->status->label()) ?>
                                        </span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <div><strong><?= _e('admin.services.broadcasts.start_label') ?></strong> <?= e(format_datetime($bc->startTime)) ?></div>
                                        <?php if ($bc->endTime !== null): ?>
                                            <div><strong><?= _e('admin.services.broadcasts.end_label') ?></strong> <?= e(format_datetime($bc->endTime)) ?></div>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('admin.services.broadcasts.end_open') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <?php if ($bc->pauseSla): ?>
                                                <span class="badge badge-info" title="<?= _e('admin.services.broadcasts.badge_sla_paused_title') ?>"><?= svg_icon('pause') ?> <?= _e('admin.services.broadcasts.badge_sla_paused') ?></span>
                                            <?php endif; ?>
                                            <?php if ($bc->showBannerInPortal): ?>
                                                <span class="badge badge-warning" title="<?= _e('admin.services.broadcasts.badge_banner_title') ?>"><?= svg_icon('megaphone') ?> <?= _e('admin.services.broadcasts.badge_banner') ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="adm-svc-subscriber-cell">
                                        <span><?= svg_icon('bell') ?> <?= e(format_number((int) $bc->subscriberCount)) ?></span>
                                        <?php if ($bc->linkedTicketCount > 0): ?>
                                            <span class="text-muted">/</span>
                                            <span><?= svg_icon('ticket') ?> <?= e(format_number((int) $bc->linkedTicketCount)) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php
                                        $bcServiceCenterId = null;
                                        if ($bc->serviceId !== null) {
                                            foreach ($services as $srvMatch) {
                                                if ($srvMatch->id === $bc->serviceId) {
                                                    $bcServiceCenterId = $srvMatch->serviceCenterId;
                                                    break;
                                                }
                                            }
                                        }
                                        $canManageBcRow = $canManage && (
                                            (!isset($manageableCenterIds) || $manageableCenterIds === null)
                                            || ($bcServiceCenterId !== null && in_array($bcServiceCenterId, $manageableCenterIds, true))
                                        );
                                        ?>
                                        <?php if ($canManageBcRow): ?>
                                            <div class="action-group">
                                                <?php if ($bc->isActive()): ?>
                                                    <form method="post" action="/admin/services/broadcast/<?= (int) $bc->id ?>/resolve" class="inline-form"
                                                          data-confirm="<?= _e('admin.services.broadcasts.confirm_resolve') ?>"
                                                          data-confirm-title="<?= _e('admin.services.broadcasts.confirm_resolve_title') ?>"
                                                          data-confirm-type="primary"
                                                          data-confirm-btn="<?= _e('admin.services.broadcasts.btn_resolve') ?>">
                                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline text-success" title="<?= _e('admin.services.broadcasts.btn_resolve_title') ?>">
                                                            <?= svg_icon('check') ?> <?= _e('admin.services.broadcasts.btn_resolve') ?>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-edit-broadcast="<?= e((string) $bcJson) ?>"
                                                        title="<?= _e('admin.services.broadcasts.btn_edit_title') ?>">
                                                    <?= svg_icon('edit') ?>
                                                </button>

                                                <form method="post" action="/admin/services/broadcast/<?= (int) $bc->id ?>/delete" class="inline-form"
                                                      data-confirm="<?= _e('admin.services.broadcasts.confirm_delete') ?>"
                                                      data-confirm-title="<?= _e('admin.services.broadcasts.confirm_delete_title') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin.common.delete') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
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
            $tableFooterTotal = count($broadcasts);
            $tableFooterKey = 'admin_services_broadcasts';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </section>

        <!-- 2. Überwachte Dienste -->
        <section class="card" data-table-fullscreen-card="true" data-fs-key="admin_services_monitored">
            <div class="card-header flex-between">
                <h2><?= svg_icon('server') ?> <?= _e('admin.services.monitored.heading', ['count' => count($services)]) ?></h2>
                <?php if ($canManage): ?>
                    <button type="button" class="btn btn-secondary btn-sm" data-create-service="true">
                        <?= svg_icon('plus') ?> <?= _e('admin.services.monitored.btn_new') ?>
                    </button>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('admin.services.monitored.th_service') ?></th>
                            <th><?= _e('admin.services.monitored.th_center') ?></th>
                            <th><?= _e('admin.services.monitored.th_device') ?></th>
                            <th><?= _e('admin.common.status') ?></th>
                            <th><?= _e('admin.services.monitored.th_visibility') ?></th>
                            <th class="text-right"><?= _e('admin.common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($services === []): ?>
                            <tr>
                                <td colspan="6" class="empty-cell"><?= _e('admin.services.monitored.empty') ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($services as $srv): ?>
                                <?php
                                $srvBadgeSuffix = match ($srv->currentStatus) {
                                    ServiceHealthStatus::OPERATIONAL    => 'success',
                                    ServiceHealthStatus::DEGRADED       => 'warning',
                                    ServiceHealthStatus::PARTIAL_OUTAGE => 'warning',
                                    ServiceHealthStatus::MAJOR_OUTAGE   => 'danger',
                                    ServiceHealthStatus::MAINTENANCE    => 'info',
                                };
                                $srvJson = json_encode([
                                    'id'              => $srv->id,
                                    'serviceCenterId' => $srv->serviceCenterId,
                                    'name'            => $srv->name,
                                    'description'     => $srv->description ?? '',
                                    'currentStatus'   => $srv->currentStatus->value,
                                    'ciId'            => $srv->ciId,
                                    'displayOrder'    => $srv->displayOrder,
                                    'isVisiblePublic' => $srv->isVisiblePublic,
                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= e($srv->name) ?></strong>
                                        <?php if ($srv->description !== null && $srv->description !== ''): ?>
                                            <div class="text-muted adm-svc-meta"><?= e($srv->description) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-neutral"><?= e($srv->serviceCenterName ?? '–') ?></span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <?php if ($srv->ciName !== null && $srv->ciId !== null): ?>
                                            <a href="/cmdb/<?= (int) $srv->ciId ?>">
                                                <?= e($srv->ciNumber ?? '') ?> <?= e($srv->ciName) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('admin.services.monitored.no_device') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= e($srvBadgeSuffix) ?>">
                                            <?= svg_icon('status-dot') ?> <?= e($srv->currentStatus->label()) ?>
                                        </span>
                                    </td>
                                    <td class="adm-svc-meta">
                                        <?php if ($srv->isVisiblePublic): ?>
                                            <?= svg_icon('check', ['class' => 'text-success']) ?> <?= _e('admin.services.monitored.visibility_public') ?>
                                        <?php else: ?>
                                            <?= svg_icon('lock', ['class' => 'text-muted']) ?> <?= _e('admin.services.monitored.visibility_internal') ?>
                                        <?php endif; ?>
                                        <div class="text-muted adm-svc-pos"><?= _e('admin.services.monitored.position_label', ['order' => (int) $srv->displayOrder]) ?></div>
                                    </td>
                                    <td class="text-right cell-nowrap">
                                        <?php
                                        $canManageSrvRow = $canManage && (
                                            (!isset($manageableCenterIds) || $manageableCenterIds === null)
                                            || in_array((int) $srv->serviceCenterId, $manageableCenterIds, true)
                                        );
                                        ?>
                                        <?php if ($canManageSrvRow): ?>
                                            <div class="action-group">
                                                <button type="button" class="btn btn-sm btn-outline"
                                                        data-edit-service="<?= e((string) $srvJson) ?>"
                                                        title="<?= _e('admin.services.monitored.btn_edit_title') ?>">
                                                    <?= svg_icon('edit') ?>
                                                </button>

                                                <form method="post" action="/admin/services/<?= (int) $srv->id ?>/delete" class="inline-form"
                                                      data-confirm="<?= _e('admin.services.monitored.confirm_delete') ?>"
                                                      data-confirm-title="<?= _e('admin.services.monitored.confirm_delete_title') ?>">
                                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline text-danger" title="<?= _e('admin.common.delete') ?>">
                                                        <?= svg_icon('trash') ?>
                                                    </button>
                                                </form>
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
            $tableFooterTotal = count($services);
            $tableFooterKey = 'admin_services_monitored';
            require __DIR__ . '/../../partials/table_footer.php';
            ?>
        </section>

    <?php if ($canManage): ?>
        <!-- Modal 1: Meldung schalten / Wartungsfenster -->
        <div id="modal-broadcast-form" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="broadcast-form-title">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="broadcast-form-title" class="mt-none mb-none"><?= svg_icon('megaphone') ?> <span id="broadcast-form-title-text"><?= _e('admin.services.broadcasts.modal_title_create') ?></span></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-broadcast-form" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="broadcast-form" method="post" action="/admin/services/broadcast" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="bc_title"><?= _e('admin.services.broadcasts.field_title') ?></label>
                        <input type="text" id="bc_title" name="title" class="form-control" required minlength="5" maxlength="200"
                               placeholder="<?= _e('admin.services.broadcasts.field_title_ph') ?>">
                    </div>

                    <div class="form-group mb-none">
                        <label for="bc_service_id"><?= _e('admin.services.broadcasts.field_service') ?></label>
                        <select id="bc_service_id" name="service_id" class="form-control">
                            <?php if (!isset($manageableCenterIds) || $manageableCenterIds === null): ?>
                                <option value=""><?= _e('admin.services.broadcasts.option_general') ?></option>
                            <?php endif; ?>
                            <?php foreach ($services as $srv): ?>
                                <?php if (!isset($manageableCenterIds) || $manageableCenterIds === null || in_array((int) $srv->serviceCenterId, $manageableCenterIds, true)): ?>
                                    <option value="<?= (int) $srv->id ?>"><?= e($srv->name) ?> (<?= e($srv->serviceCenterName ?? __('admin.services.broadcasts.center_fallback')) ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="bc_severity"><?= _e('admin.services.broadcasts.field_severity') ?></label>
                            <select id="bc_severity" name="severity" class="form-control" required>
                                <?php foreach (BroadcastSeverity::cases() as $sev): ?>
                                    <option value="<?= e($sev->value) ?>" <?= $sev === BroadcastSeverity::WARNING ? 'selected' : '' ?>>
                                        <?= e($sev->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="bc_status"><?= _e('admin.services.broadcasts.field_status') ?></label>
                            <select id="bc_status" name="status" class="form-control" required>
                                <?php foreach (BroadcastStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>" <?= $st === BroadcastStatus::INVESTIGATING ? 'selected' : '' ?>>
                                        <?= e($st->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="bc_start_time"><?= _e('admin.services.broadcasts.field_start') ?></label>
                            <input type="datetime-local" id="bc_start_time" name="start_time" class="form-control"
                                   value="<?= e(format_local(new \DateTimeImmutable('now'), 'Y-m-d\TH:i')) ?>">
                        </div>

                        <div class="form-group mb-none">
                            <label for="bc_end_time"><?= _e('admin.services.broadcasts.field_end') ?></label>
                            <input type="datetime-local" id="bc_end_time" name="end_time" class="form-control">
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="bc_message"><?= _e('admin.services.broadcasts.field_message') ?></label>
                        <textarea id="bc_message" name="message" rows="3" class="form-control" required minlength="5"
                                  placeholder="<?= _e('admin.services.broadcasts.field_message_ph') ?>"></textarea>
                    </div>

                    <div class="adm-svc-options-box form-stack">
                        <label class="adm-svc-check-inline">
                            <input type="checkbox" id="bc_pause_sla" name="pause_sla" value="1">
                            <span><strong><?= svg_icon('pause') ?> <?= _e('admin.services.broadcasts.opt_pause_sla') ?></strong> <?= _e('admin.services.broadcasts.opt_pause_sla_hint') ?></span>
                        </label>

                        <label class="adm-svc-check-inline">
                            <input type="checkbox" id="bc_show_banner" name="show_banner_in_portal" value="1" checked>
                            <span><strong><?= svg_icon('megaphone') ?> <?= _e('admin.services.broadcasts.opt_show_banner') ?></strong></span>
                        </label>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-broadcast-form"><?= _e('admin.common.cancel') ?></button>
                        <button type="submit" id="bc_submit_btn" class="btn btn-primary"><?= _e('admin.services.broadcasts.btn_publish') ?></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal 2: Dienst anlegen / bearbeiten -->
        <div id="modal-service-form" class="app-modal-overlay" data-modal-overlay="true" role="dialog" aria-modal="true" aria-labelledby="service-form-title">
            <div class="app-modal-dialog app-modal-dialog-lg">
                <div class="flex-between mb-lg">
                    <h3 id="service-form-title" class="mt-none mb-none"><?= svg_icon('server') ?> <span id="service-form-title-text"><?= _e('admin.services.monitored.modal_title_create') ?></span></h3>
                    <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-service-form" aria-label="<?= _e('admin.common.close') ?>"><?= svg_icon('x') ?></button>
                </div>

                <form id="service-form" method="post" action="/admin/services" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="form-group mb-none">
                        <label for="srv_name"><?= _e('admin.services.monitored.field_name') ?></label>
                        <input type="text" id="srv_name" name="name" class="form-control" required minlength="2" maxlength="120"
                               placeholder="<?= _e('admin.services.monitored.field_name_ph') ?>">
                    </div>

                    <div class="form-group mb-none">
                        <label for="srv_service_center_id"><?= _e('admin.services.monitored.field_center') ?></label>
                        <select id="srv_service_center_id" name="service_center_id" class="form-control" required>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= (int) $sc->id ?>"><?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-none">
                        <label for="srv_description"><?= _e('admin.services.monitored.field_short_desc') ?></label>
                        <input type="text" id="srv_description" name="description" class="form-control" maxlength="255">
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="srv_current_status"><?= _e('admin.services.monitored.field_current_status') ?></label>
                            <select id="srv_current_status" name="current_status" class="form-control" required>
                                <?php foreach (ServiceHealthStatus::cases() as $st): ?>
                                    <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="srv_ci_id"><?= _e('admin.services.monitored.field_ci') ?></label>
                            <select id="srv_ci_id" name="ci_id" class="form-control">
                                <option value=""><?= _e('admin.services.monitored.no_device') ?></option>
                                <?php foreach ($cis as $ci): ?>
                                    <option value="<?= (int) $ci->id ?>"><?= e($ci->ciNumber) ?> – <?= e($ci->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="srv_display_order"><?= _e('admin.services.monitored.field_display_order') ?></label>
                            <input type="number" id="srv_display_order" name="display_order" class="form-control" value="10" min="0">
                        </div>

                        <div class="form-group mb-none adm-svc-visibility-group">
                            <label class="adm-svc-check-inline">
                                <input type="checkbox" id="srv_is_visible_public" name="is_visible_public" value="1" checked>
                                <span><?= _e('admin.services.monitored.field_visible_public') ?></span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions-end">
                        <button type="button" class="btn btn-outline" data-modal-close="modal-service-form"><?= _e('admin.common.cancel') ?></button>
                        <button type="submit" id="srv_submit_btn" class="btn btn-primary"><?= _e('admin.services.monitored.btn_save') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
