<?php
declare(strict_types=1);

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
$csrfToken = \App\Core\Session::getCsrfToken();
?>
<div class="card">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= (int) count($deploymentTypes) ?> Ausbringungstypen</span>
        <div class="action-group">
            <a href="/changes" class="btn btn-outline btn-sm">Zur Änderungsübersicht</a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-deployment-type">
                    <?= svg_icon('plus') ?> Neuer Ausbringungstyp
                </button>
            <?php endif; ?>
        </div>
    </div>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="adm-dep-col-sort">Sort.</th>
                        <th>Ausbringungstyp</th>
                        <th>Standard-Risiko</th>
                        <th>CAB-Pflicht</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th class="text-right">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($deploymentTypes === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? 6 : 5 ?>" class="empty-cell">
                                Keine Ausbringungstypen vorhanden.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($deploymentTypes as $dt): ?>
                            <tr class="<?= !$dt->isActive ? 'adm-dep-row-inactive' : '' ?>">
                                <td class="text-mono text-muted"><?= (int) $dt->sortOrder ?></td>
                                <td>
                                    <div class="adm-dep-title-row">
                                        <?= svg_icon((string) $dt->icon) ?>
                                        <strong><?= e((string) $dt->name) ?></strong>
                                    </div>
                                    <div class="adm-dep-slug-wrap">
                                        <code class="adm-dep-slug"><?= e((string) $dt->slug) ?></code>
                                    </div>
                                    <?php if ($dt->description): ?>
                                        <div class="text-muted adm-dep-desc">
                                            <?= e((string) $dt->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= e((string) $dt->defaultRiskLevel->badgeClass()) ?>">
                                        <?= e((string) $dt->defaultRiskLevel->label()) ?>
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
                                    <td class="text-right adm-dep-actions-cell">
                                        <div class="action-group">
                                            <a href="/admin/change-deployment-types?edit=<?= (int) $dt->id ?>" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form method="post" action="/admin/change-deployment-types/<?= (int) $dt->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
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

<?php if ($canManage): ?>
    <div id="modal-deployment-type"
         class="app-modal-overlay"
         data-modal-overlay="true"<?= $editItem !== null ? ' data-modal-auto-open="true" data-modal-close-url="/admin/change-deployment-types"' : '' ?>
         role="dialog"
         aria-modal="true"
         aria-labelledby="deploymentTypeModalTitle">
        <div class="app-modal-dialog app-modal-dialog-lg">
            <div class="flex-between mb-lg">
                <h3 id="deploymentTypeModalTitle" class="mt-0 mb-0"><?= $editItem !== null ? 'Ausbringungstyp bearbeiten' : 'Neuer Ausbringungstyp' ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-deployment-type" aria-label="Schließen"><?= svg_icon('x') ?></button>
            </div>

            <form method="post"
                  action="<?= $editItem !== null ? '/admin/change-deployment-types/' . (int) $editItem->id : '/admin/change-deployment-types' ?>"
                  class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">

                <div class="form-group mb-0">
                    <label for="dt_name">Bezeichnung *</label>
                    <input type="text" id="dt_name" name="name" class="form-control" required minlength="2" maxlength="120"
                           value="<?= e((string) ($editItem?->name ?? '')) ?>"
                           placeholder="z. B. Softwareverteilung (Intune / SCCM)">
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-0">
                        <label for="dt_slug">Kürzel (Slug)</label>
                        <input type="text" id="dt_slug" name="slug" class="form-control text-mono" maxlength="60"
                               value="<?= e((string) ($editItem?->slug ?? '')) ?>"
                               placeholder="Wird automatisch generiert">
                    </div>

                    <div class="form-group mb-0">
                        <label for="dt_sort">Reihenfolge</label>
                        <input type="number" id="dt_sort" name="sort_order" class="form-control" min="0" max="9999"
                               value="<?= (int) ($editItem?->sortOrder ?? 100) ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-0">
                        <label for="dt_icon">Symbol</label>
                        <select id="dt_icon" name="icon" class="form-control">
                            <?php foreach ($availableIcons as $iconKey => $iconLabel): ?>
                                <option value="<?= e((string) $iconKey) ?>" <?= ($editItem?->icon ?? 'layers') === $iconKey ? 'selected' : '' ?>>
                                    <?= e((string) $iconLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <label for="dt_risk">Standard-Risikostufe *</label>
                        <select id="dt_risk" name="default_risk_level" class="form-control" required>
                            <?php foreach ($riskLevels as $rl): ?>
                                <option value="<?= e((string) $rl->value) ?>" <?= ($editItem?->defaultRiskLevel ?? ChangeRiskLevel::MEDIUM) === $rl ? 'selected' : '' ?>>
                                    <?= e((string) $rl->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-0">
                    <label for="dt_desc">Beschreibung</label>
                    <textarea id="dt_desc" name="description" rows="2" class="form-control"
                              placeholder="Wofür wird dieser Ausbringungstyp eingesetzt?"><?= e((string) ($editItem?->description ?? '')) ?></textarea>
                </div>

                <div class="adm-dep-check-row">
                    <label class="adm-dep-check-label">
                        <input type="checkbox" name="requires_cab_by_default" value="1"
                               <?= ($editItem?->requiresCabByDefault ?? false) ? 'checked' : '' ?>>
                        <span>Erfordert standardmäßig CAB-Genehmigung</span>
                    </label>

                    <label class="adm-dep-check-label">
                        <input type="checkbox" name="is_active" value="1"
                               <?= ($editItem?->isActive ?? true) ? 'checked' : '' ?>>
                        <span>Aktiv</span>
                    </label>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-deployment-type">Abbrechen</button>
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('check') ?> <?= $editItem !== null ? 'Änderungen speichern' : 'Ausbringungstyp anlegen' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
