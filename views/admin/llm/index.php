<?php
/**
 * @var \App\Models\LlmConfiguration $config
 * @var array{
 *     total: int,
 *     resolved_by_kb: int,
 *     service_selected: int,
 *     incident_created: int,
 *     abandoned: int,
 *     llm_boosted: int,
 *     deflection_rate_pct: float
 * } $stats
 * @var list<\App\Enums\LlmProvider> $providers
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Intelligenter Melder-Einstieg &amp; KI / LLM (Ollama)</h2>
            <p class="text-muted">
                Konfiguration der lokalen Sprachmodellanbindung (Ollama / On-Premise) für Intent-Erkennung,
                Schlagwortextraktion und automatisierte Ticket-Deflection nach ITIL Continual Improvement.
            </p>
        </div>
        <div class="filter-actions">
            <a href="/" class="btn btn-outline btn-sm">&larr; Zurück zum Dashboard</a>
        </div>
    </div>
</div>

<!-- KPI-Karten für Ticket-Deflection -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Deflection-Erfolgsquote</div>
        <div class="stat-value" style="color:var(--color-success,#16a34a);"><?= e($stats['deflection_rate_pct']) ?>%</div>
        <div class="stat-meta">Vermeidungsrate über KB &amp; Katalog</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Gelöst durch Wissensdatenbank</div>
        <div class="stat-value"><?= e($stats['resolved_by_kb']) ?></div>
        <div class="stat-meta">Selbsthilfe ohne Support-Ticket</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Katalog-Vorlagen ausgewählt</div>
        <div class="stat-value"><?= e($stats['service_selected']) ?></div>
        <div class="stat-meta">Direkt in strukturierte Formulare geleitet</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">KI-unterstützte Suchläufe</div>
        <div class="stat-value"><?= e($stats['llm_boosted']) ?></div>
        <div class="stat-meta">Von insgesamt <?= e($stats['total']) ?> Einstiegs-Suchen</div>
    </div>
</div>

<div class="grid-two-col">
    <!-- Konfigurationsformular -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h3>LLM-Backend &amp; Modellkonfiguration</h3>
                <small class="text-muted">Revisionssicher protokolliert im Audit-Trail</small>
            </div>
            <div>
                <?php if ($config->isEnabled): ?>
                    <span class="badge badge-success">● KI Aktiviert</span>
                <?php else: ?>
                    <span class="badge badge-secondary">○ KI Inaktiv (Reine SQL-Suche)</span>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="/admin/llm" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group p-3" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-weight:600;margin:0;">
                    <input type="checkbox" name="is_enabled" value="1" <?= $config->isEnabled ? 'checked' : '' ?> style="width:1.2rem;height:1.2rem;">
                    <span>LLM-gestützte Intent-Erkennung &amp; semantische Schlagwortextraktion aktivieren</span>
                </label>
                <small class="text-muted" style="display:block;margin-top:0.35rem;margin-left:1.8rem;">
                    Hinweis: Bei Deaktivierung oder Nichterreichbarkeit arbeitet das Suchfeld nahtlos über optimierten SQL-Volltextabgleich.
                </small>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="provider">Provider / Schnittstelle *</label>
                    <select id="provider" name="provider" class="form-control" required>
                        <?php foreach ($providers as $p): ?>
                            <option value="<?= e($p->value) ?>" <?= $config->provider === $p ? 'selected' : '' ?>>
                                <?= e($p->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="api_url">API-Endpunkt (URL) *</label>
                    <input type="url" id="api_url" name="api_url" class="form-control" required
                           value="<?= e($config->apiUrl) ?>"
                           placeholder="http://localhost:11434">
                    <small class="text-muted">Standard für lokalen Ollama-Daemon: <code>http://localhost:11434</code></small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="model_name">Modellname *</label>
                    <input type="text" id="model_name" name="model_name" class="form-control" required
                           value="<?= e($config->modelName) ?>"
                           placeholder="z.B. llama3.2, mistral, phi3">
                    <small class="text-muted">Modell muss in Ollama installiert sein (<code>ollama pull &lt;modell&gt;</code>).</small>
                </div>

                <div class="form-group">
                    <label for="api_key">API-Key / Bearer-Token (optional)</label>
                    <input type="password" id="api_key" name="api_key" class="form-control"
                           value="<?= e($config->apiKey ?? '') ?>"
                           placeholder="Nur bei gesicherten Gateways erforderlich">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="timeout_seconds">Harter Timeout (Sekunden) *</label>
                    <input type="number" id="timeout_seconds" name="timeout_seconds" class="form-control" min="1" max="15" required
                           value="<?= e($config->timeoutSeconds) ?>">
                    <small class="text-muted">Empfohlen: 1 bis 2 Sekunden, um Latenzen für Melder auszuschließen.</small>
                </div>

                <div class="form-group">
                    <label for="temperature">Temperatur (Kreativität vs. Determinismus) *</label>
                    <input type="number" id="temperature" name="temperature" class="form-control" min="0.0" max="1.0" step="0.05" required
                           value="<?= e(number_format($config->temperature, 2, '.', '')) ?>">
                    <small class="text-muted">Niedrige Werte (0.05 – 0.15) für präzise Klassifikation.</small>
                </div>
            </div>

            <div class="form-group">
                <label for="system_prompt">System-Prompt für Intent &amp; Keyword-Extraktion</label>
                <textarea id="system_prompt" name="system_prompt" class="form-control" rows="4"
                          placeholder="Instruktionen für das LLM..."><?= e($config->systemPrompt ?? '') ?></textarea>
                <small class="text-muted">
                    Das System erwartet vom Sprachmodell kompaktes JSON mit den Schlüsseln <code>intent</code> (incident oder service_request) und <code>keywords</code> (Array von Schlagwörtern).
                </small>
            </div>

            <div class="filter-actions mt-3">
                <button type="submit" class="btn btn-primary">Konfiguration revisionssicher speichern</button>
            </div>
        </form>
    </div>

    <!-- Diagnose- & Test-Panel -->
    <div class="card">
        <div class="card-header">
            <h3>Konnektivitäts- &amp; Modell-Diagnose</h3>
        </div>

        <div class="p-3 mb-4" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
            <div class="flex-between mb-2">
                <strong>Letzter Verbindungstest:</strong>
                <span id="test-status-badge">
                    <?php if ($config->lastTestStatus === 'success'): ?>
                        <span class="badge badge-success">✅ Erfolgreich erreichbar</span>
                    <?php elseif ($config->lastTestStatus === 'model_not_found'): ?>
                        <span class="badge badge-warning">⚠️ Modell nicht gefunden</span>
                    <?php elseif ($config->lastTestStatus !== null): ?>
                        <span class="badge badge-danger">❌ Verbindung fehlgeschlagen</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Noch nicht getestet</span>
                    <?php endif; ?>
                </span>
            </div>

            <div class="text-muted small mb-2" id="test-timestamp">
                Zeitpunkt: <?= $config->lastTestedAt ? e($config->lastTestedAt->format('d.m.Y H:i:s')) . ' UTC' : 'Nie' ?>
            </div>

            <div id="test-message-box" class="p-2 rounded font-monospace small" style="background:#fff;border:1px solid #cbd5e1;min-height:48px;">
                <?= e($config->lastTestMessage ?? 'Klicken Sie auf "Verbindung testen", um die Erreichbarkeit des Ollama-Daemons und das Vorhandensein des Modells live zu validieren.') ?>
            </div>
        </div>

        <div class="mb-4">
            <button type="button" class="btn btn-secondary w-100" id="btn-test-connection">
                <span id="btn-test-spinner" style="display:none;">⏳ </span>
                <span>🔌 Verbindung testen &amp; Modell prüfen</span>
            </button>
        </div>

        <div class="border-top pt-3">
            <h4 class="h6 mb-2">Datenschutz &amp; DSGVO (On-Premise First)</h4>
            <ul class="text-muted small ps-3 mb-0" style="line-height:1.6;">
                <li><strong>Lokale Datenhoheit:</strong> Durch Ausführung lokaler Modelle via Ollama verlassen Freitexte und Melder-Eingaben zu keinem Zeitpunkt das Unternehmensnetzwerk.</li>
                <li><strong>Resilienz-Garantie:</strong> Sollte der Ollama-Daemon überlastet sein oder die Antwortzeit das Timeout-Limit überschreiten, greift die Anwendung ohne Verzögerung geräuschlos auf die SQL-Volltextsuche zurück.</li>
            </ul>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnTest = document.getElementById('btn-test-connection');
    const spinner = document.getElementById('btn-test-spinner');
    const badgeContainer = document.getElementById('test-status-badge');
    const messageBox = document.getElementById('test-message-box');
    const timestampBox = document.getElementById('test-timestamp');

    if (!btnTest) return;

    btnTest.addEventListener('click', async function() {
        btnTest.disabled = true;
        spinner.style.display = 'inline';
        messageBox.textContent = 'Prüfe Verbindung zu Ollama und Modellverfügbarkeit...';

        try {
            const csrfToken = '<?= e(\App\Core\Session::getCsrfToken()) ?>';
            const res = await fetch('/api/admin/llm/test-connection', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken
                },
                body: JSON.stringify({ _csrf_token: csrfToken })
            });

            const data = await res.json();
            const now = new Date().toLocaleTimeString();

            if (data.success && data.data) {
                badgeContainer.innerHTML = '<span class="badge badge-success">✅ Erfolgreich erreichbar</span>';
                messageBox.textContent = data.data.message || 'Verbindung erfolgreich.';
                messageBox.style.color = '#15803d';
                timestampBox.textContent = 'Zuletzt geprüft: ' + now;
            } else {
                const errStatus = (data.data && data.data.status) || 'connection_failed';
                if (errStatus === 'model_not_found') {
                    badgeContainer.innerHTML = '<span class="badge badge-warning">⚠️ Modell nicht gefunden</span>';
                } else {
                    badgeContainer.innerHTML = '<span class="badge badge-danger">❌ Verbindung fehlgeschlagen</span>';
                }
                messageBox.textContent = data.error || (data.data && data.data.message) || 'Fehler beim Verbindungsaufbau.';
                messageBox.style.color = '#b91c1c';
                timestampBox.textContent = 'Zuletzt geprüft: ' + now;
            }
        } catch (err) {
            badgeContainer.innerHTML = '<span class="badge badge-danger">❌ Netzwerkfehler</span>';
            messageBox.textContent = 'Netzwerkfehler beim Aufruf der Test-API: ' + err.message;
            messageBox.style.color = '#b91c1c';
        } finally {
            btnTest.disabled = false;
            spinner.style.display = 'none';
        }
    });
});
</script>
