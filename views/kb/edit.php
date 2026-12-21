<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var \App\Models\KbArticle $article
 */
$kbCategories = [
    'Netzwerk & VPN'          => __('kb.categories.network_vpn'),
    'Arbeitsplatz & Hardware' => __('kb.categories.workplace_hardware'),
    'E-Mail & Collaboration'  => __('kb.categories.email_collaboration'),
    'Software & Lizenzen'     => __('kb.categories.software_licenses'),
    'Sicherheit & Identität'  => __('kb.categories.security_identity'),
];
if ($article->category !== '' && !isset($kbCategories[$article->category])) {
    $kbCategories[$article->category] = $article->category;
}
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/kb/<?= e($article->slug) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('kb.edit.btn_back_article') ?>
        </a>
    </div>
</div>

<div class="card">
    <div class="card-header flex-between">
        <h2><?= svg_icon('edit') ?> <?= _e('kb.edit.heading') ?></h2>
        <span class="badge <?= $article->isPublic ? 'badge-info' : 'badge-warning' ?>">
            <?= $article->isPublic ? _e('kb.modal.visibility_public') : _e('kb.modal.visibility_internal') ?>
        </span>
    </div>
    <div class="card-body">
        <form method="post" action="/kb/<?= (int) $article->id ?>/edit" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="kb_edit_title"><?= _e('kb.modal.field_title') ?></label>
                <input type="text" id="kb_edit_title" name="title" class="form-control" required
                       value="<?= e($article->title) ?>" placeholder="<?= _e('kb.modal.field_title_ph') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="kb_edit_category"><?= _e('kb.modal.field_category') ?></label>
                    <select id="kb_edit_category" name="category" class="form-control" required>
                        <?php foreach ($kbCategories as $catValue => $catLabel): ?>
                            <option value="<?= e($catValue) ?>" <?= $article->category === $catValue ? 'selected' : '' ?>><?= e($catLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="kb_edit_is_public"><?= _e('kb.modal.field_visibility') ?></label>
                    <select id="kb_edit_is_public" name="is_public" class="form-control" required>
                        <option value="1" <?= $article->isPublic ? 'selected' : '' ?>><?= _e('kb.modal.visibility_public') ?></option>
                        <option value="0" <?= !$article->isPublic ? 'selected' : '' ?>><?= _e('kb.modal.visibility_internal') ?></option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="kb_edit_content"><?= _e('kb.modal.field_content') ?></label>
                <textarea id="kb_edit_content" name="content" class="form-control" rows="5" required placeholder="<?= _e('kb.modal.field_content_ph') ?>"><?= e($article->content) ?></textarea>
            </div>

            <div class="form-group">
                <label for="kb_edit_solution"><?= _e('kb.modal.field_solution') ?></label>
                <textarea id="kb_edit_solution" name="solution" class="form-control" rows="6" placeholder="<?= _e('kb.modal.field_solution_ph') ?>"><?= e($article->solution ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label for="kb_edit_keywords"><?= _e('kb.modal.field_keywords') ?></label>
                <input type="text" id="kb_edit_keywords" name="keywords" class="form-control"
                       value="<?= e($article->keywords ?? '') ?>" placeholder="<?= _e('kb.modal.field_keywords_ph') ?>">
            </div>

            <div class="form-actions">
                <a href="/kb/<?= e($article->slug) ?>" class="btn btn-outline"><?= _e('kb.modal.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary"><?= svg_icon('check') ?> <?= _e('kb.edit.btn_save') ?></button>
            </div>
        </form>
    </div>
</div>
