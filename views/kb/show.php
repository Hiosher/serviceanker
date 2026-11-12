<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\KbArticle $article
 */
?>
<div class="flex-between mb-md">
    <a href="/kb" class="btn btn-outline btn-sm">&larr; Zurück</a>
    <span class="badge badge-info"><?= e($article->category) ?></span>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2><?= e($article->title) ?></h2>
            <div class="text-muted small mt-xs">
                Von <?= e($article->authorName ?? 'Support') ?> am <?= e(\App\Core\View::formatLocal($article->createdAt, 'd.m.Y')) ?>
                &bull; <?= e($article->viewCount) ?> Aufrufe &bull; <?= e($article->helpfulCount) ?> positiv
            </div>
        </div>
        <?php if (!$article->isPublic): ?>
            <span class="badge badge-warning">Intern</span>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <h3 class="text-muted mb-xs">Beschreibung</h3>
        <div class="kb-content-box">
            <?= nl2br(e($article->content)) ?>
        </div>

        <?php if (!empty($article->solution)): ?>
            <h3 class="text-success mb-xs">Lösung</h3>
            <div class="kb-solution-box">
                <?= nl2br(e($article->solution)) ?>
            </div>
        <?php endif; ?>

        <div class="card kb-helpful-box">
            <h4 class="mb-sm">War dieser Artikel hilfreich?</h4>
            <div class="d-flex gap-xs justify-center flex-wrap">
                <form method="post" action="/kb/<?= e($article->id) ?>/helpful">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-primary btn-sm">Ja, hilfreich</button>
                </form>
                <a href="/tickets/create-incident" class="btn btn-outline btn-sm">Nein, Störung melden</a>
            </div>
        </div>
    </div>
</div>
