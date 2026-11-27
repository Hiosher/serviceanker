<?php
/**
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 */
$snapshots = $snapshots ?? [];
$canReview = \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin');

$preSelectedCiId = isset($_GET['ci_id']) ? (int) $_GET['ci_id'] : 0;
$preSelectedSnapshotId = isset($_GET['snapshot_id']) ? (int) $_GET['snapshot_id'] : 0;
$preSelectedType = isset($_GET['type']) ? (string) $_GET['type'] : 'soll_soll';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($campaigns) ?> Kampagnen</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline"><?= svg_icon('database') ?> Ist-Berechtigungen (Import)</a>
        <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte</a>
        <a href="/irm/positions" class="btn btn-sm btn-outline">Stellen</a>
    </div>
</div>

<div class="card">

    <?php if ($canReview): ?>
    <div class="irm-card-section">
        <h3 class="irm-section-title">Neue Rezertifizierungskampagne starten</h3>
        <form method="POST" action="/irm/certification" class="irm-inline-create-grid" data-irm-campaign-form="true">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="campaign_type">Art der Rezertifizierung *</label>
                <select id="campaign_type" name="campaign_type" class="form-control" required>
                    <option value="soll_soll" <?= $preSelectedType === 'soll_soll' ? 'selected' : '' ?>>
                        Soll-Soll (Interne Dokumentation)
                    </option>
                    <option value="soll_ist" <?= $preSelectedType === 'soll_ist' ? 'selected' : '' ?>>
                        Soll-Ist (Abgleich Zielsystem-Export)
                    </option>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="name">Kampagnen-Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Q4/2026 Prüfung SAP" required>
            </div>

            <div class="form-group mb-0">
                <label for="ci_id">Anwendung / System (CI) *</label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required>
                    <option value="">-- System (CI) auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $preSelectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0 <?= $preSelectedType === 'soll_ist' ? '' : 'd-none' ?>" id="snapshot_field_group">
                <label for="target_snapshot_id">Zielsystem-Aufnahme (Snapshot) *</label>
                <select id="target_snapshot_id" name="target_snapshot_id" class="form-control" data-searchable="true" <?= $preSelectedType === 'soll_ist' ? 'required' : '' ?>>
                    <option value="">-- Aufnahme (Snapshot) auswählen --</option>
                    <?php foreach ($snapshots as $snap): ?>
                        <option value="<?= (int) $snap->id ?>" data-ci="<?= (int) $snap->ciId ?>" <?= $preSelectedSnapshotId === $snap->id ? 'selected' : '' ?>>
                            <?= e($snap->name) ?> (<?= e($snap->ciName) ?> &bull; <?= e($snap->snapshotDate) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="reviewer_id">Prüfer (Fachverantwortlicher) *</label>
                <select id="reviewer_id" name="reviewer_id" class="form-control" data-searchable="true" required>
                    <option value="">-- Prüfer auswählen --</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u->id ?>" <?= $u->id === (int) \App\Core\Session::get('user_id') ? 'selected' : '' ?>>
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="deadline">Prüffrist *</label>
                <input type="date" id="deadline" name="deadline" class="form-control" value="<?= e(date('Y-m-d', strtotime('+14 days'))) ?>" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary irm-btn-block">Kampagne starten</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Kampagne</th>
                    <th>Typ</th>
                    <th>Anwendung / System (CI)</th>
                    <th>Prüfer</th>
                    <th>Frist</th>
                    <th>Abweichungen / Fokus</th>
                    <th>Fortschritt</th>
                    <th>Status</th>
                    <th class="text-right">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell">Aktuell keine Rezertifizierungskampagnen vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td>
                                <a href="/irm/certification/<?= (int) $camp->id ?>" class="irm-link-strong">
                                    <?= e($camp->name) ?>
                                </a>
                                <?php if ($camp->targetSnapshotName): ?>
                                    <div class="text-muted irm-subtext-xs">Aufnahme (Snapshot): <?= e($camp->targetSnapshotName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->campaignType->badgeClass()) ?>">
                                    <?= e($camp->campaignType->shortLabel()) ?>
                                </span>
                            </td>
                            <td><strong><?= e($camp->ciName) ?></strong></td>
                            <td><?= e($camp->reviewerName) ?></td>
                            <td>
                                <?php $isOverdue = ($camp->status === \App\Enums\IrmCampaignStatus::ACTIVE && $camp->deadline < date('Y-m-d')); ?>
                                <span class="<?= $isOverdue ? 'text-danger fw-bold' : '' ?>">
                                    <?= e($camp->deadline) ?> <?= $isOverdue ? '(Frist überschritten)' : '' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($camp->campaignType === \App\Enums\IrmCampaignType::SOLL_IST): ?>
                                    <div class="irm-badge-group">
                                        <?php if ($camp->unauthorizedCount > 0): ?>
                                            <span class="badge badge-danger" title="Unberechtigte Berechtigungen (Ist ohne Soll)"><?= (int) $camp->unauthorizedCount ?> Wildwuchs</span>
                                        <?php endif; ?>
                                        <?php if ($camp->orphanCount > 0): ?>
                                            <span class="badge badge-danger" title="Verwaiste Konten im Zielsystem"><?= (int) $camp->orphanCount ?> Verwaist</span>
                                        <?php endif; ?>
                                        <?php if ($camp->missingCount > 0): ?>
                                            <span class="badge badge-warning" title="Fehlende Berechtigungen (Soll ohne Ist)"><?= (int) $camp->missingCount ?> Fehlend</span>
                                        <?php endif; ?>
                                        <?php if ($camp->conformCount > 0): ?>
                                            <span class="badge badge-success" title="Konform (Soll = Ist)"><?= (int) $camp->conformCount ?> Konform</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted irm-subtext">Soll-Soll</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="irm-badge-group">
                                    <span class="badge badge-success"><?= (int) $camp->confirmedItems ?> bestätigt</span>
                                    <span class="badge badge-danger"><?= (int) $camp->revokedItems ?> entzogen</span>
                                    <span class="badge badge-warning"><?= (int) $camp->pendingItems ?> offen</span>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($camp->status->badgeClass()) ?>">
                                    <?= e($camp->status->label()) ?>
                                </span>
                            </td>
                            <td class="text-right">
                                <a href="/irm/certification/<?= (int) $camp->id ?>" class="btn btn-xs btn-outline">Prüfung öffnen</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
