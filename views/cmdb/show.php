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
?>
<div class="mb-3 flex-between">
    <a href="/cmdb" class="btn btn-outline btn-sm">&larr; Zurück</a>
    <div class="d-flex gap-2">
        <a href="/cmdb/<?= (int) $ci->id ?>/topology" class="btn btn-primary btn-sm">
            Topologie & Blast-Radius
        </a>
        <a href="/cmdb/drifts?ci_id=<?= (int) $ci->id ?>" class="btn btn-outline btn-sm">
            Drifts
        </a>
        <?php if ($disposal === null && $ci->status !== \App\Enums\CiStatus::DECOMMISSIONED && \App\Core\Session::hasPermission('asset.dispose')): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="document.getElementById('modal-dispose-asset').style.display='block'">
                <?= svg_icon('trash') ?> DIN 66399 Ausmusterung
            </button>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-edit-ci').style.display='block'">
            <?= svg_icon('edit') ?> Bearbeiten
        </button>
        <a href="/cmdb/scan/<?= e($ci->assetTag ?: $ci->ciNumber) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('smartphone') ?> Mobile Ansicht
        </a>
        <?php if (!empty($ci->externalUrl)): ?>
            <a href="<?= e($ci->externalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-info btn-sm" style="display:inline-flex;align-items:center;gap:0.35rem;">
                <?= svg_icon('external-link') ?> Im Quellsystem öffnen ↗
            </a>
        <?php endif; ?>
        <a href="/cmdb/<?= e($ci->id) ?>/label" class="btn btn-outline btn-sm">
            Etikett drucken
        </a>
    </div>
</div>

<?php if ($disposal !== null): ?>
    <div class="card mb-4" style="background:#f8fafc; border-left: 4px solid #64748b;">
        <div class="card-body">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="badge badge-neutral fs-6"><?= svg_icon('shield') ?> DIN 66399 Entsorgungsnachweis</span>
                <strong class="text-danger">Asset ordnungsgemäß vernichtet &amp; außer Betrieb gesetzt</strong>
            </div>
            <dl class="row mb-0 small">
                <dt class="col-sm-3 text-muted">Entsorgungsfachbetrieb:</dt>
                <dd class="col-sm-9 fw-bold"><?= e($disposal->disposalCompany) ?></dd>

                <dt class="col-sm-3 text-muted">Zertifikatsnummer:</dt>
                <dd class="col-sm-9 font-monospace"><?= e($disposal->certificateNumber) ?></dd>

                <dt class="col-sm-3 text-muted">Sicherheitsstufe:</dt>
                <dd class="col-sm-9"><span class="badge badge-neutral"><?= e($disposal->securityLevel) ?></span> (DIN 66399)</dd>

                <dt class="col-sm-3 text-muted">Entsorgungsdatum:</dt>
                <dd class="col-sm-9"><?= e(\App\Core\View::formatLocal($disposal->disposalDate, 'd.m.Y')) ?></dd>

                <dt class="col-sm-3 text-muted">Erfasst durch:</dt>
                <dd class="col-sm-9"><?= e($disposal->disposedByName ?? ('Benutzer #' . $disposal->disposedByUserId)) ?></dd>
            </dl>
        </div>
    </div>
<?php endif; ?>

