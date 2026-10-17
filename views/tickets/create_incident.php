<?php
/**
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<string> $categories
 */
use App\Enums\Impact;
use App\Enums\Urgency;
?>
<div class="card" style="max-width:860px;">
    <div class="card-header flex-between">
        <div>
            <h2>🚨 Störung melden (ITIL Incident Management)</h2>
            <p class="text-muted">
                Nutzen Sie dieses Formular bei ungeplanten Unterbrechungen oder Qualitätsminderungen eines IT-Service.
                Für Neubestellungen oder Berechtigungen wechseln Sie bitte zum
                <a href="/tickets/create-request">Service-Katalog (Service Request)</a>.
            </p>
        </div>
        <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück zur Liste</a>
    </div>

    <form method="post" action="/tickets/incident" enctype="multipart/form-data" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="title">Betreff der Störung *</label>
            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                   placeholder="z.B. VPN-Verbindung bricht mit Fehlercode 809 ab" autocomplete="off">
            <div id="deflection-suggestions" class="mt-2" style="display:none;"></div>
        </div>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="category">Betroffener IT-Bereich / Kategorie *</label>
                <select id="category" name="category" class="form-control" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="attachment">Optionaler Dateianhang (Screenshot / Logfile, max. 10 MB)</label>
                <input type="file" id="attachment" name="attachment" class="form-control"
                       accept=".pdf,.png,.jpg,.jpeg,.webp,.txt,.csv,.json,.zip">
                <small class="text-muted">Wird per Magic-Byte-Prüfung (<code>finfo_file</code>) validiert und außerhalb von <code>public/</code> gespeichert.</small>
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="impact">Auswirkung (Impact) *</label>
                <select id="impact" name="impact" class="form-control" required>
                    <?php foreach ($impacts as $impact): ?>
                        <option value="<?= e($impact->value) ?>" <?= $impact === Impact::MEDIUM ? 'selected' : '' ?>>
                            <?= e($impact->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="urgency">Dringlichkeit (Urgency) *</label>
                <select id="urgency" name="urgency" class="form-control" required>
                    <?php foreach ($urgencies as $urgency): ?>
                        <option value="<?= e($urgency->value) ?>" <?= $urgency === Urgency::MEDIUM ? 'selected' : '' ?>>
                            <?= e($urgency->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="description">Detaillierte Fehlerbeschreibung &amp; Reproduktionsschritte *</label>
            <textarea id="description" name="description" rows="6" class="form-control" required minlength="10"
                      placeholder="Seit wann tritt die Störung auf? Welche Fehlermeldung erscheint? Welche Systeme sind betroffen?"></textarea>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Incident kostenfrei &amp; revisionssicher absenden</button>
            <a href="/tickets" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

<script type="module">
    import { initTicketDeflection } from '/assets/js/modules/deflection.js';
    initTicketDeflection('#title', '#deflection-suggestions');
</script>
