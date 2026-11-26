<?php
declare(strict_types=1);

use App\Core\Session;
use App\Enums\Priority;
use App\Enums\TicketType;

/**
 * @var list<\App\Models\ServiceCatalogItem> $templates
 * @var list<string> $categories
 * @var TicketType|null $selectedType
 * @var string $selectedStatus
 * @var string $selectedCategory
 */

$canManage = Session::hasPermission('template.manage')
    && Session::get('role_slug') !== 'revisor';
$csrfToken = Session::getCsrfToken();
?>
<div class="card">
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= (int) count($templates) ?> Vorlagen</span>
        <?php if ($canManage): ?>
            <div class="action-group">
                <a href="/admin/templates/create?type=incident" class="btn btn-outline btn-sm">
                    <?= svg_icon('plus') ?> Neue Störungsvorlage
                </a>
                <a href="/admin/templates/create?type=service_request" class="btn btn-outline btn-sm">
                    <?= svg_icon('plus') ?> Neue Anfragenvorlage
                </a>
                <a href="/admin/templates/create?type=change" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neue Änderungsvorlage
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <form method="get" action="/admin/templates" class="filter-bar adm-tpl-filter-bar mb-lg">
            <div class="form-group mb-0 adm-tpl-filter-field">
                <label for="filter_type">Vorlagentyp</label>
                <select id="filter_type" name="type" class="form-control form-control-sm">
                    <option value="">– Alle Typen –</option>
                    <option value="incident" <?= ($selectedType === TicketType::INCIDENT) ? 'selected' : '' ?>>Störungen</option>
                    <option value="service_request" <?= ($selectedType === TicketType::SERVICE_REQUEST) ? 'selected' : '' ?>>Anfragen</option>
                    <option value="change" <?= ($selectedType === TicketType::CHANGE) ? 'selected' : '' ?>>Änderungen (RFC)</option>
                </select>
            </div>

            <div class="form-group mb-0 adm-tpl-filter-field">
                <label for="filter_status">Status</label>
                <select id="filter_status" name="status" class="form-control form-control-sm">
                    <option value="">– Alle –</option>
                    <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>>Aktiv</option>
                    <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>>Deaktiviert</option>
                </select>
            </div>

            <div class="form-group mb-0 adm-tpl-filter-field">
                <label for="filter_category">Kategorie</label>
                <select id="filter_category" name="category" class="form-control form-control-sm">
                    <option value="">– Alle Kategorien –</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e((string) $cat) ?>" <?= ($selectedCategory === $cat) ? 'selected' : '' ?>><?= e((string) $cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="action-group">
                <button type="submit" class="btn btn-sm btn-secondary">
                    <?= svg_icon('filter') ?> Filtern
                </button>
                <?php if ($selectedType !== null || $selectedStatus !== '' || $selectedCategory !== ''): ?>
                    <a href="/admin/templates" class="btn btn-sm btn-outline">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th class="adm-tpl-th-sort">Sort.</th>
                        <th>Vorlage</th>
                        <th>Typ</th>
                        <th>Kategorie</th>
                        <th>Standard-Priorität</th>
                        <th>Zusatzfelder</th>
                        <th>Sichtbarkeit</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th class="text-right">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($templates === []): ?>
                        <tr>
                            <td colspan="<?= $canManage ? 9 : 8 ?>" class="empty-cell">
                                Keine Vorlagen vorhanden.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($templates as $t): ?>
                            <?php
                            $priorityBadgeClass = match ($t->defaultPriority) {
                                Priority::P1_CRITICAL => 'badge-priority-p1',
                                Priority::P2_HIGH     => 'badge-priority-p2',
                                Priority::P3_MEDIUM   => 'badge-priority-p3',
                                Priority::P4_LOW      => 'badge-priority-p4',
                            };
                            ?>
                            <tr class="<?= !$t->isActive ? 'adm-tpl-tr-inactive' : '' ?>">
                                <td class="text-mono text-muted"><?= (int) $t->sortOrder ?></td>
                                <td>
                                    <div class="adm-tpl-title-line">
                                        <strong><?= e((string) $t->name) ?></strong>
                                        <?php if ($t->getWorkflowSteps() !== []): ?>
                                            <span class="badge badge-info" title="Gesteuerter DAG-Workflow hinterlegt">Workflow</span>
                                        <?php elseif ($t->requiresApproval): ?>
                                            <span class="badge badge-warning" title="Genehmigungspflichtig">Genehmigung</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="adm-tpl-meta-line">
                                        <code class="adm-tpl-slug"><?= e((string) $t->slug) ?></code>
                                        <?php if ($t->defaultTitlePrefix !== null && $t->defaultTitlePrefix !== ''): ?>
                                            <small class="text-muted" title="Betreff-Präfix">Präfix: <em><?= e((string) $t->defaultTitlePrefix) ?></em></small>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($t->description !== ''): ?>
                                        <div class="text-muted adm-tpl-desc-truncate">
                                            <?= e((string) $t->description) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->templateType === TicketType::INCIDENT): ?>
                                        <span class="badge badge-danger">Störung</span>
                                    <?php elseif ($t->templateType === TicketType::CHANGE): ?>
                                        <span class="badge badge-primary">Änderung</span>
                                        <?php if ($t->defaultChangeCategory !== null): ?>
                                            <div class="adm-tpl-subbadge-wrap">
                                                <span class="badge <?= e($t->defaultChangeCategory->badgeClass()) ?>">
                                                    <?= e($t->defaultChangeCategory->label()) ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-info">Anfrage</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e((string) $t->category) ?></span>
                                </td>
                                <td>
                                    <div>
                                        <span class="badge <?= e($priorityBadgeClass) ?>"><?= e($t->defaultPriority->label()) ?></span>
                                        <div class="text-muted adm-tpl-prio-meta">
                                            Auswirkung: <?= e($t->defaultImpact->label()) ?> &middot; Dringlichkeit: <?= e($t->defaultUrgency->label()) ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($t->formSchema !== []): ?>
                                        <span class="badge badge-info" title="<?= (int) count($t->formSchema) ?> Zusatzfelder">
                                            <?= (int) count($t->formSchema) ?> Feld(er)
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">– Keine –</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->isPublic): ?>
                                        <span class="badge badge-success" title="Im Self-Service-Portal für Melder verfügbar">Portal</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral" title="Nur intern für Bearbeiter sichtbar">Intern</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->isActive): ?>
                                        <span class="badge badge-success">Aktiv</span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral">Deaktiviert</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canManage): ?>
                                    <td class="text-right">
                                        <div class="action-group">
                                            <a href="/admin/templates/<?= (int) $t->id ?>/edit" class="btn btn-sm btn-outline" title="Bearbeiten">
                                                <?= svg_icon('edit') ?>
                                            </a>

                                            <form method="post" action="/admin/templates/<?= (int) $t->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline" title="<?= $t->isActive ? 'Vorlage deaktivieren' : 'Vorlage aktivieren' ?>">
                                                    <?= $t->isActive ? svg_icon('pause') : svg_icon('play') ?>
                                                </button>
                                            </form>

                                            <form method="post" action="/admin/templates/<?= (int) $t->id ?>/delete" class="inline-form"
                                                  data-confirm="Möchtest du die Vorlage „<?= e((string) $t->name) ?>“ wirklich löschen?"
                                                  data-confirm-title="Vorlage löschen"
                                                  data-confirm-type="danger"
                                                  data-confirm-btn="Löschen">
                                                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline text-danger" title="Löschen">
                                                    <?= svg_icon('trash') ?>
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
</div>
