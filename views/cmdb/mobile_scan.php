<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<array<string, mixed>> $recentTickets
 * @var list<\App\Enums\CiStatus> $ciStatuses
 */
?>
<div class="mobile-scan-wrap">
    <div class="flex-between">
        <div>
            <span class="badge badge-neutral text-mono"><?= _e('cmdb.mobile_scan.badge_onsite') ?></span>
            <h2 class="mt-none mb-none"><?= e($ci->name) ?></h2>
            <div class="text-muted text-mono"><?= e($ci->ciNumber) ?></div>
        </div>
        <span class="badge <?= e($ci->status->badgeClass()) ?>">
            <?= e($ci->status->label()) ?>
        </span>
    </div>

    <?php
    $canCreateIncidentOnScan = is_module_enabled('ticketing') && \App\Core\Session::hasPermission('ticket.create');
    $canChangeStatusOnScan = !is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'));
    ?>
    <div class="card mobile-scan-hero">
        <div class="card-body">
            <?php if ($canCreateIncidentOnScan): ?>
            <a href="/tickets/create-incident?ci_id=<?= (int) $ci->id ?>&amp;asset_tag=<?= e(urlencode($ci->assetTag ?? '')) ?>"
               class="btn btn-danger btn-block">
                <?= svg_icon('warning') ?> <?= _e('cmdb.mobile_scan.btn_report_incident') ?>
            </a>
            <?php endif; ?>
            <div class="mobile-scan-actions">
                <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-sm btn-block">
                    <?= svg_icon('tag') ?> <?= _e('cmdb.mobile_scan.btn_show_label') ?>
                </a>
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm btn-block">
                    <?= _e('cmdb.mobile_scan.btn_device_details') ?>
                </a>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.mobile_scan.card_device_data') ?></h3>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt><?= _e('cmdb.mobile_scan.meta_asset_tag') ?></dt>
                <dd class="text-mono text-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt><?= _e('cmdb.mobile_scan.meta_type') ?></dt>
                <dd><?= e($ci->type->label()) ?></dd>

                <dt><?= _e('cmdb.mobile_scan.meta_location') ?></dt>
                <dd><?= e($ci->location ?? '–') ?></dd>

                <dt><?= _e('cmdb.mobile_scan.meta_owner') ?></dt>
                <dd><strong><?= e($ci->ownerName ?? __('cmdb.mobile_scan.owner_unassigned')) ?></strong></dd>

                <dt><?= _e('cmdb.mobile_scan.meta_ip') ?></dt>
                <dd class="text-mono"><?= e($ci->ipAddress ?? '–') ?></dd>

                <?php if ($ci->discoverySource): ?>
                    <dt><?= _e('cmdb.mobile_scan.meta_source') ?></dt>
                    <dd><small><?= e($ci->discoverySource) ?> (<?= e(format_datetime($ci->lastDiscoverySyncAt, false, '–')) ?>)</small></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>

    <?php if ($canChangeStatusOnScan): ?>
    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.mobile_scan.card_change_status') ?></h3>
        </div>
        <div class="card-body">
            <form method="post" action="/cmdb/<?= (int) $ci->id ?>/status" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="redirect_to" value="/cmdb/scan/<?= e(rawurlencode($ci->assetTag ?: $ci->ciNumber)) ?>">

                <div class="form-group mb-none">
                    <label for="status_select"><?= _e('cmdb.mobile_scan.status_new_label') ?></label>
                    <select id="status_select" name="status" class="form-control">
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $st === $ci->status ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="reason_input"><?= _e('cmdb.mobile_scan.reason_optional_label') ?></label>
                    <input type="text" id="reason_input" name="reason" class="form-control form-control-sm" placeholder="<?= _e('cmdb.mobile_scan.reason_ph') ?>">
                </div>
                <button type="submit" class="btn btn-secondary btn-sm btn-block">
                    <?= _e('cmdb.common.btn_save') ?>
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header flex-between">
            <h3><?= _e('cmdb.mobile_scan.card_related_tickets') ?></h3>
            <span class="badge badge-neutral"><?= (int) count($recentTickets) ?></span>
        </div>
        <div class="card-body p-none">
            <?php if (empty($recentTickets)): ?>
                <div class="empty-cell"><?= _e('cmdb.mobile_scan.tickets_empty') ?></div>
            <?php else: ?>
                <div class="mobile-ticket-list">
                    <?php foreach ($recentTickets as $ticket): ?>
                        <?php
                        $ticketStatusRaw = (string) ($ticket['status'] ?? '');
                        $ticketStatusLabel = \App\Enums\TicketStatus::tryFrom($ticketStatusRaw)?->label() ?? $ticketStatusRaw;
                        $ticketTypeRaw = (string) ($ticket['type'] ?? '');
                        $ticketTypeLabel = \App\Enums\TicketType::tryFrom($ticketTypeRaw)?->label() ?? $ticketTypeRaw;
                        $createdRaw = (string) ($ticket['created_at'] ?? '');
                        $createdFormatted = '–';
                        if ($createdRaw !== '') {
                            try {
                                $createdFormatted = format_date(new \DateTimeImmutable($createdRaw, new \DateTimeZone('UTC')));
                            } catch (\Throwable) {
                                $createdFormatted = substr($createdRaw, 0, 10);
                            }
                        }
                        ?>
                        <a href="/tickets/<?= (int) $ticket['id'] ?>" class="mobile-ticket-item">
                            <div class="flex-between">
                                <span class="text-mono text-bold">#<?= e((string) $ticket['ticket_number']) ?></span>
                                <span class="badge badge-neutral"><?= e($ticketStatusLabel) ?></span>
                            </div>
                            <div class="text-bold"><?= e((string) $ticket['title']) ?></div>
                            <div class="flex-between text-muted">
                                <small><?= _e('cmdb.mobile_scan.ticket_type_prefix', ['type' => $ticketTypeLabel]) ?></small>
                                <small><?= e($createdFormatted) ?></small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
