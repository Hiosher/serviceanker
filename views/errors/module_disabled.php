<?php
declare(strict_types=1);
/**
 * @var \App\Enums\SystemModule $module
 * @var bool $isAdmin
 */
$isLoggedIn = \App\Core\Session::has('user_id');
?>
<div class="module-disabled-wrap">
    <div class="card text-center">
        <div class="module-disabled-icon">
            <?= svg_icon($module->icon(), ['style' => 'width: 32px; height: 32px;']) ?>
        </div>

        <?php if ($isLoggedIn): ?>
            <h2 class="mb-xs"><?= _e('errors.module_disabled.heading') ?></h2>
        <?php else: ?>
            <h1 class="guest-feedback-title"><?= _e('errors.module_disabled.heading') ?></h1>
        <?php endif; ?>

        <p class="text-muted mb-sm">
            <?= _e('errors.module_disabled.module_inactive', ['module' => $module->label()]) ?>
        </p>

        <p class="text-sm text-muted mb-lg">
            <?= e($module->description()) ?><br>
            <?= _e('errors.module_disabled.contact_admin') ?>
        </p>

        <?php if ($isAdmin): ?>
            <div class="module-disabled-admin-box">
                <div class="text-bold text-sm mb-xs">
                    <?= _e('errors.module_disabled.admin_hint_title') ?>
                </div>
                <div class="text-sm text-muted">
                    <?= _e('errors.module_disabled.admin_hint_body') ?>
                </div>
                <div class="mt-sm">
                    <a href="/admin/settings/platform?tab=modules" class="btn btn-secondary btn-sm">
                        <?= _e('errors.module_disabled.goto_modules_btn') ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <div class="flex-row gap-xs justify-center">
            <a href="/" class="btn btn-primary">
                <?= svg_icon('arrow-left') ?> <?= _e('errors.module_disabled.back_home_btn') ?>
            </a>
        </div>
    </div>
</div>
