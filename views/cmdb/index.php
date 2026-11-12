<?php
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var string $selectedType
 * @var string $selectedStatus
 * @var string $search
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 */
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
$templatesJson = json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <h2>Inventar (CMDB)</h2>
        <div class="action-group">
            <a href="/cmdb" class="btn btn-secondary btn-sm">Inventar (CMDB)</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Abweichungen (Drifts)</a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Prüfregeln (Health)</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm">Attribut-Vorlagen</a>
                <a href="/admin/cmdb/api-keys" class="btn btn-outline btn-sm">API-Schlüssel</a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('ticket.work') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-create-ci">
                    <?= svg_icon('plus') ?> Neues Gerät anlegen
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body">
        <form method="get" action="/cmdb" class="filter-bar">
            <div class="form-group">
                <label for="filter-type">Gerätetyp</label>
                <select id="filter-type" name="type" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Typen</option>
                    <?php foreach ($ciTypes as $t): ?>
                        <option value="<?= e($t->value) ?>" <?= $selectedType === $t->value ? 'selected' : '' ?>>
                            <?= e($t->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="filter-status">Status</label>
                <select id="filter-status" name="status" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">Alle Status</option>
                    <?php foreach ($ciStatuses as $s): ?>
                        <option value="<?= e($s->value) ?>" <?= $selectedStatus === $s->value ? 'selected' : '' ?>>
                            <?= e($s->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="filter-q">Suche</label>
                <input type="text" id="filter-q" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Name, Nummer, IP oder Standort…">
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm">Filtern</button>
                <a href="/cmdb" class="btn btn-outline btn-sm">Zurücksetzen</a>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Nummer</th>
                    <th>Inventarnummer</th>
                    <th>Name</th>
                    <th>Typ</th>
                    <th>Status</th>
                    <th>Fachverantwortlicher</th>
                    <th>Technischer Verantwortlicher</th>
                    <th>Berechtigungsmanager</th>
                    <th>IP-Adresse</th>
                    <th>Standort</th>
                    <th class="text-right">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cis)): ?>
                    <tr>
                        <td colspan="11" class="empty-cell">Keine Geräte oder Systeme gefunden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cis as $ci): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $ci->id ?>" class="fw-bold text-mono">
                                    <?= e($ci->ciNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($ci->assetTag): ?>
                                    <span class="badge badge-neutral text-mono"><?= e($ci->assetTag) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ci->name) ?></td>
                            <td>
                                <span><?= $ci->type->svg() ?></span>
                                <small class="text-muted"><?= e($ci->type->label()) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                    <?= e($ci->status->label()) ?>
                                </span>
                            </td>
                            <td><?= e($ci->getFachverantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getBerechtigungsmanagerLabel()) ?></td>
                            <td><code><?= e($ci->ipAddress ?? '–') ?></code></td>
                            <td><?= e($ci->location ?? '–') ?></td>
                            <td class="text-right cell-nowrap">
                                <div class="action-group">
                                    <a href="/cmdb/<?= (int) $ci->id ?>" class="btn btn-outline btn-xs">Details</a>
                                    <a href="/cmdb/<?= (int) $ci->id ?>/edit" class="btn btn-outline btn-xs" title="Bearbeiten"><?= svg_icon('edit') ?></a>
                                    <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-xs" title="Etikett drucken"><?= svg_icon('tag') ?></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="modal-create-ci" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Neues Gerät / System (CI) anlegen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-create-ci" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post"
              action="/cmdb"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-id-prefix="create_attr_"
              data-compact="true"
              data-type-templates="<?= e((string) $templatesJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="ci_number">CI-Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required placeholder="z. B. CI-SRV-001">
                </div>
                <div class="form-group mb-0">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z. B. prod-db-primary">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="asset_tag">Inventarnummer</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" placeholder="z. B. TAG-2026-00042">
                </div>
                <div class="form-group mb-0">
                    <label for="barcode_data">Barcode</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" placeholder="z. B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="type">Gerätetyp *</label>
                    <select id="type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>"><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="status">Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>"><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" placeholder="z. B. 10.0.1.50">
                </div>
                <div class="form-group mb-0">
                    <label for="location">Standort</label>
                    <input type="text" id="location" name="location" class="form-control" placeholder="z. B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control">
                    <option value="">– Keine Stelle ausgewählt –</option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= (int) $pos->id ?>">
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="technical_owner_position_id">Technischer Verantwortlicher (Stelle)</label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control">
                        <option value="">– Keine Stelle ausgewählt –</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="access_manager_position_id">Berechtigungsmanager (Stelle)</label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control">
                        <option value="">– Keine Stelle ausgewählt –</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= (int) $pos->id ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <div id="create-type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h4>
                <div id="create-type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="create-extra-attributes-details" data-cmdb-extra-details="true">
                <summary>Weitere / unstrukturierte Attribute (JSON)</summary>
                <div class="form-group mt-lg mb-0">
                    <textarea id="attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="2" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-create-ci">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>
</div>
