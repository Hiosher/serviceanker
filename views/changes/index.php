<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;

/**
 * @var list<array{ticket: \App\Models\Ticket, detail: \App\Models\ChangeRequestDetail, asset_names: list<string>}> $changes
 * @var array{upcoming_scheduled: int, pending_cab_review: int, currently_implementing: int, emergency_patches_30d: int} $kpis
 * @var ChangeCategory|null $selectedCategory
 * @var ChangePhase|null $selectedPhase
 * @var ChangeRiskLevel|null $selectedRisk
 * @var ChangeTargetType|null $selectedTargetType
 * @var string $searchQuery
 */

$canCreateChange = (
    \App\Core\Session::hasPermission('change.create')
    || \App\Core\Session::hasPermission('ticket.create.change')
) && \App\Core\Session::get('role_slug') !== 'revisor';

$canManageChange = (
    \App\Core\Session::hasPermission('change.manage')
    || \App\Core\Session::hasPermission('template.manage')
) && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Geplante Änderungen</div>
        <div class="stat-value"><?= e($kpis['upcoming_scheduled']) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Freigaben (CAB)</div>
        <div class="stat-value"><?= e($kpis['pending_cab_review']) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Aktive Wartungsfenster</div>
        <div class="stat-value"><?= e($kpis['currently_implementing']) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Notfallpatches (30 Tage)</div>
        <div class="stat-value"><?= e($kpis['emergency_patches_30d']) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h2>Änderungen (<?= count($changes) ?>)</h2>
        <div class="actions" style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            <a href="/changes/calendar" class="btn btn-outline btn-sm">
                <?= svg_icon('calendar') ?> Change-Kalender
            </a>
            <?php if ($canManageChange): ?>
                <a href="/admin/change-deployment-types" class="btn btn-outline btn-sm">
                    <?= svg_icon('layers') ?> Ausbringungstypen
                </a>
                <a href="/admin/templates?type=change" class="btn btn-outline btn-sm">
                    <?= svg_icon('settings') ?> Change-Vorlagen
                </a>
            <?php endif; ?>
            <?php if ($canCreateChange): ?>
                <a href="/changes/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Änderung planen
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filterleiste -->
    <form method="get" action="/changes" class="filter-bar mb-lg" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:var(--radius-md,6px);border:1px solid var(--border-color,#e2e8f0);">
        <div class="form-group mb-0" style="min-width:160px;">
            <label for="f_category" style="font-size:0.85rem;font-weight:600;">Change-Art</label>
            <select id="f_category" name="category" class="form-control form-control-sm">
                <option value="">– Alle Arten –</option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:170px;">
            <label for="f_phase" style="font-size:0.85rem;font-weight:600;">Phase</label>
            <select id="f_phase" name="phase" class="form-control form-control-sm">
                <option value="">– Alle Phasen –</option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:150px;">
            <label for="f_risk" style="font-size:0.85rem;font-weight:600;">Risiko</label>
            <select id="f_risk" name="risk" class="form-control form-control-sm">
                <option value="">– Alle Risiken –</option>
                <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                    <option value="<?= e($rl->value) ?>" <?= $selectedRisk === $rl ? 'selected' : '' ?>>
                        <?= e($rl->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:170px;">
            <label for="f_target" style="font-size:0.85rem;font-weight:600;">Zielzuordnung</label>
            <select id="f_target" name="target" class="form-control form-control-sm">
                <option value="">– Alle Ziele –</option>
                <?php foreach (ChangeTargetType::cases() as $tt): ?>
                    <option value="<?= e($tt->value) ?>" <?= $selectedTargetType === $tt ? 'selected' : '' ?>>
                        <?= e($tt->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="flex:1;min-width:180px;">
            <label for="f_q" style="font-size:0.85rem;font-weight:600;">Suche</label>
            <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                   value="<?= e($searchQuery) ?>" placeholder="CHG-Nummer oder Titel...">
        </div>

        <div class="filter-actions mb-0">
            <button type="submit" class="btn btn-sm btn-outline">Filtern</button>
            <?php if ($selectedCategory !== null || $selectedPhase !== null || $selectedRisk !== null || $selectedTargetType !== null || $searchQuery !== ''): ?>
                <a href="/changes" class="btn btn-sm btn-ghost">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Nummer</th>
                    <th>Titel &amp; Vorlage</th>
                    <th>Change-Art</th>
                    <th>Ziel (Assets / Ausbringungstyp)</th>
                    <th>Geplantes Zeitfenster (UTC)</th>
                    <th>Risiko</th>
                    <th>Phase</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($changes === []): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding:2.5rem;">
                            Keine Änderungen für die aktuelle Filterung gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($changes as $row): ?>
                        <?php
                        $t = $row['ticket'];
                        $d = $row['detail'];
                        $assetNames = $row['asset_names'];
                        ?>
                        <tr>
                            <td class="text-mono">
                                <a href="/tickets/<?= e($t->id) ?>" style="font-weight:600;">
                                    <?= e($t->ticketNumber) ?>
                                </a>
                            </td>
                            <td>
                                <a href="/tickets/<?= e($t->id) ?>" style="font-weight:600;color:var(--text-main);">
                                    <?= e($t->title) ?>
                                </a>
                                <?php if ($d->isEmergencyFastTrack): ?>
                                    <span class="badge badge-danger" style="font-size:0.7rem;margin-left:4px;">Fast-Track</span>
                                <?php endif; ?>
                                <?php if ($t->catalogItemName): ?>
                                    <div class="text-muted" style="font-size:0.78rem;">
                                        Vorlage: <?= e($t->catalogItemName) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($d->changeCategory->badgeClass()) ?>">
                                    <?= svg_icon($d->changeCategory->icon()) ?>
                                    <?= e($d->changeCategory->label()) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($d->targetsDeploymentType()): ?>
                                    <div style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;">
                                        <?= svg_icon($d->deploymentTypeIcon ?? 'layers') ?>
                                        <span><?= e($d->deploymentTypeName ?? 'Ausbringungstyp') ?></span>
                                    </div>
                                    <small class="text-muted">Ausbringungstyp</small>
                                <?php else: ?>
                                    <?php if ($assetNames !== []): ?>
                                        <div style="font-size:0.85rem;">
                                            <?= e($assetNames[0]) ?>
                                            <?php if (count($assetNames) > 1): ?>
                                                <span class="badge badge-neutral" style="font-size:0.7rem;">+<?= count($assetNames) - 1 ?> weitere</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted" style="font-size:0.85rem;">CMDB-Assets</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:0.85rem;">
                                <div><?= e($d->plannedStartAt->format('d.m.Y H:i')) ?></div>
                                <div class="text-muted">bis <?= e($d->plannedEndAt->format('d.m.Y H:i')) ?></div>
                                <?php if ($d->requiresDowntime): ?>
                                    <span class="badge badge-warning" style="font-size:0.7rem;margin-top:2px;">
                                        Ausfallzeit: <?= e($d->estimatedDowntimeMinutes) ?> Min.
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($d->riskLevel->badgeClass()) ?>">
                                    <?= e($d->riskLevel->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= e($d->changePhase->badgeClass()) ?>">
                                    <?= e($d->changePhase->label()) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
