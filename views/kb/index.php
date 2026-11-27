<?php
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\KbArticle> $articles
 * @var string $selectedCategory
 * @var string $search
 * @var bool $canManageKb
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= (int) count($articles) ?> Artikel</span>
    </div>
    <?php if ($canManageKb): ?>
        <div class="page-toolbar-right action-group">
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-article">
                <?= svg_icon('plus') ?> Neuer Artikel
            </button>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/kb" class="filter-bar">
        <div class="form-group filter-field-search">
            <label for="q">Suche</label>
            <input type="text" id="q" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Suchbegriff…">
        </div>

        <div class="form-group filter-field">
            <label for="category">Kategorie</label>
            <select id="category" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">Alle Kategorien</option>
                <?php foreach (['Netzwerk & VPN', 'Arbeitsplatz & Hardware', 'E-Mail & Collaboration', 'Software & Lizenzen', 'Sicherheit & Identität'] as $c): ?>
                    <option value="<?= e($c) ?>" <?= $selectedCategory === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> Filtern</button>
            <?php if ($search !== '' || $selectedCategory !== ''): ?>
                <a href="/kb" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (has_visible_documentation()): ?>
<!-- Offizielles Dokumentations-Center & Handbücher -->
<div class="card kb-doc-banner">
    <div class="flex-between gap-sm">
        <div class="d-flex align-items-center gap-sm">
            <div class="text-primary"><?= svg_icon('book-open', ['class' => 'icon', 'style' => 'width:36px;height:36px;']) ?></div>
            <div>
                <h3 class="text-primary mb-xs">ServiceAnker Dokumentations-Center &amp; Handbücher</h3>
                <p class="small text-muted mb-0">Zentraler Zugriff auf das Benutzer-Handbuch, Systemrichtlinien und weiterführende Dokumentationen für deine Rolle.</p>
            </div>
        </div>
        <div>
            <a href="/documentation" class="btn btn-primary btn-sm">
                <?= svg_icon('book-open') ?> Dokumentations-Center öffnen &rarr;
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="grid-cards">
    <?php if (empty($articles)): ?>
        <div class="card text-center text-muted py-lg">
            Keine Artikel gefunden.
        </div>
    <?php else: ?>
        <?php foreach ($articles as $art): ?>
            <?php
            $plainText = strip_tags($art->content);
            $excerpt = function_exists('mb_substr') ? mb_substr($plainText, 0, 140) : substr($plainText, 0, 140);
            ?>
            <div class="card">
                <div class="card-header flex-between">
                    <span class="badge badge-info"><?= e($art->category) ?></span>
                    <small class="text-muted"><?= svg_icon('eye') ?> <?= e($art->viewCount) ?> &bull; <?= svg_icon('thumbs-up') ?> <?= e($art->helpfulCount) ?></small>
                </div>
                <div class="card-body">
                    <h3 class="mb-xs">
                        <a href="/kb/<?= e($art->slug) ?>" class="auth-link">
                            <?= e($art->title) ?>
                        </a>
                    </h3>
                    <p class="text-muted small mb-0">
                        <?= e($excerpt) ?>...
                    </p>
                </div>
                <div class="card-footer flex-between">
                    <small class="text-muted"><?= e($art->authorName ?? 'Support') ?></small>
                    <a href="/kb/<?= e($art->slug) ?>" class="btn btn-outline btn-sm">Ansehen</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Modal: Artikel anlegen -->
<?php if ($canManageKb): ?>
<div id="modal-create-article" class="modal kb-modal-overlay" data-modal-overlay>
    <div class="kb-modal-dialog">
        <div class="flex-between mb-md">
            <h3 class="mb-0">Neuer Artikel</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-article" aria-label="Dialog schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/kb" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="title">Titel *</label>
                <input type="text" id="title" name="title" class="form-control" required placeholder="z.B. VPN-Verbindung einrichten">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="modal_category">Kategorie *</label>
                    <select id="modal_category" name="category" class="form-control" required>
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

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-article">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Veröffentlichen</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
