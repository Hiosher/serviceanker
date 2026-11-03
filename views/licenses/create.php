<?php
/**
 * @var list<\App\Models\Contract> $contracts
 * @var list<\App\Enums\LicenseModel> $licenseModels
 */
?>
<div class="mb-3 flex-between">
    <a href="/licenses" class="btn btn-outline btn-sm">&larr; Zurück zum SAM-Cockpit</a>
</div>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2 class="h4 mb-0">Neuen Software-Lizenzpool erfassen</h2>
    </div>
    <div class="card-body">
        <form method="post" action="/licenses" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="name">Software-Name / Edition *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z. B. Microsoft 365 E5, Adobe CC All Apps">
                </div>
                <div class="form-group">
                    <label for="publisher">Hersteller / Publisher *</label>
                    <input type="text" id="publisher" name="publisher" class="form-control" required placeholder="z. B. Microsoft Ireland, Adobe Systems">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="license_model">Lizenzmodell *</label>
                    <select id="license_model" name="license_model" class="form-control" required>
                        <?php foreach ($licenseModels as $mod): ?>
                            <option value="<?= e($mod->value) ?>"><?= e($mod->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="total_quantity">Gesamtanzahl Lizenzen (Seats / Cores) *</label>
                    <input type="number" id="total_quantity" name="total_quantity" class="form-control" required min="1" value="10">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="contract_id">Zugehöriger Vertrag (optional)</label>
                    <select id="contract_id" name="contract_id" class="form-control" data-searchable="true">
                        <option value="">-- Kein Vertrag zugeordnet --</option>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= e($c->id) ?>">
                                <?= e($c->contractNumber) ?> – <?= e($c->title) ?> (<?= e($c->vendorName) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Verknüpft diesen Lizenzpool mit einem Wartungs- oder SaaS-Vertrag.</small>
                </div>
                <div class="form-group">
                    <label for="expiry_date">Gültig bis / Ablaufdatum</label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control">
                    <small class="text-muted">Freilassen bei unbefristeter Lizenz.</small>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="/licenses" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Lizenzpool anlegen</button>
            </div>
        </form>
    </div>
</div>

