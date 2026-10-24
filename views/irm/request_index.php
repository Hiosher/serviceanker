<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var list<\App\Models\OrgPosition> $allPositions
 * @var int $currentUserId
 */
$allPositions = $allPositions ?? [];
?>
<div class="card" style="max-width: 820px; margin: 0 auto;">
    <div class="card-header">
        <h2>Berechtigung anfordern (Service-Katalog)</h2>
    </div>

    <form method="POST" action="/irm/request" class="form-stack" style="padding: 1.5rem;">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <!-- Schritt 1: Anwendung wählen -->
        <div class="form-group">
            <label for="ci_id">1. Anwendung / System (CI) *</label>
            <select id="ci_id" name="ci_id" class="form-control" required onchange="filterEntitlements(this.value)">
                <option value="">-- Anwendung auswählen --</option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= e($ci->id) ?>"><?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Schritt 2: Berechtigung wählen -->
        <div class="form-group">
            <label for="entitlement_id">2. Gewünschte Berechtigung / Rolle *</label>
            <select id="entitlement_id" name="entitlement_id" class="form-control" required>
                <option value="">-- Zuerst eine Anwendung auswählen --</option>
                <?php foreach ($allEntitlements as $ent): ?>
                    <option value="<?= e($ent->id) ?>" data-ci-id="<?= e($ent->ciId) ?>">
                        <?= e($ent->ciName) ?> &rarr; <?= e($ent->name) ?> (<?= e($ent->identifier) ?>) [Risiko: <?= e($ent->riskLevel->label()) ?>]
                    </option>
                <?php endforeach; ?>
            </select>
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
                <select id="target_position_id" name="target_position_id" class="form-control" required>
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
                    <select id="target_user_id" name="target_user_id" class="form-control">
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

function filterEntitlements(ciId) {
    var select = document.getElementById('entitlement_id');
    var options = select.getElementsByTagName('option');
    var hasMatch = false;

    for (var i = 0; i < options.length; i++) {
        var opt = options[i];
        var optCi = opt.getAttribute('data-ci-id');
        if (!optCi) {
            opt.style.display = ciId ? 'none' : '';
            continue;
        }
        if (!ciId || optCi === ciId) {
            opt.style.display = '';
            if (!hasMatch) {
                select.value = opt.value;
                hasMatch = true;
            }
        } else {
            opt.style.display = 'none';
        }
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
</script>
