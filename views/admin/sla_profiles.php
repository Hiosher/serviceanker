<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\SlaProfile> $profiles
 * @var list<\App\Models\Holiday> $holidays
 * @var list<\App\Models\RoutingRule> $routingRules
 * @var list<\App\Models\MailQueueItem> $mailQueueItems
 * @var array<string, array<string, \App\Enums\Priority>> $priorityMatrix
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\User> $agents
 * @var list<\App\Models\ServiceCatalogItem> $catalogItems
 */
use App\Enums\MailQueueStatus;
use App\Enums\Priority;

$canEditSettings = !is_revisor() && \App\Core\Session::hasPermission('system.settings');
$csrfToken = \App\Core\Session::getCsrfToken();

$weekdayLabels = [
    1 => __('admin.sla.weekdays.mon'),
    2 => __('admin.sla.weekdays.tue'),
    3 => __('admin.sla.weekdays.wed'),
    4 => __('admin.sla.weekdays.thu'),
    5 => __('admin.sla.weekdays.fri'),
    6 => __('admin.sla.weekdays.sat'),
    7 => __('admin.sla.weekdays.sun'),
];

$formatDuration = static function (int $minutes): string {
    if ($minutes < 60) {
        return __('admin.sla.profiles.duration_minutes', ['minutes' => format_number($minutes)]);
    }
    $hours = intdiv($minutes, 60);
    $rem = $minutes % 60;
    return $rem > 0
        ? __('admin.sla.profiles.duration_hours_mins', ['hours' => format_number($hours), 'minutes' => format_number($rem)])
        : __('admin.sla.profiles.duration_net_hours', ['hours' => format_number($hours)]);
};
?>

