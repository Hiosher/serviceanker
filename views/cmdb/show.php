<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Models\CiRelationship> $relationships
 * @var list<\App\Models\ConfigurationItem> $allCis
 * @var list<\App\Enums\CiRelationType> $relationTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 * @var bool|null $isContractModuleActive
 * @var list<\App\Models\Contract>|null $linkedContracts
 * @var list<\App\Models\LicenseAssignment>|null $assignedLicenses
 * @var \App\Models\AssetDisposal|null $disposal
 */
$isContractModuleActive = $isContractModuleActive ?? false;
$linkedContracts = $linkedContracts ?? [];
$assignedLicenses = $assignedLicenses ?? [];
$disposal = $disposal ?? null;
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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/cmdb" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> Zurück zum Inventar</a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/cmdb/<?= (int) $ci->id ?>/topology" class="btn btn-secondary btn-sm">
            Topologie &amp; Wirkungsbereich
        </a>
        <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">
            Abweichungen (Drifts)
        </a>
        <?php if ($disposal === null && $ci->status !== \App\Enums\CiStatus::DECOMMISSIONED && \App\Core\Session::hasPermission('asset.dispose')): ?>
            <button type="button" class="btn btn-outline text-danger btn-sm" data-modal-open="modal-dispose-asset">
                <?= svg_icon('trash') ?> DIN 66399 Ausmusterung
            </button>
        <?php endif; ?>
        <a href="/cmdb/scan/<?= e($ci->assetTag ?: $ci->ciNumber) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('smartphone') ?> Mobile Ansicht
        </a>
        <?php if (!empty($ci->externalUrl)): ?>
            <a href="<?= safe_href($ci->externalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                <?= svg_icon('link') ?> Im Quellsystem öffnen
            </a>
        <?php endif; ?>
        <a href="/cmdb/<?= (int) $ci->id ?>/label" class="btn btn-outline btn-sm">
            <?= svg_icon('tag') ?> Etikett drucken
        </a>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-edit-ci">
            <?= svg_icon('edit') ?> Bearbeiten
        </button>
    </div>
</div>

