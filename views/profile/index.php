<?php
declare(strict_types=1);
/**
 * @var \App\Models\User $user
 * @var string|null $activeLocale
 * @var array<string, \App\DTOs\LocaleManifestDto>|null $enabledLocaleManifests
 */
$rawTheme = (string) ($currentTheme ?? 'system');
$currentTheme = in_array($rawTheme, ['system', 'light', 'dark'], true) ? $rawTheme : 'system';
$themeLabels = [
    'system' => __('common.topbar.theme_system_badge'),
    'light'  => __('common.topbar.theme_light_badge'),
    'dark'   => __('common.topbar.theme_dark_badge'),
];
$resolvedLocale = (string) ($activeLocale ?? \App\Core\LocaleContext::current());
$resolvedManifests = is_array($enabledLocaleManifests ?? null) && $enabledLocaleManifests !== []
    ? $enabledLocaleManifests
    : [\App\Core\LocaleContext::manifest($resolvedLocale)];
$activeLocaleManifest = $resolvedManifests[$resolvedLocale] ?? \App\Core\LocaleContext::manifest($resolvedLocale);
$firstDefaultManifest = reset($resolvedManifests) ?: $activeLocaleManifest;
$resolvedRoleDisplay = \App\Enums\UserRole::tryFrom($user->role->value)?->label() ?? $user->roleName;
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <span class="badge badge-neutral text-mono">@<?= e($user->username) ?> (ID #<?= e($user->id) ?>)</span>
        </div>
        <div class="badge-list">
            <?php if ($user->isManagedExternally()): ?>
                <span class="badge badge-primary" title="<?= _e('common.profile.external_account_title') ?>"><?= _e('common.profile.external_account_badge') ?></span>
            <?php else: ?>
                <span class="badge badge-neutral"><?= _e('common.profile.local_account_badge') ?></span>
            <?php endif; ?>

            <span class="badge badge-permission"><?= e($resolvedRoleDisplay) ?></span>

            <?php if ($user->mustChangePassword): ?>
                <span class="badge badge-danger"><?= _e('common.profile.must_change_pw_badge') ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.user_info_legend') ?></legend>

            <div class="grid-two-col">
                <div class="form-group">
                    <label><?= _e('common.profile.full_name') ?></label>
                    <input type="text" class="form-control" value="<?= e($user->fullName()) ?>" disabled>
                </div>
                <div class="form-group">
                    <label><?= _e('common.profile.email') ?></label>
                    <input type="email" class="form-control" value="<?= e($user->email) ?>" disabled>
                </div>
            </div>

            <div class="grid-two-col mt-md">
                <div class="form-group">
                    <label><?= _e('common.profile.department') ?></label>
                    <input type="text" class="form-control" value="<?= e($user->department ?? '–') ?>" disabled>
                </div>
                <div class="form-group">
                    <label><?= _e('common.profile.phone') ?></label>
                    <input type="text" class="form-control" value="<?= e($user->phone ?? '–') ?>" disabled>
                </div>
            </div>

            <div class="grid-two-col mt-md">
                <div class="form-group">
                    <label><?= _e('common.profile.role') ?></label>
                    <input type="text" class="form-control" value="<?= e($resolvedRoleDisplay) ?>" disabled>
                </div>
                <div class="form-group">
                    <label><?= _e('common.profile.created_at') ?></label>
                    <input type="text" class="form-control" value="<?= e(format_datetime($user->createdAt, true)) ?>" disabled>
                </div>
            </div>
            <p class="text-muted text-xs mt-md mb-none">
                <?= _e('common.profile.master_data_hint_prefix') ?> <em><?= _e('common.profile.master_data_hint_path') ?></em> <?= _e('common.profile.master_data_hint_suffix') ?>
            </p>
        </fieldset>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.appearance_legend') ?></legend>

            <div class="profile-section-row">
                <div>
                    <div class="profile-status-line mb-xs">
                        <strong><?= _e('common.profile.active_mode') ?></strong>
                        <span class="badge badge-primary" id="profile-theme-active-badge"><?= e($themeLabels[$currentTheme] ?? $themeLabels['system']) ?></span>
                    </div>
                    <p class="text-muted text-sm mb-none">
                        <?= _e('common.profile.appearance_desc') ?>
                    </p>
                </div>
                <div>
                    <div class="theme-segmented-control theme-segmented-control-lg" role="group" aria-label="<?= _e('common.profile.appearance_select_aria') ?>">
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'system' ? ' is-active' : '' ?>" data-theme-set="system" aria-pressed="<?= $currentTheme === 'system' ? 'true' : 'false' ?>">
                            <?= svg_icon('workstation') ?>
                            <span><?= _e('common.topbar.theme_system') ?></span>
                        </button>
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'light' ? ' is-active' : '' ?>" data-theme-set="light" aria-pressed="<?= $currentTheme === 'light' ? 'true' : 'false' ?>">
                            <?= svg_icon('sun') ?>
                            <span><?= _e('common.topbar.theme_light') ?></span>
                        </button>
                        <button type="button" class="theme-segment-btn<?= $currentTheme === 'dark' ? ' is-active' : '' ?>" data-theme-set="dark" aria-pressed="<?= $currentTheme === 'dark' ? 'true' : 'false' ?>">
                            <?= svg_icon('moon') ?>
                            <span><?= _e('common.topbar.theme_dark') ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </fieldset>

        <?php if (count($resolvedManifests) > 1): ?>
            <fieldset class="profile-fieldset">
                <legend class="profile-legend"><?= _e('common.profile.language_legend') ?></legend>

                <div class="profile-section-row">
                    <div>
                        <div class="profile-status-line mb-xs">
                            <strong><?= _e('common.profile.active_language') ?></strong>
                            <span class="badge badge-primary"><?= e($activeLocaleManifest->nativeName) ?> (<?= e(strtoupper($activeLocaleManifest->code)) ?>)</span>
                        </div>
                        <p class="text-muted text-sm mb-none">
                            <?= _e('common.profile.language_desc') ?>
                        </p>
                    </div>
                    <div>
                        <form method="post" action="/locale" class="profile-locale-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <input type="hidden" name="return_to" value="/profile">
                            <select name="locale" id="profile-locale-select" class="form-control" aria-label="<?= _e('common.topbar.language_aria') ?>">
                                <option value="default"<?= $user->locale === null ? ' selected' : '' ?>>
                                    <?= _e('common.profile.language_follow_default', ['language' => $firstDefaultManifest->nativeName]) ?>
                                </option>
                                <?php foreach ($resolvedManifests as $locManifest): ?>
                                    <option value="<?= e($locManifest->code) ?>"<?= $user->locale === $locManifest->code ? ' selected' : '' ?>>
                                        <?= e($locManifest->nativeName) ?> (<?= e(strtoupper($locManifest->code)) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-secondary">
                                <?= svg_icon('globe') ?> <?= _e('common.profile.language_save_btn') ?>
                            </button>
                        </form>
                    </div>
                </div>
            </fieldset>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('user.self_mfa')): ?>
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.mfa_legend') ?></legend>

            <div class="profile-section-row">
                <div>
                    <div class="profile-status-line mb-xs">
                        <strong><?= _e('common.profile.status_label') ?></strong>
                        <?php if ($user->totpEnabled): ?>
                            <span class="badge badge-success"><?= _e('common.enabled') ?></span>
                        <?php else: ?>
                            <span class="badge badge-neutral"><?= _e('common.disabled') ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted text-sm mb-none">
                        <?= $user->totpEnabled ? _e('common.profile.mfa_enabled_desc') : _e('common.profile.mfa_disabled_desc') ?>
                    </p>
                </div>
                <div>
                    <a href="/profile/mfa" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> <?= $user->totpEnabled ? _e('common.profile.mfa_manage_btn') : _e('common.profile.mfa_setup_btn') ?>
                    </a>
                </div>
            </div>
        </fieldset>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('user.notifications.manage')): ?>
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.notifications_legend') ?></legend>

            <div class="profile-section-row">
                <div>
                    <div class="profile-status-line mb-xs">
                        <strong><?= _e('common.profile.notifications_control') ?></strong>
                        <span class="badge badge-primary"><?= _e('common.profile.notifications_badge') ?></span>
                    </div>
                    <p class="text-muted text-sm mb-none">
                        <?= _e('common.profile.notifications_desc') ?>
                    </p>
                </div>
                <div>
                    <a href="/profile/notifications" class="btn btn-secondary">
                        <?= svg_icon('bell') ?> <?= _e('common.profile.notifications_btn') ?>
                    </a>
                </div>
            </div>
        </fieldset>
        <?php endif; ?>

        <?php if (\App\Core\Session::hasPermission('user.deputies.manage')): ?>
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.deputies_legend') ?></legend>

            <div class="profile-section-row">
                <div>
                    <div class="profile-status-line mb-xs">
                        <strong><?= _e('common.profile.deputies_label') ?></strong>
                        <span class="badge badge-primary"><?= _e('common.profile.deputies_badge') ?></span>
                    </div>
                    <p class="text-muted text-sm mb-none">
                        <?= _e('common.profile.deputies_desc') ?>
                    </p>
                </div>
                <div>
                    <a href="/profile/deputies" class="btn btn-secondary">
                        <?= svg_icon('shield') ?> <?= _e('common.profile.deputies_btn') ?>
                    </a>
                </div>
            </div>
        </fieldset>
        <?php endif; ?>

        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('common.profile.password_legend') ?></legend>

            <?php if ($user->isManagedExternally()): ?>
                <div class="alert alert-info mb-none">
                    <?= svg_icon('lock') ?>
                    <span><?= _e('common.profile.password_external_notice') ?></span>
                </div>
            <?php else: ?>
                <?php if ($user->mustChangePassword): ?>
                    <div class="alert alert-warning mb-md">
                        <strong><?= _e('common.profile.password_warning_prefix') ?></strong> <?= _e('common.profile.password_warning_text') ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="/profile/password" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group mb-md">
                        <label for="current_password"><?= _e('common.profile.current_password') ?></label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password" placeholder="<?= _e('common.profile.current_password_ph') ?>">
                    </div>

                    <div class="grid-two-col mb-md">
                        <div class="form-group">
                            <label for="new_password"><?= _e('common.profile.new_password') ?></label>
                            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password" placeholder="<?= _e('common.profile.new_password_ph') ?>">
                        </div>
                        <div class="form-group">
                            <label for="new_password_confirmation"><?= _e('common.profile.confirm_password') ?></label>
                            <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control" required minlength="8" autocomplete="new-password" placeholder="<?= _e('common.profile.confirm_password_ph') ?>">
                        </div>
                    </div>

                    <div class="flex-end">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= _e('common.profile.update_password_btn') ?>
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </fieldset>
    </div>
</div>
