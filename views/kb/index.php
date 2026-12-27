<?php
declare(strict_types=1);
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\KbArticle> $articles
 * @var string $selectedCategory
 * @var string $search
 * @var bool $canManageKb
 */
$kbCategories = [
    'Netzwerk & VPN'          => __('kb.categories.network_vpn'),
    'Arbeitsplatz & Hardware' => __('kb.categories.workplace_hardware'),
    'E-Mail & Collaboration'  => __('kb.categories.email_collaboration'),
    'Software & Lizenzen'     => __('kb.categories.software_licenses'),
    'Sicherheit & Identität'  => __('kb.categories.security_identity'),
];
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('kb.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($articles)]) ?></span>
    </div>
    <?php if ($canManageKb): ?>
        <div class="page-toolbar-right action-group">
            <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-article">
                <?= svg_icon('plus') ?> <?= _e('kb.index.btn_new_article') ?>
            </button>
        </div>
    <?php endif; ?>
</div>

<div class="card filter-card mb-lg">
    <form method="get" action="/kb" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->perPage !== $pagination->defaultPerPage): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="q"><?= _e('kb.index.filter_search_label') ?></label>
            <input type="text" id="q" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="<?= _e('kb.index.filter_search_ph') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="category"><?= _e('kb.index.filter_category_label') ?></label>
            <select id="category" name="category" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('kb.index.filter_category_all') ?></option>
                <?php foreach ($kbCategories as $catValue => $catLabel): ?>
                    <option value="<?= e($catValue) ?>" <?= $selectedCategory === $catValue ? 'selected' : '' ?>><?= e($catLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('kb.index.btn_filter') ?></button>
            <?php if ($search !== '' || $selectedCategory !== ''): ?>
                <a href="/kb" class="btn btn-outline btn-sm"><?= _e('kb.index.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if (has_visible_documentation()): ?>
<!-- Offizielles Dokumentations-Center & Handbücher -->
<div class="card kb-doc-banner">
    <div class="flex-between gap-sm">
        <div class="action-group">
            <div class="text-primary"><?= svg_icon('book-open', ['class' => 'icon icon-lg']) ?></div>
            <div>
                <h3 class="text-primary mb-xs"><?= _e('kb.index.doc_banner_title') ?></h3>
                <p class="text-sm text-muted mb-none"><?= _e('kb.index.doc_banner_desc') ?></p>
            </div>
        </div>
        <div>
            <a href="/documentation" class="btn btn-secondary btn-sm">
                <?= svg_icon('book-open') ?> <?= _e('kb.index.doc_banner_btn') ?>
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="grid-cards">
    <?php if (empty($articles)): ?>
        <div class="card text-center text-muted py-lg">
            <?= _e('kb.index.empty') ?>
        </div>
    <?php else: ?>
        <?php foreach ($articles as $art): ?>
            <?php
            $plainText = strip_tags($art->content);
            $excerpt = function_exists('mb_substr') ? mb_substr($plainText, 0, 140) : substr($plainText, 0, 140);
            ?>
            <div class="card">
                <div class="card-header flex-between">
                    <div class="action-group">
                        <span class="badge badge-info"><?= e($kbCategories[$art->category] ?? $art->category) ?></span>
                        <?php if (!$art->isPublic): ?>
                            <span class="badge badge-warning"><?= _e('kb.show.badge_internal') ?></span>
                        <?php endif; ?>
                    </div>
                    <small class="text-muted"><?= svg_icon('eye') ?> <?= e($art->viewCount) ?> &bull; <?= svg_icon('thumbs-up') ?> <?= e($art->helpfulCount) ?></small>
                </div>
                <div class="card-body">
                    <h3 class="mb-xs">
                        <a href="/kb/<?= e($art->slug) ?>" class="auth-link">
                            <?= e($art->title) ?>
                        </a>
                    </h3>
                    <p class="text-muted text-sm mb-none">
                        <?= e($excerpt) ?>...
                    </p>
                </div>
                <div class="card-footer flex-between">
                    <small class="text-muted"><?= e($art->authorName ?? __('kb.index.author_fallback')) ?></small>
                    <a href="/kb/<?= e($art->slug) ?>" class="btn btn-outline btn-sm"><?= _e('kb.index.btn_view') ?></a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldShowBar()): ?>
<div class="card mt-lg">
    <?php $paginationItemCount = count($articles); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
<?php endif; ?>

<!-- Modal: Artikel anlegen -->
<?php if ($canManageKb): ?>
<div id="modal-create-article" class="modal kb-modal-overlay" data-modal-overlay>
    <div class="kb-modal-dialog">
        <div class="flex-between mb-md">
            <h3 class="mb-none"><?= _e('kb.modal.title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-article" aria-label="<?= _e('kb.modal.close_aria') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/kb" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="title"><?= _e('kb.modal.field_title') ?></label>
                <input type="text" id="title" name="title" class="form-control" required placeholder="<?= _e('kb.modal.field_title_ph') ?>">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="modal_category"><?= _e('kb.modal.field_category') ?></label>
                    <select id="modal_category" name="category" class="form-control" required>
                        <?php foreach ($kbCategories as $catValue => $catLabel): ?>
                            <option value="<?= e($catValue) ?>"><?= e($catLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="is_public"><?= _e('kb.modal.field_visibility') ?></label>
                    <select id="is_public" name="is_public" class="form-control" required>
                        <option value="1"><?= _e('kb.modal.visibility_public') ?></option>
                        <option value="0"><?= _e('kb.modal.visibility_internal') ?></option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="content"><?= _e('kb.modal.field_content') ?></label>
                <textarea id="content" name="content" class="form-control" rows="4" required placeholder="<?= _e('kb.modal.field_content_ph') ?>"></textarea>
            </div>

            <div class="form-group">
                <label for="solution"><?= _e('kb.modal.field_solution') ?></label>
                <textarea id="solution" name="solution" class="form-control" rows="5" required placeholder="<?= _e('kb.modal.field_solution_ph') ?>"></textarea>
            </div>

            <div class="form-group">
                <label for="keywords"><?= _e('kb.modal.field_keywords') ?></label>
                <input type="text" id="keywords" name="keywords" class="form-control" placeholder="<?= _e('kb.modal.field_keywords_ph') ?>">
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-article"><?= _e('kb.modal.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('kb.modal.btn_publish') ?></button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
