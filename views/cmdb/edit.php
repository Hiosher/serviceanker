<?php
/**
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var list<\App\Models\OrgPosition> $positions
 */
?>
<div class="mb-3 flex-between">
    <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm">&larr; Zurück zum CI</a>
</div>

<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2>Configuration Item bearbeiten: <?= e($ci->name) ?></h2>
        <div class="text-muted font-monospace"><?= e($ci->ciNumber) ?></div>
    </div>
    <div class="card-body">
        <form method="post" action="/cmdb/<?= e($ci->id) ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ci_number">CI-Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="asset_tag">Inventarnummer (Asset Tag)</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>" placeholder="z.B. TAG-2026-00042">
                </div>
                <div class="form-group">
                    <label for="barcode_data">Barcode</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>" placeholder="z.B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="type">Gerätetyp *</label>
                    <select id="type" name="type" class="form-control" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type === $t ? 'selected' : '' ?>>
                                <?= e($t->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>>
                                <?= e($s->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>" placeholder="z.B. 10.0.1.50">
                </div>
                <div class="form-group">
                    <label for="location">Standort</label>
                    <input type="text" id="location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>" placeholder="z.B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group">
                <label for="business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control">
                    <option value="">-- Keine Stelle ausgewählt --</option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= e($pos->id) ?>" <?= $ci->businessOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="technical_owner_position_id">Technischer Verantwortlicher (Stelle aus Organisation)</label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>" <?= $ci->technicalOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="access_manager_position_id">Berechtigungsmanager (Stelle aus Organisation)</label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>" <?= $ci->accessManagerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="attributes">Zusatzangaben (JSON)</label>
                <textarea id="attributes" name="attributes" class="form-control" rows="4"><?= !empty($ci->attributes) ? e(json_encode($ci->attributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) : '' ?></textarea>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
