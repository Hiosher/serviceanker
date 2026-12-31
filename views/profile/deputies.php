<?php
declare(strict_types=1);
/**
 * @var \App\Models\User $user
 * @var list<\App\Models\UserDeputy> $myDeputies
 * @var list<\App\Models\UserDeputy> $representedByMe
 * @var list<\App\Models\User> $assignableUsers
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between flex-end">
        <a href="/profile" class="btn btn-secondary">
            <?= svg_icon('arrow-left') ?> <?= _e('portal.profile_deputies.back_to_profile') ?>
        </a>
    </div>

    <div class="card-body">
        <div class="deputy-info-box">
            <div class="text-primary">
                <?= svg_icon('shield') ?>
            </div>
            <div class="text-sm text-muted">
                <strong><?= _e('portal.profile_deputies.info_prefix') ?></strong> <?= _e('portal.profile_deputies.info_text') ?>
            </div>
        </div>

        <!-- 1. Meine Stellvertreter -->
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('portal.profile_deputies.my_deputies_legend') ?></legend>

            <?php if (empty($myDeputies)): ?>
                <p class="text-muted text-sm">
                    <?= _e('portal.profile_deputies.empty_my_deputies') ?>
                </p>
            <?php else: ?>
                <div class="table-fs-subpanel mb-md" data-table-fullscreen-card="true" data-fs-key="profile_my_deputies" data-fs-title="<?= _e('portal.profile_deputies.my_deputies_legend') ?>">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('portal.profile_deputies.col_deputy') ?></th>
                                <th><?= _e('portal.profile_deputies.col_email') ?></th>
                                <th><?= _e('portal.profile_deputies.col_validity') ?></th>
                                <th class="text-center"><?= _e('portal.profile_deputies.col_status') ?></th>
                                <th class="text-center"><?= _e('portal.profile_deputies.col_actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myDeputies as $deputy): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($deputy->deputyName ?? __('portal.profile_deputies.user_fallback', ['id' => $deputy->deputyUserId])) ?></strong>
                                    </td>
                                    <td class="text-muted">
                                        <?= e($deputy->deputyEmail ?? '–') ?>
                                    </td>
                                    <td class="text-mono text-xs">
                                        <?php if ($deputy->validFrom || $deputy->validUntil): ?>
                                            <?= e($deputy->validFrom ? format_date(new \DateTimeImmutable($deputy->validFrom)) : __('portal.profile_deputies.from_immediately')) ?>
                                            &ndash;
                                            <?= e($deputy->validUntil ? format_date(new \DateTimeImmutable($deputy->validUntil)) : __('portal.profile_deputies.until_unlimited')) ?>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('portal.profile_deputies.permanent_unlimited') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($deputy->isCurrentlyValid()): ?>
                                            <span class="badge badge-success"><?= _e('portal.profile_deputies.status_active_valid') ?></span>
                                        <?php elseif (!$deputy->isActive): ?>
                                            <span class="badge badge-neutral"><?= _e('portal.profile_deputies.status_disabled') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-warning"><?= _e('portal.profile_deputies.status_outside_range') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center whitespace-nowrap">
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/toggle" class="is-inline">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline" title="<?= $deputy->isActive ? _e('portal.profile_deputies.btn_deactivate_title') : _e('portal.profile_deputies.btn_activate') ?>">
                                                <?= $deputy->isActive ? _e('portal.profile_deputies.btn_pause') : _e('portal.profile_deputies.btn_activate') ?>
                                            </button>
                                        </form>
                                        <form method="post" action="/profile/deputies/<?= e($deputy->id) ?>/delete" class="is-inline" data-confirm="<?= _e('portal.profile_deputies.delete_confirm_msg') ?>" data-confirm-title="<?= _e('portal.profile_deputies.delete_confirm_title') ?>">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="<?= _e('common.delete') ?>">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($myDeputies);
                $tableFooterKey = 'profile_my_deputies';
                require __DIR__ . '/../partials/table_footer.php';
                ?>
                </div>
            <?php endif; ?>

            <!-- Formular: Neuen Stellvertreter hinzufügen -->
            <div class="deputy-add-box">
                <h3 class="text-sm text-bold mt-none mb-md"><?= _e('portal.profile_deputies.add_heading') ?></h3>
                <form method="post" action="/profile/deputies" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                    <div class="deputy-form-grid">
                        <div class="form-group mb-none">
                            <label for="deputy_user_id"><?= _e('portal.profile_deputies.colleague_label') ?></label>
                            <select id="deputy_user_id" name="deputy_user_id" class="form-control form-control-sm" required>
                                <option value=""><?= _e('portal.profile_deputies.select_user_option') ?></option>
                                <?php foreach ($assignableUsers as $u): ?>
                                    <option value="<?= e($u->id) ?>">
                                        <?= e($u->fullName()) ?> (<?= e($u->role->label()) ?><?= $u->department ? ' · ' . e($u->department) : '' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="valid_from"><?= _e('portal.profile_deputies.valid_from_label') ?></label>
                            <input type="date" id="valid_from" name="valid_from" class="form-control form-control-sm">
                        </div>

                        <div class="form-group mb-none">
                            <label for="valid_until"><?= _e('portal.profile_deputies.valid_until_label') ?></label>
                            <input type="date" id="valid_until" name="valid_until" class="form-control form-control-sm">
                        </div>
                    </div>

                    <div class="flex-end mt-md">
                        <button type="submit" class="btn btn-sm btn-primary">
                            <?= svg_icon('plus') ?> <?= _e('portal.profile_deputies.add_btn') ?>
                        </button>
                    </div>
                </form>
            </div>
        </fieldset>

        <!-- 2. Für wen bin ich als Stellvertreter hinterlegt? -->
        <fieldset class="profile-fieldset">
            <legend class="profile-legend"><?= _e('portal.profile_deputies.represented_legend') ?></legend>

            <?php if (empty($representedByMe)): ?>
                <p class="text-muted text-sm mb-none">
                    <?= _e('portal.profile_deputies.empty_represented') ?>
                </p>
            <?php else: ?>
                <div class="table-fs-subpanel" data-table-fullscreen-card="true" data-fs-key="profile_represented_deputies" data-fs-title="<?= _e('portal.profile_deputies.represented_legend') ?>">
                <div class="table-responsive">
                    <table class="table table-hover mb-none">
                        <thead>
                            <tr>
                                <th><?= _e('portal.profile_deputies.col_represented') ?></th>
                                <th><?= _e('portal.profile_deputies.col_email') ?></th>
                                <th><?= _e('portal.profile_deputies.col_validity') ?></th>
                                <th class="text-center"><?= _e('portal.profile_deputies.col_status') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($representedByMe as $rep): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($rep->userName ?? __('portal.profile_deputies.user_fallback', ['id' => $rep->userId])) ?></strong>
                                    </td>
                                    <td class="text-muted">
                                        <?= e($rep->userEmail ?? '–') ?>
                                    </td>
                                    <td class="text-mono text-xs">
                                        <?php if ($rep->validFrom || $rep->validUntil): ?>
                                            <?= e($rep->validFrom ? format_date(new \DateTimeImmutable($rep->validFrom)) : __('portal.profile_deputies.from_immediately')) ?>
                                            &ndash;
                                            <?= e($rep->validUntil ? format_date(new \DateTimeImmutable($rep->validUntil)) : __('portal.profile_deputies.until_unlimited')) ?>
                                        <?php else: ?>
                                            <span class="text-muted"><?= _e('portal.profile_deputies.permanent_unlimited') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($rep->isCurrentlyValid()): ?>
                                            <span class="badge badge-success"><?= _e('portal.profile_deputies.status_authorized') ?></span>
                                        <?php elseif (!$rep->isActive): ?>
                                            <span class="badge badge-neutral"><?= _e('portal.profile_deputies.status_disabled') ?></span>
                                        <?php else: ?>
                                            <span class="badge badge-warning"><?= _e('portal.profile_deputies.status_outside_range') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $tableFooterTotal = count($representedByMe);
                $tableFooterKey = 'profile_represented_deputies';
                require __DIR__ . '/../partials/table_footer.php';
                ?>
                </div>
            <?php endif; ?>
        </fieldset>
    </div>
</div>
