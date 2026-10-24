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
            <h2>Change-Kalender: <?= e($monthLabel) ?></h2>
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
            <label for="cal_cat" style="font-size:0.85rem;font-weight:600;">Change-Art</label>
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
    <div style="display:grid;grid-template-columns:repeat(7, minmax(120px, 1fr));gap:1px;background:var(--border-color,#e2e8f0);border:1px solid var(--border-color,#e2e8f0);border-radius:6px;overflow:hidden;">
        <?php foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $weekdayName): ?>
            <div style="background:var(--bg-subtle,#f8fafc);padding:0.5rem;font-weight:600;font-size:0.8rem;text-align:center;">
                <?= e($weekdayName) ?>
            </div>
        <?php endforeach; ?>

        <?php for ($pad = 1; $pad < $firstWeekday; $pad++): ?>
            <div style="background:#f8fafc;min-height:105px;padding:0.4rem;"></div>
        <?php endfor; ?>

        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
            <?php
            $dateKey = sprintf('%s-%02d', $currentMonth, $day);
            $dayEntries = $entriesByDay[$dateKey] ?? [];
            $isToday = $dateKey === (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
            ?>
            <div style="background:#fff;min-height:105px;padding:0.45rem;display:flex;flex-direction:column;gap:0.3rem;<?= $isToday ? 'box-shadow:inset 0 0 0 2px var(--primary,#2563eb);' : '' ?>">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-size:0.8rem;font-weight:<?= $isToday ? '700' : '600' ?>;color:<?= $isToday ? 'var(--primary,#2563eb)' : 'var(--text-muted)' ?>;">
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
                       style="display:block;text-decoration:none;padding:0.25rem 0.4rem;border-radius:4px;font-size:0.75rem;background:<?= $hasConflict ? '#fef2f2' : '#f1f5f9' ?>;border-left:3px solid <?= $hasConflict ? '#dc2626' : '#2563eb' ?>;color:var(--text-main);">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:4px;">
                            <strong class="text-mono" style="font-size:0.7rem;"><?= e($t->ticketNumber) ?></strong>
                            <span style="font-size:0.68rem;color:var(--text-muted);"><?= e($d->plannedStartAt->format('H:i')) ?></span>
                        </div>
                        <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= e($t->title) ?>
                        </div>
                        <?php if ($hasConflict): ?>
                            <div style="color:#b91c1c;font-size:0.68rem;font-weight:600;margin-top:2px;">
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
                    <th>Change</th>
                    <th>Change-Art</th>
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
                                    <?= e($item['asset_names'] !== [] ? implode(', ', $item['asset_names']) : 'CMDB-Assets') ?>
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
