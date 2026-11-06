<?php
use App\Enums\TicketType;

/**
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<string> $categories
 * @var TicketType|null $selectedType
 * @var string $selectedStatus
 * @var string $selectedCategory
 */

$canManage = \App\Core\Session::hasPermission('template.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Vorlagen (<?= count($templates) ?>)</h2>
        </div>
        <?php if ($canManage): ?>
            <div class="actions" style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                <a href="/admin/templates/create?type=incident" class="btn btn-outline btn-sm">Neue Störungsvorlage</a>
                <a href="/admin/templates/create?type=service_request" class="btn btn-outline btn-sm">Neue Anfragenvorlage</a>
                <a href="/admin/templates/create?type=change" class="btn btn-primary btn-sm">Neue Änderungsvorlage</a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Filterleiste -->
    <form method="get" action="/admin/templates" class="filter-bar mb-lg" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:var(--radius-md,6px);border:1px solid var(--border-color,#e2e8f0);">
        <div class="form-group mb-0" style="min-width:180px;">
            <label for="filter_type" style="font-size:0.85rem;font-weight:600;">Vorlagentyp</label>
            <select id="filter_type" name="type" class="form-control form-control-sm">
                <option value="">– Alle Typen –</option>
                <option value="incident" <?= ($selectedType === TicketType::INCIDENT) ? 'selected' : '' ?>>Störungen</option>
                <option value="service_request" <?= ($selectedType === TicketType::SERVICE_REQUEST) ? 'selected' : '' ?>>Anfragen</option>
                <option value="change" <?= ($selectedType === TicketType::CHANGE) ? 'selected' : '' ?>>Änderungen (Changes)</option>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:160px;">
            <label for="filter_status" style="font-size:0.85rem;font-weight:600;">Status</label>
            <select id="filter_status" name="status" class="form-control form-control-sm">
                <option value="">– Alle –</option>
                <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>>Aktiv</option>
                <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>>Deaktiviert</option>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:200px;">
            <label for="filter_category" style="font-size:0.85rem;font-weight:600;">Kategorie</label>
            <select id="filter_category" name="category" class="form-control form-control-sm">
                <option value="">– Alle Kategorien –</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= ($selectedCategory === $cat) ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions mb-0">
            <button type="submit" class="btn btn-sm btn-outline">Filtern</button>
            <?php if ($selectedType !== null || $selectedStatus !== '' || $selectedCategory !== ''): ?>
                <a href="/admin/templates" class="btn btn-sm btn-ghost">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th style="width:50px;">Sort.</th>
                    <th>Vorlage</th>
                    <th>Typ</th>
                    <th>Kategorie</th>
                    <th>Standard-Priorität</th>
                    <th>Zusatzfelder</th>
                    <th>Sichtbarkeit</th>
                    <th>Status</th>
                    <?php if ($canManage): ?>
                        <th style="text-align:right;">Aktionen</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($templates === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 9 : 8 ?>" class="text-center text-muted" style="padding:2.5rem 1rem;">
                            Keine Vorlagen vorhanden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($templates as $t): ?>
                        <tr style="<?= !$t->isActive ? 'opacity:0.65;' : '' ?>">
                            <td class="text-mono" style="font-size:0.85rem;color:var(--text-muted);"><?= e($t->sortOrder) ?></td>
                            <td>
                                <div>
                                    <strong><?= e($t->name) ?></strong>
                                    <?php if ($t->getWorkflowSteps() !== []): ?>
                                        <span class="badge" style="background:#e0f2fe;color:#0369a1;font-size:0.7rem;margin-left:4px;" title="Gesteuerter DAG-Workflow hinterlegt">Workflow</span>
                                    <?php elseif ($t->requiresApproval): ?>
                                        <span class="badge badge-warning" style="font-size:0.7rem;margin-left:4px;" title="Genehmigungspflichtig">Genehmigung</span>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex;gap:0.5rem;align-items:center;margin-top:2px;">
                                    <code style="font-size:0.75rem;color:#475569;"><?= e($t->slug) ?></code>
                                    <?php if ($t->defaultTitlePrefix): ?>
                                        <small class="text-muted" title="Betreff-Präfix">Präfix: <em><?= e($t->defaultTitlePrefix) ?></em></small>
                                    <?php endif; ?>
                                </div>
                                <?php if ($t->description): ?>
                                    <div class="text-muted" style="font-size:0.8rem;margin-top:3px;max-width:400px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                        <?= e($t->description) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t->templateType === TicketType::INCIDENT): ?>
                                    <span class="badge badge-type-incident">Störung</span>
                                <?php elseif ($t->templateType === TicketType::CHANGE): ?>
                                    <span class="badge badge-primary">Änderung</span>
                                    <?php if ($t->defaultChangeCategory !== null): ?>
                                        <div style="margin-top:2px;">
                                            <span class="badge <?= e($t->defaultChangeCategory->badgeClass()) ?>" style="font-size:0.7rem;">
                                                <?= e($t->defaultChangeCategory->label()) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge badge-type-request">Anfrage</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge" style="background:#f1f5f9;color:#334155;border:1px solid #cbd5e1;"><?= e($t->category) ?></span>
                            </td>
                            <td>
                                <div style="font-size:0.85rem;">
                                    <span class="badge <?= e($t->defaultPriority->badgeClass()) ?>"><?= e($t->defaultPriority->label()) ?></span>
                                    <div class="text-muted" style="font-size:0.75rem;margin-top:2px;">
                                        Auswirkung: <?= e($t->defaultImpact->value) ?> &bull; Dringlichkeit: <?= e($t->defaultUrgency->value) ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($t->formSchema !== []): ?>
                                    <span class="badge" style="background:#e0f2fe;color:#0369a1;" title="<?= e(count($t->formSchema)) ?> Zusatzfelder">
                                        <?= count($t->formSchema) ?> Feld(er)
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.8rem;">– Keine –</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t->isPublic): ?>
                                    <span class="badge" style="background:#dcfce7;color:#15803d;" title="Im Self-Service-Portal für Melder verfügbar">Portal</span>
                                <?php else: ?>
                                    <span class="badge" style="background:#f1f5f9;color:#475569;" title="Nur intern für IT-Bearbeiter sichtbar">Intern</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t->isActive): ?>
                                    <span class="badge badge-active">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Deaktiviert</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td style="text-align:right;">
                                    <div style="display:inline-flex;gap:0.35rem;align-items:center;">
                                        <a href="/admin/templates/<?= e($t->id) ?>/edit" class="btn btn-sm btn-outline" title="Bearbeiten"><?= svg_icon('edit') ?></a>
                                        
                                        <!-- Quick-Toggle Aktiv/Inaktiv -->
                                        <form method="post" action="/admin/templates/<?= e($t->id) ?>/toggle" style="display:inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-ghost" title="<?= $t->isActive ? 'Vorlage deaktivieren' : 'Vorlage aktivieren' ?>">
                                                <?= $t->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                            </button>
                                        </form>

                                        <!-- Löschen -->
                                        <form method="post" action="/admin/templates/<?= e($t->id) ?>/delete" style="display:inline;"
                                              data-confirm="Möchtest du die Vorlage '<?= e(addslashes($t->name)) ?>' wirklich löschen?" data-confirm-title="Vorlage löschen">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-ghost text-danger" title="Löschen"><?= svg_icon('trash') ?></button>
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