<?php if ($disposal !== null): ?>
    <div class="card cmdb-disposal-card mb-lg">
        <div class="card-body">
            <div class="action-group mb-lg">
                <span class="badge badge-neutral"><?= svg_icon('shield') ?> DIN 66399 Entsorgungsnachweis</span>
                <strong class="text-danger">Gerät ordnungsgemäß vernichtet &amp; außer Betrieb gesetzt</strong>
            </div>
            <dl class="meta-list">
                <dt>Entsorgungsfachbetrieb:</dt>
                <dd class="fw-bold"><?= e($disposal->disposalCompany) ?></dd>

                <dt>Zertifikatsnummer:</dt>
                <dd class="text-mono"><?= e($disposal->certificateNumber) ?></dd>

                <dt>Sicherheitsstufe:</dt>
                <dd><span class="badge badge-neutral"><?= e($disposal->securityLevel) ?></span> (DIN 66399)</dd>

                <dt>Entsorgungsdatum:</dt>
                <dd><?= e(\App\Core\View::formatLocal($disposal->disposalDate, 'd.m.Y')) ?></dd>

                <dt>Erfasst durch:</dt>
                <dd><?= e($disposal->disposedByName ?? ('Benutzer #' . (int) $disposal->disposedByUserId)) ?></dd>
            </dl>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-lg">
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <div class="text-muted text-mono"><?= e($ci->ciNumber) ?></div>
                <?php if (!empty($ci->externalSource)): ?>
                    <div class="action-group">
                        <span class="badge badge-info">
                            Föderiert: <?= e(strtoupper($ci->externalSource)) ?> (ID: <?= e((string) $ci->externalId) ?>)
                        </span>
                        <span class="badge badge-neutral">
                            Abgleich: <?= e($ci->syncStatus ?? 'synchronisiert') ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <span class="badge <?= e($ci->status->badgeClass()) ?>">
                <?= e($ci->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="meta-list">
                <dt>Gerätetyp:</dt>
                <dd><?= e($ci->type->label()) ?></dd>

                <dt>Inventarnummer:</dt>
                <dd class="text-mono fw-bold"><?= e($ci->assetTag ?? '–') ?></dd>

                <dt>Barcode:</dt>
                <dd class="text-mono"><?= e($ci->barcodeData ?? '–') ?></dd>

                <dt>IP-Adresse:</dt>
                <dd><code><?= e($ci->ipAddress ?? '–') ?></code></dd>

                <dt>Standort:</dt>
                <dd><?= e($ci->location ?? '–') ?></dd>

                <dt>Fachverantwortlicher:</dt>
                <dd><?= e($ci->getFachverantwortlicherLabel()) ?></dd>

                <dt>Technischer Verantwortlicher:</dt>
                <dd><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></dd>

                <dt>Berechtigungsmanager:</dt>
                <dd><?= e($ci->getBerechtigungsmanagerLabel()) ?></dd>

                <dt>Quelle:</dt>
                <dd><?= e($ci->discoverySource ?? 'Manuell') ?></dd>

                <dt>Letzter Abgleich:</dt>
                <dd><?= $ci->lastDiscoverySyncAt ? e(\App\Core\View::formatLocal($ci->lastDiscoverySyncAt, 'd.m.Y H:i')) : '–' ?></dd>

                <dt>Erfasst:</dt>
                <dd><?= e(\App\Core\View::formatLocal($ci->createdAt, 'd.m.Y H:i')) ?></dd>

                <dt>Geändert:</dt>
                <dd><?= e(\App\Core\View::formatLocal($ci->updatedAt, 'd.m.Y H:i')) ?></dd>
            </dl>

            <?php if (!empty($ci->attributes)): ?>
                <hr class="section-divider">
                <div class="flex-between mb-lg">
                    <h4 class="mt-0 mb-0">Zusatzangaben (<?= e($ci->type->label()) ?>)</h4>
                    <button type="button" class="btn btn-link btn-sm p-0" data-modal-open="modal-edit-ci">Bearbeiten</button>
                </div>
                <?php
                $currentTemplate = $typeTemplates[$ci->type->value] ?? null;
                $templateFields = $currentTemplate?->fields ?? [];
                $templateKeys = [];
                ?>
                <dl class="meta-list">
                    <?php foreach ($templateFields as $field): ?>
                        <?php
                        $templateKeys[$field->key] = true;
                        if (!array_key_exists($field->key, $ci->attributes)) {
                            continue;
                        }
                        $val = $ci->attributes[$field->key];
                        ?>
                        <dt><?= e($field->label) ?>:</dt>
                        <dd>
                            <?php if ($field->type === \App\Enums\CustomFieldType::CHECKBOX): ?>
                                <span class="badge <?= !empty($val) ? 'badge-primary' : 'badge-neutral' ?>">
                                    <?= !empty($val) ? 'Ja' : 'Nein' ?>
                                </span>
                            <?php elseif ($field->type === \App\Enums\CustomFieldType::DATE && is_string($val) && $val !== ''): ?>
                                <?= e(\App\Core\View::formatLocal(new DateTimeImmutable($val), 'd.m.Y')) ?>
                            <?php else: ?>
                                <strong><?= e(is_scalar($val) ? (string) $val : (string) json_encode($val, JSON_UNESCAPED_UNICODE)) ?></strong>
                            <?php endif; ?>
                        </dd>
                    <?php endforeach; ?>
                </dl>

                <?php
                $extraAttributes = [];
                foreach ($ci->attributes as $k => $v) {
                    if (!isset($templateKeys[$k])) {
                        $extraAttributes[$k] = $v;
                    }
                }
                ?>
                <?php if (!empty($extraAttributes)): ?>
                    <details class="cmdb-extra-details">
                        <summary>Weitere Zusatzdaten (<?= (int) count($extraAttributes) ?>)</summary>
                        <pre class="cmdb-json-pre"><code><?= e((string) json_encode($extraAttributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></code></pre>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Status anpassen</h3>
        </div>
        <div class="card-body">
            <form method="post" action="/cmdb/<?= (int) $ci->id ?>/status" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group mb-0">
                    <label for="status">Neuer Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $ci->status === $st ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="reason">Begründung</label>
                    <input type="text" id="reason" name="reason" class="form-control" placeholder="Grund der Änderung…">
                </div>

                <div>
                    <button type="submit" class="btn btn-secondary btn-sm">Speichern</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-header flex-between">
        <h3>Abhängigkeiten</h3>
        <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-add-relation">
            <?= svg_icon('plus') ?> Abhängigkeit verknüpfen
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Übergeordnet</th>
                    <th>Beziehung</th>
                    <th>Untergeordnet</th>
                    <th>Erfasst</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($relationships)): ?>
                    <tr>
                        <td colspan="4" class="empty-cell">Keine Abhängigkeiten vorhanden.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($relationships as $rel): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $rel->parentCiId ?>" class="fw-bold">
                                    <?= e($rel->parentCiNumber) ?> (<?= e($rel->parentCiName) ?>)
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($rel->relationType->label()) ?></span>
                            </td>
                            <td>
                                <a href="/cmdb/<?= (int) $rel->childCiId ?>" class="fw-bold">
                                    <?= e($rel->childCiNumber) ?> (<?= e($rel->childCiName) ?>)
                                </a>
                            </td>
                            <td><?= e(\App\Core\View::formatLocal($rel->createdAt, 'd.m.Y H:i')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($isContractModuleActive)): ?>
    <div class="card mb-lg">
        <div class="card-header flex-between">
            <h3>Verträge &amp; Software-Lizenzen</h3>
            <div class="action-group">
                <a href="/contracts" class="btn btn-outline btn-xs">Alle Verträge</a>
                <a href="/licenses" class="btn btn-outline btn-xs">Lizenzverwaltung (SAM)</a>
            </div>
        </div>
        <div class="card-body">
            <h4>Verknüpfte Verträge (<?= (int) count($linkedContracts) ?>)</h4>
            <div class="table-responsive mb-lg">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Vertrags-Nr.</th>
                            <th>Titel</th>
                            <th>Typ</th>
                            <th>Lieferant</th>
                            <th>Laufzeitende</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($linkedContracts)): ?>
                            <tr><td colspan="6" class="empty-cell">Keine Verträge verknüpft.</td></tr>
                        <?php else: ?>
                            <?php foreach ($linkedContracts as $c): ?>
                                <tr>
                                    <td><a href="/contracts/<?= (int) $c->id ?>" class="text-mono fw-bold"><?= e($c->contractNumber) ?></a></td>
                                    <td><a href="/contracts/<?= (int) $c->id ?>"><?= e($c->title) ?></a></td>
                                    <td><span class="badge <?= e($c->contractType->badgeClass()) ?>"><?= e($c->contractType->label()) ?></span></td>
                                    <td><?= e($c->vendorName) ?></td>
                                    <td><?= $c->endDate ? e(\App\Core\View::formatLocal($c->endDate, 'd.m.Y')) : 'Unbefristet' ?></td>
                                    <td><span class="badge <?= e($c->status->badgeClass()) ?>"><?= e($c->status->label()) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <h4>Zugewiesene Software-Lizenzen (<?= (int) count($assignedLicenses) ?>)</h4>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Software</th>
                            <th>Zugewiesen am</th>
                            <th class="text-right">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignedLicenses)): ?>
                            <tr><td colspan="3" class="empty-cell">Keine Software-Lizenzen diesem Gerät zugewiesen.</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignedLicenses as $lic): ?>
                                <tr>
                                    <td><a href="/licenses/<?= (int) $lic->licenseId ?>" class="fw-bold"><?= e($lic->licenseName ?? ('Lizenz #' . (int) $lic->licenseId)) ?></a></td>
                                    <td><?= e(\App\Core\View::formatLocal($lic->assignedAt, 'd.m.Y H:i')) ?></td>
                                    <td class="text-right"><a href="/licenses/<?= (int) $lic->licenseId ?>" class="btn btn-outline btn-xs">Lizenzpool öffnen</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div id="modal-add-relation" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Abhängigkeit verknüpfen</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-add-relation" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/<?= (int) $ci->id ?>/relationships" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label>Übergeordnetes Gerät</label>
                <input type="text" class="form-control" value="<?= e($ci->ciNumber) ?> – <?= e($ci->name) ?>" disabled>
            </div>

            <div class="form-group mb-0">
                <label for="relation_type">Art der Beziehung *</label>
                <select id="relation_type" name="relation_type" class="form-control" required>
                    <?php foreach ($relationTypes as $rt): ?>
                        <option value="<?= e($rt->value) ?>"><?= e($rt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="child_ci_id">Untergeordnetes Gerät *</label>
                <select id="child_ci_id" name="child_ci_id" class="form-control" required>
                    <option value="">– Bitte wählen –</option>
                    <?php foreach ($allCis as $other): ?>
                        <?php if ($other->id !== $ci->id): ?>
                            <option value="<?= (int) $other->id ?>">
                                <?= e($other->ciNumber) ?> – <?= e($other->name) ?> (<?= e($other->type->label()) ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-add-relation">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>
</div>

<div id="modal-dispose-asset" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0 text-danger">Gerät ausmustern &amp; vernichten (DIN 66399)</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-dispose-asset" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <p class="text-muted">
            Diese Aktion setzt den Status des Inventarobjekts (CI) unwiderruflich auf <strong>Außer Betrieb</strong> und hinterlegt den Entsorgungsnachweis revisionssicher im Prüfprotokoll (Audit-Log).
        </p>
        <form method="post" action="/cmdb/<?= (int) $ci->id ?>/dispose" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="disposal_company">Entsorgungsfachbetrieb *</label>
                <input type="text" id="disposal_company" name="disposal_company" class="form-control" required placeholder="z. B. Reisswolf Deutschland GmbH, Rhenus Data Office">
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="certificate_number">Vernichtungszertifikats-Nr. *</label>
                    <input type="text" id="certificate_number" name="certificate_number" class="form-control text-mono" required placeholder="z. B. VZ-2026-98124">
                </div>
                <div class="form-group mb-0">
                    <label for="security_level">DIN 66399 Schutzklasse / Stufe *</label>
                    <select id="security_level" name="security_level" class="form-control" required>
                        <option value="H-5">H-5 (Festplatten / Elektronische Medien)</option>
                        <option value="H-4">H-4 (Besonders vertrauliche Daten)</option>
                        <option value="E-4">E-4 (Elektronische Datenträger)</option>
                        <option value="D-3">D-3 (Optische Datenträger)</option>
                        <option value="P-5">P-5 (Papier / Aktenvernichtung)</option>
                    </select>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="disposal_date">Entsorgungsdatum *</label>
                <input type="date" id="disposal_date" name="disposal_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
            </div>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-dispose-asset">Abbrechen</button>
                <button type="submit" class="btn btn-danger" data-confirm="Bist du sicher? Der Status wird unwiderruflich auf Außer Betrieb gesetzt." data-confirm-title="Ausmusterung buchen" data-confirm-btn="Ausmusterung buchen">Ausmusterung verbindlich buchen</button>
            </div>
        </form>
    </div>
</div>

<div id="modal-edit-ci" class="app-modal-overlay" data-modal-overlay="true">
    <div class="app-modal-dialog app-modal-dialog-lg">
        <div class="flex-between mb-lg">
            <h3 class="mt-0 mb-0">Inventarobjekt (CI) bearbeiten</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-edit-ci" aria-label="Schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="post"
              action="/cmdb/<?= (int) $ci->id ?>"
              class="form-stack"
              data-cmdb-attr-form="true"
              data-id-prefix="modal_attr_"
              data-compact="true"
              data-type-templates="<?= e((string) $templatesJson) ?>"
              data-initial-attributes="<?= e((string) $attributesJson) ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="edit_ci_number">CI-Nummer *</label>
                    <input type="text" id="edit_ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="edit_name">Name *</label>
                    <input type="text" id="edit_name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="edit_asset_tag">Inventarnummer</label>
                    <input type="text" id="edit_asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="edit_barcode_data">Barcode</label>
                    <input type="text" id="edit_barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="edit_type">Gerätetyp *</label>
                    <select id="edit_type" name="type" class="form-control" data-cmdb-type-select="true" required>
                        <?php foreach (\App\Enums\CiType::cases() as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type === $t ? 'selected' : '' ?>><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="edit_status">Status *</label>
                    <select id="edit_status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="edit_ip_address">IP-Adresse</label>
                    <input type="text" id="edit_ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>">
                </div>
                <div class="form-group mb-0">
                    <label for="edit_location">Standort</label>
                    <input type="text" id="edit_location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>">
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="edit_business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="edit_business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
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
                    <label for="edit_technical_owner_position_id">Technischer Verantwortlicher (Stelle)</label>
                    <select id="edit_technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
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
                    <label for="edit_access_manager_position_id">Berechtigungsmanager (Stelle)</label>
                    <select id="edit_access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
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

            <div id="modal-type-attributes-section" class="cmdb-type-section" data-cmdb-attr-section="true">
                <h4>
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h4>
                <div id="modal-type-attributes-container" class="grid-two-col" data-cmdb-attr-container="true"></div>
            </div>

            <details class="cmdb-extra-details" id="modal-extra-attributes-details" data-cmdb-extra-details="true">
                <summary>Weitere / unstrukturierte Attribute (JSON)</summary>
                <div class="form-group mt-lg mb-0">
                    <textarea id="edit_attributes" name="attributes" class="form-control text-mono" data-cmdb-extra-textarea="true" rows="2" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="form-actions-end">
                <button type="button" class="btn btn-outline" data-modal-close="modal-edit-ci">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>
