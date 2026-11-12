<?php
/**
 * @var list<\App\Models\Contract> $contracts
 * @var list<\App\Enums\LicenseModel> $licenseModels
 */
?>
<div class="mb-lg flex-between">
    <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zur Lizenzverwaltung (SAM)</a>
</div>

<div class="card form-card-narrow">
    <div class="card-header">
        <h2>Neuen Software-Lizenzpool erfassen</h2>
    </div>
    <div class="card-body">
        <form method="post" action="/licenses" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="name">Software-Name / Edition *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z. B. Microsoft 365 E5, Adobe Creative Cloud">
                </div>
                <div class="form-group mb-0">
                    <label for="publisher">Hersteller *</label>
                    <input type="text" id="publisher" name="publisher" class="form-control" required placeholder="z. B. Microsoft Ireland, Adobe Systems">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="license_model">Lizenzmodell *</label>
                    <select id="license_model" name="license_model" class="form-control" required>
                        <?php foreach ($licenseModels as $mod): ?>
                            <option value="<?= e($mod->value) ?>"><?= e($mod->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="total_quantity">Gesamtanzahl Lizenzen (Sitze / Kerne) *</label>
                    <input type="number" id="total_quantity" name="total_quantity" class="form-control" required min="1" value="10">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="contract_id">Zugehöriger Vertrag (optional)</label>
                    <select id="contract_id" name="contract_id" class="form-control" data-searchable="true">
                        <option value="">– Kein Vertrag zugeordnet –</option>
                        <?php foreach ($contracts as $c): ?>
                            <option value="<?= (int) $c->id ?>">
                                <?= e($c->contractNumber) ?> – <?= e($c->title) ?> (<?= e($c->vendorName) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Verknüpft diesen Lizenzpool mit einem Wartungs- oder Abonnementvertrag.</small>
                </div>
                <div class="form-group mb-0">
                    <label for="expiry_date">Gültig bis / Ablaufdatum</label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control">
                    <small class="text-muted">Freilassen bei unbefristeter Lizenz.</small>
                </div>
            </div>

            <div class="form-actions-end">
                <a href="/licenses" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Lizenzpool anlegen</button>
            </div>
        </form>
    </div>
</div>
