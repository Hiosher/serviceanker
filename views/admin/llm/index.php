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
            <h2>KI-Assistent</h2>
        </div>
        <div class="filter-actions">
            <a href="/" class="btn btn-outline btn-sm">&larr; Zurück</a>
        </div>
    </div>
</div>

<!-- KPI-Karten für Ticket-Deflection -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Lösungsquote</div>
        <div class="stat-value" style="color:var(--color-success,#16a34a);"><?= e($stats['deflection_rate_pct']) ?>%</div>
        <div class="stat-meta">Über Wissensdatenbank &amp; Katalog</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Gelöst durch Wissensdatenbank</div>
        <div class="stat-value"><?= e($stats['resolved_by_kb']) ?></div>
        <div class="stat-meta">Ohne neues Ticket</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">Vorlagen ausgewählt</div>
        <div class="stat-value"><?= e($stats['service_selected']) ?></div>
        <div class="stat-meta">Über Formularvorlagen</div>
    </div>

    <div class="card stat-card">
        <div class="stat-label">KI-Suchläufe</div>
        <div class="stat-value"><?= e($stats['llm_boosted']) ?></div>
        <div class="stat-meta">Von <?= e($stats['total']) ?> Suchen</div>
    </div>
</div>

<div class="grid-two-col">
    <!-- Konfigurationsformular -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h3>Konfiguration</h3>
            </div>
            <div>
                <?php if ($config->isEnabled): ?>
                    <span class="badge badge-success">Aktiv</span>
                <?php else: ?>
                    <span class="badge badge-secondary">Inaktiv</span>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="/admin/llm" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group p-3" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
                <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-weight:600;margin:0;">
                    <input type="checkbox" name="is_enabled" value="1" <?= $config->isEnabled ? 'checked' : '' ?> style="width:1.2rem;height:1.2rem;">
                    <span>KI-gestützte Suche aktivieren</span>
                </label>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="provider">Anbieter *</label>
                    <select id="provider" name="provider" class="form-control" required>
                        <?php foreach ($providers as $p): ?>
                            <option value="<?= e($p->value) ?>" <?= $config->provider === $p ? 'selected' : '' ?>>
                                <?= e($p->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="api_url">API-Adresse *</label>
                    <input type="url" id="api_url" name="api_url" class="form-control" required
                           value="<?= e($config->apiUrl) ?>"
                           placeholder="http://localhost:11434">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="model_name">Modell *</label>
                    <input type="text" id="model_name" name="model_name" class="form-control" required
                           value="<?= e($config->modelName) ?>"
                           placeholder="z.B. llama3.2, mistral, phi3">
                </div>

                <div class="form-group">
                    <label for="api_key">API-Schlüssel (optional)</label>
                    <input type="password" id="api_key" name="api_key" class="form-control"
                           value="<?= e($config->apiKey ?? '') ?>"
                           placeholder="Nur bei gesicherten Gateways erforderlich">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="timeout_seconds">Timeout in Sekunden *</label>
                    <input type="number" id="timeout_seconds" name="timeout_seconds" class="form-control" min="1" max="15" required
                           value="<?= e($config->timeoutSeconds) ?>">
                </div>

                <div class="form-group">
                    <label for="temperature">Temperatur *</label>
                    <input type="number" id="temperature" name="temperature" class="form-control" min="0.0" max="1.0" step="0.05" required
                           value="<?= e(number_format($config->temperature, 2, '.', '')) ?>">
                    <small class="text-muted">Werte zwischen 0,0 und 1,0.</small>
                </div>
            </div>

            <div class="form-group">
                <label for="system_prompt">System-Prompt</label>
                <textarea id="system_prompt" name="system_prompt" class="form-control" rows="4"
                          placeholder="Instruktionen für das Modell..."><?= e($config->systemPrompt ?? '') ?></textarea>
            </div>

            <div class="filter-actions mt-3">
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>

    <!-- Diagnose- & Test-Panel -->
    <div class="card">
        <div class="card-header">
            <h3>Verbindungstest</h3>
        </div>

        <div class="p-3 mb-4" style="background:var(--bg-subtle,#f8fafc);border-radius:6px;border:1px solid var(--border-color,#e2e8f0);">
            <div class="flex-between mb-2">
                <strong>Status:</strong>
                <span id="test-status-badge">
                    <?php if ($config->lastTestStatus === 'success'): ?>
                        <span class="badge badge-success">Erfolgreich erreichbar</span>
                    <?php elseif ($config->lastTestStatus === 'model_not_found'): ?>
                        <span class="badge badge-warning">Modell nicht gefunden</span>
                    <?php elseif ($config->lastTestStatus !== null): ?>
                        <span class="badge badge-danger">Fehlgeschlagen</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Nicht getestet</span>
                    <?php endif; ?>
                </span>
            </div>

            <div class="text-muted small mb-2" id="test-timestamp">
                Zeitpunkt: <?= $config->lastTestedAt ? e(\App\Core\View::formatLocal($config->lastTestedAt, 'd.m.Y H:i:s')) : 'Nie' ?>
            </div>

            <div id="test-message-box" class="p-2 rounded font-monospace small" style="background:#fff;border:1px solid #cbd5e1;min-height:48px;">
                <?= e($config->lastTestMessage ?? 'Kein Test durchgeführt.') ?>
            </div>
        </div>

        <div class="mb-4">
            <button type="button" class="btn btn-secondary w-100" id="btn-test-connection">
                <span id="btn-test-spinner" style="display:none;"><?= svg_icon('spinner', ['class' => 'icon icon-spin', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;']) ?> </span>
                <span>Verbindung testen</span>
            </button>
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

    const svgCheck = '<?= addslashes(svg_icon('check', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';
    const svgWarning = '<?= addslashes(svg_icon('warning', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';
    const svgX = '<?= addslashes(svg_icon('x-circle', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';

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
                badgeContainer.innerHTML = '<span class="badge badge-success">' + svgCheck + 'Erfolgreich erreichbar</span>';
                messageBox.textContent = data.data.message || 'Verbindung erfolgreich.';
                messageBox.style.color = 'var(--success)';
                timestampBox.textContent = 'Zuletzt geprüft: ' + now;
            } else {
                const errStatus = (data.data && data.data.status) || 'connection_failed';
                if (errStatus === 'model_not_found') {
                    badgeContainer.innerHTML = '<span class="badge badge-warning">' + svgWarning + 'Modell nicht gefunden</span>';
                } else {
                    badgeContainer.innerHTML = '<span class="badge badge-danger">' + svgX + 'Verbindung fehlgeschlagen</span>';
                }
                messageBox.textContent = data.error || (data.data && data.data.message) || 'Fehler beim Verbindungsaufbau.';
                messageBox.style.color = 'var(--danger)';
                timestampBox.textContent = 'Zuletzt geprüft: ' + now;
            }
        } catch (err) {
            badgeContainer.innerHTML = '<span class="badge badge-danger">' + svgX + 'Netzwerkfehler</span>';
            messageBox.textContent = 'Netzwerkfehler beim Aufruf der Test-API: ' + err.message;
            messageBox.style.color = 'var(--danger)';
        } finally {
            btnTest.disabled = false;
            spinner.style.display = 'none';
        }
    });
});
</script>
