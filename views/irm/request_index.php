<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var int $currentUserId
 * @var int|null $selectedCiId
 */
$allPositions = $allPositions ?? [];
$selectedCiId = (int) ($selectedCiId ?? 0);
$entitlementsJson = json_encode(array_values(array_map(static function (\App\Models\IrmEntitlement $ent): array {
    return [
        'id'          => $ent->id,
        'ci_id'       => $ent->ciId,
        'name'        => $ent->name,
        'identifier'  => $ent->identifier,
        'risk'        => $ent->riskLevel->label(),
        'description' => $ent->description ?? '',
    ];
}, $allEntitlements ?? [])), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="card">
    <div class="card-header">
        <h2>Berechtigung anfordern (Service-Katalog)</h2>
    </div>

    <form method="POST" action="/irm/request" class="form-stack" style="padding: 1.5rem;">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <!-- Schritt 1: Anwendung wählen -->
        <div class="form-group">
            <label for="ci_id">1. Anwendung / System (CI) *</label>
            <select id="ci_id" name="ci_id" class="form-control" data-searchable="true" required onchange="filterEntitlements(this.value)">
                <option value="">-- Anwendung auswählen --</option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= e($ci->id) ?>" <?= $selectedCiId === $ci->id ? 'selected' : '' ?>>
                        <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Schritt 2: Berechtigung wählen -->
        <div class="form-group">
            <label for="entitlement_id">2. Gewünschte Berechtigung / Rolle *</label>
            <?php
            $initialMatching = $selectedCiId > 0
                ? array_values(array_filter($allEntitlements ?? [], static fn($e) => $e->ciId === $selectedCiId))
                : [];
            ?>
            <select id="entitlement_id" name="entitlement_id" class="form-control" data-searchable="true" required <?= $selectedCiId > 0 && !empty($initialMatching) ? '' : 'disabled' ?> onchange="showEntitlementDescription(this.value)">
                <?php if ($selectedCiId > 0): ?>
                    <?php if (empty($initialMatching)): ?>
                        <option value="">-- Keine Berechtigungen für diese Anwendung vorhanden --</option>
                    <?php else: ?>
                        <option value="">-- Berechtigung / Rolle auswählen (<?= count($initialMatching) ?> verfügbar) --</option>
                        <?php foreach ($initialMatching as $ent): ?>
                            <option value="<?= e($ent->id) ?>" title="<?= e($ent->description ?? '') ?>">
                                <?= e($ent->name) ?> (<?= e($ent->identifier) ?>) [Risiko: <?= e($ent->riskLevel->label()) ?>]
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <option value="">-- Zuerst eine Anwendung auswählen --</option>
                <?php endif; ?>
            </select>
            <small id="entitlement_hint" class="text-muted" style="display: <?= $selectedCiId > 0 && empty($initialMatching) ? 'block' : 'none' ?>; margin-top: 0.35rem;">
                <?= $selectedCiId > 0 && empty($initialMatching) ? 'Für das ausgewählte System wurden noch keine Berechtigungen oder Rollen im IRM definiert.' : '' ?>
            </small>
            <div id="entitlement_detail_box" style="display: none; margin-top: 0.5rem; padding: 0.5rem 0.75rem; background: var(--bg-subtle, #f8fafc); border: 1px solid var(--border-color, #e2e8f0); border-radius: 4px; font-size: 0.85rem;">
                <span id="entitlement_detail_desc"></span>
            </div>
        </div>

        <!-- Schritt 3: Berechtigungsempfänger -->
        <div class="form-group">
            <label>3. Berechtigungsempfänger *</label>
            <div style="display: flex; gap: 1.5rem; margin-bottom: 0.75rem; flex-wrap: wrap;">
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 500;">
                    <input type="radio" name="recipient_type" value="position" id="recipient_type_position" checked onchange="toggleRecipientType(this.value)">
                    <span>Organisatorische Stelle (Standard)</span>
                </label>
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer; font-weight: 500;">
                    <input type="radio" name="recipient_type" value="user" id="recipient_type_user" onchange="toggleRecipientType(this.value)">
                    <span>Einzelperson (Sonderrecht / Ausnahme)</span>
                </label>
            </div>

            <!-- Variante A: Organisatorische Stelle (Standard) -->
            <div id="position_recipient_wrapper">
                <select id="target_position_id" name="target_position_id" class="form-control" data-searchable="true" required>
                    <option value="">-- Organisatorische Stelle auswählen --</option>
                    <?php foreach ($allPositions as $pos): ?>
                        <option value="<?= e($pos->id) ?>">
                            <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' [' . e($pos->department) . ']' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="text-muted" style="display: block; margin-top: 0.35rem;">
                    Berechtigungen werden der organisatorischen Stelle zugewiesen und automatisch allen Mitarbeitern dieser Stelle vererbt.
                </small>
            </div>

            <!-- Variante B: Einzelperson (Sonderrecht / Ausnahme) -->
            <div id="user_recipient_wrapper" style="display: none; margin-top: 0.5rem;">
                <div class="alert alert-warning" style="display: flex; gap: 0.75rem; align-items: flex-start; margin-bottom: 0.85rem;">
                    <?= \App\Core\IconHelper::render('warning', ['class' => 'icon', 'style' => 'width: 20px; height: 20px; flex-shrink: 0;']) ?>
                    <div>
                        <strong>Vermerk zu Sonderrechten:</strong>
                        Direkte Zuweisungen an Einzelpersonen stellen personengebundene Sonderrechte dar und sind nur in begründeten Ausnahmefällen zulässig (z. B. befristete Vertretung, Sonderprojekt). Sie erfordern eine gesonderte Begründung sowie eine 4-Augen-Freigabe durch Führungskraft und Fachverantwortlichen.
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 0.85rem;">
                    <label for="target_user_id">Person auswählen *</label>
                    <select id="target_user_id" name="target_user_id" class="form-control" data-searchable="true">
                        <option value="<?= e($currentUserId) ?>">Für mich selbst beantragen</option>
                        <?php foreach ($allUsers as $u): ?>
                            <?php if ($u->id !== $currentUserId): ?>
                                <option value="<?= e($u->id) ?>">Für Mitarbeiter: <?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="exception_justification">Gesonderte Begründung für das Sonderrecht (Ausnahme) *</label>
                    <textarea id="exception_justification" name="exception_justification" class="form-control" rows="3" placeholder="Bitte begründen Sie separat, warum dieses Recht direkt der Person und nicht der organisatorischen Stelle zugewiesen werden muss (z. B. befristetes Sonderprojekt, Vertretung)..."></textarea>
                </div>
            </div>
        </div>

        <!-- Schritt 4: Gültigkeitsdauer -->
        <div class="form-grid-2">
            <div class="form-group">
                <label for="validity_type">4. Gültigkeitsdauer *</label>
                <select id="validity_type" name="validity_type" class="form-control" onchange="toggleValidityDate(this.value)">
                    <option value="permanent">Dauerhaft (Unbefristet)</option>
                    <option value="temporary">Befristet bis Stichtag (Sonderprojekt)</option>
                </select>
            </div>
            <div class="form-group" id="valid_until_container" style="display: none;">
                <label for="valid_until">Ablaufdatum (Stichtag) *</label>
                <input type="date" id="valid_until" name="valid_until" class="form-control" min="<?= date('Y-m-d') ?>">
            </div>
        </div>

        <!-- Schritt 5: Begründung -->
        <div class="form-group">
            <label for="justification">5. Fachliche Begründung *</label>
            <textarea id="justification" name="justification" class="form-control" rows="4" placeholder="Bitte begründen Sie den Bedarf für diese Berechtigung (z. B. Aufgabenübernahme, Tätigkeitsbereich)..." required></textarea>
        </div>

        <div style="text-align: right; border-top: 1px solid var(--border-color); padding-top: 1.25rem;">
            <button type="submit" class="btn btn-primary">Berechtigungsantrag einreichen</button>
        </div>
    </form>
</div>

<script>
var allEntitlements = <?= $entitlementsJson ?>;

function toggleRecipientType(type) {
    var posWrapper = document.getElementById('position_recipient_wrapper');
    var userWrapper = document.getElementById('user_recipient_wrapper');
    var targetPosSelect = document.getElementById('target_position_id');
    var targetUserSelect = document.getElementById('target_user_id');
    var exceptionTextarea = document.getElementById('exception_justification');

    if (type === 'user') {
        posWrapper.style.display = 'none';
        userWrapper.style.display = 'block';
        targetPosSelect.required = false;
        targetUserSelect.required = true;
        exceptionTextarea.required = true;
    } else {
        posWrapper.style.display = 'block';
        userWrapper.style.display = 'none';
        targetPosSelect.required = true;
        targetUserSelect.required = false;
        exceptionTextarea.required = false;
    }
}

function filterEntitlements(ciId, selectedEntId) {
    var select = document.getElementById('entitlement_id');
    var hint = document.getElementById('entitlement_hint');
    var detailBox = document.getElementById('entitlement_detail_box');
    var detailDesc = document.getElementById('entitlement_detail_desc');

    if (!select) return;

    select.innerHTML = '';
    if (hint) {
        hint.style.display = 'none';
        hint.textContent = '';
    }
    if (detailBox) {
        detailBox.style.display = 'none';
    }

    var selectedCi = ciId ? parseInt(ciId, 10) : 0;

    if (!selectedCi) {
        select.disabled = true;
        var opt = document.createElement('option');
        opt.value = '';
        opt.textContent = '-- Zuerst eine Anwendung auswählen --';
        select.appendChild(opt);
        select.value = '';
        return;
    }

    var matches = allEntitlements.filter(function(ent) {
        return ent.ci_id === selectedCi;
    });

    if (matches.length === 0) {
        select.disabled = true;
        var opt = document.createElement('option');
        opt.value = '';
        opt.textContent = '-- Keine Berechtigungen für diese Anwendung vorhanden --';
        select.appendChild(opt);
        select.value = '';
        if (hint) {
            hint.style.display = 'block';
            hint.textContent = 'Für das ausgewählte System wurden noch keine Berechtigungen oder Rollen im IRM definiert.';
        }
        return;
    }

    select.disabled = false;
    var promptOpt = document.createElement('option');
    promptOpt.value = '';
    promptOpt.textContent = '-- Berechtigung / Rolle auswählen (' + matches.length + ' verfügbar) --';
    select.appendChild(promptOpt);

    var hasMatchedSelected = false;
    for (var i = 0; i < matches.length; i++) {
        var ent = matches[i];
        var opt = document.createElement('option');
        opt.value = ent.id;
        opt.textContent = ent.name + ' (' + ent.identifier + ') [Risiko: ' + ent.risk + ']';
        if (ent.description) {
            opt.title = ent.description;
        }
        if (selectedEntId && String(selectedEntId) === String(ent.id)) {
            opt.selected = true;
            hasMatchedSelected = true;
        }
        select.appendChild(opt);
    }

    if (!hasMatchedSelected) {
        select.value = '';
    } else {
        showEntitlementDescription(selectedEntId);
    }
}

function showEntitlementDescription(entId) {
    var detailBox = document.getElementById('entitlement_detail_box');
    var detailDesc = document.getElementById('entitlement_detail_desc');
    if (!detailBox || !detailDesc) return;

    if (!entId) {
        detailBox.style.display = 'none';
        detailDesc.textContent = '';
        return;
    }

    var entIdNum = parseInt(entId, 10);
    var found = allEntitlements.find(function(e) { return e.id === entIdNum; });
    if (found && found.description && found.description.trim().length > 0) {
        detailDesc.textContent = found.description;
        detailBox.style.display = 'block';
    } else {
        detailBox.style.display = 'none';
        detailDesc.textContent = '';
    }
}

function toggleValidityDate(type) {
    var container = document.getElementById('valid_until_container');
    if (type === 'temporary') {
        container.style.display = 'block';
    } else {
        container.style.display = 'none';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var ciSelect = document.getElementById('ci_id');
    if (ciSelect && ciSelect.value) {
        var entSelect = document.getElementById('entitlement_id');
        var initialEntId = entSelect ? entSelect.value : null;
        filterEntitlements(ciSelect.value, initialEntId);
    }
});
</script>
