<div class="content-header mb-md">
    <div style="display:flex;align-items:center;gap:0.75rem;">
        <a href="/problems" class="btn btn-outline btn-sm">&larr; Zurück</a>
        <h1 class="page-title" style="margin:0;display:flex;align-items:center;gap:0.5rem;">
            <?= svg_icon('alert-octagon') ?> Neues Problem-Ticket erfassen
        </h1>
    </div>
</div>

<?php if ($prefilledIncident !== null): ?>
    <div class="alert alert-info mb-md" style="display:flex;align-items:center;gap:0.75rem;padding:0.75rem 1rem;background:#e0f2fe;border-left:4px solid #0284c7;border-radius:var(--radius);">
        <span style="font-size:1.25rem;">ℹ️</span>
        <div>
            <strong>Aus Störung ableiten:</strong>
            Dieses Problem wird direkt aus Incident <strong><?= e($prefilledIncident->ticketNumber) ?></strong> (<em><?= e($prefilledIncident->title) ?></em>) erstellt und nach dem Speichern automatisch als Ursache verknüpft.
        </div>
    </div>
<?php endif; ?>

<div class="card" style="max-width:900px;">
    <div class="card-header">
        <h2 style="font-size:1rem;margin:0;">Problem-Stammdaten</h2>
    </div>
    <div class="card-body">
        <form method="post" action="/problems" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <?php if ($prefilledIncident !== null): ?>
                <input type="hidden" name="incident_id" value="<?= e($prefilledIncident->id) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="problem-title" style="font-weight:600;">Titel des Problems *</label>
                <input type="text" id="problem-title" name="title" class="form-control" required minlength="3"
                       placeholder="z.B. Wiederkehrende VPN-Abbrüche nach Firewall-Update"
                       value="<?= e($prefilledIncident !== null ? 'Problem: ' . $prefilledIncident->title : '') ?>">
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:1rem;">
                <div class="form-group">
                    <label for="service_center_id" style="font-weight:600;">Zuständiges Service-Center *</label>
                    <select id="service_center_id" name="service_center_id" class="form-control" data-searchable="true" required>
                        <option value="">– Bitte wählen –</option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e($sc->id) ?>" <?= ($prefilledIncident !== null && $prefilledIncident->serviceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?> (<?= e($sc->codePrefix) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="priority" style="font-weight:600;">Priorität *</label>
                    <select id="priority" name="priority" class="form-control" required>
                        <?php foreach ($priorities as $prio): ?>
                            <option value="<?= e($prio->value) ?>" <?= ($prefilledIncident !== null && $prefilledIncident->priority === $prio) || ($prefilledIncident === null && $prio === \App\Enums\Priority::P3_MEDIUM) ? 'selected' : '' ?>>
                                <?= e($prio->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="assigned_user_id" style="font-weight:600;">Zuweisung (Problem Manager / Agent)</label>
                    <select id="assigned_user_id" name="assigned_user_id" class="form-control" data-searchable="true">
                        <option value="">– Nicht zugewiesen (Offene Queue) –</option>
                        <?php foreach ($assignableStaff as $staff): ?>
                            <option value="<?= e($staff->id) ?>">
                                <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="description" style="font-weight:600;">Fehler- &amp; Problembeschreibung *</label>
                <textarea id="description" name="description" rows="5" class="form-control" required minlength="5"
                          placeholder="Detaillierte Symptome, betroffene Benutzerkreise und Umstände des Auftretens..."><?= e($prefilledIncident !== null ? $prefilledIncident->description : '') ?></textarea>
            </div>

            <hr style="border:0;border-top:1px solid var(--border-color);margin:1.5rem 0;">
            <h3 style="font-size:0.95rem;margin:0 0 1rem 0;">Optionale Vorab-Erfassung (Ursache &amp; Übergangslösung)</h3>

            <div class="form-group">
                <label for="root_cause" style="font-weight:600;">Vermutete oder bekannte Grundursache (Root Cause)</label>
                <textarea id="root_cause" name="root_cause" rows="3" class="form-control"
                          placeholder="Erste Erkenntnisse zur technischen Ursache (kann später im RCA-Reiter vertieft werden)..."></textarea>
            </div>

            <div class="form-group">
                <label for="workaround" style="font-weight:600;">Bestehende Übergangslösung (Workaround)</label>
                <textarea id="workaround" name="workaround" rows="3" class="form-control"
                          placeholder="Temporäre Handlungsanweisung für Anwender/Bearbeiter zur schnellen Entstörung..."></textarea>
            </div>

            <?php if (!empty($assets)): ?>
                <div class="form-group">
                    <label for="ci_item_ids" style="font-weight:600;">Betroffene CMDB-Assets (CIs)</label>
                    <select id="ci_item_ids" name="ci_item_ids[]" class="form-control" multiple data-searchable="true">
                        <?php foreach ($assets as $asset): ?>
                            <option value="<?= e($asset->id) ?>">
                                <?= e($asset->name) ?> (<?= e($asset->type->label()) ?>)<?= $asset->assetTag ? ' – ' . e($asset->assetTag) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Halten Sie Strg (Windows/Linux) oder Cmd (Mac) gedrückt, um mehrere Assets auszuwählen.</small>
                </div>
            <?php endif; ?>

            <div style="display:flex;justify-content:flex-end;gap:0.75rem;margin-top:1.5rem;">
                <a href="/problems" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:0.4rem;">
                    <?= svg_icon('check') ?> Problem-Ticket anlegen
                </button>
            </div>
        </form>
    </div>
</div>
