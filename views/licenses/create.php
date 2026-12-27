<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\Contract> $contracts
 * @var list<\App\Enums\LicenseModel> $licenseModels
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.licenses.form.btn_back_sam') ?></a>
    </div>
</div>

<div class="card form-card-narrow">
    <div class="card-body">
        <form method="post" action="/licenses" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="name"><?= _e('cmdb.licenses.form.field_name') ?></label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="<?= _e('cmdb.licenses.form.field_name_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="publisher"><?= _e('cmdb.licenses.form.field_publisher') ?></label>
                    <input type="text" id="publisher" name="publisher" class="form-control" required placeholder="<?= _e('cmdb.licenses.form.field_publisher_ph') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="license_model"><?= _e('cmdb.licenses.form.field_model') ?></label>
                    <select id="license_model" name="license_model" class="form-control" required>
                        <?php foreach ($licenseModels as $mod): ?>
                            <option value="<?= e($mod->value) ?>"><?= e($mod->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="total_quantity"><?= _e('cmdb.licenses.form.field_total_quantity') ?></label>
                    <input type="number" id="total_quantity" name="total_quantity" class="form-control" required min="1" value="10">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="contract_id"><?= _e('cmdb.licenses.form.field_contract') ?></label>
                    <select id="contract_id" name="contract_id" class="form-control" data-searchable="true">
                        <option value=""><?= _e('cmdb.licenses.form.field_contract_none') ?></option>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= (int) $c->id ?>">
                                <?= e($c->contractNumber) ?> – <?= e($c->title) ?> (<?= e($c->vendorName) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted"><?= _e('cmdb.licenses.form.field_contract_hint') ?></small>
                </div>
                <div class="form-group mb-none">
                    <label for="expiry_date"><?= _e('cmdb.licenses.form.field_expiry_date') ?></label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control">
                    <small class="text-muted"><?= _e('cmdb.licenses.form.field_expiry_date_hint') ?></small>
                </div>
            </div>

            <div class="form-actions-end">
                <a href="/licenses" class="btn btn-outline"><?= _e('cmdb.common.btn_cancel') ?></a>
                <button type="submit" class="btn btn-primary"><?= _e('cmdb.licenses.form.btn_submit_create') ?></button>
            </div>
        </form>
    </div>
</div>
