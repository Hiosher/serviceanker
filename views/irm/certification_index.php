<?php
/**
 * @var list<\App\Models\IrmCertificationCampaign> $campaigns
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\User> $users
 */
$canReview = \App\Core\Session::hasPermission('irm.certification.review')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Rezertifizierungskampagnen (Access Reviews)</h2>
            <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
                Periodische Überprüfung vergebener Zugriffsrechte durch Fachverantwortliche (Application Owner).
            </p>
        </div>
        <div>
            <a href="/irm/positions" class="btn btn-sm btn-outline">Stellen</a>
            <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte</a>
        </div>
    </div>

    <?php if ($canReview): ?>
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--border-color); background: var(--bg-body);">
        <h3 style="margin-top: 0; margin-bottom: 0.75rem; font-size: 0.95rem;">Neue Rezertifizierungskampagne starten</h3>
        <form method="POST" action="/irm/certification" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 150px; gap: 0.75rem; align-items: end;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="name">Kampagnen-Name *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Q4/2026 Access Review SAP" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="ci_id">Zu rezertifizierendes CI *</label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value="">-- CI auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= e($ci->id) ?>"><?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="reviewer_id">Prüfer (Fachverantwortlicher) *</label>
                <select id="reviewer_id" name="reviewer_id" class="form-control" required>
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
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Kampagne</th>
                    <th>Anwendung / CI</th>
                    <th>Prüfer</th>
                    <th>Frist</th>
                    <th>Fortschritt</th>
                    <th>Status</th>
                    <th style="text-align: right;">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($campaigns)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding: 2.5rem;">Aktuell keine Rezertifizierungskampagnen vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($campaigns as $camp): ?>
                        <tr>
                            <td>
                                <a href="/irm/certification/<?= e($camp->id) ?>" style="font-weight: 600; color: var(--primary);">
                                    <?= e($camp->name) ?>
                                </a>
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
