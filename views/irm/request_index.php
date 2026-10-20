<?php
/**
 * @var list<\App\Models\UserPosition> $userPositions
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var list<\App\Models\IrmEntitlement> $allEntitlements
 * @var list<\App\Models\User> $allUsers
 * @var int $currentUserId
 */
?>
<div class="card" style="max-width: 800px; margin: 0 auto;">
    <div class="card-header">
        <h2>Berechtigung anfordern (Service-Katalog)</h2>
        <p class="text-muted" style="margin: 0; font-size: 0.85rem;">
            Stellenbasiertes Berechtigungsmanagement mit automatischer Sollkonzept-Prüfung.
        </p>
    </div>

    <form method="POST" action="/irm/request" style="padding: 1.5rem;">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <!-- Schritt 1: Anwendung wählen -->
        <div style="margin-bottom: 1.25rem;">
            <label for="ci_id" class="stat-label">1. Anwendung / System (CI)</label>
            <select id="ci_id" name="ci_id" class="input" required onchange="filterEntitlements(this.value)">
                <option value="">-- Anwendung auswählen --</option>
                <?php foreach ($cis as $ci): ?>
                    <option value="<?= e($ci->id) ?>"><?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Schritt 2: Berechtigung wählen -->
        <div style="margin-bottom: 1.25rem;">
            <label for="entitlement_id" class="stat-label">2. Gewünschte Berechtigung / Rolle</label>
            <select id="entitlement_id" name="entitlement_id" class="input" required>
                <option value="">-- Zuerst eine Anwendung auswählen --</option>
                <?php foreach ($allEntitlements as $ent): ?>
                    <option value="<?= e($ent->id) ?>" data-ci-id="<?= e($ent->ciId) ?>">
                        <?= e($ent->ciName) ?> &rarr; <?= e($ent->name) ?> (<?= e($ent->identifier) ?>) [Risiko: <?= e($ent->riskLevel->label()) ?>]
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Schritt 3: Berechtigungsempfänger -->
        <div style="margin-bottom: 1.25rem;">
            <label for="target_user_id" class="stat-label">3. Berechtigungsempfänger</label>
            <select id="target_user_id" name="target_user_id" class="input" required>
                <option value="<?= e($currentUserId) ?>">Für mich selbst beantragen</option>
                <?php foreach ($allUsers as $u): ?>
                    <?php if ($u->id !== $currentUserId): ?>
                        <option value="<?= e($u->id) ?>">Für Mitarbeiter: <?= e($u->fullName()) ?> (<?= e($u->username) ?>)</option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Schritt 4: Gültigkeitsdauer -->
        <div class="grid-two-col" style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.25rem;">
            <div>
                <label for="validity_type" class="stat-label">4. Gültigkeitsdauer</label>
                <select id="validity_type" name="validity_type" class="input" onchange="toggleValidityDate(this.value)">
                    <option value="permanent">Dauerhaft (Unbefristet)</option>
                    <option value="temporary">Befristet bis Stichtag (Sonderprojekt)</option>
                </select>
            </div>
            <div id="valid_until_container" style="display: none;">
                <label for="valid_until" class="stat-label">Ablaufdatum (Stichtag)</label>
                <input type="date" id="valid_until" name="valid_until" class="input" min="<?= date('Y-m-d') ?>">
            </div>
        </div>

        <!-- Schritt 5: Begründung -->
        <div style="margin-bottom: 1.5rem;">
            <label for="justification" class="stat-label">5. Fachliche Begründung (Pflichtangabe)</label>
            <textarea id="justification" name="justification" class="input" rows="4" placeholder="Bitte begründen Sie den Bedarf für diese Berechtigung (z. B. Projektmitarbeit, Vertretung, Aufgabenübernahme)..." required></textarea>
            <small class="text-muted" style="display: block; margin-top: 0.25rem;">
                Entspricht die Berechtigung nicht dem Sollkonzept Ihrer Stelle, wird automatisch eine 4-Augen-Freigabe (Vorgesetzter + Fachverantwortlicher der Anwendung) eingeleitet.
            </small>
        </div>

        <div style="text-align: right; border-top: 1px solid var(--border-color); padding-top: 1.25rem;">
            <button type="submit" class="btn btn-primary">Berechtigungsantrag einreichen</button>
        </div>
    </form>
</div>

<script>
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
