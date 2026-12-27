<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\User> $users
 * @var string $nextNumber
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 */
$currentUserId = (int) \App\Core\Session::get('user_id', 0);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.contracts.form.btn_back_overview') ?></a>
    </div>
</div>

<div class="card form-card-medium">
    <div class="card-body">
        <form method="post" action="/contracts" class="form-stack" data-contract-cost-toggle="true">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="contract_number"><?= _e('cmdb.contracts.form.field_number') ?></label>
                    <input type="text" id="contract_number" name="contract_number" class="form-control" required value="<?= e($nextNumber) ?>">
                    <small class="text-muted"><?= _e('cmdb.contracts.form.field_number_hint') ?></small>
                </div>
                <div class="form-group mb-none">
                    <label for="title"><?= _e('cmdb.contracts.form.field_title') ?></label>
                    <input type="text" id="title" name="title" class="form-control" required placeholder="<?= _e('cmdb.contracts.form.field_title_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="contract_type"><?= _e('cmdb.contracts.form.field_type') ?></label>
                    <select id="contract_type" name="contract_type" class="form-control" required>
                        <?php foreach ($contractTypes as $tp): ?>
                            <option value="<?= e($tp->value) ?>"><?= e($tp->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="vendor_name"><?= _e('cmdb.contracts.form.field_vendor') ?></label>
                    <input type="text" id="vendor_name" name="vendor_name" class="form-control" required placeholder="<?= _e('cmdb.contracts.form.field_vendor_ph') ?>">
                </div>
            </div>

            <div class="contract-cost-toggle-box">
                <input type="hidden" name="has_costs" value="0">
                <label class="contract-cost-toggle-label" for="has_costs">
                    <input type="checkbox" id="has_costs" name="has_costs" value="1" checked data-cost-toggle-input="true">
                    <span><?= _e('cmdb.contracts.form.field_has_costs') ?></span>
                </label>
                <small class="text-muted"><?= _e('cmdb.contracts.form.field_has_costs_hint') ?></small>
            </div>

            <div class="grid-two-col" data-contract-cost-fields="true">
                <div class="form-group mb-none">
                    <label for="cost_amount"><?= _e('cmdb.contracts.form.field_cost_amount') ?></label>
                    <input type="number" step="0.01" id="cost_amount" name="cost_amount" class="form-control" placeholder="<?= _e('cmdb.contracts.form.field_cost_amount_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="cost_interval"><?= _e('cmdb.contracts.form.field_cost_interval') ?></label>
                    <select id="cost_interval" name="cost_interval" class="form-control">
                        <option value="yearly"><?= _e('cmdb.contracts.form.interval_yearly') ?></option>
                        <option value="monthly"><?= _e('cmdb.contracts.form.interval_monthly') ?></option>
                        <option value="one_time"><?= _e('cmdb.contracts.form.interval_one_time') ?></option>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="cost_center"><?= _e('cmdb.contracts.form.field_cost_center') ?></label>
                    <input type="text" id="cost_center" name="cost_center" class="form-control" placeholder="<?= _e('cmdb.contracts.form.field_cost_center_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="responsible_user_id"><?= _e('cmdb.contracts.form.field_responsible') ?></label>
                    <select id="responsible_user_id" name="responsible_user_id" class="form-control" data-searchable="true" required>
                        <option value=""><?= _e('cmdb.contracts.form.field_responsible_none') ?></option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u->id ?>" <?= $u->id === $currentUserId ? 'selected' : '' ?>>
                                <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="start_date"><?= _e('cmdb.contracts.form.field_start_date') ?></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="end_date"><?= _e('cmdb.contracts.form.field_end_date') ?></label>
                    <input type="date" id="end_date" name="end_date" class="form-control">
                    <small class="text-muted"><?= _e('cmdb.contracts.form.field_end_date_hint') ?></small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="cancellation_period_days"><?= _e('cmdb.contracts.form.field_cancel_days') ?></label>
                    <input type="number" id="cancellation_period_days" name="cancellation_period_days" class="form-control" required value="90">
                    <small class="text-muted"><?= _e('cmdb.contracts.form.field_cancel_days_hint') ?></small>
                </div>
                <div class="form-group mb-none">
                    <label for="auto_renewal_months"><?= _e('cmdb.contracts.form.field_auto_renewal') ?></label>
                    <input type="number" id="auto_renewal_months" name="auto_renewal_months" class="form-control" value="12">
                    <small class="text-muted"><?= _e('cmdb.contracts.form.field_auto_renewal_hint') ?></small>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="status"><?= _e('cmdb.contracts.form.field_status') ?></label>
                <select id="status" name="status" class="form-control" required>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="notes"><?= _e('cmdb.contracts.form.field_notes') ?></label>
                <textarea id="notes" name="notes" rows="3" class="form-control" placeholder="<?= _e('cmdb.contracts.form.field_notes_ph') ?>"></textarea>
            </div>

            <div class="form-actions-end">
                <a href="/contracts" class="btn btn-outline"><?= _e('cmdb.common.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.contracts.form.btn_submit_create') ?></button>
            </div>
        </form>
    </div>
</div>
