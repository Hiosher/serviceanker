<?php
/**
 * @var list<\App\Models\KbArticle> $articles
 * @var string $selectedCategory
 * @var string $search
 * @var bool $canManageKb
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Wissensdatenbank</h2>
        </div>
        <?php if ($canManageKb): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-create-article').style.display='block'">
                + Neuer Artikel
            </button>
        <?php endif; ?>
    </div>

    <form method="get" action="/kb" class="filter-bar">
        <div class="form-group" style="flex:2;">
            <label for="q">Suche</label>
            <input type="text" id="q" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Suchbegriff...">
        </div>

        <div class="form-group">
            <label for="category">Kategorie</label>
            <select id="category" name="category" class="form-control">
                <option value="">Alle Kategorien</option>
                <?php foreach (['Netzwerk & VPN', 'Arbeitsplatz & Hardware', 'E-Mail & Collaboration', 'Software & Lizenzen', 'Sicherheit & Identität'] as $c): ?>
                    <option value="<?= e($c) ?>" <?= $selectedCategory === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group align-self-end">
            <button type="submit" class="btn btn-secondary">Suchen</button>
            <a href="/kb" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</div>

<!-- Offizielle System-Handbücher (Knowledge-Management Integration) -->
<div class="row mb-4" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1rem;">
    <div class="card p-3 border-start border-4 border-primary shadow-sm" style="background:#f8fafc;">
        <div class="d-flex align-items-center gap-3">
            <div style="font-size:2rem;">📘</div>
            <div style="flex:1;">
                <h4 class="h5 mb-1 text-primary">Benutzer-Handbuch</h4>
                <p class="small text-muted mb-2">Vollständige Anleitung für Störungen, Servicekatalog, Statusverfolgung, Freigaben und CSAT-Feedback.</p>
                <a href="/kb/manual/user" class="btn btn-primary btn-sm">Handbuch öffnen &rarr;</a>
            </div>
        </div>
    </div>

    <?php if ($canManageKb || \App\Core\Session::hasPermission('system.settings') || \App\Core\Session::get('role_slug') === 'admin'): ?>
    <div class="card p-3 border-start border-4 border-danger shadow-sm" style="background:#f8fafc;">
        <div class="d-flex align-items-center gap-3">
            <div style="font-size:2rem;">🛠️</div>
            <div style="flex:1;">
                <h4 class="h5 mb-1 text-danger">Administrator-Handbuch</h4>
                <p class="small text-muted mb-2">Leitfaden für Systemadministration, Rollen, ESM, IRM, Schnittstellen, Worker und Sicherheit.</p>
                <a href="/kb/manual/admin" class="btn btn-outline-danger btn-sm">Admin-Handbuch öffnen &rarr;</a>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="grid-cards">
    <?php if (empty($articles)): ?>
        <div class="card p-4 text-center text-muted" style="grid-column: 1 / -1;">
            Keine Artikel gefunden.
        </div>
    <?php else: ?>
        <?php foreach ($articles as $art): ?>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span class="badge badge-info"><?= e($art->category) ?></span>
                    <small class="text-muted"><?= svg_icon('eye') ?> <?= e($art->viewCount) ?> &bull; <?= svg_icon('thumbs-up') ?> <?= e($art->helpfulCount) ?></small>
                </div>
                <div class="card-body">
                    <h3 class="h5 mb-2">
                        <a href="/kb/<?= e($art->slug) ?>" class="text-decoration-none">
                            <?= e($art->title) ?>
                        </a>
                    </h3>
                    <p class="text-muted small">
                        <?= e(substr(strip_tags($art->content), 0, 140)) ?>...
                    </p>
                </div>
                <div class="card-footer d-flex justify-content-between align-items-center bg-transparent border-top">
                    <small class="text-muted"><?= e($art->authorName ?? 'Support') ?></small>
                    <a href="/kb/<?= e($art->slug) ?>" class="btn btn-outline btn-sm">Ansehen</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal: Artikel anlegen -->
<?php if ($canManageKb): ?>
<div id="modal-create-article" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:700px; margin:60px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Neuer Artikel</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-create-article').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/kb" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="title">Titel *</label>
                <input type="text" id="title" name="title" class="form-control" required placeholder="z.B. VPN-Verbindung einrichten">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="category">Kategorie *</label>
                    <select id="category" name="category" class="form-control" required>
                        <option value="Netzwerk & VPN">Netzwerk & VPN</option>
                        <option value="Arbeitsplatz & Hardware">Arbeitsplatz & Hardware</option>
                        <option value="E-Mail & Collaboration">E-Mail & Collaboration</option>
                        <option value="Software & Lizenzen">Software & Lizenzen</option>
                        <option value="Sicherheit & Identität">Sicherheit & Identität</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="is_public">Sichtbarkeit *</label>
                    <select id="is_public" name="is_public" class="form-control" required>
                        <option value="1">Öffentlich (alle Benutzer)</option>
                        <option value="0">Intern (nur Mitarbeiter)</option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="content">Beschreibung *</label>
                <textarea id="content" name="content" class="form-control" rows="4" required placeholder="Problembeschreibung und Anzeichen..."></textarea>
            </div>

            <div class="form-group">
                <label for="solution">Lösung *</label>
                <textarea id="solution" name="solution" class="form-control" rows="5" required placeholder="Schritte zur Lösung..."></textarea>
            </div>

            <div class="form-group">
                <label for="keywords">Schlagwörter (kommagetrennt)</label>
                <input type="text" id="keywords" name="keywords" class="form-control" placeholder="z.B. passwort, reset, vpn">
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-create-article').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Veröffentlichen</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
