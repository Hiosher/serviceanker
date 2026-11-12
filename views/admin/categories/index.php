<?php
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
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Kategorien-Verwaltung (<?= count($categories) ?>)</h2>
        </div>
        <?php if ($canManage): ?>
            <div class="actions">
                <a href="/admin/categories/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neue Kategorie
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Filterleiste -->
    <form method="get" action="/admin/categories" class="filter-bar mb-lg" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:var(--radius-md,6px);border:1px solid var(--border-color,#e2e8f0);">
        <div class="form-group mb-0" style="min-width:180px;">
            <label for="filter_sc" style="font-size:0.85rem;font-weight:600;">Service-Center</label>
            <select id="filter_sc" name="service_center_id" class="form-control form-control-sm">
                <option value="">– Alle Service-Center –</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e($sc->id) ?>" <?= ($selectedCenterId === $sc->id) ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:160px;">
            <label for="filter_scope" style="font-size:0.85rem;font-weight:600;">Bereich</label>
            <select id="filter_scope" name="scope" class="form-control form-control-sm">
                <option value="">– Alle Bereiche –</option>
                <option value="tickets" <?= ($selectedScope === 'tickets') ? 'selected' : '' ?>>Tickets (Incidents &amp; Requests)</option>
                <option value="kb" <?= ($selectedScope === 'kb') ? 'selected' : '' ?>>Wissensdatenbank (KB)</option>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:140px;">
            <label for="filter_status" style="font-size:0.85rem;font-weight:600;">Status</label>
            <select id="filter_status" name="status" class="form-control form-control-sm">
                <option value="">– Alle –</option>
                <option value="active" <?= ($selectedStatus === 'active') ? 'selected' : '' ?>>Aktiv</option>
                <option value="inactive" <?= ($selectedStatus === 'inactive') ? 'selected' : '' ?>>Deaktiviert</option>
            </select>
        </div>

        <div class="form-group mb-0" style="min-width:180px;flex-grow:1;">
            <label for="filter_q" style="font-size:0.85rem;font-weight:600;">Suche</label>
            <input type="text" id="filter_q" name="q" class="form-control form-control-sm" placeholder="Kategoriename, Slug, Beschreibung..." value="<?= e($searchQuery) ?>">
        </div>

        <div class="filter-actions mb-0" style="display:flex;gap:0.5rem;">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('filter') ?> Filtern</button>
            <a href="/admin/categories" class="btn btn-outline btn-sm">Zurücksetzen</a>
        </div>
    </form>

    <?php if (empty($categories)): ?>
        <div class="empty-state" style="padding:2.5rem;text-align:center;color:var(--text-muted,#64748b);">
            <p>Keine Kategorien für die gewählten Filterkriterien gefunden.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width:50px;">Sort.</th>
                        <th>Kategorie</th>
                        <th>Technischer Slug</th>
                        <th>Verknüpfte Service-Center</th>
                        <th>Bereiche</th>
                        <th style="text-align:center;">Status</th>
                        <?php if ($canManage): ?>
                            <th style="text-align:right;">Aktionen</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $cat): ?>
                        <tr style="<?= !$cat->isActive ? 'opacity:0.6;' : '' ?>">
                            <td class="text-muted" style="font-size:0.85rem;vertical-align:middle;">
                                <?= e($cat->sortOrder) ?>
                            </td>
                            <td style="vertical-align:middle;">
                                <div style="display:flex;align-items:center;gap:0.5rem;">
                                    <span class="badge" style="background:var(--bg-subtle,#f1f5f9);border:1px solid var(--border-color,#e2e8f0);padding:0.35rem 0.5rem;">
                                        <?= svg_icon($cat->icon ?: 'folder') ?>
                                    </span>
                                    <div>
                                        <strong><?= e($cat->name) ?></strong>
                                        <?php if ($cat->description): ?>
                                            <div class="text-muted" style="font-size:0.8rem;"><?= e($cat->description) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td style="vertical-align:middle;">
                                <code style="font-size:0.85rem;background:var(--bg-subtle,#f1f5f9);padding:0.15rem 0.35rem;border-radius:3px;">
                                    <?= e($cat->slug) ?>
                                </code>
                            </td>
                            <td style="vertical-align:middle;">
                                <?php if ($cat->isGlobal): ?>
                                    <span class="badge badge-info" style="font-weight:600;">
                                        <?= svg_icon('world') ?> Global (Alle Center)
                                    </span>
                                <?php elseif (!empty($cat->serviceCenterNames)): ?>
                                    <div style="display:flex;gap:0.25rem;flex-wrap:wrap;">
                                        <?php foreach ($cat->serviceCenterNames as $scName): ?>
                                            <span class="badge badge-secondary" style="font-size:0.75rem;">
                                                <?= e($scName) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-warning" style="font-size:0.75rem;">Keine Center verknüpft</span>
                                <?php endif; ?>
                            </td>
                            <td style="vertical-align:middle;">
                                <div style="display:flex;gap:0.25rem;flex-wrap:wrap;">
                                    <?php if ($cat->appliesToTickets): ?>
                                        <span class="badge" style="background:var(--bg-subtle,#f1f5f9);color:var(--text-main,#0f172a);font-size:0.75rem;">
                                            Tickets
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($cat->appliesToKb): ?>
                                        <span class="badge" style="background:var(--bg-subtle,#f1f5f9);color:var(--text-main,#0f172a);font-size:0.75rem;">
                                            KB
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="text-align:center;vertical-align:middle;">
                                <?php if ($cat->isActive): ?>
                                    <span class="badge badge-success">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Deaktiviert</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td style="text-align:right;vertical-align:middle;">
                                    <div class="actions" style="display:inline-flex;gap:0.35rem;align-items:center;">
                                        <a href="/admin/categories/<?= e($cat->id) ?>/edit" class="btn btn-outline btn-xs" title="Bearbeiten">
                                            <?= svg_icon('pencil') ?>
                                        </a>

                                        <form method="post" action="/admin/categories/<?= e($cat->id) ?>/toggle" style="display:inline;">
                                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-outline btn-xs" title="<?= $cat->isActive ? 'Deaktivieren' : 'Aktivieren' ?>">
                                                <?= svg_icon($cat->isActive ? 'eye-off' : 'eye') ?>
                                            </button>
                                        </form>

                                        <form method="post" action="/admin/categories/<?= e($cat->id) ?>/delete" style="display:inline;">
                                            <input type="hidden" name="_csrf" value="<?= e($csrfToken) ?>">
                                            <button type="submit" class="btn btn-danger btn-xs" data-confirm="Möchtest du die Kategorie '<?= e($cat->name) ?>' wirklich unwiderruflich löschen?" data-confirm-title="Kategorie löschen" data-confirm-type="danger" data-confirm-btn="Löschen" title="Löschen">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

