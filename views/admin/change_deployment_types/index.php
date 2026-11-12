<?php
use App\Enums\ChangeRiskLevel;

/**
 * @var list<\App\Models\ChangeDeploymentType> $deploymentTypes
 * @var \App\Models\ChangeDeploymentType|null $editItem
 * @var list<ChangeRiskLevel> $riskLevels
 * @var array<string, string> $availableIcons
 */

$canManage = (
    \App\Core\Session::hasPermission('change.manage')
    || \App\Core\Session::hasPermission('template.manage')
) && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="grid-two-col" style="align-items:start;">
    <!-- Linke Spalte: Liste der Ausbringungstypen -->
    <div class="card">
        <div class="card-header flex-between">
            <h2>Ausbringungstypen (<?= count($deploymentTypes) ?>)</h2>
            <a href="/changes" class="btn btn-outline btn-sm">Zur Änderungsübersicht</a>
        </div>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width:55px;">Sort.</th>
                        <th>Ausbringungstyp</th>
                        <th>Standard-Risiko</th>
                        <th>CAB-Pflicht</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th style="text-align:right;">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($deploymentTypes === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? 6 : 5 ?>" class="text-center text-muted" style="padding:2rem;">
                                Keine Ausbringungstypen vorhanden.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($deploymentTypes as $dt): ?>
                            <tr style="<?= !$dt->isActive ? 'opacity:0.6;' : '' ?>">
                                <td class="text-mono" style="font-size:0.85rem;color:var(--text-muted);"><?= e($dt->sortOrder) ?></td>
                                <td>
                                    <div style="display:flex;align-items:center;gap:0.5rem;">
                                        <?= svg_icon($dt->icon) ?>
                                        <strong><?= e($dt->name) ?></strong>
                                    </div>
                                    <div style="margin-top:2px;">
                                        <code style="font-size:0.75rem;color:var(--text-muted);"><?= e($dt->slug) ?></code>
                                    </div>
                                    <?php if ($dt->description): ?>
                                        <div class="text-muted" style="font-size:0.8rem;margin-top:2px;">
                                            <?= e($dt->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($dt->defaultRiskLevel->badgeClass()) ?>">
                                        <?= e($dt->defaultRiskLevel->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($dt->requiresCabByDefault): ?>
                                        <span class="badge badge-warning">Ja (CAB)</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Optional</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($dt->isActive): ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Inaktiv</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <td style="text-align:right;">
                                        <div style="display:inline-flex;gap:0.35rem;align-items:center;">
                                            <a href="/admin/change-deployment-types?edit=<?= e($dt->id) ?>" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form method="post" action="/admin/change-deployment-types/<?= e($dt->id) ?>/toggle" style="display:inline;">
                                                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-sm btn-ghost" title="<?= $dt->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                    <?= $dt->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Rechte Spalte: Formular zum Anlegen / Bearbeiten -->
    <?php if ($canManage): ?>
        <div class="card">
            <div class="card-header flex-between">
                <h2><?= $editItem !== null ? 'Ausbringungstyp bearbeiten' : 'Neuer Ausbringungstyp' ?></h2>
                <?php if ($editItem !== null): ?>
                    <a href="/admin/change-deployment-types" class="btn btn-ghost btn-sm">Abbrechen</a>
                <?php endif; ?>
            </div>

            <form method="post"
                  action="<?= $editItem !== null ? '/admin/change-deployment-types/' . e($editItem->id) : '/admin/change-deployment-types' ?>"
                  class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="dt_name">Bezeichnung *</label>
                    <input type="text" id="dt_name" name="name" class="form-control" required minlength="2" maxlength="120"
                           value="<?= e($editItem?->name ?? '') ?>"
                           placeholder="z. B. Softwareverteilung (Intune / SCCM)">
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="dt_slug">Kürzel (Slug)</label>
                        <input type="text" id="dt_slug" name="slug" class="form-control" maxlength="60"
                               value="<?= e($editItem?->slug ?? '') ?>"
                               placeholder="Wird automatisch generiert">
                    </div>

                    <div class="form-group">
                        <label for="dt_sort">Reihenfolge</label>
                        <input type="number" id="dt_sort" name="sort_order" class="form-control" min="0" max="9999"
                               value="<?= e($editItem?->sortOrder ?? 100) ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="dt_icon">Symbol</label>
                        <select id="dt_icon" name="icon" class="form-control">
                            <?php foreach ($availableIcons as $iconKey => $iconLabel): ?>
                                <option value="<?= e($iconKey) ?>" <?= ($editItem?->icon ?? 'layers') === $iconKey ? 'selected' : '' ?>>
                                    <?= e($iconLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="dt_risk">Standard-Risikostufe *</label>
                        <select id="dt_risk" name="default_risk_level" class="form-control" required>
                            <?php foreach ($riskLevels as $rl): ?>
                                <option value="<?= e($rl->value) ?>" <?= ($editItem?->defaultRiskLevel ?? ChangeRiskLevel::MEDIUM) === $rl ? 'selected' : '' ?>>
                                    <?= e($rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="dt_desc">Beschreibung</label>
                    <textarea id="dt_desc" name="description" rows="2" class="form-control"
                              placeholder="Wofür wird dieser Ausbringungstyp eingesetzt?"><?= e($editItem?->description ?? '') ?></textarea>
                </div>

                <div style="display:flex;gap:1.5rem;flex-wrap:wrap;margin-top:0.25rem;">
                    <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;">
                        <input type="checkbox" name="requires_cab_by_default" value="1"
                               <?= ($editItem?->requiresCabByDefault ?? false) ? 'checked' : '' ?>>
                        <span>Erfordert standardmäßig CAB-Genehmigung</span>
                    </label>

                    <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1"
                               <?= ($editItem?->isActive ?? true) ? 'checked' : '' ?>>
                        <span>Aktiv</span>
                    </label>
                </div>

                <div class="mt-md">
                    <button type="submit" class="btn btn-primary">
                        <?= $editItem !== null ? 'Änderungen speichern' : 'Ausbringungstyp anlegen' ?>
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
