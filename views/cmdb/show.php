<?php
/**
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Models\CiRelationship> $relationships
 * @var list<\App\Models\ConfigurationItem> $allCis
 * @var list<\App\Enums\CiRelationType> $relationTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 */
?>
<div class="mb-3 flex-between">
    <a href="/cmdb" class="btn btn-outline btn-sm">&larr; Zurück</a>
    <div class="d-flex gap-2">
        <a href="/cmdb/scan/<?= e($ci->assetTag ?: $ci->ciNumber) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('smartphone') ?> Mobile Ansicht
        </a>
        <a href="/cmdb/<?= e($ci->id) ?>/label" class="btn btn-primary btn-sm">
            Etikett drucken
        </a>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Stammdaten CI -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h2><?= e($ci->name) ?></h2>
                <div class="text-muted font-monospace"><?= e($ci->ciNumber) ?></div>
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

                <dt class="col-sm-4 text-muted">Verantwortlicher:</dt>
                <dd class="col-sm-8"><?= e($ci->ownerName ?? '—') ?></dd>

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
                <h5>Zusatzangaben (JSON)</h5>
                <pre class="bg-light p-2 rounded"><code><?= e(json_encode($ci->attributes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) ?></code></pre>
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
        <table class="table">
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

<!-- Modal: Beziehung hinzufügen -->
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
