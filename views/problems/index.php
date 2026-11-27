<?php
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
$hasActiveFilters = ($statusFilter !== 'open' && $statusFilter !== '') || $prioFilter !== '' || $scFilter > 0 || $searchQuery !== '';
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= e($totalCount) ?> Probleme</span>
    </div>
    <?php if (\App\Core\Session::hasPermission('problem.create') && $roleSlug !== 'revisor'): ?>
        <div class="page-toolbar-right action-group">
            <a href="/problems/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> Problem erfassen
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- KPI Status-Karten -->
<div class="grid-stats mb-lg">
    <a href="/problems?status=open" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label">Offene Probleme</div>
        <div class="kpi-stat-value"><?= e($statusCounts['open_total']) ?></div>
        <div class="stat-meta">In Analyse &amp; Behebung</div>
    </a>
    <a href="/problems?status=workaround_found" class="card card-kpi kpi-card-link kpi-accent-warning">
        <div class="stat-label">Übergangslösung (Workaround)</div>
        <div class="kpi-stat-value text-warning"><?= e($statusCounts['workaround_found']) ?></div>
        <div class="stat-meta">Umgehungslösung aktiv</div>
    </a>
    <a href="/problems?status=known_error" class="card card-kpi kpi-card-link kpi-accent-primary">
        <div class="stat-label">Bekannte Fehler (KEDB)</div>
        <div class="kpi-stat-value text-primary"><?= e($statusCounts['known_error']) ?></div>
        <div class="stat-meta">In Wissensdatenbank erfasst</div>
    </a>
    <a href="/problems?status=resolved" class="card card-kpi kpi-card-link kpi-accent-success">
        <div class="stat-label">Gelöst / Geschlossen</div>
        <div class="kpi-stat-value text-success"><?= e($statusCounts['resolved'] + $statusCounts['closed']) ?></div>
        <div class="stat-meta">Dauerhaft behoben</div>
    </a>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/problems" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="filter-search">Suche</label>
            <input type="text" id="filter-search" name="q" class="form-control form-control-sm" placeholder="Nummer, Titel, Ursache…" value="<?= e($searchQuery) ?>">
        </div>

        <div class="form-group filter-field">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="open" <?= $statusFilter === 'open' ? 'selected' : '' ?>>Alle offenen Probleme</option>
                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Alle (inkl. geschlossen)</option>
                <option value="draft" <?= $statusFilter === 'draft' ? 'selected' : '' ?>>Entwurf</option>
                <option value="under_investigation" <?= $statusFilter === 'under_investigation' ? 'selected' : '' ?>>In Untersuchung</option>
                <option value="workaround_found" <?= $statusFilter === 'workaround_found' ? 'selected' : '' ?>>Workaround gefunden</option>
                <option value="known_error" <?= $statusFilter === 'known_error' ? 'selected' : '' ?>>Bekannter Fehler (KEDB)</option>
                <option value="resolved" <?= $statusFilter === 'resolved' ? 'selected' : '' ?>>Gelöst</option>
                <option value="closed" <?= $statusFilter === 'closed' ? 'selected' : '' ?>>Geschlossen</option>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-priority">Priorität</label>
            <select id="filter-priority" name="priority" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Prioritäten –</option>
                <?php foreach ($priorities as $prio): ?>
                    <option value="<?= e($prio->value) ?>" <?= $prioFilter === $prio->value ? 'selected' : '' ?>>
                        <?= e($prio->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="filter-sc">Service-Center</label>
            <select id="filter-sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="0">– Alle Center –</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e($sc->id) ?>" <?= $scFilter === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($hasActiveFilters): ?>
                <a href="/problems" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Tabellenübersicht -->
<div class="card">
    <div class="card-header flex-between">
        <h2 style="font-size:0.95rem;margin:0;">
            Problem-Tickets (<?= e($totalCount) ?>)
        </h2>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($problems)): ?>
            <div style="padding:2.5rem;text-align:center;" class="text-muted">
                <?= svg_icon('alert-octagon', ['style' => 'width:36px;height:36px;margin-bottom:0.5rem;']) ?>
                <p style="margin:0;">Keine Problem-Tickets gefunden, die den gewählten Kriterien entsprechen.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover" style="width:100%;">
                    <thead>
                        <tr>
                            <th style="width:130px;">Nummer</th>
                            <th>Titel</th>
                            <th>Service-Center</th>
                            <th style="width:110px;">Priorität</th>
                            <th style="width:140px;">Status</th>
                            <th style="width:90px;text-align:center;">Störungen</th>
                            <th style="width:90px;text-align:center;">Geräte (CIs)</th>
                            <th>Zugewiesen</th>
                            <th style="width:130px;">Erstellt</th>
                            <th style="width:80px;text-align:right;">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($problems as $p): ?>
                            <tr>
                                <td>
                                    <a href="/problems/<?= e($p->id) ?>" class="text-mono" style="font-weight:600;text-decoration:none;">
                                        <?= e($p->problemNumber) ?>
                                    </a>
                                </td>
                                <td>
                                    <a href="/problems/<?= e($p->id) ?>" style="text-decoration:none;color:inherit;font-weight:500;">
                                        <?= e($p->title) ?>
                                    </a>
                                    <?php if (!empty($p->workaround)): ?>
                                        <span title="Übergangslösung dokumentiert"><?= svg_icon('tool', ['class' => 'icon', 'style' => 'color:var(--warning);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($p->kedbArticleId !== null): ?>
                                        <span title="KEDB-Artikel verknüpft"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'color:var(--primary);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($p->changeTicketId !== null): ?>
                                        <span title="Änderungsantrag verknüpft"><?= svg_icon('git-pull-request', ['class' => 'icon', 'style' => 'color:var(--primary);margin-left:0.3rem;vertical-align:-2px;']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.85rem;">
                                    <?= e($p->serviceCenterName ?? '–') ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($p->priority->badgeClass()) ?>">
                                        <?= e($p->priority->label()) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge <?= e($p->status->badgeClass()) ?>">
                                        <?= e($p->status->label()) ?>
                                    </span>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($p->linkedIncidentsCount > 0): ?>
                                        <span class="badge badge-info" title="<?= e($p->linkedIncidentsCount) ?> verknüpfte Störungen"><?= e($p->linkedIncidentsCount) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($p->linkedAssetsCount > 0): ?>
                                        <span class="badge badge-neutral" title="<?= e($p->linkedAssetsCount) ?> verknüpfte Geräte (CIs)"><?= e($p->linkedAssetsCount) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:0.85rem;">
                                    <?= e($p->assignedUserName ?? '– Nicht zugewiesen –') ?>
                                </td>
                                <td class="text-muted" style="font-size:0.8rem;">
                                    <?= e(\App\Core\View::formatLocal($p->createdAt, 'd.m.Y H:i')) ?>
                                </td>
                                <td style="text-align:right;">
                                    <a href="/problems/<?= e($p->id) ?>" class="btn btn-outline btn-xs">
                                        <?= svg_icon('eye') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="card-footer flex-between" style="padding:0.75rem 1rem;">
                    <span class="text-muted" style="font-size:0.82rem;">Seite <?= e($currentPage) ?> von <?= e($totalPages) ?></span>
                    <div style="display:flex;gap:0.3rem;">
                        <?php if ($currentPage > 1): ?>
                            <a href="/problems?page=<?= e($currentPage - 1) ?>&status=<?= e($statusFilter) ?>&service_center_id=<?= e($scFilter) ?>&priority=<?= e($prioFilter) ?>&q=<?= urlencode($searchQuery) ?>" class="btn btn-outline btn-xs">&laquo; Zurück</a>
                        <?php endif; ?>
                        <?php if ($currentPage < $totalPages): ?>
                            <a href="/problems?page=<?= e($currentPage + 1) ?>&status=<?= e($statusFilter) ?>&service_center_id=<?= e($scFilter) ?>&priority=<?= e($prioFilter) ?>&q=<?= urlencode($searchQuery) ?>" class="btn btn-outline btn-xs">Weiter &raquo;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
