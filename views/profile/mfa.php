<?php declare(strict_types=1); ?>
<div class="card mb-lg">
    <div class="card-header flex-between flex-end">
        <a href="/profile" class="btn btn-secondary">
            <?= svg_icon('arrow-left') ?> <?= _e('portal.profile_mfa.back_to_profile') ?>
        </a>
    </div>

    <div class="card-body">
        <?php if (!empty($newRecoveryCodes)): ?>
            <div class="alert alert-warning mfa-recovery-alert">
                <h3 class="text-base mfa-recovery-title">
                    <?= svg_icon('shield') ?> <?= _e('portal.profile_mfa.recovery_alert_title') ?>
                </h3>
                <p class="text-sm mb-md">
                    <?= _e('portal.profile_mfa.recovery_alert_body_a') ?> <strong><?= _e('portal.profile_mfa.recovery_alert_body_b') ?></strong><?= _e('portal.profile_mfa.recovery_alert_body_c') ?>
                </p>

                <div class="mfa-recovery-grid">
                    <?php foreach ($newRecoveryCodes as $rCode): ?>
                        <div class="mfa-recovery-code">
                            <?= e($rCode) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isTotpEnabled): ?>
            <div class="mfa-active-banner">
                <div class="flex-row items-center gap-md">
                    <div class="mfa-active-icon">
                        <?= svg_icon('check') ?>
                    </div>
                    <div>
                        <h3 class="text-base mt-none mb-xs text-success"><?= _e('portal.profile_mfa.active_title') ?></h3>
                        <p class="text-sm mb-none">
                            <?= _e('portal.profile_mfa.active_desc') ?>
                            <?php if ($remainingCodesCount > 0): ?>
                                &bull; <?= _e('portal.profile_mfa.remaining_codes', ['count' => $remainingCodesCount]) ?>
                            <?php else: ?>
                                &bull; <strong class="text-danger"><?= _e('portal.profile_mfa.no_codes_left') ?></strong>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div>
                    <form method="post" action="/profile/mfa/recovery-codes" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                        <div class="form-group">
                            <label for="regen_code"><?= _e('portal.profile_mfa.regen_code_label') ?></label>
                            <input type="text" id="regen_code" name="code" class="form-control mfa-totp-input" placeholder="123456" maxlength="10" required autocomplete="one-time-code">
                        </div>
                        <?php if ($user->authSource === 'local'): ?>
                            <div class="form-group">
                                <label for="regen_password"><?= _e('portal.profile_mfa.confirm_password_label') ?></label>
                                <input type="password" id="regen_password" name="password" class="form-control" placeholder="<?= _e('portal.profile_mfa.password_ph') ?>" required autocomplete="current-password">
                            </div>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-secondary" data-confirm="<?= _e('portal.profile_mfa.regen_confirm_msg') ?>" data-confirm-title="<?= _e('portal.profile_mfa.regen_confirm_title') ?>" data-confirm-type="warning" data-confirm-btn="<?= _e('portal.profile_mfa.regen_btn') ?>">
                            <?= svg_icon('refresh') ?> <?= _e('portal.profile_mfa.regen_btn') ?>
                        </button>
                    </form>
                </div>
            </div>

            <?php if (!empty($isMfaEnforced)): ?>
                <div class="alert alert-info mb-none">
                    <?= svg_icon('shield') ?>
                    <span><?= _e('portal.messages.mfa_role_enforced') ?></span>
                </div>
            <?php else: ?>
            <fieldset class="profile-fieldset">
                <legend class="profile-legend profile-legend-danger"><?= _e('portal.profile_mfa.disable_legend') ?></legend>
                <p class="text-muted text-sm mt-none">
                    <?= _e('portal.profile_mfa.disable_desc') ?>
                </p>

                <form method="post" action="/profile/mfa/disable" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="form-group">
                        <label for="disable_code"><?= _e('portal.profile_mfa.disable_code_label') ?></label>
                        <input type="text" id="disable_code" name="code" class="form-control mfa-totp-input" placeholder="123456 / xxxx-xxxx-xxxx-xxxx" maxlength="24" required autocomplete="one-time-code">
                    </div>

                    <?php if ($user->authSource === 'local'): ?>
                        <div class="form-group">
                            <label for="password"><?= _e('portal.profile_mfa.confirm_password_label') ?></label>
                            <input type="password" id="password" name="password" class="form-control" placeholder="<?= _e('portal.profile_mfa.password_ph') ?>" required autocomplete="current-password">
                        </div>
                    <?php endif; ?>

                    <div>
                        <button type="submit" class="btn btn-danger" data-confirm="<?= _e('portal.profile_mfa.disable_confirm_msg') ?>" data-confirm-title="<?= _e('portal.profile_mfa.disable_confirm_title') ?>" data-confirm-btn="<?= _e('portal.profile_mfa.disable_confirm_title') ?>">
                            <?= svg_icon('trash') ?> <?= _e('portal.profile_mfa.disable_btn') ?>
                        </button>
                    </div>
                </form>
            </fieldset>
            <?php endif; ?>

        <?php else: ?>
            <p class="form-hint mb-lg inline-cluster gap-xs">
                <?= svg_icon('shield') ?>
                <span><?= _e('portal.profile_mfa.setup_info') ?></span>
            </p>

            <div class="mfa-setup-grid">
                <div class="mfa-qr-card">
                    <div>
                        <?= $qrSvg ?>
                    </div>
                    <div class="mt-md">
                        <span class="text-muted text-xs text-bold"><?= _e('portal.profile_mfa.secret_label') ?></span>
                        <div class="mfa-secret-code">
                            <?= chunk_split(e($secret ?? ''), 4, ' ') ?>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="mt-none"><?= _e('portal.profile_mfa.finish_setup_title') ?></h3>
                    <p class="text-muted text-sm">
                        <?= _e('portal.profile_mfa.finish_setup_desc') ?>
                    </p>

                    <form method="post" action="/profile/mfa/enable" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                        <div class="form-group">
                            <label for="code"><?= _e('portal.profile_mfa.code_label') ?></label>
                            <input
                                type="text"
                                id="code"
                                name="code"
                                class="form-control mfa-totp-input"
                                placeholder="123456"
                                maxlength="8"
                                inputmode="numeric"
                                required
                                autofocus
                                autocomplete="one-time-code"
                            >
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('check') ?> <?= _e('portal.profile_mfa.enable_btn') ?>
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
