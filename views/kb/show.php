<?php
/**
 * @var \App\Models\KbArticle $article
 */
?>
<div class="mb-3 d-flex justify-content-between align-items-center">
    <a href="/kb" class="btn btn-outline btn-sm">&larr; Zurück</a>
    <span class="badge badge-info"><?= e($article->category) ?></span>
</div>

<div class="card mb-4" style="max-width:900px; margin:0 auto;">
    <div class="card-header">
        <div class="d-flex justify-content-between align-items-start">
            <div>
                <h2><?= e($article->title) ?></h2>
                <div class="text-muted small mt-1">
                    Von <?= e($article->authorName ?? 'Support') ?> am <?= e(\App\Core\View::formatLocal($article->createdAt, 'd.m.Y')) ?>
                    &bull; <?= e($article->viewCount) ?> Aufrufe &bull; <?= e($article->helpfulCount) ?> positiv
                </div>
            </div>
            <?php if (!$article->isPublic): ?>
                <span class="badge badge-warning">Intern</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <h4 class="text-muted mb-2">Beschreibung:</h4>
        <div class="p-3 bg-light rounded mb-4">
            <?= nl2br(e($article->content)) ?>
        </div>

        <?php if (!empty($article->solution)): ?>
            <h4 class="text-success mb-2">Lösung:</h4>
            <div class="p-3 border border-success rounded bg-light-success mb-4" style="line-height:1.6;">
                <?= nl2br(e($article->solution)) ?>
            </div>
        <?php endif; ?>

        <div class="card p-3 bg-light text-center mt-4">
            <h5 class="mb-2">War dieser Artikel hilfreich?</h5>
            <div>
                <form method="post" action="/kb/<?= e($article->id) ?>/helpful" style="display:inline-block;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-success btn-sm">Ja, hilfreich</button>
                </form>
                <a href="/tickets/create-incident" class="btn btn-outline btn-sm ms-2">Nein, Störung melden</a>
            </div>
        </div>
    </div>
</div>
