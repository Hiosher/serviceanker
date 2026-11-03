<?php
/**
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 */
$canReview = \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin');

$preSelectedCiId = isset($_GET['ci_id']) ? (int) $_GET['ci_id'] : 0;
$preSelectedSnapshotId = isset($_GET['snapshot_id']) ? (int) $_GET['snapshot_id'] : 0;
$preSelectedType = isset($_GET['type']) ? (string) $_GET['type'] : 'soll_soll';
?>
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Rezertifizierungskampagnen (Access Reviews)</h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Periodische Überprüfung vergebener Zugriffsrechte durch Fachverantwortliche (Soll-Soll &amp; Soll-Ist Abgleiche).
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline"><?= svg_icon('database') ?> Ist-Berechtigungen (Import)</a>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte</a>
            <a href="/irm/positions" class="btn btn-sm btn-outline">Stellen</a>
        </div>
    </div>

    <?php if ($canReview): ?>
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--border-color); background: var(--bg-body);">
        <h3 style="margin-top: 0; margin-bottom: 0.75rem; font-size: 0.95rem;">Neue Rezertifizierungskampagne starten</h3>
        <form method="POST" action="/irm/certification" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)) 150px; gap: 0.75rem; align-items: end;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group" style="margin-bottom: 0;">
                <label for="campaign_type">Art der Rezertifizierung *</label>
                <select id="campaign_type" name="campaign_type" class="form-control" onchange="toggleSnapshotField(this.value)" required>
                    <option value="soll_soll" <?= $preSelectedType === 'soll_soll' ? 'selected' : '' ?>>
                        Soll-Soll (Interne Dokumentation)
                    </option>
                    <option value="soll_ist" <?= $preSelectedType === 'soll_ist' ? 'selected' : '' ?>>
                        Soll-Ist (Abgleich Zielsystem-Export)
                    </option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="name">Kampagnen-Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Q4/2026 Access Review SAP" required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="ci_id">Zu rezertifizierendes CI *</label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required onchange="filterSnapshotsByCi(this.value)">
                    <option value="">-- CI auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= e($ci->id) ?>" <?= $preSelectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" id="snapshot_field_group" style="margin-bottom: 0; <?= $preSelectedType === 'soll_ist' ? '' : 'display: none;' ?>">
                <label for="target_snapshot_id">Zielsystem-Snapshot (Ist-Stand) *</label>
                <select id="target_snapshot_id" name="target_snapshot_id" class="form-control" data-searchable="true">
                    <option value="">-- Snapshot auswählen --</option>
                    <?php foreach ($snapshots as $snap): ?>
                        <option value="<?= e($snap->id) ?>" data-ci="<?= e($snap->ciId) ?>" <?= $preSelectedSnapshotId === $snap->id ? 'selected' : '' ?>>
                            <?= e($snap->name) ?> (<?= e($snap->ciName) ?> &bull; <?= e($snap->snapshotDate) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="reviewer_id">Prüfer (Fachverantwortlicher) *</label>
                <select id="reviewer_id" name="reviewer_id" class="form-control" data-searchable="true" required>
                    <option value="">-- Prüfer auswählen --</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= e($u->id) ?>" <?= $u->id === (int) \App\Core\Session::get('user_id') ? 'selected' : '' ?>>
                            <?= e($u->fullName()) ?> (<?= e($u->username) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="deadline">Frist (Deadline) *</label>
                <input type="date" id="deadline" name="deadline" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Kampagne starten</button>
            </div>
        </form>
    </div>

    <script>
    function toggleSnapshotField(type) {
        var group = document.getElementById('snapshot_field_group');
        var select = document.getElementById('target_snapshot_id');
        if (type === 'soll_ist') {
            group.style.display = 'block';
            select.setAttribute('required', 'required');
        } else {
            group.style.display = 'none';
            select.removeAttribute('required');
        }
    }
    function filterSnapshotsByCi(ciId) {
        var select = document.getElementById('target_snapshot_id');
        if (!select) return;
        var opts = select.querySelectorAll('option');
        opts.forEach(function(opt) {
            var optCi = opt.getAttribute('data-ci');
            if (!optCi || !ciId || optCi === ciId) {
                opt.style.display = '';
            } else {
                opt.style.display = 'none';
            }
        });
    }
    </script>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Kampagne</th>
                    <th>Typ</th>
                    <th>Anwendung / CI</th>
                    <th>Prüfer</th>
                    <th>Frist</th>
                    <th>Delta / Fokus</th>
                    <th>Fortschritt</th>
                    <th>Status</th>
                    <th style="text-align: right;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted" style="padding: 2.5rem;">Aktuell keine Rezertifizierungskampagnen vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td>
                                <a href="/irm/certification/<?= e($camp->id) ?>" style="font-weight: 600; color: var(--primary);">
                                    <?= e($camp->name) ?>
                                </a>
                                <?php if ($camp->targetSnapshotName): ?>
                                    <div class="text-muted" style="font-size: 0.72rem;">Snapshot: <?= e($camp->targetSnapshotName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= $camp->campaignType->badgeClass() ?>">
                                    <?= e($camp->campaignType->shortLabel()) ?>
                                </span>
                            </td>
                            <td><strong><?= e($camp->ciName) ?></strong></td>
                            <td><?= e($camp->reviewerName) ?></td>
                            <td>
                                <?php $isOverdue = ($camp->status === \App\Enums\IrmCampaignStatus::ACTIVE && $camp->deadline < date('Y-m-d')); ?>
                                <span class="<?= $isOverdue ? 'text-danger' : '' ?>" style="font-weight: <?= $isOverdue ? '700' : '400' ?>;">
                                    <?= e($camp->deadline) ?> <?= $isOverdue ? '(Frist überschritten)' : '' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($camp->campaignType === \App\Enums\IrmCampaignType::SOLL_IST): ?>
                                    <div style="display: flex; gap: 0.25rem; flex-wrap: wrap;">
                                        <?php if ($camp->unauthorizedCount > 0): ?>
                                            <span class="badge badge-danger" title="Unberechtigte Berechtigungen (Ist ohne Soll)"><?= $camp->unauthorizedCount ?> Wildwuchs</span>
                                        <?php endif; ?>
                                        <?php if ($camp->orphanCount > 0): ?>
                                            <span class="badge badge-danger" title="Verwaiste Konten im Zielsystem"><?= $camp->orphanCount ?> Verwaist</span>
                                        <?php endif; ?>
                                        <?php if ($camp->missingCount > 0): ?>
                                            <span class="badge badge-warning" title="Fehlende Berechtigungen (Soll ohne Ist)"><?= $camp->missingCount ?> Fehlend</span>
                                        <?php endif; ?>
                                        <?php if ($camp->conformCount > 0): ?>
                                            <span class="badge badge-success" title="Konform (Soll = Ist)"><?= $camp->conformCount ?> Konform</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size: 0.8rem;">Soll-Soll</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 0.35rem; align-items: center;">
                                    <span class="badge badge-success"><?= e($camp->confirmedItems) ?> &check;</span>
                                    <span class="badge badge-danger"><?= e($camp->revokedItems) ?> &cross;</span>
                                    <span class="badge badge-warning"><?= e($camp->pendingItems) ?> offen</span>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $camp->status->badgeClass() ?>">
                                    <?= $camp->status->label() ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <a href="/irm/certification/<?= e($camp->id) ?>" class="btn btn-xs btn-outline">Review öffnen</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
