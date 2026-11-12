<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var list<\App\Models\OrgPosition> $positions
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 */
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
$ciAttributes = $ci->attributes ?? [];
$templatesJson = json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
$attributesJson = json_encode($ciAttributes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="mb-lg flex-between">
    <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zum Inventarobjekt (CI)</a>
</div>

<div class="card">
    <div class="card-header">
        <h2>Inventarobjekt (CI) bearbeiten: <?= e($ci->name) ?></h2>
        <div class="text-muted text-mono"><?= e($ci->ciNumber) ?></div>
    </div>
    <div class="card-body">
        <form method="post"
              action="/cmdb/<?= (int) $ci->id ?>"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-id-prefix="attr_"
              data-type-templates="<?= e((string) $templatesJson) ?>"
              data-initial-attributes="<?= e((string) $attributesJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="ci_number">CI-Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="asset_tag">Inventarnummer (Asset-Tag)</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>" placeholder="z. B. TAG-2026-00042">
                </div>
                <div class="form-group mb-0">
                    <label for="barcode_data">Barcode</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>" placeholder="z. B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="type">Gerätetyp *</label>
                    <select id="type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type === $t ? 'selected' : '' ?>>
                                <?= e($t->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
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
                <div class="form-group mb-0">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>" placeholder="z. B. 10.0.1.50">
                </div>
                <div class="form-group mb-0">
                    <label for="location">Standort</label>
                    <input type="text" id="location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>" placeholder="z. B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
                    <option value="">– Keine Stelle ausgewählt –</option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>" <?= $ci->businessOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="technical_owner_position_id">Technischer Verantwortlicher (Stelle aus Organisation)</label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
                        <option value="">– Keine Stelle ausgewählt –</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->technicalOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="access_manager_position_id">Berechtigungsmanager (Stelle aus Organisation)</label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
                        <option value="">– Keine Stelle ausgewählt –</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>" <?= $ci->accessManagerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h4>
                <div id="type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="extra-attributes-details" data-cmdb-extra-details="true">
                <summary>Weitere / unstrukturierte Attribute (JSON)</summary>
                <div class="form-group mt-lg mb-0">
                    <small class="text-muted">Attribute, die nicht in der Vorlage definiert sind oder automatisiert importiert wurden.</small>
                    <textarea id="attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="3" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