<div class="grid-two-col mb-4">
    <!-- Stammdaten CI -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h2><?= e($ci->name) ?></h2>
                <div class="text-muted font-monospace"><?= e($ci->ciNumber) ?></div>
                <?php if (!empty($ci->externalSource)): ?>
                    <div style="font-size:0.8rem;margin-top:0.25rem;">
                        <span class="badge" style="background:#e0f2fe;color:#0369a1;padding:0.15rem 0.4rem;border-radius:4px;font-size:0.75rem;font-weight:600;">
                            Föderiert: <?= e(strtoupper($ci->externalSource)) ?> (ID: <?= e($ci->externalId) ?>)
                        </span>
                        <span class="badge" style="background:#f1f5f9;color:#475569;padding:0.15rem 0.4rem;border-radius:4px;font-size:0.75rem;">
                            Sync: <?= e($ci->syncStatus ?? 'synced') ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
            <span class="badge <?= e($ci->status->badgeClass()) ?> fs-6">
                <?= e($ci->status->label()) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4 text-muted">Gerätetyp:</dt>
                <dd class="col-sm-8"><?= e($ci->type->label()) ?></dd>

                <dt class="col-sm-4 text-muted">Inventarnummer:</dt>
                <dd class="col-sm-8 font-monospace fw-bold"><?= e($ci->assetTag ?? '—') ?></dd>

                <dt class="col-sm-4 text-muted">Barcode:</dt>
                <dd class="col-sm-8 font-monospace"><?= e($ci->barcodeData ?? '—') ?></dd>

                <dt class="col-sm-4 text-muted">IP-Adresse:</dt>
                <dd class="col-sm-8"><code><?= e($ci->ipAddress ?? '—') ?></code></dd>

                <dt class="col-sm-4 text-muted">Standort:</dt>
                <dd class="col-sm-8"><?= e($ci->location ?? '—') ?></dd>

                <dt class="col-sm-4 text-muted">Fachverantwortlicher:</dt>
                <dd class="col-sm-8"><?= e($ci->getFachverantwortlicherLabel()) ?></dd>

                <dt class="col-sm-4 text-muted">Technischer Verantwortlicher:</dt>
                <dd class="col-sm-8"><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></dd>

                <dt class="col-sm-4 text-muted">Berechtigungsmanager:</dt>
                <dd class="col-sm-8"><?= e($ci->getBerechtigungsmanagerLabel()) ?></dd>

                <dt class="col-sm-4 text-muted">Quelle:</dt>
                <dd class="col-sm-8"><?= e($ci->discoverySource ?? 'Manuell') ?></dd>

                <dt class="col-sm-4 text-muted">Letzter Abgleich:</dt>
                <dd class="col-sm-8"><?= $ci->lastDiscoverySyncAt ? e(\App\Core\View::formatLocal($ci->lastDiscoverySyncAt, 'd.m.Y H:i')) : '—' ?></dd>

                <dt class="col-sm-4 text-muted">Erfasst:</dt>
                <dd class="col-sm-8"><?= e(\App\Core\View::formatLocal($ci->createdAt, 'd.m.Y H:i')) ?></dd>

                <dt class="col-sm-4 text-muted">Geändert:</dt>
                <dd class="col-sm-8"><?= e(\App\Core\View::formatLocal($ci->updatedAt, 'd.m.Y H:i')) ?></dd>
            </dl>

            <?php if (!empty($ci->attributes)): ?>
                <hr>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0">Zusatzangaben (<?= e($ci->type->label()) ?>)</h5>
                    <button type="button" class="btn btn-link btn-sm p-0" onclick="document.getElementById('modal-edit-ci').style.display='block'">Bearbeiten</button>
                </div>
                <?php
                $currentTemplate = $typeTemplates[$ci->type->value] ?? null;
                $templateFields = $currentTemplate?->fields ?? [];
                $templateKeys = [];
                ?>
                <dl class="row mb-0">
                    <?php foreach ($templateFields as $field): ?>
                        <?php
                        $templateKeys[$field->key] = true;
                        if (!array_key_exists($field->key, $ci->attributes)) {
                            continue;
                        }
                        $val = $ci->attributes[$field->key];
                        ?>
                        <dt class="col-sm-4 text-muted"><?= e($field->label) ?>:</dt>
                        <dd class="col-sm-8">
                            <?php if ($field->type === \App\Enums\CustomFieldType::CHECKBOX): ?>
                                <span class="badge <?= !empty($val) ? 'badge-primary' : 'badge-neutral' ?>">
                                    <?= !empty($val) ? 'Ja' : 'Nein' ?>
                                </span>
                            <?php elseif ($field->type === \App\Enums\CustomFieldType::DATE && is_string($val) && $val !== ''): ?>
                                <?= e(\App\Core\View::formatLocal(new DateTimeImmutable($val), 'd.m.Y')) ?>
                            <?php else: ?>
                                <strong><?= e(is_scalar($val) ? (string) $val : json_encode($val, JSON_UNESCAPED_UNICODE)) ?></strong>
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
                    <details class="mt-2 pt-2" style="border-top: 1px dashed #e2e8f0;">
                        <summary class="text-muted small" style="cursor: pointer; font-weight: 600;">
                            + Weitere Zusatzdaten (<?= count($extraAttributes) ?>)
                        </summary>
                        <pre class="bg-light p-2 rounded mt-2 mb-0 small"><code><?= e(json_encode($extraAttributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></code></pre>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status ändern & Schnellaktionen -->
    <div class="card">
        <div class="card-header">
            <h3>Status anpassen</h3>
        </div>
        <div class="card-body">
            <form method="post" action="/cmdb/<?= e($ci->id) ?>/status" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

                <div class="form-group">
                    <label for="status">Neuer Status</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $st): ?>
                            <option value="<?= e($st->value) ?>" <?= $ci->status === $st ? 'selected' : '' ?>>
                                <?= e($st->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="reason">Begründung</label>
                    <input type="text" id="reason" name="reason" class="form-control" placeholder="Grund der Änderung...">
                </div>

                <button type="submit" class="btn btn-secondary btn-sm">Speichern</button>
            </form>
        </div>
    </div>
</div>

<!-- Abhängigkeiten & Topologie -->
<div class="card mb-4">
    <div class="card-header flex-between">
        <div>
            <h3>Abhängigkeiten</h3>
        </div>
        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-add-relation').style.display='block'">
            + Abhängigkeit verknüpfen
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover">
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
                        <td colspan="4" class="text-center text-muted py-3">
                            Keine Abhängigkeiten vorhanden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($relationships as $rel): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= e($rel->parentCiId) ?>" class="fw-bold">
                                    <?= e($rel->parentCiNumber) ?> (<?= e($rel->parentCiName) ?>)
                                </a>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($rel->relationType->label()) ?></span>
                            </td>
                            <td>
                                <a href="/cmdb/<?= e($rel->childCiId) ?>" class="fw-bold">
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

<!-- F-035: Verträge & Lizenzen -->
<?php if (!empty($isContractModuleActive)): ?>
    <div class="card mb-4">
        <div class="card-header flex-between">
            <div>
                <h3>Verträge &amp; Software-Lizenzen</h3>
                <small class="text-muted">Zu diesem CI hinterlegte Wartungs-/Leasingverträge und SAM-Lizenzzuweisungen.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="/contracts" class="btn btn-outline btn-xs">Alle Verträge</a>
                <a href="/licenses" class="btn btn-outline btn-xs">SAM-Cockpit</a>
            </div>
        </div>
        <div class="card-body">
            <h4 class="h6 mb-2">Verknüpfte Verträge (<?= count($linkedContracts ?? []) ?>)</h4>
            <div class="table-responsive mb-4">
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
                            <tr><td colspan="6" class="text-center text-muted py-2">Keine Verträge verknüpft.</td></tr>
                        <?php else: ?>
                            <?php foreach ($linkedContracts as $c): ?>
                                <tr>
                                    <td><a href="/contracts/<?= e($c->id) ?>" class="font-monospace fw-bold"><?= e($c->contractNumber) ?></a></td>
                                    <td><a href="/contracts/<?= e($c->id) ?>"><?= e($c->title) ?></a></td>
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

            <h4 class="h6 mb-2">Zugewiesene Software-Lizenzen (<?= count($assignedLicenses ?? []) ?>)</h4>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Software</th>
                            <th>Zugewiesen am</th>
                            <th>Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignedLicenses)): ?>
                            <tr><td colspan="3" class="text-center text-muted py-2">Keine Software-Lizenzen diesem Gerät zugewiesen.</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignedLicenses as $lic): ?>
                                <tr>
                                    <td><a href="/licenses/<?= e($lic->licenseId) ?>" class="fw-bold"><?= e($lic->licenseName ?? ('Lizenz #' . $lic->licenseId)) ?></a></td>
                                    <td><?= e(\App\Core\View::formatLocal($lic->assignedAt, 'd.m.Y H:i')) ?></td>
                                    <td><a href="/licenses/<?= e($lic->licenseId) ?>" class="btn btn-outline btn-xs">Lizenzpool öffnen</a></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
