<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var int $currentUserId
 * @var int|null $selectedCiId
 */
$allPositions = $allPositions ?? [];
$selectedCiId = (int) ($selectedCiId ?? 0);
$entitlementsJson = json_encode(array_values(array_map(static function (\App\Models\IrmEntitlement $ent): array {
    return [
        'id'          => $ent->id,
        'ci_id'       => $ent->ciId,
        'name'        => $ent->name,
        'identifier'  => $ent->identifier,
        'risk'        => $ent->riskLevel->label(),
        'description' => $ent->description ?? '',
    ];
}, $allEntitlements ?? [])), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="card">
    <div class="card-body">
        <form method="POST" action="/irm/request" class="form-stack" data-irm-request-form="true" data-entitlements="<?= e((string) $entitlementsJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="ci_id"><?= _e('irm.request.step_ci') ?></label>
                <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required <?= empty($cis) ? 'disabled' : '' ?>>
                    <option value=""><?= _e('irm.request.select_ci') ?></option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($cis)): ?>
                    <small class="text-muted d-block"><?= _e('irm.request.no_cis_available') ?></small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="entitlement_id"><?= _e('irm.request.step_entitlement') ?></label>
                <?php
                $initialMatching = $selectedCiId > 0
                    ? array_values(array_filter($allEntitlements ?? [], static fn($e) => $e->ciId === $selectedCiId))
                    : [];
                ?>
                <select id="entitlement_id" name="entitlement_id" class="form-control" data-searchable="true" required <?= $selectedCiId > 0 && !empty($initialMatching) ? '' : 'disabled' ?>>
                    <?php if ($selectedCiId > 0): ?>
                        <?php if (empty($initialMatching)): ?>
                            <option value=""><?= _e('irm.request.entitlement_select_empty') ?></option>
                        <?php else: ?>
                            <option value=""><?= _e('irm.request.entitlement_select_available', ['count' => count($initialMatching)]) ?></option>
                            <?php foreach ($initialMatching as $ent): ?>
                                <option value="<?= (int) $ent->id ?>" title="<?= e($ent->description ?? '') ?>">
                                    <?= _e('irm.request.entitlement_option', [
                                        'name'       => $ent->name,
                                        'identifier' => $ent->identifier,
                                        'risk'       => $ent->riskLevel->label(),
                                    ]) ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <option value=""><?= _e('irm.request.entitlement_select_first_ci') ?></option>
                    <?php endif; ?>
                </select>
                <small id="entitlement_hint" class="text-muted <?= $selectedCiId > 0 && empty($initialMatching) ? 'd-block' : 'd-none' ?>">
                    <?= $selectedCiId > 0 && empty($initialMatching) ? _e('irm.request.entitlement_empty_hint') : '' ?>
                </small>
                <div id="entitlement_detail_box" class="irm-entitlement-detail-box d-none">
                    <span id="entitlement_detail_desc"></span>
                </div>
            </div>

            <div class="form-group">
                <label><?= _e('irm.request.step_recipient') ?></label>
                <div class="radio-inline-group">
                    <label class="radio-inline-label">
                        <input type="radio" name="recipient_type" value="position" id="recipient_type_position" checked>
                        <span><?= _e('irm.request.recipient_position') ?></span>
                    </label>
                    <label class="radio-inline-label">
                        <input type="radio" name="recipient_type" value="user" id="recipient_type_user">
                        <span><?= _e('irm.request.recipient_user') ?></span>
                    </label>
                </div>

                <div id="position_recipient_wrapper">
                    <select id="target_position_id" name="target_position_id" class="form-control" data-searchable="true" required>
                        <option value=""><?= _e('irm.request.select_position') ?></option>
                        <?php foreach ($allPositions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>">
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' [' . e($pos->department) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="user_recipient_wrapper" class="d-none">
                    <div class="alert alert-warning irm-special-rights-alert">
                        <?= svg_icon('warning', ['class' => 'irm-alert-icon']) ?>
                        <div>
                            <strong><?= _e('irm.request.special_rights_notice_title') ?></strong>
                            <?= _e('irm.request.special_rights_notice_body') ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="target_user_id"><?= _e('irm.request.field_target_user') ?></label>
                        <select id="target_user_id" name="target_user_id" class="form-control" data-searchable="true">
                            <option value="<?= (int) $currentUserId ?>"><?= _e('irm.request.target_user_self') ?></option>
                            <?php foreach ($allUsers as $u): ?>
                                <?php if ($u->id !== $currentUserId): ?>
                                    <option value="<?= (int) $u->id ?>"><?= _e('irm.request.target_user_other', ['name' => $u->fullName(), 'username' => $u->username]) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group mb-0">
                        <label for="exception_justification"><?= _e('irm.request.field_exception_justification') ?></label>
                        <textarea id="exception_justification" name="exception_justification" class="form-control" rows="3" placeholder="<?= _e('irm.request.field_exception_ph') ?>"></textarea>
                    </div>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="validity_type"><?= _e('irm.request.step_validity') ?></label>
                    <select id="validity_type" name="validity_type" class="form-control">
                        <option value="permanent"><?= _e('irm.request.validity_permanent') ?></option>
                        <option value="temporary"><?= _e('irm.request.validity_temporary') ?></option>
                    </select>
                </div>
                <div class="form-group mb-0 d-none" id="valid_until_container">
                    <label for="valid_until"><?= _e('irm.request.field_valid_until') ?></label>
                    <input type="date" id="valid_until" name="valid_until" class="form-control" min="<?= e(date('Y-m-d')) ?>">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="justification"><?= _e('irm.request.step_justification') ?></label>
                <textarea id="justification" name="justification" class="form-control" rows="4" placeholder="<?= _e('irm.request.field_justification_ph') ?>" required></textarea>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary" <?= empty($cis) ? 'disabled' : '' ?>><?= _e('irm.request.btn_submit') ?></button>
            </div>
        </form>
    </div>
</div>
