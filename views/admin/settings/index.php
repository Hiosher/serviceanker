<?php
/**
 * @var \App\DTOs\Csat\CsatConfigurationDto $config
 */
?>
<div class="card mb-lg" style="max-width:800px;margin:0 auto;">
    <div class="card-header flex-between">
        <div>
            <h2>Systemeinstellungen</h2>
        </div>
        <a href="/admin/csat" class="btn btn-outline btn-sm">&larr; CSAT-Dashboard</a>
    </div>

    <form method="post" action="/admin/settings" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

        <fieldset class="schema-fieldset mb-lg">
            <legend>CSAT &amp; Kundenbefragung (F-008)</legend>

            <div class="form-group mb-md">
                <label style="display:flex;align-items:flex-start;gap:0.75rem;cursor:pointer;">
                    <input type="checkbox" name="csat_enabled" value="1" <?= $config->enabled ? 'checked' : '' ?> style="margin-top:0.25rem;">
                    <div>
                        <strong style="font-size:1.05rem;">CSAT-Feedback-Loop global aktivieren</strong>
                        <div class="text-muted" style="font-size:0.85rem;margin-top:0.25rem;line-height:1.4;">
                            Zentraler Hauptschalter. Wenn deaktiviert, werden systemweit keinerlei Feedback-Einladungen versendet (Standard: deaktiviert).
                        </div>
                    </div>
                </label>
            </div>

            <div class="grid-two-col mb-md">
                <div class="form-group">
                    <label for="token_validity_days">Link-Gültigkeit (Tage) *</label>
                    <input type="number" id="token_validity_days" name="token_validity_days" class="form-control"
                           min="1" max="90" required value="<?= e($config->tokenValidityDays) ?>">
                    <small class="text-muted">Gültigkeitsdauer des Einmal-Feedback-Links (Standard: 7 Tage).</small>
                </div>

                <div class="form-group">
                    <label for="cooldown_days">Cooldown je Melder (Tage) *</label>
                    <input type="number" id="cooldown_days" name="cooldown_days" class="form-control"
                           min="0" max="365" required value="<?= e($config->cooldownDays) ?>">
                    <small class="text-muted">Sperrfrist gegen Umfrage-Müdigkeit (0 = immer senden, Standard: 14 Tage).</small>
                </div>
            </div>

            <div class="form-group mb-md">
                <label for="default_sample_rate">Stichprobenquote (%) *</label>
                <input type="number" id="default_sample_rate" name="default_sample_rate" class="form-control"
                       min="1" max="100" required value="<?= e($config->defaultSampleRate) ?>" style="max-width:200px;">
                <small class="text-muted">Prozentsatz der berechtigten gelösten Tickets, für die Feedback angefordert wird (1–100 %, Standard: 100 %).</small>
            </div>

            <div style="background:var(--bg-subtle,#f8fafc);padding:1rem;border-radius:6px;border:1px solid var(--border-color,#e2e8f0);margin-top:1rem;">
                <div style="font-weight:600;font-size:0.88rem;margin-bottom:0.25rem;display:flex;align-items:center;gap:0.4rem;">
                    <?= svg_icon('info', ['style' => 'width:16px;height:16px;']) ?> 3-stufige Kaskaden-Steuerung
                </div>
                <div class="text-muted" style="font-size:0.8rem;line-height:1.4;">
                    1. <strong>Global:</strong> Dieser Hauptschalter muss aktiv sein.<br>
                    2. <strong>Service-Center:</strong> In der <a href="/admin/service-centers">Service-Center-Verwaltung</a> muss CSAT für das zuständige Center freigeschaltet sein.<br>
                    3. <strong>Leistung:</strong> Bei Vorlagen-Tickets muss in der jeweiligen <a href="/admin/templates">Katalog-Leistung</a> das CSAT-Häkchen gesetzt sein.
                </div>
            </div>
        </fieldset>

        <div class="flex-between">
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('check') ?> Einstellungen speichern
            </button>
            <a href="/admin/csat" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>
