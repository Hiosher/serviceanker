<?php
/**
 * @var \App\Models\SoftwareLicense $license
 * @var list<\App\Models\Contract> $contracts
 * @var list<\App\Enums\LicenseModel> $licenseModels
 */
?>
<div class="mb-lg flex-between">
    <a href="/licenses/<?= (int) $license->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zum Lizenzpool</a>
</div>

<div class="card form-card-narrow">
    <div class="card-header">
        <h2>Software-Lizenz bearbeiten: <?= e($license->name) ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/licenses/<?= (int) $license->id ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="name">Software-Name / Edition *</label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($license->name) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="publisher">Hersteller *</label>
                    <input type="text" id="publisher" name="publisher" class="form-control" required value="<?= e($license->publisher) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="license_model">Lizenzmodell *</label>
                    <select id="license_model" name="license_model" class="form-control" required>
                        <?php foreach ($licenseModels as $mod): ?>
                            <option value="<?= e($mod->value) ?>" <?= $license->licenseModel === $mod ? 'selected' : '' ?>>
                                <?= e($mod->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="total_quantity">Gesamtanzahl Lizenzen (Sitze / Kerne) *</label>
                    <input type="number" id="total_quantity" name="total_quantity" class="form-control" required min="1" value="<?= (int) $license->totalQuantity ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_id">Zugehöriger Vertrag (optional)</label>
                    <select id="contract_id" name="contract_id" class="form-control">
                        <option value="">– Kein Vertrag zugeordnet –</option>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= (int) $c->id ?>" <?= $license->contractId === $c->id ? 'selected' : '' ?>>
                                <?= e($c->contractNumber) ?> – <?= e($c->title) ?> (<?= e($c->vendorName) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="expiry_date">Gültig bis / Ablaufdatum</label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control" value="<?= $license->expiryDate ? e($license->expiryDate->format('Y-m-d')) : '' ?>">
                </div>
            </div>

            <div class="form-actions-end">
                <a href="/licenses/<?= (int) $license->id ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
