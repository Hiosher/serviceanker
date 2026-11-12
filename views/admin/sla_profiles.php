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

$canEditSettings = \App\Core\Session::hasPermission('system.settings');
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<!-- 1. Prioritätsmatrix (Auswirkung × Dringlichkeit) -->
<section class="card mb-lg" data-admin-service-routing="sla-profiles">
    <div class="card-header flex-between">
        <h2>Prioritätsmatrix (ITIL v4)</h2>
        <?php if ($canEditSettings): ?>
            <div class="action-group">
                <button type="submit" form="form-priority-matrix" class="btn btn-primary btn-sm">
                    Matrix speichern
                </button>
                <form method="post" action="/admin/sla/matrix/reset" class="inline-form"
                      data-confirm="Möchtest du die Prioritätsmatrix wirklich auf die ITIL-Standardwerte zurücksetzen?"
                      data-confirm-title="Prioritätsmatrix zurücksetzen"
                      data-confirm-type="warning"
                      data-confirm-btn="Zurücksetzen">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-outline btn-sm">
                        Auf ITIL-Standard zurücksetzen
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
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th class="adm-sla-matrix-corner">Auswirkung / Dringlichkeit</th>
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
</section>

<!-- 2. Fristenprofile & Geschäftszeiten -->
<section class="card mb-lg">
    <div class="card-header">
        <h2>Fristenprofile (SLA) &amp; Geschäftszeiten</h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Priorität</th>
                    <th>Profilname</th>
                    <th>Reaktionszeit</th>
                    <th>Lösungszeit</th>
                    <th>Vorwarnstufe</th>
                    <th>Geschäftszeiten &amp; Tage</th>
                    <th>Zeitzone &amp; Kalender</th>
                    <?php if ($canEditSettings): ?>
                        <th class="text-right">Aktionen</th>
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
                        static fn(int|string $d): string => match ((int) $d) {
                            1 => 'Mo',
                            2 => 'Di',
                            3 => 'Mi',
                            4 => 'Do',
                            5 => 'Fr',
                            6 => 'Sa',
                            7 => 'So',
                            default => '?',
                        },
                        $profile->businessDays
                    );
                    $profileJson = json_encode([
                        'id'                        => $profile->id,
                        'name'                      => $profile->name,
                        'priority'                  => $profile->priority->value,
                        'priority_label'            => $profile->priority->label(),
                        'response_time_minutes'     => $profile->responseTimeMinutes,
                        'resolution_time_minutes'   => $profile->resolutionTimeMinutes,
                        'warning_threshold_percent' => $profile->warningThresholdPercent,
                        'is_24x7'                   => $profile->is24x7,
                        'work_start_time'           => substr($profile->workStartTime, 0, 5),
                        'work_end_time'             => substr($profile->workEndTime, 0, 5),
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
                        <td class="text-mono"><?= e($profile->formattedResponseTarget()) ?> (<?= (int) $profile->responseTimeMinutes ?>m)</td>
                        <td class="text-mono"><?= e($profile->formattedResolutionTarget()) ?> (<?= (int) $profile->resolutionTimeMinutes ?>m)</td>
                        <td><span class="badge badge-neutral"><?= (int) $profile->warningThresholdPercent ?> %</span></td>
                        <td>
                            <?php if ($profile->is24x7): ?>
                                <span class="badge badge-danger">24/7 Rund um die Uhr</span>
                            <?php else: ?>
                                <span class="badge badge-info"><?= e($profile->serviceHoursSummary()) ?></span>
                                <div class="text-muted adm-sla-days-meta">
                                    Tage: <?= e(implode(', ', $dayNames)) ?>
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
                                    <?= svg_icon('edit') ?> Bearbeiten
                                </button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Modal: Fristenprofil bearbeiten -->
<?php if ($canEditSettings): ?>
    <div id="modal-edit-profile" class="adm-sla-modal-overlay d-none" data-sla-modal-overlay>
        <div class="adm-sla-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="modal-profile-heading">
            <div class="adm-sla-modal-header flex-between">
                <h3 id="modal-profile-heading">Fristenprofil bearbeiten: <span id="modal-profile-title"></span></h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sla-modal-close="modal-edit-profile" aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <form method="post" action="/admin/sla/profiles" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" id="edit-profile-id" name="profile_id" value="">

                <div class="form-group">
                    <label for="edit-profile-name">Profilname *</label>
                    <input type="text" id="edit-profile-name" name="name" class="form-control" required>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit-response-minutes">Reaktionszeit (Minuten) *</label>
                        <input type="number" id="edit-response-minutes" name="response_time_minutes" min="1" max="10080" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-resolution-minutes">Lösungszeit (Minuten) *</label>
                        <input type="number" id="edit-resolution-minutes" name="resolution_time_minutes" min="5" max="43200" class="form-control" required>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="edit-warning-threshold">Vorwarnstufe (% der Frist) *</label>
                        <input type="number" id="edit-warning-threshold" name="warning_threshold_percent" min="10" max="99" class="form-control" required>
                    </div>
                    <div class="form-group adm-sla-24x7-group">
                        <label class="adm-sla-check-inline">
                            <input type="checkbox" id="edit-is-24x7" name="is_24x7" value="1">
                            <strong>24/7 Rund um die Uhr (durchgehender Service)</strong>
                        </label>
                    </div>
                </div>

                <div id="working-hours-container" class="adm-sla-hours-box">
                    <h3 class="adm-sla-subhead">Servicefenster &amp; Geschäftszeiten</h3>
                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="edit-work-start">Arbeitszeit Beginn *</label>
                            <input type="time" id="edit-work-start" name="work_start_time" step="60" class="form-control" value="08:00">
                        </div>
                        <div class="form-group mb-0">
                            <label for="edit-work-end">Arbeitszeit Ende *</label>
                            <input type="time" id="edit-work-end" name="work_end_time" step="60" class="form-control" value="17:00">
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label>Aktive Werktage</label>
                        <div class="adm-sla-days-wrap">
                            <?php
                            $dayLabels = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
                            foreach ($dayLabels as $val => $lbl):
                            ?>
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
                        <label for="edit-timezone">Zeitzone *</label>
                        <input type="text" id="edit-timezone" name="timezone" class="form-control" value="Europe/Berlin" required>
                    </div>
                    <div class="form-group">
                        <label for="edit-calendar-code">Feiertagskalender-Code *</label>
                        <input type="text" id="edit-calendar-code" name="calendar_code" class="form-control" value="DE-BUND" required>
                    </div>
                </div>

                <div class="adm-sla-modal-footer flex-between">
                    <button type="button" class="btn btn-outline" data-sla-modal-close="modal-edit-profile">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Profil speichern</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- 3. Regionaler Feiertagskalender (DE-BUND) -->
<section class="card mb-lg">
    <div class="card-header">
        <h2>Feiertage (<code>DE-BUND</code>)</h2>
    </div>

    <div class="table-responsive adm-sla-holidays-scroll">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Feiertag</th>
                    <th>Typ</th>
                    <?php if ($canEditSettings): ?>
                        <th class="text-right">Aktionen</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($holidays === []): ?>
                    <tr>
                        <td colspan="<?= $canEditSettings ? 4 : 3 ?>" class="empty-cell">Keine Feiertage hinterlegt.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($holidays as $holiday): ?>
                        <tr>
                            <td class="text-mono"><?= e($holiday->holidayDate) ?></td>
                            <td><?= e($holiday->name) ?></td>
                            <td>
                                <?php if ($holiday->isHalfDay): ?>
                                    <span class="badge badge-warning">Halber Tag</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Ganzer Tag</span>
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
                                            <?= svg_icon('edit') ?> Bearbeiten
                                        </button>
                                        <form method="post" action="/admin/sla/holidays/delete" class="inline-form"
                                              data-confirm="Möchtest du den Feiertag „<?= e($holiday->name) ?>“ wirklich löschen?"
                                              data-confirm-title="Feiertag löschen">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="holiday_id" value="<?= (int) $holiday->id ?>">
                                            <button type="submit" class="btn btn-outline btn-xs text-danger">
                                                <?= svg_icon('trash') ?> Löschen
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

    <?php if ($canEditSettings): ?>
        <hr class="section-divider">
        <form method="post" action="/admin/sla/holidays" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="calendar_code" value="DE-BUND">
            <h3 class="adm-sla-subhead">Neuen Feiertag hinzufügen</h3>
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="holiday_date">Datum *</label>
                    <input type="date" id="holiday_date" name="holiday_date" class="form-control" required>
                </div>
                <div class="form-group mb-0">
                    <label for="holiday_name">Bezeichnung *</label>
                    <input type="text" id="holiday_name" name="name" class="form-control" placeholder="z. B. Fronleichnam" required>
                </div>
            </div>
            <div class="flex-between">
                <label class="adm-sla-check-inline">
                    <input type="checkbox" name="is_half_day" value="1">
                    <span>Als halben Feiertag werten (z. B. Heiligabend)</span>
                </label>
                <button type="submit" class="btn btn-secondary btn-sm">Feiertag speichern</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<!-- Modal: Feiertag bearbeiten -->
<?php if ($canEditSettings): ?>
    <div id="modal-edit-holiday" class="adm-sla-modal-overlay d-none" data-sla-modal-overlay>
        <div class="adm-sla-modal-dialog adm-sla-modal-dialog-sm" role="dialog" aria-modal="true" aria-labelledby="modal-holiday-heading">
            <div class="adm-sla-modal-header flex-between">
                <h3 id="modal-holiday-heading">Feiertag bearbeiten</h3>
                <button type="button" class="btn btn-sm btn-ghost" data-sla-modal-close="modal-edit-holiday" aria-label="Schließen">
                    <?= svg_icon('x') ?>
                </button>
            </div>

            <form method="post" action="/admin/sla/holidays/update" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" id="edit-holiday-id" name="holiday_id" value="">
                <input type="hidden" id="edit-holiday-calendar" name="calendar_code" value="DE-BUND">

                <div class="form-group">
                    <label for="edit-holiday-date">Datum *</label>
                    <input type="date" id="edit-holiday-date" name="holiday_date" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="edit-holiday-name">Bezeichnung *</label>
                    <input type="text" id="edit-holiday-name" name="name" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="adm-sla-check-inline">
                        <input type="checkbox" id="edit-holiday-half" name="is_half_day" value="1">
                        <span>Als halben Feiertag werten (z. B. Heiligabend / Silvester)</span>
                    </label>
                </div>

                <div class="adm-sla-modal-footer flex-between">
                    <button type="button" class="btn btn-outline" data-sla-modal-close="modal-edit-holiday">Abbrechen</button>
                    <button type="submit" class="btn btn-secondary">Änderungen speichern</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- 4. E-Mail-Warteschlange -->
<section class="card">
    <div class="card-header flex-between">
        <h2>E-Mail-Warteschlange</h2>
        <span class="badge badge-neutral"><?= count($mailQueueItems) ?> Einträge</span>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Ticket</th>
                    <th>Empfänger</th>
                    <th>Betreff</th>
                    <th>Status</th>
                    <th>Versuche</th>
                    <th>Erstellt</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($mailQueueItems === []): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">Noch keine E-Mails in der Warteschlange.</td>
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
                                    <a href="/tickets/<?= (int) $mail->ticketId ?>">Ticket #<?= (int) $mail->ticketId ?></a>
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
                            <td class="text-mono"><?= e(format_local($mail->createdAt, 'd.m.Y H:i:s')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
