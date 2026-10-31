<?php
/**
 * @var \App\Models\SoftwareLicense $license
 * @var list<\App\Models\Contract> $contracts
 * @var list<\App\Enums\LicenseModel> $licenseModels
 */
?>
<div class="mb-3 flex-between">
    <a href="/licenses/<?= e($license->id) ?>" class="btn btn-outline btn-sm">&larr; Zurück zum Lizenzpool</a>
</div>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2 class="h4 mb-0">Software-Lizenz bearbeiten: <?= e($license->name) ?></h2>
    </div>
    <div class="card-body">
        <form method="post" action="/licenses/<?= e($license->id) ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="name">Software-Name / Edition *</label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($license->name) ?>">
                </div>
                <div class="form-group">
                    <label for="publisher">Hersteller / Publisher *</label>
                    <input type="text" id="publisher" name="publisher" class="form-control" required value="<?= e($license->publisher) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="license_model">Lizenzmodell *</label>
                    <select id="license_model" name="license_model" class="form-control" required>
                        <?php foreach ($licenseModels as $mod): ?>
                            <option value="<?= e($mod->value) ?>" <?= $license->licenseModel === $mod ? 'selected' : '' ?>>
                                <?= e($mod->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="total_quantity">Gesamtanzahl Lizenzen (Seats / Cores) *</label>
                    <input type="number" id="total_quantity" name="total_quantity" class="form-control" required min="1" value="<?= e($license->totalQuantity) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="contract_id">Zugehöriger Vertrag (optional)</label>
                    <select id="contract_id" name="contract_id" class="form-control">
                        <option value="">-- Kein Vertrag zugeordnet --</option>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= e($c->id) ?>" <?= $license->contractId === $c->id ? 'selected' : '' ?>>
                                <?= e($c->contractNumber) ?> – <?= e($c->title) ?> (<?= e($c->vendorName) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="expiry_date">Gültig bis / Ablaufdatum</label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control" value="<?= $license->expiryDate ? e($license->expiryDate->format('Y-m-d')) : '' ?>">
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="/licenses/<?= e($license->id) ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>

