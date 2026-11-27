<?php
declare(strict_types=1);

use App\Models\ServiceCenter;
use App\Models\TicketCategory;

/**
 * @var list<TicketCategory> $categories
 * @var list<ServiceCenter> $serviceCenters
 * @var int|null $selectedCenterId
 * @var string|null $selectedScope
 * @var string $selectedStatus
 * @var string $searchQuery
 * @var string $title
 */

$canManage = \App\Core\Session::hasPermission('category.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
$csrfToken = \App\Core\Session::getCsrfToken();
?>
<?php
$hasActiveFilters = $selectedCenterId !== null || $selectedScope !== null || $selectedStatus !== '' || $searchQuery !== '';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($categories) ?> Kategorien</span>
    </div>
    <?php if ($canManage): ?>
        <div class="page-toolbar-right action-group">
            <a href="/admin/categories/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Neue Kategorie
            </a>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/admin/categories" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter_q">Suche</label>
            <input type="text" id="filter_q" name="q" class="form-control form-control-sm" placeholder="Kategoriename, Slug, Beschreibung…" value="<?= e((string) $searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter_sc">Service-Center</label>
            <select id="filter_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Service-Center –</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= (int) $sc->id ?>" <?= ($selectedCenterId === $sc->id) ? 'selected' : '' ?>>
                        <?= e((string) $sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_scope">Bereich</label>
            <select id="filter_scope" name="scope" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Bereiche –</option>
                <option value="tickets" <?= ($selectedScope === 'tickets') ? 'selected' : '' ?>>Tickets (Störungen &amp; Anfragen)</option>
                <option value="kb" <?= ($selectedScope === 'kb') ? 'selected' : '' ?>>Wissensdatenbank (KB)</option>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter_status">Status</label>
            <select id="filter_status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle –</option>
                <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>>Aktiv</option>
                <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>>Deaktiviert</option>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/admin/categories" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th class="adm-cat-col-sort">Sort.</th>
                    <th>Kategorie</th>
                    <th>Technischer Slug</th>
                    <th>Verknüpfte Service-Center</th>
                    <th>Bereiche</th>
                    <th class="text-center">Status</th>
                    <?php if ($canManage): ?>
                        <th class="text-right">Aktionen</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if ($categories === []): ?>
                    <tr>
                        <td colspan="<?= $canManage ? 7 : 6 ?>" class="empty-cell">
                            Keine Kategorien für die gewählten Filterkriterien gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($categories as $cat): ?>
                        <tr class="<?= !$cat->isActive ? 'adm-cat-row-inactive' : '' ?>">
                            <td class="text-mono text-muted adm-cat-cell-middle">
                                <?= (int) $cat->sortOrder ?>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <div class="adm-cat-item">
                                    <span class="adm-cat-icon-box">
                                        <?= svg_icon((string) ($cat->icon ?: 'folder')) ?>
                                    </span>
                                    <div>
                                        <strong><?= e((string) $cat->name) ?></strong>
                                        <?php if ($cat->description): ?>
                                            <div class="text-muted adm-cat-desc"><?= e((string) $cat->description) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <code class="adm-cat-slug"><?= e((string) $cat->slug) ?></code>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <?php if ($cat->isGlobal): ?>
                                    <span class="badge badge-info">
                                        <?= svg_icon('world') ?> Global (Alle Center)
                                    </span>
                                <?php elseif ($cat->serviceCenterNames !== []): ?>
                                    <div class="adm-cat-badge-list">
                                        <?php foreach ($cat->serviceCenterNames as $scName): ?>
                                            <span class="badge badge-neutral"><?= e((string) $scName) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-warning">Keine Center verknüpft</span>
                                <?php endif; ?>
                            </td>
                            <td class="adm-cat-cell-middle">
                                <div class="adm-cat-badge-list">
                                    <?php if ($cat->appliesToTickets): ?>
                                        <span class="badge badge-neutral">Tickets</span>
                                    <?php endif; ?>
                                    <?php if ($cat->appliesToKb): ?>
                                        <span class="badge badge-neutral">KB</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-center adm-cat-cell-middle">
                                <?php if ($cat->isActive): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Deaktiviert</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-right adm-cat-cell-middle adm-cat-actions-cell">
                                    <div class="action-group">
                                        <a href="/admin/categories/<?= (int) $cat->id ?>/edit" class="btn btn-outline btn-xs" title="Bearbeiten">
                                            <?= svg_icon('pencil') ?>
                                        </a>

                                        <form method="post" action="/admin/categories/<?= (int) $cat->id ?>/toggle" class="inline-form">
                                            <?= \App\Middleware\CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-outline btn-xs" title="<?= $cat->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                <?= svg_icon($cat->isActive ? 'eye-off' : 'eye') ?>
                                            </button>
                                        </form>

                                        <form method="post" action="/admin/categories/<?= (int) $cat->id ?>/delete" class="inline-form"
                                              data-confirm="Möchtest du die Kategorie ‚<?= e((string) $cat->name) ?>‘ wirklich unwiderruflich löschen?"
                                              data-confirm-title="Kategorie löschen"
                                              data-confirm-type="danger"
                                              data-confirm-btn="Löschen">
                                            <?= \App\Middleware\CsrfMiddleware::field() ?>
                                            <button type="submit" class="btn btn-danger btn-xs" title="Löschen">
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
