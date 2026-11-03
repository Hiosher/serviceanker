<?php
$roleSlug = (string) \App\Core\Session::get('role_slug', 'requester');
?>
<div class="content-header flex-between mb-md">
    <div>
        <h1 class="page-title" style="display:flex;align-items:center;gap:0.5rem;">
            <?= svg_icon('alert-octagon') ?> Problem Management &amp; Ursachenanalyse (RCA)
        </h1>
        <p class="text-muted" style="margin:0;font-size:0.88rem;">
            Strukturierte Fehleranalyse (5-Why, RCA), Workaround-Broadcasting und Kopplung an Incidents, Changes und KEDB.
        </p>
    </div>
    <?php if (\App\Core\Session::hasPermission('problem.create') && $roleSlug !== 'revisor'): ?>
        <div>
            <a href="/problems/create" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.4rem;">
                <?= svg_icon('plus') ?> Problem erfassen
            </a>
        </div>
    <?php endif; ?>
</div>

<!-- KPI Status-Karten -->
<div class="kpi-grid mb-md" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:1rem;">
    <a href="/problems?status=open" class="card card-kpi" style="text-decoration:none;color:inherit;border-left:4px solid var(--primary);padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;font-weight:600;">Offene Probleme</div>
        <div style="font-size:1.8rem;font-weight:700;margin-top:0.25rem;"><?= e($statusCounts['open_total']) ?></div>
        <div class="text-muted" style="font-size:0.75rem;">In Analyse &amp; Behebung</div>
    </a>
    <a href="/problems?status=workaround_found" class="card card-kpi" style="text-decoration:none;color:inherit;border-left:4px solid var(--warning);padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;font-weight:600;">Workaround gefunden</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--warning);margin-top:0.25rem;"><?= e($statusCounts['workaround_found']) ?></div>
        <div class="text-muted" style="font-size:0.75rem;">Umgehungslösung aktiv</div>
    </a>
    <a href="/problems?status=known_error" class="card card-kpi" style="text-decoration:none;color:inherit;border-left:4px solid #0284c7;padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;font-weight:600;">Bekannte Fehler (KEDB)</div>
        <div style="font-size:1.8rem;font-weight:700;color:#0284c7;margin-top:0.25rem;"><?= e($statusCounts['known_error']) ?></div>
        <div class="text-muted" style="font-size:0.75rem;">In Wissensdatenbank erfasst</div>
    </a>
    <a href="/problems?status=resolved" class="card card-kpi" style="text-decoration:none;color:inherit;border-left:4px solid var(--success);padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;font-weight:600;">Gelöst / Geschlossen</div>
        <div style="font-size:1.8rem;font-weight:700;color:var(--success);margin-top:0.25rem;"><?= e($statusCounts['resolved'] + $statusCounts['closed']) ?></div>
        <div class="text-muted" style="font-size:0.75rem;">Dauerhaft behoben</div>
    </a>
</div>

<!-- Filter-Leiste -->
<div class="card mb-md">
    <div class="card-body">
        <form method="get" action="/problems" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)) auto;gap:0.75rem;align-items:end;">
            <div class="form-group" style="margin:0;">
                <label for="filter-status" style="font-size:0.8rem;font-weight:600;">Status</label>
                <select id="filter-status" name="status" class="form-control form-control-sm">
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

            <div class="form-group" style="margin:0;">
                <label for="filter-priority" style="font-size:0.8rem;font-weight:600;">Priorität</label>
                <select id="filter-priority" name="priority" class="form-control form-control-sm">
                    <option value="">– Alle Prioritäten –</option>
                    <?php foreach ($priorities as $prio): ?>
                        <option value="<?= e($prio->value) ?>" <?= $prioFilter === $prio->value ? 'selected' : '' ?>>
                            <?= e($prio->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin:0;">
                <label for="filter-sc" style="font-size:0.8rem;font-weight:600;">Service-Center</label>
                <select id="filter-sc" name="service_center_id" class="form-control form-control-sm">
                    <option value="0">– Alle Center –</option>
                    <?php foreach ($serviceCenters as $sc): ?>
                        <option value="<?= e($sc->id) ?>" <?= $scFilter === $sc->id ? 'selected' : '' ?>>
                            <?= e($sc->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin:0;">
                <label for="filter-search" style="font-size:0.8rem;font-weight:600;">Suche</label>
                <input type="text" id="filter-search" name="q" class="form-control form-control-sm" placeholder="Nummer, Titel, Ursache..." value="<?= e($searchQuery) ?>">
            </div>

            <div style="display:flex;gap:0.4rem;">
                <button type="submit" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:0.3rem;">
                    <?= svg_icon('search') ?> Filtern
                </button>
                <a href="/problems" class="btn btn-outline btn-sm">Zurücksetzen</a>
            </div>
        </form>
    </div>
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
                            <th style="width:80px;text-align:center;">Incidents</th>
                            <th style="width:80px;text-align:center;">Assets</th>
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
                                        <span class="badge badge-secondary" title="<?= e($p->linkedAssetsCount) ?> verknüpfte CIs"><?= e($p->linkedAssetsCount) ?></span>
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
