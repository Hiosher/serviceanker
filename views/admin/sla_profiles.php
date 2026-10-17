<?php
/**
 * @var list<\App\Models\SlaProfile> $profiles
 * @var list<\App\Models\Holiday> $holidays
 * @var list<\App\Models\RoutingRule> $routingRules
 * @var list<\App\Models\MailQueueItem> $mailQueueItems
 * @var array<string, array<string, \App\Enums\Priority>> $priorityMatrix
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 */
$canEditSettings = \App\Core\Session::hasPermission('system.settings');
?>

<!-- 1. ITIL v4 Prioritätsmatrix (Impact × Urgency) -->
<section class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>ITIL v4 Prioritätsmatrix (Impact &times; Urgency)</h2>
            <p class="text-muted">
                Automatische Ableitung der Ticket-Priorität (<code>P1</code>–<code>P4</code>) und Zuweisung des korrespondierenden Netto-SLA-Profils.
            </p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Auswirkung (Impact) \ Dringlichkeit (Urgency)</th>
                    <?php foreach ($urgencies as $urgency): ?>
                        <th><?= e($urgency->label()) ?> (<code><?= e($urgency->value) ?></code>)</th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($impacts as $impact): ?>
                    <tr>
                        <td>
                            <strong><?= e($impact->label()) ?></strong>
                            <div class="text-muted text-mono" style="font-size:0.75rem;"><?= e($impact->value) ?></div>
                        </td>
                        <?php foreach ($urgencies as $urgency): ?>
                            <?php $calcPrio = $priorityMatrix[$impact->value][$urgency->value] ?? \App\Enums\Priority::P3_MEDIUM; ?>
                            <td>
                                <span class="badge <?= e($calcPrio->badgeClass()) ?>">
                                    <?= e($calcPrio->label()) ?>
                                </span>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- 2. Netto-SLA-Profile & Service-Zeitzonen -->
