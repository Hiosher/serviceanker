<?php
declare(strict_types=1);
/**
 * @var \App\Models\Contract $contract
 * @var list<\App\Models\User> $users
 * @var list<\App\Enums\ContractStatus> $contractStatuses
 * @var list<\App\Enums\ContractType> $contractTypes
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.contracts.form.btn_back_contract') ?></a>
    </div>
</div>

<div class="card form-card-medium">
    <div class="card-body">
        <form method="post" action="/contracts/<?= (int) $contract->id ?>" class="form-stack" data-contract-cost-toggle="true">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="contract_number"><?= _e('cmdb.contracts.form.field_number') ?></label>
                    <input type="text" id="contract_number" name="contract_number" class="form-control" required value="<?= e($contract->contractNumber) ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="title"><?= _e('cmdb.contracts.form.field_title') ?></label>
                    <input type="text" id="title" name="title" class="form-control" required value="<?= e($contract->title) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="contract_type"><?= _e('cmdb.contracts.form.field_type') ?></label>
                    <select id="contract_type" name="contract_type" class="form-control" required>
                        <?php foreach ($contractTypes as $tp): ?>
                            <option value="<?= e($tp->value) ?>" <?= $contract->contractType === $tp ? 'selected' : '' ?>>
                                <?= e($tp->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="vendor_name"><?= _e('cmdb.contracts.form.field_vendor') ?></label>
                    <input type="text" id="vendor_name" name="vendor_name" class="form-control" required value="<?= e($contract->vendorName) ?>">
                </div>
            </div>

            <div class="contract-cost-toggle-box">
                <input type="hidden" name="has_costs" value="0">
                <label class="contract-cost-toggle-label" for="has_costs">
                    <input type="checkbox" id="has_costs" name="has_costs" value="1" <?= $contract->hasCosts ? 'checked' : '' ?> data-cost-toggle-input="true">
                    <span><?= _e('cmdb.contracts.form.field_has_costs') ?></span>
                </label>
                <small class="text-muted"><?= _e('cmdb.contracts.form.field_has_costs_hint') ?></small>
            </div>

            <div class="grid-two-col" data-contract-cost-fields="true" <?= !$contract->hasCosts ? 'hidden' : '' ?>>
                <div class="form-group mb-none">
                    <label for="cost_amount"><?= _e('cmdb.contracts.form.field_cost_amount') ?></label>
                    <input type="number" step="0.01" id="cost_amount" name="cost_amount" class="form-control" value="<?= $contract->costAmount !== null ? e((string) $contract->costAmount) : '' ?>" <?= !$contract->hasCosts ? 'disabled' : '' ?>>
                </div>
                <div class="form-group mb-none">
                    <label for="cost_interval"><?= _e('cmdb.contracts.form.field_cost_interval') ?></label>
                    <select id="cost_interval" name="cost_interval" class="form-control" <?= !$contract->hasCosts ? 'disabled' : '' ?>>
                        <option value="yearly" <?= $contract->costInterval === 'yearly' ? 'selected' : '' ?>><?= _e('cmdb.contracts.form.interval_yearly') ?></option>
                        <option value="monthly" <?= $contract->costInterval === 'monthly' ? 'selected' : '' ?>><?= _e('cmdb.contracts.form.interval_monthly') ?></option>
                        <option value="one_time" <?= $contract->costInterval === 'one_time' ? 'selected' : '' ?>><?= _e('cmdb.contracts.form.interval_one_time') ?></option>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="cost_center"><?= _e('cmdb.contracts.form.field_cost_center') ?></label>
                    <input type="text" id="cost_center" name="cost_center" class="form-control" value="<?= e($contract->costCenter ?? '') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="responsible_user_id"><?= _e('cmdb.contracts.form.field_responsible') ?></label>
                    <select id="responsible_user_id" name="responsible_user_id" class="form-control" data-searchable="true" required>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u->id ?>" <?= $contract->responsibleUserId === $u->id ? 'selected' : '' ?>>
                                <?= e($u->fullName()) ?> (<?= e($u->email) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="start_date"><?= _e('cmdb.contracts.form.field_start_date') ?></label>
                    <input type="date" id="start_date" name="start_date" class="form-control" required value="<?= e($contract->startDate->format('Y-m-d')) ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="end_date"><?= _e('cmdb.contracts.form.field_end_date') ?></label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="<?= $contract->endDate ? e($contract->endDate->format('Y-m-d')) : '' ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="cancellation_period_days"><?= _e('cmdb.contracts.form.field_cancel_days') ?></label>
                    <input type="number" id="cancellation_period_days" name="cancellation_period_days" class="form-control" required value="<?= (int) $contract->cancellationPeriodDays ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="auto_renewal_months"><?= _e('cmdb.contracts.form.field_auto_renewal') ?></label>
                    <input type="number" id="auto_renewal_months" name="auto_renewal_months" class="form-control" value="<?= (int) $contract->autoRenewalMonths ?>">
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="status"><?= _e('cmdb.contracts.form.field_status') ?></label>
                <select id="status" name="status" class="form-control" required>
                    <?php foreach ($contractStatuses as $st): ?>
                        <option value="<?= e($st->value) ?>" <?= $contract->status === $st ? 'selected' : '' ?>>
                            <?= e($st->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-none">
                <label for="notes"><?= _e('cmdb.contracts.form.field_notes') ?></label>
                <textarea id="notes" name="notes" rows="3" class="form-control"><?= e($contract->notes ?? '') ?></textarea>
            </div>

            <div class="form-actions-end">
                <a href="/contracts/<?= (int) $contract->id ?>" class="btn btn-outline"><?= _e('cmdb.common.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.common.btn_save_changes') ?></button>
            </div>
        </form>
    </div>
</div>
