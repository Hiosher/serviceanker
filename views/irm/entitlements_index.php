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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($entitlements) ?> Berechtigungen</span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/positions" class="btn btn-sm btn-outline">Organisatorische Stellen</a>
        <a href="/irm/queue" class="btn btn-sm btn-outline">Bereitstellungs-Warteschlange</a>
    </div>
</div>

<div class="card filter-card mb-lg">
    <form method="GET" action="/irm/entitlements" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="ci_filter">Anwendung / System (CI)</label>
            <select id="ci_filter" name="ci_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">-- Alle Systeme (CIs) anzeigen --</option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                        <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($selectedCiId !== null): ?>
                <a href="/irm/entitlements" class="btn btn-sm btn-outline">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">

    <?php if ($canManage): ?>
    <div class="irm-card-section-surface">
        <h3 class="irm-section-title">Neue Berechtigung erfassen</h3>
        <form method="POST" action="/irm/entitlements" class="irm-inline-create-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <div class="form-group mb-0">
                <label for="ci_id">Anwendung / System (CI) *</label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value="">-- System (CI) wählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="name">Berechtigungsname *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Buchhalter (Lese-/Schreibzugriff)" required>
            </div>
            <div class="form-group mb-0">
                <label for="identifier">Kennung / AD-Gruppe *</label>
                <input type="text" id="identifier" name="identifier" class="form-control" placeholder="z. B. SG_Finance_Accountants" required>
            </div>
            <div class="form-group mb-0">
                <label for="risk_level">Risikostufe</label>
                <select id="risk_level" name="risk_level" class="form-control">
                    <?php foreach ($riskLevels as $rl): ?>
                        <option value="<?= e($rl->value) ?>"><?= e($rl->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="provisioning_type">Bereitstellungsart</label>
                <select id="provisioning_type" name="provisioning_type" class="form-control">
                    <?php foreach ($provTypes as $pt): ?>
                        <option value="<?= e($pt->value) ?>"><?= e($pt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-0">
                <label for="provisioning_target">Ziel-DN / Parameter</label>
                <input type="text" id="provisioning_target" name="provisioning_target" class="form-control" placeholder="z. B. CN=SG_Finance,OU=Groups...">
            </div>
            <div>
                <button type="submit" class="btn btn-primary irm-btn-block">Anlegen</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Anwendung / System (CI)</th>
                    <th>Berechtigung</th>
                    <th>Technische Kennung</th>
                    <th>Risiko</th>
                    <th>Bereitstellung</th>
                    <th>Soll-Stellen</th>
                    <th>Aktive Inhaber</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entitlements)): ?>
                    <tr>
                        <td colspan="7" class="empty-cell">Keine Berechtigungen gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($entitlements as $e): ?>
                        <tr>
                            <td><strong><?= e($e->ciName ?? '–') ?></strong></td>
                            <td>
                                <strong><?= e($e->name) ?></strong>
                                <?php if ($e->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($e->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><code class="text-mono"><?= e($e->identifier) ?></code></td>
                            <td>
                                <span class="badge <?= e($e->riskLevel->badgeClass()) ?>">
                                    <?= e($e->riskLevel->label()) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $e->isAutoProvisionable ? 'badge-info' : 'badge-neutral' ?>">
                                    <?= e($e->provisioningType->label()) ?>
                                </span>
                                <?php if ($e->provisioningTarget): ?>
                                    <div class="text-muted text-mono irm-subtext-xs"><?= e($e->provisioningTarget) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= (int) ($e->assignedPositionsCount ?? 0) ?> Stellen</span>
                            </td>
                            <td>
                                <span class="badge <?= ($e->activeUsersCount ?? 0) > 0 ? 'badge-success' : 'badge-neutral' ?>">
                                    <?= (int) ($e->activeUsersCount ?? 0) ?> Benutzer
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
