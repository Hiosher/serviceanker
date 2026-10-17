<?php
/**
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<\App\Models\ConfigurationItem> $cis
 */
use App\Enums\Impact;
use App\Enums\Urgency;
?>
<div class="card" style="max-width:860px;">
    <div class="card-header flex-between">
        <div>
            <h2>🔄 Change Request erfassen (ITIL Change Enablement)</h2>
            <p class="text-muted">
                Änderungsantrag (Request for Change) für Infrastruktur-, System- oder Software-Modifikationen.
                Startet automatisch den mehrstufigen Genehmigungsprozess (Fachbereichsleiter &rarr; CAB/Security).
            </p>
        </div>
        <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück zur Liste</a>
    </div>

    <form method="post" action="/tickets/change" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="title">Titel des Changes (RFC) *</label>
            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                   placeholder="z.B. Upgrade Core-Switch Firmware auf v15.4 (Wartungsfenster Sa 22:00)">
        </div>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="category">Change-Kategorie *</label>
                <select id="category" name="category" class="form-control" required>
                    <option value="Netzwerk & Infrastruktur">Netzwerk & Infrastruktur</option>
                    <option value="Server & Virtualisierung">Server & Virtualisierung</option>
                    <option value="Datenbank & Middleware">Datenbank & Middleware</option>
                    <option value="Applikation & Deployment">Applikation & Deployment</option>
                    <option value="Security & Firewall">Security & Firewall</option>
                </select>
            </div>

            <div class="form-group">
                <label for="affected_ci_id">Primär betroffenes Configuration Item (CMDB)</label>
                <select id="affected_ci_id" name="affected_ci_id" class="form-control">
                    <option value="">-- Optional: CI verknüpfen --</option>
                    <?php if (!empty($cis)): ?>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= e($ci->id) ?>">
                                <?= e($ci->ciNumber) ?> - <?= e($ci->name) ?> (<?= e($ci->type->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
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
            <label for="description">Change-Beschreibung, Zeitplan &amp; Risikoanalyse *</label>
            <textarea id="description" name="description" rows="5" class="form-control" required minlength="10"
                      placeholder="Warum ist der Change notwendig? Welcher Ausfall / Service-Unterbrechung wird erwartet? Geplantes Wartungsfenster?"></textarea>
        </div>

        <div class="form-group">
            <label for="rollback_plan">Rollback-Plan (Notfall-Rückfall-Szenario) *</label>
            <textarea id="rollback_plan" name="rollback_plan" rows="3" class="form-control" required
                      placeholder="Welche konkreten Schritte werden eingeleitet, falls die Änderung fehlschlägt? (z.B. Backup-Restore, Snapshot-Rollback)"></textarea>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Change einreichen &amp; Freigabeprozess starten</button>
            <a href="/tickets" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>