<section class="card mb-lg">
    <div class="card-header">
        <h2>Netto-SLA-Profile &amp; Geschäftszeiten</h2>
        <p class="text-muted">
            SLA-Fristen zählen ausschließlich innerhalb der konfigurierten Servicezeiten abzüglich regionaler Feiertage und Pending-Pausen (Stop-Watch-Prinzip).
        </p>
    </div>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Priorität</th>
                    <th>Profilname</th>
                    <th>Reaktionszeit</th>
                    <th>Lösungszeit (Netto)</th>
                    <th>Servicefenster</th>
                    <th>Zeitzone &amp; Kalender</th>
                    <?php if ($canEditSettings): ?>
                        <th>Konfiguration anpassen</th>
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
                        <td class="text-mono"><?= e($profile->formattedResponseTarget()) ?> (<?= e($profile->responseTimeMinutes) ?> Min.)</td>
                        <td class="text-mono"><?= e($profile->formattedResolutionTarget()) ?> (<?= e($profile->resolutionTimeMinutes) ?> Min.)</td>
                        <td>
                            <?php if ($profile->is24x7): ?>
                                <span class="badge badge-danger">24/7 Rund um die Uhr</span>
                            <?php else: ?>
                                <span class="badge"><?= e($profile->serviceHoursSummary()) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-mono" style="font-size:0.82rem;">
                            <?= e($profile->timezone) ?><br>
                            <span class="text-muted">Kalender: <?= e($profile->calendarCode) ?></span>
                        </td>
                        <?php if ($canEditSettings): ?>
                            <td>
                                <form method="post" action="/admin/sla/profiles" class="filter-bar" style="gap:0.4rem;align-items:center;">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="profile_id" value="<?= e($profile->id) ?>">
                                    <input type="hidden" name="warning_threshold_percent" value="<?= e($profile->warningThresholdPercent) ?>">
                                    <input type="hidden" name="work_start_time" value="<?= e($profile->workStartTime) ?>">
                                    <input type="hidden" name="work_end_time" value="<?= e($profile->workEndTime) ?>">
                                    <label style="font-size:0.75rem;">
                                        Reaktion (Min.)
                                        <input type="number" name="response_time_minutes" value="<?= e($profile->responseTimeMinutes) ?>" min="1" max="10080" class="form-control" style="width:85px;">
                                    </label>
                                    <label style="font-size:0.75rem;">
                                        Lösung (Min.)
                                        <input type="number" name="resolution_time_minutes" value="<?= e($profile->resolutionTimeMinutes) ?>" min="5" max="43200" class="form-control" style="width:95px;">
                                    </label>
                                    <label style="font-size:0.75rem;display:flex;align-items:center;gap:0.25rem;margin-top:0.9rem;">
                                        <input type="checkbox" name="is_24x7" value="1" <?= $profile->is24x7 ? 'checked' : '' ?>>
                                        24/7
                                    </label>
                                    <button type="submit" class="btn btn-outline btn-sm" style="margin-top:0.9rem;">Speichern</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="grid-two-col mb-lg">
    <!-- 3. Regionaler Feiertagskalender (DE-BUND) -->
    <section class="card">
        <div class="card-header">
            <h2>Feiertagskalender (<code>DE-BUND</code>)</h2>
            <p class="text-muted">Gesetzliche Feiertage und Halbtage (24.12. / 31.12.) für die Netto-SLA-Berechnung</p>
        </div>

        <div class="table-responsive" style="max-height:320px;overflow-y:auto;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Feiertag</th>
                        <th>Typ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($holidays as $holiday): ?>
                        <tr>
                            <td class="text-mono"><?= e($holiday->holidayDate) ?></td>
                            <td><?= e($holiday->name) ?></td>
                            <td>
                                <?php if ($holiday->isHalfDay): ?>
                                    <span class="badge badge-warning">Halbtag (50% SLA-Zeit)</span>
                                <?php else: ?>
                                    <span class="badge">Ganztägig frei</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($canEditSettings): ?>
            <hr style="border:0;border-top:1px solid var(--border-color);margin:1rem 0;">
            <form method="post" action="/admin/sla/holidays" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" name="calendar_code" value="DE-BUND">
                <h3 style="font-size:0.95rem;margin:0;">Neuen Feiertag eintragen</h3>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="holiday_date">Datum (YYYY-MM-DD) *</label>
                        <input type="date" id="holiday_date" name="holiday_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="holiday_name">Bezeichnung *</label>
                        <input type="text" id="holiday_name" name="name" class="form-control" placeholder="z.B. Fronleichnam" required>
                    </div>
                </div>
                <div class="flex-between">
                    <label style="font-size:0.85rem;display:flex;align-items:center;gap:0.4rem;">
                        <input type="checkbox" name="is_half_day" value="1">
                        Als Halbtags-Feiertag werten (z.B. Heiligabend)
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Feiertag speichern</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <!-- 4. Regelbasiertes Routing & Parallele Sub-Tasks (Event-Dispatcher) -->
    <section class="card">
        <div class="card-header">
            <h2>Workflow-Routing &amp; Sub-Task-Templates</h2>
            <p class="text-muted">Automatische Ausführung via <code>TicketCreatedEvent</code> im Event-Dispatcher</p>
        </div>

        <div class="form-stack">
            <?php foreach ($routingRules as $rule): ?>
                <div class="custom-field-item">
                    <div class="flex-between">
                        <strong><?= e($rule->name) ?></strong>
                        <span class="badge badge-permission">Priorität #<?= e($rule->priorityOrder) ?></span>
                    </div>
                    <div class="text-muted" style="font-size:0.8rem;margin-top:0.25rem;">
                        <?php if ($rule->matchCategory !== null): ?>
                            Kategorie: <code><?= e($rule->matchCategory) ?></code>
                        <?php endif; ?>
                        <?php if ($rule->matchCatalogSlug !== null): ?>
                            &bull; Katalog-Slug: <code><?= e($rule->matchCatalogSlug) ?></code>
                        <?php endif; ?>
                        <?php if ($rule->targetAgentName !== null): ?>
                            &bull; Auto-Assign: <strong><?= e($rule->targetAgentName) ?></strong>
                        <?php endif; ?>
                    </div>
                    <?php if ($rule->subtaskTemplates !== []): ?>
                        <ul style="margin:0.4rem 0 0 1.1rem;padding:0;font-size:0.8rem;">
                            <?php foreach ($rule->subtaskTemplates as $tpl): ?>
                                <li>
                                    <?= e($tpl['title'] ?? '') ?>
                                    <?php if (!empty($tpl['assigned_group'])): ?>
                                        <span class="text-muted">(<?= e((string) $tpl['assigned_group']) ?>)</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<!-- 5. Asynchrone E-Mail-Warteschlange (mail_queue) -->
<section class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Asynchrone SMTP-Versand-Queue (<code>mail_queue</code>)</h2>
            <p class="text-muted">
                Entkoppelte Benachrichtigungen inkl. RFC-3834 Loop-Protection-Headern (<code>Auto-Submitted: auto-generated</code>).
            </p>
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
                    <th>Erstellt (Lokal)</th>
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
