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
            <h2>Änderung beantragen</h2>
        </div>
        <a href="/tickets" class="btn btn-outline btn-sm">&larr; Zurück</a>
    </div>

    <form method="post" action="/tickets/change" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <div class="form-group">
            <label for="title">Titel *</label>
            <input type="text" id="title" name="title" class="form-control" required minlength="5" maxlength="255"
                   placeholder="z.B. Upgrade Switch-Firmware">
        </div>

        <div class="grid-two-col">
            <div class="form-group">
                <label for="category">Kategorie *</label>
                <select id="category" name="category" class="form-control" required>
                    <option value="Netzwerk & Infrastruktur">Netzwerk & Infrastruktur</option>
                    <option value="Server & Virtualisierung">Server & Virtualisierung</option>
                    <option value="Datenbank & Middleware">Datenbank & Middleware</option>
                    <option value="Applikation & Deployment">Applikation & Deployment</option>
                    <option value="Security & Firewall">Security & Firewall</option>
                </select>
            </div>

            <div class="form-group">
                <label for="affected_ci_id">Betroffenes Gerät / System</label>
                <select id="affected_ci_id" name="affected_ci_id" class="form-control">
                    <option value="">-- Kein Gerät gewählt --</option>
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
                <label for="impact">Auswirkung *</label>
                <select id="impact" name="impact" class="form-control" required>
                    <?php foreach ($impacts as $impact): ?>
                        <option value="<?= e($impact->value) ?>" <?= $impact === Impact::MEDIUM ? 'selected' : '' ?>>
                            <?= e($impact->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="urgency">Dringlichkeit *</label>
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
            <label for="description">Beschreibung &amp; Zeitplan *</label>
            <textarea id="description" name="description" rows="5" class="form-control" required minlength="10"
                      placeholder="Beschreibung der geplanten Änderung und des Zeitplans"></textarea>
        </div>

        <div class="form-group">
            <label for="rollback_plan">Rückfallplan *</label>
            <textarea id="rollback_plan" name="rollback_plan" rows="3" class="form-control" required
                      placeholder="Schritte bei Fehlschlag der Änderung"></textarea>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Änderung beantragen</button>
            <a href="/tickets" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>
