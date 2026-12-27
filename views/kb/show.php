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
$canManageKb = isset($canManageKb)
    ? (bool) $canManageKb
    : (!is_revisor() && (\App\Core\Session::hasPermission('kb.manage') || \App\Core\Session::hasPermission('ticket.work')));
?>
<div class="page-toolbar">
    <div class="page-toolbar-left action-group">
        <a href="/kb" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('kb.show.btn_back') ?></a>
        <span class="badge badge-info"><?= e($kbCategories[$article->category] ?? $article->category) ?></span>
    </div>
    <?php if ($canManageKb): ?>
        <div class="page-toolbar-right action-group">
            <a href="/kb/<?= (int) $article->id ?>/edit" class="btn btn-outline btn-sm">
                <?= svg_icon('edit') ?> <?= _e('kb.show.btn_edit') ?>
            </a>
            <form method="post" action="/kb/<?= (int) $article->id ?>/delete" class="inline-form"
                  data-confirm="<?= _e('kb.show.confirm_delete') ?>"
                  data-confirm-title="<?= _e('kb.show.confirm_delete_title') ?>"
                  data-confirm-type="danger"
                  data-confirm-btn="<?= _e('kb.show.btn_delete') ?>">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <button type="submit" class="btn btn-outline btn-sm text-danger">
                    <?= svg_icon('trash') ?> <?= _e('kb.show.btn_delete') ?>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <div class="text-muted text-sm">
                <?= _e('kb.show.meta_by_on', [
                    'author' => $article->authorName ?? __('kb.index.author_fallback'),
                    'date'   => format_date($article->createdAt),
                ]) ?>
                &bull; <?= _e('kb.show.meta_views', ['count' => $article->viewCount]) ?> &bull; <?= _e('kb.show.meta_helpful', ['count' => $article->helpfulCount]) ?>
            </div>
        </div>
        <?php if (!$article->isPublic): ?>
            <span class="badge badge-warning"><?= _e('kb.show.badge_internal') ?></span>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <h3 class="text-muted mb-xs"><?= _e('kb.show.heading_description') ?></h3>
        <div class="kb-content-box">
            <?= nl2br(e($article->content)) ?>
        </div>

        <?php if (!empty($article->solution)): ?>
            <h3 class="text-success mb-xs"><?= _e('kb.show.heading_solution') ?></h3>
            <div class="kb-solution-box">
                <?= nl2br(e($article->solution)) ?>
            </div>
        <?php endif; ?>

        <?php
        $canVoteHelpful = !is_revisor();
        $canReportIncident = is_module_enabled(\App\Enums\SystemModule::TICKETING)
            && \App\Core\Session::hasPermission('ticket.create');
        ?>
        <?php if ($canVoteHelpful || $canReportIncident): ?>
            <div class="card kb-helpful-box">
                <h4 class="mb-sm"><?= _e('kb.show.helpful_question') ?></h4>
                <div class="action-group justify-center">
                    <?php if ($canVoteHelpful): ?>
                        <form method="post" action="/kb/<?= e($article->id) ?>/helpful">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <button type="submit" class="btn btn-primary btn-sm"><?= _e('kb.show.btn_helpful_yes') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canReportIncident): ?>
                        <a href="/tickets/create-incident" class="btn btn-outline btn-sm"><?= _e('kb.show.btn_helpful_no') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