<!-- 1. Prioritätsmatrix (Auswirkung × Dringlichkeit) -->
<section class="card mb-lg" data-admin-service-routing="sla-profiles" data-table-fullscreen-card="true" data-fs-key="admin_sla_priority_matrix">
    <div class="card-header flex-between">
        <h2><?= _e('admin.sla.matrix.heading') ?></h2>
        <?php if ($canEditSettings): ?>
            <div class="action-group">
                <button type="submit" form="form-priority-matrix" class="btn btn-primary btn-sm">
                    <?= _e('admin.sla.matrix.btn_save') ?>
                </button>
                <form method="post" action="/admin/sla/matrix/reset" class="inline-form"
                      data-confirm="<?= _e('admin.sla.matrix.confirm_reset') ?>"
                      data-confirm-title="<?= _e('admin.sla.matrix.confirm_reset_title') ?>"
                      data-confirm-type="warning"
                      data-confirm-btn="<?= _e('admin.common.reset') ?>">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                        <?= _e('admin.sla.matrix.btn_reset') ?>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($canEditSettings): ?>
        <form id="form-priority-matrix" method="post" action="/admin/sla/matrix">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th class="adm-sla-matrix-corner"><?= _e('admin.sla.matrix.corner_header') ?></th>
                    <?php foreach ($urgencies as $urgency): ?>
                        <th><?= e($urgency->label()) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($impacts as $impact): ?>
                    <tr>
                        <td>
                            <strong><?= e($impact->label()) ?></strong>
                        </td>
                        <?php foreach ($urgencies as $urgency): ?>
                            <?php
                            $calcPrio = $priorityMatrix[$impact->value][$urgency->value] ?? Priority::P3_MEDIUM;
                            $calcBadgeSuffix = match ($calcPrio) {
                                Priority::P1_CRITICAL => 'priority-p1',
                                Priority::P2_HIGH     => 'priority-p2',
                                Priority::P3_MEDIUM   => 'priority-p3',
                                Priority::P4_LOW      => 'priority-p4',
                            };
                            ?>
                            <td>
                                <?php if ($canEditSettings): ?>
                                    <select name="matrix[<?= e($impact->value) ?>][<?= e($urgency->value) ?>]" class="form-control form-control-sm adm-sla-matrix-select" data-no-search="true">
                                        <?php foreach (Priority::cases() as $p): ?>
                                            <option value="<?= e($p->value) ?>" <?= $p === $calcPrio ? 'selected' : '' ?>>
                                                <?= e($p->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <span class="badge badge-<?= e($calcBadgeSuffix) ?>">
                                        <?= e($calcPrio->label()) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($canEditSettings): ?>
        </form>
    <?php endif; ?>
    <?php
    $tableFooterTotal = count($impacts);
    $tableFooterKey = 'admin_sla_priority_matrix';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</section>

<!-- 2. Fristenprofile & Geschäftszeiten -->
<section class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_sla_profiles">
    <div class="card-header">
        <h2><?= _e('admin.sla.profiles.heading') ?></h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('admin.sla.profiles.th_priority') ?></th>
                    <th><?= _e('admin.sla.profiles.th_name') ?></th>
                    <th><?= _e('admin.sla.profiles.th_response') ?></th>
                    <th><?= _e('admin.sla.profiles.th_resolution') ?></th>
                    <th><?= _e('admin.sla.profiles.th_warning') ?></th>
                    <th><?= _e('admin.sla.profiles.th_hours_days') ?></th>
                    <th><?= _e('admin.sla.profiles.th_timezone_calendar') ?></th>
                    <?php if ($canEditSettings): ?>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($profiles as $profile): ?>
                    <?php
                    $profilePrioSuffix = match ($profile->priority) {
                        Priority::P1_CRITICAL => 'priority-p1',
                        Priority::P2_HIGH     => 'priority-p2',
                        Priority::P3_MEDIUM   => 'priority-p3',
                        Priority::P4_LOW      => 'priority-p4',
                    };
                    $dayNames = array_map(
                        static fn(int|string $d): string => $weekdayLabels[(int) $d] ?? '?',
                        $profile->businessDays
                    );
                    $workStartShort = substr($profile->workStartTime, 0, 5);
                    $workEndShort   = substr($profile->workEndTime, 0, 5);
                    $profileJson = json_encode([
                        'id'                        => $profile->id,
                        'name'                      => $profile->name,
                        'priority'                  => $profile->priority->value,
                        'priority_label'            => $profile->priority->label(),
                        'response_time_minutes'     => $profile->responseTimeMinutes,
                        'resolution_time_minutes'   => $profile->resolutionTimeMinutes,
                        'warning_threshold_percent' => $profile->warningThresholdPercent,
                        'is_24x7'                   => $profile->is24x7,
                        'work_start_time'           => $workStartShort,
                        'work_end_time'             => $workEndShort,
                        'business_days'             => $profile->businessDays,
                        'timezone'                  => $profile->timezone,
                        'calendar_code'             => $profile->calendarCode,
                    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                    ?>
                    <tr>
                        <td>
                            <span class="badge badge-<?= e($profilePrioSuffix) ?>">
                                <?= e($profile->priority->label()) ?>
                            </span>
                        </td>
                        <td><strong><?= e($profile->name) ?></strong></td>
                        <td class="text-mono"><?= _e('admin.sla.profiles.target_with_minutes', ['formatted' => $formatDuration((int) $profile->responseTimeMinutes), 'minutes' => format_number((int) $profile->responseTimeMinutes)]) ?></td>
                        <td class="text-mono"><?= _e('admin.sla.profiles.target_with_minutes', ['formatted' => $formatDuration((int) $profile->resolutionTimeMinutes), 'minutes' => format_number((int) $profile->resolutionTimeMinutes)]) ?></td>
                        <td><span class="badge badge-neutral"><?= _e('admin.sla.profiles.percent_value', ['value' => format_number((int) $profile->warningThresholdPercent)]) ?></span></td>
                        <td>
                            <?php if ($profile->is24x7): ?>
                                <span class="badge badge-danger"><?= _e('admin.sla.profiles.badge_24x7') ?></span>
                            <?php else: ?>
                                <span class="badge badge-info"><?= _e('admin.sla.profiles.service_hours_badge', ['start' => $workStartShort, 'end' => $workEndShort, 'timezone' => $profile->timezone]) ?></span>
                                <div class="text-muted adm-sla-days-meta">
                                    <?= _e('admin.sla.profiles.days_prefix', ['days' => implode(', ', $dayNames)]) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-mono adm-sla-tz-cell">
                            <?= e($profile->timezone) ?>
                            <div class="text-muted"><code><?= e($profile->calendarCode) ?></code></div>
                        </td>
                        <?php if ($canEditSettings): ?>
                            <td class="text-right cell-nowrap">
                                <button type="button" class="btn btn-outline btn-sm btn-edit-profile"
                                        data-profile="<?= e((string) $profileJson) ?>">
                                    <?= svg_icon('edit') ?> <?= _e('admin.common.edit') ?>
                                </button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($profiles);
    $tableFooterKey = 'admin_sla_profiles';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</section>

<!-- Modal: Fristenprofil bearbeiten -->
<?php if ($canEditSettings): ?>
    <div id="modal-edit-profile" class="adm-sla-modal-overlay is-hidden" data-sla-modal-overlay>
        <div class="adm-sla-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modal-profile-heading">
            <div class="adm-sla-modal-header flex-between">
                <h3 id="modal-profile-heading"><?= _e('admin.sla.profiles.modal_heading') ?> <span id="modal-profile-title"></span></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sla-modal-close="modal-edit-profile" aria-label="<?= _e('admin.common.close') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <form method="post" action="/admin/sla/profiles" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" id="edit-profile-id" name="profile_id" value="">

                <div class="form-group">
                    <label for="edit-profile-name"><?= _e('admin.sla.profiles.field_name') ?></label>
                    <input type="text" id="edit-profile-name" name="name" class="form-control" required>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit-response-minutes"><?= _e('admin.sla.profiles.field_response') ?></label>
                        <input type="number" id="edit-response-minutes" name="response_time_minutes" min="1" max="10080" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-resolution-minutes"><?= _e('admin.sla.profiles.field_resolution') ?></label>
                        <input type="number" id="edit-resolution-minutes" name="resolution_time_minutes" min="5" max="43200" class="form-control" required>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit-warning-threshold"><?= _e('admin.sla.profiles.field_warning') ?></label>
                        <input type="number" id="edit-warning-threshold" name="warning_threshold_percent" min="10" max="99" class="form-control" required>
                    </div>
                    <div class="form-group adm-sla-24x7-group">
                        <label class="adm-sla-check-inline">
                            <input type="checkbox" id="edit-is-24x7" name="is_24x7" value="1">
                            <strong><?= _e('admin.sla.profiles.field_is_24x7') ?></strong>
                        </label>
                    </div>
                </div>

                <div id="working-hours-container" class="adm-sla-hours-box">
                    <h3 class="adm-sla-subhead"><?= _e('admin.sla.profiles.hours_subheading') ?></h3>
                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="edit-work-start"><?= _e('admin.sla.profiles.field_work_start') ?></label>
                            <input type="time" id="edit-work-start" name="work_start_time" step="60" class="form-control" value="08:00">
                        </div>
                        <div class="form-group mb-none">
                            <label for="edit-work-end"><?= _e('admin.sla.profiles.field_work_end') ?></label>
                            <input type="time" id="edit-work-end" name="work_end_time" step="60" class="form-control" value="17:00">
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label><?= _e('admin.sla.profiles.field_business_days') ?></label>
                        <div class="adm-sla-days-wrap">
                            <?php foreach ($weekdayLabels as $val => $lbl): ?>
                                <label class="adm-sla-check-inline">
                                    <input type="checkbox" name="business_days[]" value="<?= (int) $val ?>" class="edit-business-day" id="bday-<?= (int) $val ?>">
                                    <span><?= e($lbl) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit-timezone"><?= _e('admin.sla.profiles.field_timezone') ?></label>
                        <input type="text" id="edit-timezone" name="timezone" class="form-control" value="Europe/Berlin" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-calendar-code"><?= _e('admin.sla.profiles.field_calendar_code') ?></label>
                        <input type="text" id="edit-calendar-code" name="calendar_code" class="form-control" value="DE-BUND" required>
                    </div>
                </div>

                <div class="adm-sla-modal-footer flex-between">
                    <button type="button" class="btn btn-outline" data-sla-modal-close="modal-edit-profile"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-secondary"><?= _e('admin.sla.profiles.btn_save') ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- 3. Regionaler Feiertagskalender (DE-BUND) -->
<section class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_sla_holidays">
    <div class="card-header">
        <h2><?= _e('admin.sla.holidays.heading') ?> (<code>DE-BUND</code>)</h2>
    </div>

    <div class="table-responsive adm-sla-holidays-scroll">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('admin.sla.holidays.th_date') ?></th>
                    <th><?= _e('admin.sla.holidays.th_holiday') ?></th>
                    <th><?= _e('admin.sla.holidays.th_type') ?></th>
                    <?php if ($canEditSettings): ?>
                        <th class="text-right"><?= _e('admin.common.actions') ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($holidays === []): ?>
                    <tr>
                        <td colspan="<?= $canEditSettings ? 4 : 3 ?>" class="empty-cell"><?= _e('admin.sla.holidays.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($holidays as $holiday): ?>
                        <?php
                        $holidayDt = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $holiday->holidayDate . ' 12:00:00', new \DateTimeZone('UTC'));
                        $holidayDateDisplay = $holidayDt !== false ? format_date($holidayDt) : $holiday->holidayDate;
                        ?>
                        <tr>
                            <td class="text-mono"><?= e($holidayDateDisplay) ?></td>
                            <td><?= e($holiday->name) ?></td>
                            <td>
                                <?php if ($holiday->isHalfDay): ?>
                                    <span class="badge badge-warning"><?= _e('admin.sla.holidays.badge_half_day') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= _e('admin.sla.holidays.badge_full_day') ?></span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canEditSettings): ?>
                                <td class="text-right cell-nowrap">
                                    <div class="action-group">
                                        <button type="button" class="btn btn-outline btn-xs btn-edit-holiday"
                                                data-id="<?= (int) $holiday->id ?>"
                                                data-calendar="<?= e($holiday->calendarCode) ?>"
                                                data-date="<?= e($holiday->holidayDate) ?>"
                                                data-name="<?= e($holiday->name) ?>"
                                                data-half="<?= $holiday->isHalfDay ? '1' : '0' ?>">
                                            <?= svg_icon('edit') ?> <?= _e('admin.common.edit') ?>
                                        </button>
                                        <form method="post" action="/admin/sla/holidays/delete" class="inline-form"
                                              data-confirm="<?= _e('admin.sla.holidays.confirm_delete', ['name' => $holiday->name]) ?>"
                                              data-confirm-title="<?= _e('admin.sla.holidays.confirm_delete_title') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="holiday_id" value="<?= (int) $holiday->id ?>">
                                            <button type="submit" class="btn btn-outline btn-xs text-danger">
                                                <?= svg_icon('trash') ?> <?= _e('admin.common.delete') ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($holidays);
    $tableFooterKey = 'admin_sla_holidays';
    require __DIR__ . '/../partials/table_footer.php';
    ?>

    <?php if ($canEditSettings): ?>
        <hr class="section-divider" data-fs-non-table="true">
        <form method="post" action="/admin/sla/holidays" class="form-stack" data-fs-non-table="true">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="calendar_code" value="DE-BUND">
            <h3 class="adm-sla-subhead"><?= _e('admin.sla.holidays.add_heading') ?></h3>
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="holiday_date"><?= _e('admin.sla.holidays.field_date') ?></label>
                    <input type="date" id="holiday_date" name="holiday_date" class="form-control" required>
                </div>
                <div class="form-group mb-none">
                    <label for="holiday_name"><?= _e('admin.sla.holidays.field_name') ?></label>
                    <input type="text" id="holiday_name" name="name" class="form-control" placeholder="<?= _e('admin.sla.holidays.field_name_ph') ?>" required>
                </div>
            </div>
            <div class="flex-between">
                <label class="adm-sla-check-inline">
                    <input type="checkbox" name="is_half_day" value="1">
                    <span><?= _e('admin.sla.holidays.field_half_day') ?></span>
                </label>
                <button type="submit" class="btn btn-secondary btn-sm"><?= _e('admin.sla.holidays.btn_save') ?></button>
            </div>
        </form>
    <?php endif; ?>
</section>

<!-- Modal: Feiertag bearbeiten -->
<?php if ($canEditSettings): ?>
    <div id="modal-edit-holiday" class="adm-sla-modal-overlay is-hidden" data-sla-modal-overlay>
        <div class="adm-sla-modal-dialog adm-sla-modal-dialog-sm" role="dialog" aria-modal="true" aria-labelledby="modal-holiday-heading">
            <div class="adm-sla-modal-header flex-between">
                <h3 id="modal-holiday-heading"><?= _e('admin.sla.holidays.edit_modal_heading') ?></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sla-modal-close="modal-edit-holiday" aria-label="<?= _e('admin.common.close') ?>">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <form method="post" action="/admin/sla/holidays/update" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" id="edit-holiday-id" name="holiday_id" value="">
                <input type="hidden" id="edit-holiday-calendar" name="calendar_code" value="DE-BUND">

                <div class="form-group">
                    <label for="edit-holiday-date"><?= _e('admin.sla.holidays.field_date') ?></label>
                    <input type="date" id="edit-holiday-date" name="holiday_date" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="edit-holiday-name"><?= _e('admin.sla.holidays.field_name') ?></label>
                    <input type="text" id="edit-holiday-name" name="name" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="adm-sla-check-inline">
                        <input type="checkbox" id="edit-holiday-half" name="is_half_day" value="1">
                        <span><?= _e('admin.sla.holidays.field_half_day_edit') ?></span>
                    </label>
                </div>

                <div class="adm-sla-modal-footer flex-between">
                    <button type="button" class="btn btn-outline" data-sla-modal-close="modal-edit-holiday"><?= _e('admin.common.cancel') ?></button>
                    <button type="submit" class="btn btn-secondary"><?= _e('admin.common.save_changes') ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- 4. E-Mail-Warteschlange -->
<section class="card" data-table-fullscreen-card="true" data-fs-key="admin_sla_mail_queue">
    <div class="card-header flex-between">
        <h2><?= _e('admin.sla.mail_queue.heading') ?></h2>
        <span class="badge badge-neutral"><?= _e('admin.sla.mail_queue.count_badge', ['count' => count($mailQueueItems)]) ?></span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('admin.sla.mail_queue.th_id') ?></th>
                    <th><?= _e('admin.sla.mail_queue.th_ticket') ?></th>
                    <th><?= _e('admin.sla.mail_queue.th_recipient') ?></th>
                    <th><?= _e('admin.sla.mail_queue.th_subject') ?></th>
                    <th><?= _e('admin.common.status') ?></th>
                    <th><?= _e('admin.sla.mail_queue.th_attempts') ?></th>
                    <th><?= _e('admin.sla.mail_queue.th_created') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($mailQueueItems === []): ?>
                    <tr>
                        <td colspan="7" class="empty-cell"><?= _e('admin.sla.mail_queue.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mailQueueItems as $mail): ?>
                        <?php
                        $mailBadgeSuffix = match ($mail->status) {
                            MailQueueStatus::QUEUED    => 'info',
                            MailQueueStatus::SENDING   => 'warning',
                            MailQueueStatus::SENT      => 'success',
                            MailQueueStatus::FAILED    => 'danger',
                            MailQueueStatus::CANCELLED => 'neutral',
                        };
                        ?>
                        <tr>
                            <td class="text-mono">#<?= (int) $mail->id ?></td>
                            <td class="text-mono">
                                <?php if ($mail->ticketId !== null): ?>
                                    <a href="/tickets/<?= (int) $mail->ticketId ?>"><?= _e('admin.sla.mail_queue.ticket_link', ['id' => (int) $mail->ticketId]) ?></a>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($mail->recipientName ?? '') ?>
                                <div class="text-mono text-muted adm-sla-mail-sub"><?= e($mail->recipientEmail) ?></div>
                            </td>
                            <td><?= e($mail->subject) ?></td>
                            <td>
                                <span class="badge badge-<?= e($mailBadgeSuffix) ?>">
                                    <?= e($mail->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-mono"><?= (int) $mail->attempts ?> / <?= (int) $mail->maxAttempts ?></td>
                            <td class="text-mono"><?= e(format_datetime($mail->createdAt, true)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $tableFooterTotal = count($mailQueueItems);
    $tableFooterKey = 'admin_sla_mail_queue';
    require __DIR__ . '/../partials/table_footer.php';
    ?>
</section>
