<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;

/**
 * @var list<array{
 *     ticket: \App\Models\Ticket,
 *     detail: \App\Models\ChangeRequestDetail,
 *     asset_names: list<string>,
 *     asset_ids: list<int>,
 *     conflicts_with: list<string>
 * }> $entries
 * @var string $currentMonth
 * @var \DateTimeImmutable $firstOfMonth
 * @var \DateTimeImmutable $lastOfMonth
 * @var string $prevMonth
 * @var string $nextMonth
 * @var ChangeCategory|null $selectedCategory
 * @var ChangePhase|null $selectedPhase
 */

$daysInMonth = (int) $firstOfMonth->format('t');
$firstWeekday = (int) $firstOfMonth->format('N'); // 1 (Mo) .. 7 (So)

// Gruppiere Einträge nach Kalendertag (YYYY-MM-DD)
$entriesByDay = [];
foreach ($entries as $entry) {
    $d = $entry['detail'];
    $cursor = $d->plannedStartAt->setTime(0, 0, 0);
    $endDay = $d->plannedEndAt->setTime(23, 59, 59);
    $safety = 0;
    while ($cursor <= $endDay && $safety < 62) {
        $dayKey = $cursor->format('Y-m-d');
        $entriesByDay[$dayKey][] = $entry;
        $cursor = $cursor->modify('+1 day');
        $safety++;
    }
}

$monthNames = [
    1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April',
    5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
];
$monthLabel = ($monthNames[(int) $firstOfMonth->format('n')] ?? $firstOfMonth->format('F')) . ' ' . $firstOfMonth->format('Y');
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div style="display:flex;align-items:center;gap:0.75rem;">
            <h2>Änderungskalender (Change-Kalender): <?= e($monthLabel) ?></h2>
        </div>
        <div class="actions" style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap;">
            <a href="/changes/calendar?month=<?= e($prevMonth) ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('chevron-left') ?> Vorheriger Monat
            </a>
            <a href="/changes/calendar" class="btn btn-ghost btn-sm">Aktueller Monat</a>
            <a href="/changes/calendar?month=<?= e($nextMonth) ?>" class="btn btn-outline btn-sm">
                Nächster Monat <?= svg_icon('chevron-right') ?>
            </a>
            <a href="/changes" class="btn btn-outline btn-sm">Listenansicht</a>
            <a href="/changes/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Änderung planen
            </a>
        </div>
    </div>

    <!-- Filter -->
    <form method="get" action="/changes/calendar" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;margin-bottom:1rem;">
        <input type="hidden" name="month" value="<?= e($currentMonth) ?>">
        <div class="form-group mb-0" style="min-width:170px;">
            <label for="cal_cat" style="font-size:0.85rem;font-weight:600;">Änderungsart (Change-Art)</label>
            <select id="cal_cat" name="category" class="form-control form-control-sm">
                <option value="">– Alle Arten –</option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:170px;">
            <label for="cal_phase" style="font-size:0.85rem;font-weight:600;">Phase</label>
            <select id="cal_phase" name="phase" class="form-control form-control-sm">
                <option value="">– Alle Phasen –</option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-sm btn-outline">Filtern</button>
    </form>

    <!-- Monatsraster -->
    <div class="change-calendar-grid">
        <?php foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $weekdayName): ?>
            <div class="change-calendar-weekday">
                <?= e($weekdayName) ?>
            </div>
        <?php endforeach; ?>

        <?php for ($pad = 1; $pad < $firstWeekday; $pad++): ?>
            <div class="change-calendar-pad"></div>
        <?php endfor; ?>

        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
            <?php
            $dateKey = sprintf('%s-%02d', $currentMonth, $day);
            $dayEntries = $entriesByDay[$dateKey] ?? [];
            $isToday = $dateKey === (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
            ?>
            <div class="change-calendar-day<?= $isToday ? ' is-today' : '' ?>">
                <div class="flex-between">
                    <span class="change-calendar-day-num">
                        <?= $day ?>.
                    </span>
                    <?php if (count($dayEntries) > 0): ?>
                        <span class="badge badge-neutral" style="font-size:0.65rem;padding:1px 5px;"><?= count($dayEntries) ?></span>
                    <?php endif; ?>
                </div>

                <?php foreach ($dayEntries as $item): ?>
                    <?php
                    $t = $item['ticket'];
                    $d = $item['detail'];
                    $hasConflict = $item['conflicts_with'] !== [];
                    ?>
                    <a href="/tickets/<?= e($t->id) ?>"
                       class="change-calendar-item<?= $hasConflict ? ' has-conflict' : '' ?>">
                        <div class="flex-between" style="gap:4px;">
                            <strong class="text-mono" style="font-size:0.7rem;"><?= e($t->ticketNumber) ?></strong>
                            <span class="text-muted" style="font-size:0.68rem;"><?= e($d->plannedStartAt->format('H:i')) ?></span>
                        </div>
                        <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= e($t->title) ?>
                        </div>
                        <?php if ($hasConflict): ?>
                            <div class="change-calendar-conflict-label">
                                <?= svg_icon('warning') ?> Konflikt: <?= e(implode(', ', $item['conflicts_with'])) ?>
                            </div>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endfor; ?>
    </div>
</div>

<!-- Chronologische Timeline des Monats -->
<div class="card">
    <div class="card-header">
        <h2>Chronologische Wartungsfenster &amp; Kollisionsprüfung</h2>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Zeitfenster (UTC)</th>
                    <th>Änderung (Change)</th>
                    <th>Änderungsart</th>
                    <th>Ziel</th>
                    <th>Phase</th>
                    <th>Kollisionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($entries === []): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted" style="padding:2rem;">
                            Keine eingeplanten Änderungen im gewählten Zeitraum.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($entries as $item): ?>
                        <?php
                        $t = $item['ticket'];
                        $d = $item['detail'];
                        $conflicts = $item['conflicts_with'];
                        ?>
                        <tr>
                            <td class="text-mono" style="font-size:0.82rem;">
                                <?= e($d->plannedStartAt->format('d.m.Y H:i')) ?> – <?= e($d->plannedEndAt->format('d.m.Y H:i')) ?>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($t->id) ?>" style="font-weight:600;">
                                    <?= e($t->ticketNumber) ?> – <?= e($t->title) ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge <?= e($d->changeCategory->badgeClass()) ?>">
                                    <?= e($d->changeCategory->label()) ?>
                                </span>
                            </td>
                            <td style="font-size:0.85rem;">
                                <?php if ($d->targetsDeploymentType()): ?>
                                    <?= e($d->deploymentTypeName ?? 'Ausbringungstyp') ?>
                                <?php else: ?>
                                    <?= e($item['asset_names'] !== [] ? implode(', ', $item['asset_names']) : 'Geräte / Systeme (CMDB)') ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($d->changePhase->badgeClass()) ?>">
                                    <?= e($d->changePhase->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($conflicts !== []): ?>
                                    <span class="badge badge-danger">
                                        <?= svg_icon('warning') ?> Überschneidung mit <?= e(implode(', ', $conflicts)) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-success">Konfliktfrei</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