<div id="modal-add-relation" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:550px; margin:80px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Abhängigkeit verknüpfen</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-add-relation').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/<?= e($ci->id) ?>/relationships" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label>Übergeordnetes Gerät</label>
                <input type="text" class="form-control" value="<?= e($ci->ciNumber) ?> - <?= e($ci->name) ?>" disabled>
            </div>

            <div class="form-group">
                <label for="relation_type">Art der Beziehung *</label>
                <select id="relation_type" name="relation_type" class="form-control" required>
                    <?php foreach ($relationTypes as $rt): ?>
                        <option value="<?= e($rt->value) ?>"><?= e($rt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="child_ci_id">Untergeordnetes Gerät *</label>
                <select id="child_ci_id" name="child_ci_id" class="form-control" required>
                    <option value="">-- Bitte wählen --</option>
                    <?php foreach ($allCis as $other): ?>
                        <?php if ($other->id !== $ci->id): ?>
                            <option value="<?= e($other->id) ?>">
                                <?= e($other->ciNumber) ?> - <?= e($other->name) ?> (<?= e($other->type->label()) ?>)
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-add-relation').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: DIN 66399 Ausmusterung -->
<div id="modal-dispose-asset" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:550px; margin:80px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3 class="h5 mb-0 text-danger">Asset ausmustern &amp; vernichten (DIN 66399)</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-dispose-asset').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <p class="text-muted small">
            Diese Aktion setzt den Status des CIs unwiderruflich auf <strong>Außer Betrieb (decommissioned)</strong> und hinterlegt den amtlichen Entsorgungs- und Vernichtungsnachweis revisionssicher im Audit-Log.
        </p>
        <form method="post" action="/cmdb/<?= e($ci->id) ?>/dispose" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group">
                <label for="disposal_company">Entsorgungsfachbetrieb *</label>
                <input type="text" id="disposal_company" name="disposal_company" class="form-control" required placeholder="z. B. Reisswolf Deutschland GmbH, Rhenus Data Office">
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="certificate_number">Vernichtungszertifikats-Nr. *</label>
                    <input type="text" id="certificate_number" name="certificate_number" class="form-control font-monospace" required placeholder="z. B. VZ-2026-98124">
                </div>
                <div class="form-group">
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

            <div class="form-group">
                <label for="disposal_date">Entsorgungsdatum *</label>
                <input type="date" id="disposal_date" name="disposal_date" class="form-control" required value="<?= date('Y-m-d') ?>">
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-dispose-asset').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-danger" data-confirm="Bist du sicher? Der CI-Status wird irreversibel auf decommissioned gesetzt." data-confirm-title="Ausmusterung buchen" data-confirm-btn="Ausmusterung buchen">Ausmusterung verbindlich buchen</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: CI bearbeiten -->
<div id="modal-edit-ci" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:650px; margin:60px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Configuration Item bearbeiten</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-edit-ci').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb/<?= e($ci->id) ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="edit_ci_number">Nummer *</label>
                    <input type="text" id="edit_ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group">
                    <label for="edit_name">Name *</label>
                    <input type="text" id="edit_name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="edit_asset_tag">Inventarnummer</label>
                    <input type="text" id="edit_asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="edit_barcode_data">Barcode</label>
                    <input type="text" id="edit_barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="edit_type">Gerätetyp *</label>
                    <select id="edit_type" name="type" class="form-control" required>
                        <?php foreach (\App\Enums\CiType::cases() as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type === $t ? 'selected' : '' ?>><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_status">Status *</label>
                    <select id="edit_status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="edit_ip_address">IP-Adresse</label>
                    <input type="text" id="edit_ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>">
                </div>
                <div class="form-group">
                    <label for="edit_location">Standort</label>
                    <input type="text" id="edit_location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="edit_business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="edit_business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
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
                    <label for="edit_technical_owner_position_id">Technischer Verantwortlicher (Stelle)</label>
                    <select id="edit_technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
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
                    <label for="edit_access_manager_position_id">Berechtigungsmanager (Stelle)</label>
                    <select id="edit_access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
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

            <!-- Dynamische Zusatzfelder gemäß Vorlage -->
            <div id="modal-type-attributes-section" class="mt-3 pt-2" style="border-top: 1px solid #e2e8f0;">
                <h5 class="mb-2" style="font-size: 0.95rem; color: #1e293b;">
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h5>
                <div id="modal-type-attributes-container" class="grid-two-col"></div>
            </div>

            <details class="mt-2" id="modal-extra-attributes-details" style="background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0;">
                <summary style="cursor: pointer; font-size: 0.8rem; font-weight: 600; color: #475569;">
                    + Weitere / unstrukturierte Attribute (JSON)
                </summary>
                <div class="form-group mt-2 mb-0">
                    <textarea id="edit_attributes" name="attributes" class="form-control font-monospace" rows="2" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-edit-ci').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    const typeTemplates = <?= json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE) ?>;
    const initialAttributes = <?= json_encode($ciAttributes, JSON_UNESCAPED_UNICODE) ?>;
    const typeSelect = document.getElementById('edit_type');
    const container = document.getElementById('modal-type-attributes-container');
    const section = document.getElementById('modal-type-attributes-section');
    const extraTextarea = document.getElementById('edit_attributes');
    const extraDetails = document.getElementById('modal-extra-attributes-details');

    function renderModalAttributes(selectedType, values) {
        if (!container) return;
        container.innerHTML = '';
        const fields = typeTemplates[selectedType] || [];

        if (fields.length === 0) {
            section.style.display = 'none';
        } else {
            section.style.display = 'block';
        }

        const templateKeys = new Set();

        fields.forEach(f => {
            templateKeys.add(f.key);
            const val = values[f.key] !== undefined ? values[f.key] : '';
            const fieldWrapper = document.createElement('div');
            fieldWrapper.className = 'form-group mb-2';

            const label = document.createElement('label');
            label.htmlFor = 'modal_attr_' + f.key;
            label.textContent = f.label;
            label.style.fontSize = '0.85rem';
            if (f.required) {
                const reqSpan = document.createElement('span');
                reqSpan.className = 'text-danger';
                reqSpan.textContent = ' *';
                label.appendChild(reqSpan);
            }
            fieldWrapper.appendChild(label);

            let input;
            if (f.type === 'checkbox') {
                const checkLabel = document.createElement('label');
                checkLabel.style.display = 'flex';
                checkLabel.style.alignItems = 'center';
                checkLabel.style.gap = '0.5rem';
                checkLabel.style.cursor = 'pointer';
                checkLabel.style.marginTop = '0.2rem';
                checkLabel.style.fontSize = '0.85rem';

                input = document.createElement('input');
                input.type = 'checkbox';
                input.id = 'modal_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.value = '1';
                input.checked = !!val;

                const textSpan = document.createElement('span');
                textSpan.textContent = 'Ja / Aktiv';

                checkLabel.appendChild(input);
                checkLabel.appendChild(textSpan);
                fieldWrapper.innerHTML = '';
                const groupLabel = document.createElement('label');
                groupLabel.textContent = f.label;
                groupLabel.style.fontSize = '0.85rem';
                fieldWrapper.appendChild(groupLabel);
                fieldWrapper.appendChild(checkLabel);
            } else if (f.type === 'select') {
                input = document.createElement('select');
                input.id = 'modal_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                if (f.required) input.required = true;

                const defaultOpt = document.createElement('option');
                defaultOpt.value = '';
                defaultOpt.textContent = '-- Bitte wählen --';
                input.appendChild(defaultOpt);

                (f.options || []).forEach(opt => {
                    const optElem = document.createElement('option');
                    optElem.value = opt;
                    optElem.textContent = opt;
                    if (String(val) === String(opt)) {
                        optElem.selected = true;
                    }
                    input.appendChild(optElem);
                });
                fieldWrapper.appendChild(input);
            } else if (f.type === 'textarea') {
                input = document.createElement('textarea');
                input.id = 'modal_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                input.rows = 2;
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                input.value = val;
                fieldWrapper.appendChild(input);
            } else {
                input = document.createElement('input');
                input.type = f.type === 'number' ? 'number' : (f.type === 'date' ? 'date' : 'text');
                input.id = 'modal_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                input.value = val;
                fieldWrapper.appendChild(input);
            }

            container.appendChild(fieldWrapper);
        });

        const extra = {};
        for (const [k, v] of Object.entries(values)) {
            if (!templateKeys.has(k)) {
                extra[k] = v;
            }
        }

        if (Object.keys(extra).length > 0) {
            extraTextarea.value = JSON.stringify(extra, null, 2);
            extraDetails.open = true;
        } else {
            extraTextarea.value = '';
        }
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', function() {
            renderModalAttributes(this.value, initialAttributes);
        });
        renderModalAttributes(typeSelect.value, initialAttributes);
    }
})();
</script>
