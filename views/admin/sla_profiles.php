<?php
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
$canEditSettings = \App\Core\Session::hasPermission('system.settings');
$csrfToken = \App\Core\Session::getCsrfToken();
?>

<!-- 1. Prioritätsmatrix (Impact × Urgency) -->
<section class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Prioritätsmatrix (ITIL v4)</h2>
            <p class="text-muted" style="margin: 0.2rem 0 0 0; font-size: 0.85rem;">
                Definiert deterministisch die resultierende Priorität (P1 bis P4) anhand von Auswirkung und Dringlichkeit.
            </p>
        </div>
        <?php if ($canEditSettings): ?>
            <div style="display:flex; gap:0.5rem; align-items:center;">
                <button type="submit" form="form-priority-matrix" class="btn btn-primary btn-sm">
                    Matrix speichern
                </button>
                <form method="post" action="/admin/sla/matrix/reset" onsubmit="return confirm('Prioritätsmatrix wirklich auf die ITIL-Standardwerte zurücksetzen?');" style="margin:0;">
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
        <table class="table">
            <thead>
                <tr>
                    <th style="min-width:160px;">Auswirkung \ Dringlichkeit</th>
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
                            <?php $calcPrio = $priorityMatrix[$impact->value][$urgency->value] ?? \App\Enums\Priority::P3_MEDIUM; ?>
                            <td>
                                <?php if ($canEditSettings): ?>
                                    <select name="matrix[<?= e($impact->value) ?>][<?= e($urgency->value) ?>]" class="form-control" style="font-size:0.85rem; padding:0.25rem 0.5rem; min-width:140px;">
                                        <?php foreach (\App\Enums\Priority::cases() as $p): ?>
                                            <option value="<?= e($p->value) ?>" <?= $p === $calcPrio ? 'selected' : '' ?>>
                                                <?= e($p->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <span class="badge <?= e($calcPrio->badgeClass()) ?>">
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
        <h2>Fristenprofile &amp; Geschäftszeiten</h2>
        <p class="text-muted" style="margin: 0.2rem 0 0 0; font-size: 0.85rem;">
            Netto-SLA-Fristen, Vorwarnstufen, tägliche Servicezeiten, aktive Wochentage und Zeitzonenzuweisung.
        </p>
    </div>

    <div class="table-responsive">
        <table class="table">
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
                        <th style="text-align:right;">Aktionen</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($profiles as $profile): ?>
                    <tr>
                        <td>
                            <span class="badge <?= e($profile->priority->badgeClass()) ?>">
                                <?= e($profile->priority->label()) ?>
                            </span>
                        </td>
                        <td><strong><?= e($profile->name) ?></strong></td>
                        <td class="text-mono"><?= e($profile->formattedResponseTarget()) ?> (<?= e($profile->responseTimeMinutes) ?>m)</td>
                        <td class="text-mono"><?= e($profile->formattedResolutionTarget()) ?> (<?= e($profile->resolutionTimeMinutes) ?>m)</td>
                        <td><span class="badge"><?= e($profile->warningThresholdPercent) ?> %</span></td>
                        <td>
                            <?php if ($profile->is24x7): ?>
                                <span class="badge badge-danger">24/7 Rund um die Uhr</span>
                            <?php else: ?>
                                <span class="badge"><?= e($profile->serviceHoursSummary()) ?></span>
                                <div style="font-size:0.75rem; color:var(--text-muted); margin-top:2px;">
                                    Tage: <?= e(implode(', ', array_map(fn($d) => match((int)$d) { 1=>'Mo', 2=>'Di', 3=>'Mi', 4=>'Do', 5=>'Fr', 6=>'Sa', 7=>'So', default=>'?' }, $profile->businessDays))) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-mono" style="font-size:0.82rem;">
                            <?= e($profile->timezone) ?><br>
                            <span class="text-muted"><code><?= e($profile->calendarCode) ?></code></span>
                        </td>
                        <?php if ($canEditSettings): ?>
                            <td style="text-align:right;">
                                <button type="button" class="btn btn-outline btn-sm btn-edit-profile"
                                    data-profile='<?= json_encode([
                                        'id' => $profile->id,
                                        'name' => $profile->name,
                                        'priority' => $profile->priority->value,
                                        'priority_label' => $profile->priority->label(),
                                        'response_time_minutes' => $profile->responseTimeMinutes,
                                        'resolution_time_minutes' => $profile->resolutionTimeMinutes,
                                        'warning_threshold_percent' => $profile->warningThresholdPercent,
                                        'is_24x7' => $profile->is24x7,
                                        'work_start_time' => substr($profile->workStartTime, 0, 5),
                                        'work_end_time' => substr($profile->workEndTime, 0, 5),
                                        'business_days' => $profile->businessDays,
                                        'timezone' => $profile->timezone,
                                        'calendar_code' => $profile->calendarCode,
                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>'>
                                    Bearbeiten
                                </button>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Modal: Profil bearbeiten -->
<?php if ($canEditSettings): ?>
<div id="modal-edit-profile" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:650px; margin:50px auto; background:var(--bg-surface, #fff); padding:24px; border-radius:8px; border:1px solid var(--border-color, #e2e8f0);">
        <div class="flex-between" style="margin-bottom: 1.25rem; border-bottom:1px solid var(--border-color, #e2e8f0); padding-bottom:0.75rem;">
            <h3 style="margin: 0; font-size: 1.15rem;">Fristenprofil bearbeiten: <span id="modal-profile-title"></span></h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-edit-profile').style.display='none'">&times;</button>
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
                <div class="form-group" style="display:flex; align-items:center; padding-top:1.5rem;">
                    <label style="display:flex; align-items:center; gap:0.5rem; cursor:pointer;">
                        <input type="checkbox" id="edit-is-24x7" name="is_24x7" value="1">
                        <strong>24/7 Rund um die Uhr (durchgehender Service)</strong>
                    </label>
                </div>
            </div>

            <div id="working-hours-container" style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc);">
                <h4 style="margin:0 0 0.75rem 0; font-size:0.95rem;">Servicefenster / Geschäftszeiten</h4>
                <div class="grid-two-col" style="margin-bottom:0.75rem;">
                    <div class="form-group">
                        <label for="edit-work-start">Arbeitszeit Beginn *</label>
                        <input type="time" id="edit-work-start" name="work_start_time" step="60" class="form-control" value="08:00">
                    </div>
                    <div class="form-group">
                        <label for="edit-work-end">Arbeitszeit Ende *</label>
                        <input type="time" id="edit-work-end" name="work_end_time" step="60" class="form-control" value="17:00">
                    </div>
                </div>

                <div class="form-group">
                    <label style="display:block; margin-bottom:0.4rem;">Aktive Werktage (Business Days)</label>
                    <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
                        <?php 
                        $dayLabels = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
                        foreach ($dayLabels as $val => $lbl): 
                        ?>
                            <label style="display:flex; align-items:center; gap:0.25rem; font-size:0.85rem; cursor:pointer;">
                                <input type="checkbox" name="business_days[]" value="<?= e($val) ?>" class="edit-business-day" id="bday-<?= e($val) ?>">
                                <?= e($lbl) ?>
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

            <div class="flex-between" style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-color, #e2e8f0);">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-edit-profile').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Profil speichern</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <!-- 3. Regionaler Feiertagskalender (DE-BUND) -->
    <section class="card">
        <div class="card-header">
            <h2>Feiertage (<code>DE-BUND</code>)</h2>
            <p class="text-muted" style="margin: 0.2rem 0 0 0; font-size: 0.85rem;">
                Tage mit SLA-Aussetzung bzw. 50 % Arbeitszeitentlastung.
            </p>
        </div>

        <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Feiertag</th>
                        <th>Typ</th>
                        <?php if ($canEditSettings): ?>
                            <th style="text-align:right;">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($holidays === []): ?>
                        <tr><td colspan="<?= $canEditSettings ? 4 : 3 ?>" class="text-center text-muted">Keine Feiertage hinterlegt.</td></tr>
                    <?php else: ?>
                        <?php foreach ($holidays as $holiday): ?>
                            <tr>
                                <td class="text-mono"><?= e($holiday->holidayDate) ?></td>
                                <td><?= e($holiday->name) ?></td>
                                <td>
                                    <?php if ($holiday->isHalfDay): ?>
                                        <span class="badge badge-warning">Halber Tag</span>
                                    <?php else: ?>
                                        <span class="badge">Ganzer Tag</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canEditSettings): ?>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <button type="button" class="btn btn-outline btn-sm btn-edit-holiday"
                                            data-id="<?= e($holiday->id) ?>"
                                            data-calendar="<?= e($holiday->calendarCode) ?>"
                                            data-date="<?= e($holiday->holidayDate) ?>"
                                            data-name="<?= e($holiday->name) ?>"
                                            data-half="<?= $holiday->isHalfDay ? '1' : '0' ?>"
                                            style="padding:0.2rem 0.4rem; font-size:0.75rem;">
                                            Bearbeiten
                                        </button>
                                        <form method="post" action="/admin/sla/holidays/delete" style="display:inline;" onsubmit="return confirm('Feiertag \'<?= e(addslashes($holiday->name)) ?>\' wirklich löschen?');">
                                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="holiday_id" value="<?= e($holiday->id) ?>">
                                            <button type="submit" class="btn btn-outline btn-sm" style="color:var(--color-danger, #ef4444); padding:0.2rem 0.4rem; font-size:0.75rem;">
                                                Löschen
                                            </button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canEditSettings): ?>
            <hr style="border:0; border-top:1px solid var(--border-color); margin:1rem 0;">
            <form method="post" action="/admin/sla/holidays" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="calendar_code" value="DE-BUND">
                <h3 style="font-size:0.95rem; margin:0;">Neuen Feiertag hinzufügen</h3>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="holiday_date">Datum *</label>
                        <input type="date" id="holiday_date" name="holiday_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="holiday_name">Bezeichnung *</label>
                        <input type="text" id="holiday_name" name="name" class="form-control" placeholder="z.B. Fronleichnam" required>
                    </div>
                </div>
                <div class="flex-between">
                    <label style="font-size:0.85rem; display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                        <input type="checkbox" name="is_half_day" value="1">
                        Als halben Feiertag werten (z.B. Heiligabend)
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Feiertag speichern</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <!-- 4. Regelbasiertes Routing & Parallele Sub-Tasks -->
    <section class="card">
        <div class="card-header flex-between">
            <div>
                <h2>Weiterleitung &amp; Teilaufgaben</h2>
                <p class="text-muted" style="margin: 0.2rem 0 0 0; font-size: 0.85rem;">
                    Ereignisgesteuertes Ticket-Routing &amp; Vorlagen für parallele Sub-Tasks.
                </p>
            </div>
            <?php if ($canEditSettings): ?>
                <button type="button" class="btn btn-primary btn-sm" id="btn-create-rule">
                    + Neue Regel
                </button>
            <?php endif; ?>
        </div>

        <div class="form-stack" style="max-height:500px; overflow-y:auto; padding-right:0.25rem;">
            <?php if ($routingRules === []): ?>
                <div class="text-center text-muted" style="padding:2rem;">Keine Weiterleitungsregeln definiert.</div>
            <?php else: ?>
                <?php foreach ($routingRules as $rule): ?>
                    <div class="custom-field-item" style="border:1px solid var(--border-color, #e2e8f0); border-radius:6px; padding:0.75rem; margin-bottom:0.75rem; background:var(--bg-surface, #fff); <?= !$rule->isActive ? 'opacity:0.6;' : '' ?>">
                        <div class="flex-between">
                            <div>
                                <strong><?= e($rule->name) ?></strong>
                                <?php if (!$rule->isActive): ?>
                                    <span class="badge badge-warning" style="font-size:0.7rem; margin-left:0.25rem;">Inaktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-success" style="font-size:0.7rem; margin-left:0.25rem;">Aktiv</span>
                                <?php endif; ?>
                            </div>
                            <span class="badge badge-permission">Rang #<?= e($rule->priorityOrder) ?></span>
                        </div>

                        <div class="text-muted" style="font-size:0.8rem; margin-top:0.35rem;">
                            <?php if ($rule->matchCategory !== null): ?>
                                Kategorie: <code><?= e($rule->matchCategory) ?></code>
                            <?php endif; ?>
                            <?php if ($rule->matchCatalogSlug !== null): ?>
                                &bull; Katalog: <code><?= e($rule->matchCatalogSlug) ?></code>
                            <?php endif; ?>
                            <?php if ($rule->targetServiceCenterName !== null): ?>
                                &bull; Service-Center: <strong><?= e($rule->targetServiceCenterName) ?></strong>
                            <?php endif; ?>
                            <?php if ($rule->targetAgentName !== null): ?>
                                &bull; Bearbeiter: <strong><?= e($rule->targetAgentName) ?></strong>
                            <?php endif; ?>
                        </div>

                        <?php if ($rule->subtaskTemplates !== []): ?>
                            <div style="margin-top:0.4rem; padding-top:0.4rem; border-top:1px dashed var(--border-color, #e2e8f0);">
                                <span style="font-size:0.75rem; font-weight:600; text-transform:uppercase; color:var(--text-muted);">Teilaufgaben-Vorlagen:</span>
                                <ul style="margin:0.2rem 0 0 1.1rem; padding:0; font-size:0.8rem;">
                                    <?php foreach ($rule->subtaskTemplates as $tpl): ?>
                                        <li>
                                            <?= e($tpl['title'] ?? '') ?>
                                            <?php if (!empty($tpl['assigned_group'])): ?>
                                                <span class="text-muted">(Gruppe: <?= e((string) $tpl['assigned_group']) ?>)</span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php if ($canEditSettings): ?>
                            <div class="flex-between" style="margin-top:0.6rem; padding-top:0.5rem; border-top:1px solid var(--border-color, #e2e8f0);">
                                <form method="post" action="/admin/sla/routing-rules/toggle" style="margin:0;">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="rule_id" value="<?= e($rule->id) ?>">
                                    <input type="hidden" name="is_active" value="<?= $rule->isActive ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-outline btn-sm" style="font-size:0.75rem; padding:0.2rem 0.5rem;">
                                        <?= $rule->isActive ? 'Deaktivieren' : 'Aktivieren' ?>
                                    </button>
                                </form>

                                <div style="display:flex; gap:0.4rem;">
                                    <button type="button" class="btn btn-outline btn-sm btn-edit-rule"
                                        data-rule='<?= json_encode([
                                            'id' => $rule->id,
                                            'name' => $rule->name,
                                            'match_category' => $rule->matchCategory,
                                            'match_catalog_slug' => $rule->matchCatalogSlug,
                                            'target_service_center_id' => $rule->targetServiceCenterId,
                                            'target_agent_id' => $rule->targetAgentId,
                                            'subtask_templates' => $rule->subtaskTemplates,
                                            'priority_order' => $rule->priorityOrder,
                                            'is_active' => $rule->isActive,
                                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>'
                                        style="font-size:0.75rem; padding:0.2rem 0.5rem;">
                                        Bearbeiten
                                    </button>

                                    <form method="post" action="/admin/sla/routing-rules/delete" onsubmit="return confirm('Weiterleitungsregel \'<?= e(addslashes($rule->name)) ?>\' wirklich löschen?');" style="margin:0;">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="rule_id" value="<?= e($rule->id) ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" style="color:var(--color-danger, #ef4444); font-size:0.75rem; padding:0.2rem 0.5rem;">
                                            Löschen
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- Modal: Feiertag bearbeiten -->
<?php if ($canEditSettings): ?>
<div id="modal-edit-holiday" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:500px; margin:80px auto; background:var(--bg-surface, #fff); padding:24px; border-radius:8px; border:1px solid var(--border-color, #e2e8f0);">
        <div class="flex-between" style="margin-bottom: 1.25rem; border-bottom:1px solid var(--border-color, #e2e8f0); padding-bottom:0.75rem;">
            <h3 style="margin: 0; font-size: 1.15rem;">Feiertag bearbeiten</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-edit-holiday').style.display='none'">&times;</button>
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
                <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                    <input type="checkbox" id="edit-holiday-half" name="is_half_day" value="1">
                    Als halben Feiertag werten (z.B. Heiligabend / Silvester)
                </label>
            </div>

            <div class="flex-between" style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-color, #e2e8f0);">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-edit-holiday').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Weiterleitungsregel anlegen / bearbeiten -->
<div id="modal-routing-rule" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:700px; margin:40px auto; background:var(--bg-surface, #fff); padding:24px; border-radius:8px; border:1px solid var(--border-color, #e2e8f0);">
        <div class="flex-between" style="margin-bottom: 1.25rem; border-bottom:1px solid var(--border-color, #e2e8f0); padding-bottom:0.75rem;">
            <h3 id="modal-rule-heading" style="margin: 0; font-size: 1.15rem;">Weiterleitungsregel</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-routing-rule').style.display='none'">&times;</button>
        </div>

        <form id="form-routing-rule" method="post" action="/admin/sla/routing-rules" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" id="edit-rule-id" name="rule_id" value="">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="rule-name">Regelname *</label>
                    <input type="text" id="rule-name" name="name" class="form-control" placeholder="z.B. Hardware-Ausfall Weiterleitung" required>
                </div>
                <div class="form-group">
                    <label for="rule-priority">Ausführungs-Rang (niedrig = zuerst) *</label>
                    <input type="number" id="rule-priority" name="priority_order" min="1" max="999" value="10" class="form-control" required>
                </div>
            </div>

            <div class="form-group">
                <label style="display:flex; align-items:center; gap:0.4rem; cursor:pointer;">
                    <input type="checkbox" id="rule-active" name="is_active" value="1" checked>
                    <strong>Regel sofort aktiv schalten</strong>
                </label>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <h4 style="margin:0 0 0.75rem 0; font-size:0.95rem;">Bedingungen (Filter)</h4>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="rule-match-category">Ticket-Kategorie (optional)</label>
                        <input type="text" id="rule-match-category" name="match_category" class="form-control" placeholder="z.B. hardware, network, software">
                    </div>
                    <div class="form-group">
                        <label for="rule-match-catalog">Service-Katalog-Artikel (optional)</label>
                        <select id="rule-match-catalog" name="match_catalog_slug" class="form-control">
                            <option value="">-- Keine Einschränkung --</option>
                            <?php foreach ($catalogItems as $ci): ?>
                                <option value="<?= e($ci->slug) ?>"><?= e($ci->title) ?> (<?= e($ci->slug) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <h4 style="margin:0 0 0.75rem 0; font-size:0.95rem;">Ziel-Zuweisung</h4>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="rule-target-center">Service-Center zuweisen (optional)</label>
                        <select id="rule-target-center" name="target_service_center_id" class="form-control">
                            <option value="">-- Keine Änderung --</option>
                            <?php foreach ($serviceCenters as $sc): ?>
                                <option value="<?= e($sc->id) ?>"><?= e($sc->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="rule-target-agent">Bearbeiter / Agent zuweisen (optional)</label>
                        <select id="rule-target-agent" name="target_agent_id" class="form-control">
                            <option value="">-- Keine Änderung --</option>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= e($agent->id) ?>"><?= e($agent->fullName()) ?> (<?= e($agent->email) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div style="border:1px solid var(--border-color, #e2e8f0); padding:1rem; border-radius:6px; background:var(--bg-body, #f8fafc); margin-bottom:1rem;">
                <div class="flex-between" style="margin-bottom:0.75rem;">
                    <h4 style="margin:0; font-size:0.95rem;">Parallele Teilaufgaben (Sub-Tasks) generieren</h4>
                    <button type="button" id="btn-add-subtask-row" class="btn btn-outline btn-sm" style="font-size:0.75rem;">
                        + Teilaufgabe hinzufügen
                    </button>
                </div>
                <div id="subtask-templates-list">
                    <!-- Dynamische Zeilen via JS -->
                </div>
            </div>

            <div class="flex-between" style="margin-top:1.25rem; padding-top:1rem; border-top:1px solid var(--border-color, #e2e8f0);">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-routing-rule').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Regel speichern</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- 5. E-Mail-Warteschlange -->
<section class="card">
    <div class="card-header flex-between">
        <div>
            <h2>E-Mail-Warteschlange</h2>
        </div>
        <span class="badge"><?= e(count($mailQueueItems)) ?> Einträge</span>
    </div>

    <div class="table-responsive">
        <table class="table">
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
                        <td colspan="7" class="text-center text-muted">Noch keine E-Mails in der Warteschlange.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($mailQueueItems as $mail): ?>
                        <tr>
                            <td class="text-mono">#<?= e($mail->id) ?></td>
                            <td class="text-mono">
                                <?php if ($mail->ticketId !== null): ?>
                                    <a href="/tickets/<?= e($mail->ticketId) ?>">Ticket #<?= e($mail->ticketId) ?></a>
                                <?php else: ?>
                                    –
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($mail->recipientName ?? '') ?>
                                <div class="text-mono text-muted" style="font-size:0.75rem;"><?= e($mail->recipientEmail) ?></div>
                            </td>
                            <td><?= e($mail->subject) ?></td>
                            <td>
                                <span class="badge <?= e($mail->status->badgeClass()) ?>">
                                    <?= e($mail->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-mono"><?= e($mail->attempts) ?> / <?= e($mail->maxAttempts) ?></td>
                            <td class="text-mono"><?= e(\App\Core\View::formatLocal($mail->createdAt, 'd.m.Y H:i:s')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($canEditSettings): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Profil bearbeiten Modal
    const modalProfile = document.getElementById('modal-edit-profile');
    const is24x7Checkbox = document.getElementById('edit-is-24x7');
    const workingHoursBox = document.getElementById('working-hours-container');

    const toggleWorkingHours = () => {
        if (is24x7Checkbox.checked) {
            workingHoursBox.style.opacity = '0.5';
            workingHoursBox.style.pointerEvents = 'none';
        } else {
            workingHoursBox.style.opacity = '1';
            workingHoursBox.style.pointerEvents = 'auto';
        }
    };
    is24x7Checkbox.addEventListener('change', toggleWorkingHours);

    document.querySelectorAll('.btn-edit-profile').forEach(btn => {
        btn.addEventListener('click', function () {
            const data = JSON.parse(this.dataset.profile);
            document.getElementById('modal-profile-title').textContent = data.name + ' (' + data.priority_label + ')';
            document.getElementById('edit-profile-id').value = data.id;
            document.getElementById('edit-profile-name').value = data.name;
            document.getElementById('edit-response-minutes').value = data.response_time_minutes;
            document.getElementById('edit-resolution-minutes').value = data.resolution_time_minutes;
            document.getElementById('edit-warning-threshold').value = data.warning_threshold_percent;
            document.getElementById('edit-work-start').value = data.work_start_time;
            document.getElementById('edit-work-end').value = data.work_end_time;
            document.getElementById('edit-timezone').value = data.timezone;
            document.getElementById('edit-calendar-code').value = data.calendar_code;

            is24x7Checkbox.checked = !!data.is_24x7;
            toggleWorkingHours();

            const bdays = Array.isArray(data.business_days) ? data.business_days : [1, 2, 3, 4, 5];
            for (let i = 1; i <= 7; i++) {
                const cb = document.getElementById('bday-' + i);
                if (cb) {
                    cb.checked = bdays.includes(i);
                }
            }

            modalProfile.style.display = 'block';
        });
    });

    // 2. Feiertag bearbeiten Modal
    const modalHoliday = document.getElementById('modal-edit-holiday');
    document.querySelectorAll('.btn-edit-holiday').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('edit-holiday-id').value = this.dataset.id;
            document.getElementById('edit-holiday-calendar').value = this.dataset.calendar;
            document.getElementById('edit-holiday-date').value = this.dataset.date;
            document.getElementById('edit-holiday-name').value = this.dataset.name;
            document.getElementById('edit-holiday-half').checked = this.dataset.half === '1';
            modalHoliday.style.display = 'block';
        });
    });

    // 3. Routing-Regeln Modal & Repeater
    const modalRule = document.getElementById('modal-routing-rule');
    const formRule = document.getElementById('form-routing-rule');
    const subtaskContainer = document.getElementById('subtask-templates-list');

    const addSubtaskRow = (title = '', group = '1st-Level Support') => {
        const row = document.createElement('div');
        row.className = 'subtask-row grid-two-col';
        row.style.marginBottom = '0.5rem';
        row.style.gap = '0.5rem';
        row.style.alignItems = 'center';
        row.innerHTML = `
            <input type="text" name="subtask_title[]" value="${escapeHtml(title)}" class="form-control" placeholder="Aufgabentitel (z.B. Hardwaretausch vorbereiten)" required>
            <div style="display:flex; gap:0.4rem; align-items:center;">
                <input type="text" name="subtask_group[]" value="${escapeHtml(group)}" class="form-control" placeholder="Zugewiesene Gruppe (z.B. IT-Support)" style="flex:1;">
                <button type="button" class="btn btn-outline btn-sm btn-remove-subtask" style="color:var(--color-danger, #ef4444); padding:0.25rem 0.5rem;" title="Entfernen">&times;</button>
            </div>
        `;
        row.querySelector('.btn-remove-subtask').addEventListener('click', () => row.remove());
        subtaskContainer.appendChild(row);
    };

    const escapeHtml = (str) => {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    };

    document.getElementById('btn-add-subtask-row').addEventListener('click', () => addSubtaskRow('', '1st-Level Support'));

    document.getElementById('btn-create-rule').addEventListener('click', function () {
        document.getElementById('modal-rule-heading').textContent = 'Neue Weiterleitungsregel anlegen';
        formRule.action = '/admin/sla/routing-rules';
        document.getElementById('edit-rule-id').value = '';
        document.getElementById('rule-name').value = '';
        document.getElementById('rule-priority').value = '10';
        document.getElementById('rule-active').checked = true;
        document.getElementById('rule-match-category').value = '';
        document.getElementById('rule-match-catalog').value = '';
        document.getElementById('rule-target-center').value = '';
        document.getElementById('rule-target-agent').value = '';
        subtaskContainer.innerHTML = '';
        modalRule.style.display = 'block';
    });

    document.querySelectorAll('.btn-edit-rule').forEach(btn => {
        btn.addEventListener('click', function () {
            const data = JSON.parse(this.dataset.rule);
            document.getElementById('modal-rule-heading').textContent = 'Weiterleitungsregel bearbeiten: ' + data.name;
            formRule.action = '/admin/sla/routing-rules/update';
            document.getElementById('edit-rule-id').value = data.id;
            document.getElementById('rule-name').value = data.name || '';
            document.getElementById('rule-priority').value = data.priority_order || 10;
            document.getElementById('rule-active').checked = !!data.is_active;
            document.getElementById('rule-match-category').value = data.match_category || '';
            document.getElementById('rule-match-catalog').value = data.match_catalog_slug || '';
            document.getElementById('rule-target-center').value = data.target_service_center_id || '';
            document.getElementById('rule-target-agent').value = data.target_agent_id || '';

            subtaskContainer.innerHTML = '';
            if (Array.isArray(data.subtask_templates) && data.subtask_templates.length > 0) {
                data.subtask_templates.forEach(tpl => addSubtaskRow(tpl.title, tpl.assigned_group));
            }

            modalRule.style.display = 'block';
        });
    });

    // Modal background click to close
    window.addEventListener('click', function (e) {
        if (e.target === modalProfile) modalProfile.style.display = 'none';
        if (e.target === modalHoliday) modalHoliday.style.display = 'none';
        if (e.target === modalRule) modalRule.style.display = 'none';
    });
});
</script>
<?php endif; ?>
