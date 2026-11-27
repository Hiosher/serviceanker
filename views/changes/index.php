<?php
use App\Enums\ChangeCategory;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;

/**
 * @var list<\App\Models\ChangeRequest> $changes
 * @var array{total: int, open: int, cab_review: int, scheduled: int, implementing: int, emergency: int, completed_30d: int} $kpis
 * @var list<array{approval: \App\Models\ChangeApproval, change_number: string, change_title: string, change_phase: string, planned_start_at: string}> $pendingApprovals
 * @var bool $isRequesterOnly
 * @var ChangeCategory|null $selectedCategory
 * @var ChangePhase|null $selectedPhase
 * @var ChangeRiskLevel|null $selectedRisk
 * @var ChangeTargetType|null $selectedTargetType
 * @var string $searchQuery
 */

$canCreateChange = \App\Core\Session::hasPermission('change.create')
    && \App\Core\Session::get('role_slug') !== 'revisor';

$canManageChange = \App\Core\Session::hasPermission('change.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($changes) ?> Änderungen</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/changes/calendar" class="btn btn-outline btn-sm">
            <?= svg_icon('calendar') ?> Änderungskalender (Change-Kalender)
        </a>
        <?php if ($canManageChange): ?>
            <a href="/admin/change-deployment-types" class="btn btn-outline btn-sm">
                <?= svg_icon('layers') ?> Ausbringungstypen
            </a>
            <a href="/admin/change-templates" class="btn btn-outline btn-sm">
                <?= svg_icon('settings') ?> Änderungsvorlagen
            </a>
        <?php endif; ?>
        <?php if ($canCreateChange): ?>
            <a href="/changes/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Änderung planen
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Geplante Änderungen</div>
        <div class="stat-value"><?= e($kpis['scheduled'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Freigaben (CAB)</div>
        <div class="stat-value"><?= e($kpis['cab_review'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">In Durchführung</div>
        <div class="stat-value"><?= e($kpis['implementing'] ?? 0) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Abgeschlossen (30 Tage)</div>
        <div class="stat-value"><?= e($kpis['completed_30d'] ?? 0) ?></div>
    </div>
</div>

<?php if (!empty($pendingApprovals)): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h3><?= svg_icon('check-circle') ?> Deine offenen Change-Freigaben (<?= (int) count($pendingApprovals) ?>)</h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nummer</th>
                        <th>Titel</th>
                        <th>Freigabestufe</th>
                        <th>Geplanter Beginn</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingApprovals as $item): ?>
                        <?php $appr = $item['approval']; ?>
                        <tr>
                            <td><strong><?= e($item['change_number']) ?></strong></td>
                            <td><?= e($item['change_title']) ?></td>
                            <td><?= e($appr->stepName) ?></td>
                            <td><?= e($item['planned_start_at']) ?> UTC</td>
                            <td>
                                <a href="/changes/<?= e($appr->changeId) ?>" class="btn btn-outline btn-sm">Prüfen &amp; entscheiden</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/changes" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="f_q">Suche</label>
            <input type="text" id="f_q" name="q" class="form-control form-control-sm"
                   value="<?= e($searchQuery) ?>" placeholder="CHG-Nummer oder Titel…">
        </div>

        <div class="form-group filter-field">
            <label for="f_category">Änderungsart (Change-Art)</label>
            <select id="f_category" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Arten –</option>
                <?php foreach (ChangeCategory::cases() as $cc): ?>
                    <option value="<?= e($cc->value) ?>" <?= $selectedCategory === $cc ? 'selected' : '' ?>>
                        <?= e($cc->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_phase">Phase</label>
            <select id="f_phase" name="phase" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Phasen –</option>
                <?php foreach (ChangePhase::cases() as $cp): ?>
                    <option value="<?= e($cp->value) ?>" <?= $selectedPhase === $cp ? 'selected' : '' ?>>
                        <?= e($cp->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_risk">Risiko</label>
            <select id="f_risk" name="risk" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Risiken –</option>
                <?php foreach (ChangeRiskLevel::cases() as $rl): ?>
                    <option value="<?= e($rl->value) ?>" <?= $selectedRisk === $rl ? 'selected' : '' ?>>
                        <?= e($rl->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="f_target">Zielzuordnung</label>
            <select id="f_target" name="target" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Ziele –</option>
                <?php foreach (ChangeTargetType::cases() as $tt): ?>
                    <option value="<?= e($tt->value) ?>" <?= $selectedTargetType === $tt ? 'selected' : '' ?>>
                        <?= e($tt->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($searchQuery !== '' || $selectedCategory !== null || $selectedPhase !== null || $selectedRisk !== null || $selectedTargetType !== null): ?>
                <a href="/changes" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Change-Liste -->
<div class="card">
    <div class="card-body">
        <?php if (empty($changes)): ?>
            <div class="empty-state">
                <p>Keine Änderungen für die gewählten Filterkriterien gefunden.</p>
                <?php if ($canCreateChange): ?>
                    <a href="/changes/create" class="btn btn-outline btn-sm">Erste Änderung planen</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Nummer</th>
                            <th>Titel &amp; Ziel</th>
                            <th>Art</th>
                            <th>Risiko</th>
                            <th>Phase</th>
                            <th>Zeitfenster (UTC)</th>
                            <th>Verantwortlich</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($changes as $chg): ?>
                            <tr>
                                <td>
                                    <a href="/changes/<?= e($chg->id) ?>"><strong><?= e($chg->changeNumber) ?></strong></a>
                                    <?php if ($chg->isEmergencyFastTrack): ?>
                                        <div><span class="badge badge-danger">Notfall-Fast-Track</span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/changes/<?= e($chg->id) ?>"><?= e($chg->title) ?></a>
                                    <div class="text-muted text-sm">
                                        <?php if ($chg->targetsDeploymentType()): ?>
                                            <?= svg_icon($chg->deploymentTypeIcon ?? 'layers') ?>
                                            <?= e($chg->deploymentTypeName ?? 'Ausbringungstyp') ?>
                                        <?php else: ?>
                                            <?= svg_icon('database') ?>
                                            <?= (int) $chg->affectedCiCount ?> CMDB-Asset(s)
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->changeCategory->badgeClass()) ?>">
                                        <?= e($chg->changeCategory->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->riskLevel->badgeClass()) ?>">
                                        <?= e($chg->riskLevel->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($chg->changePhase->badgeClass()) ?>">
                                        <?= e($chg->changePhase->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <div><?= e($chg->plannedStartAt->format('d.m.Y H:i')) ?></div>
                                    <div class="text-muted text-sm">bis <?= e($chg->plannedEndAt->format('d.m.Y H:i')) ?></div>
                                </td>
                                <td>
                                    <?= e($chg->assignedUserName ?? 'Nicht zugewiesen') ?>
                                    <?php if ($chg->serviceCenterName !== null): ?>
                                        <div class="text-muted text-sm"><?= e($chg->serviceCenterName) ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
