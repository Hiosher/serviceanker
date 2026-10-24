<?php
/**
 * @var list<\App\Models\IrmEntitlement> $entitlements
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $selectedCiId
 * @var list<\App\Enums\IrmRiskLevel> $riskLevels
 * @var list<\App\Enums\IrmProvisioningType> $provTypes
 */
$canManage = \App\Core\Session::hasPermission('irm.entitlements.manage')
    || \App\Core\Session::hasPermission('irm.ci.manage_entitlements')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2>Berechtigungen an CIs / Anwendungen (<?= count($entitlements) ?>)</h2>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="/irm/positions" class="btn btn-sm btn-outline">Organisatorische Stellen</a>
            <a href="/irm/queue" class="btn btn-sm btn-outline">Provisionierungs-Queue</a>
        </div>
    </div>

    <!-- Filter nach CI -->
    <div style="padding: 1rem 1.25rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; background: var(--bg-body);">
        <form method="GET" action="/irm/entitlements" style="display: flex; gap: 0.75rem; align-items: center;">
            <label for="ci_filter" style="margin: 0; font-size: 0.85rem; font-weight: 600;">Anwendung filtern:</label>
            <select id="ci_filter" name="ci_id" class="form-control" style="width: auto; min-width: 200px;" onchange="this.form.submit()">
                <option value="">-- Alle CIs anzeigen --</option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= e($ci->id) ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                        <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ($selectedCiId !== null): ?>
                <a href="/irm/entitlements" class="btn btn-xs btn-outline">Filter aufheben</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($canManage): ?>
    <!-- Neue Berechtigung anlegen -->
    <div style="padding: 1.25rem; border-bottom: 1px solid var(--border-color); background: #ffffff;">
        <h3 style="margin-top: 0; margin-bottom: 0.75rem; font-size: 0.95rem;">Neue Berechtigung erfassen</h3>
        <form method="POST" action="/irm/entitlements" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 130px; gap: 0.75rem; align-items: end;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="ci_id">Anwendung / CI *</label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value="">-- CI wählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= e($ci->id) ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="name">Berechtigungsname *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Buchhalter (Lese-/Schreibzugriff)" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="identifier">Kennung / AD-Gruppe *</label>
                <input type="text" id="identifier" name="identifier" class="form-control" placeholder="z. B. SG_Finance_Accountants" required>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="risk_level">Risikostufe</label>
                <select id="risk_level" name="risk_level" class="form-control">
                    <?php foreach ($riskLevels as $rl): ?>
                        <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="provisioning_type">Provisionierungs-Typ</label>
                <select id="provisioning_type" name="provisioning_type" class="form-control">
                    <?php foreach ($provTypes as $pt): ?>
                        <option value="<?= e($pt->value) ?>"><?= e($pt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="provisioning_target">Ziel-DN / Parameter</label>
                <input type="text" id="provisioning_target" name="provisioning_target" class="form-control" placeholder="z. B. CN=SG_Finance,OU=Groups...">
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">Anlegen</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Anwendung (CI)</th>
                    <th>Berechtigung</th>
                    <th>Kennung / Identifier</th>
                    <th>Risiko</th>
                    <th>Provisionierung</th>
                    <th>Soll-Stellen</th>
                    <th>Aktive Inhaber</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entitlements)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted" style="padding: 2rem;">Keine Berechtigungen gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($entitlements as $e): ?>
                        <tr>
                            <td><strong><?= e($e->ciName ?? '–') ?></strong></td>
                            <td>
                                <strong><?= e($e->name) ?></strong>
                                <?php if ($e->description): ?>
                                    <div class="text-muted" style="font-size: 0.8rem;"><?= e($e->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code class="text-mono"><?= e($e->identifier) ?></code></td>
                            <td>
                                <span class="badge <?= $e->riskLevel->badgeClass() ?>">
                                    <?= $e->riskLevel->label() ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $e->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= $e->provisioningType->label() ?>
                                </span>
                                <?php if ($e->provisioningTarget): ?>
                                    <div class="text-muted text-mono" style="font-size: 0.72rem;"><?= e($e->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($e->assignedPositionsCount ?? 0) ?> Stellen</span>
                            </td>
                            <td>
                                <span class="badge <?= ($e->activeUsersCount ?? 0) > 0 ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= e($e->activeUsersCount ?? 0) ?> Benutzer
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
