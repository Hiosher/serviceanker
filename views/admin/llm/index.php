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
 * @var list<\App\Enums\AiTask> $tasks
 * @var array<string, \App\Models\AiTaskConfiguration> $taskConfigs
 * @var bool $isAiModuleEnabled
 * @var list<\App\DTOs\AiModelDto> $installedModels
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2><?= svg_icon('sparkles', ['style' => 'width:20px;height:20px;vertical-align:-3px;margin-right:6px;']) ?> Künstliche Intelligenz &amp; LLM-Core</h2>
        </div>
        <div class="filter-actions">
            <a href="/admin/modules" class="btn btn-outline btn-sm">Modulverwaltung</a>
            <a href="/admin/settings" class="btn btn-outline btn-sm">&larr; Systemeinstellungen</a>
        </div>
    </div>
</div>

<?php if (!$isAiModuleEnabled): ?>
    <div class="alert alert-warning mb-lg" style="display:flex;align-items:center;gap:0.75rem;padding:1rem;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;color:#92400e;">
        <?= svg_icon('warning', ['style' => 'width:24px;height:24px;flex-shrink:0;color:#d97706;']) ?>
        <div>
            <strong>Hinweis:</strong> Das Modul <em>Künstliche Intelligenz &amp; LLM-Assistenz</em> (<code>SystemModule::AI_ASSISTANT</code>) ist derzeit global deaktiviert. 
            Alle KI-Funktionen im Ticket- und Melder-Portal fallen transparent auf manuelle Standardabläufe zurück (Graceful Degradation).
            <a href="/admin/modules" style="color:#b45309;font-weight:600;text-decoration:underline;margin-left:0.5rem;">Jetzt in der Modulverwaltung aktivieren &rarr;</a>
        </div>
    </div>
<?php endif; ?>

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

<div class="grid-two-col mb-lg">
    <!-- Globale Provider-Konfiguration -->
    <div class="card">
        <div class="card-header flex-between">
            <div>
                <h3>Globale Provider-Basis</h3>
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
                    <span>KI-Unterstützung im Gesamtsystem aktivieren</span>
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
                    <label for="model_name">Standard-Modell *</label>
                    <input type="text" id="model_name" name="model_name" class="form-control" list="models-datalist" required
                           value="<?= e($config->modelName) ?>"
                           placeholder="z.B. llama3.2, mistral, phi3">
                </div>

                <div class="form-group">
                    <label for="api_key">API-Schlüssel (optional)</label>
                    <input type="password" id="api_key" name="api_key" class="form-control"
                           value="<?= e($config->apiKey ?? '') ?>"
                           placeholder="Nur bei externen APIs erforderlich">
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
                </div>
            </div>

            <div class="form-group">
                <label for="system_prompt">Standard-Prompt (Fallback)</label>
                <textarea id="system_prompt" name="system_prompt" class="form-control" rows="2"
                          placeholder="Standard-Instruktionen..."><?= e($config->systemPrompt ?? '') ?></textarea>
            </div>

            <div class="filter-actions mt-3">
                <button type="submit" class="btn btn-primary">Globale Einstellungen speichern</button>
            </div>
        </form>
    </div>

    <!-- Diagnose- & Test-Panel -->
    <div class="card">
        <div class="card-header">
            <h3>Verbindungstest &amp; Modell-Katalog</h3>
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

        <div class="mb-4 flex-between" style="gap:0.75rem;">
            <button type="button" class="btn btn-secondary flex-1" id="btn-test-connection">
                <span id="btn-test-spinner" style="display:none;"><?= svg_icon('spinner', ['class' => 'icon icon-spin', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;']) ?> </span>
                <span>Verbindung testen</span>
            </button>
            <button type="button" class="btn btn-outline" id="btn-fetch-models">
                <?= svg_icon('refresh', ['style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;']) ?>
                <span>Modelle abrufen</span>
            </button>
        </div>

        <!-- Gefundene Modelle -->
        <div id="models-list-card" style="background:#fff;border:1px solid var(--border-color,#e2e8f0);border-radius:6px;padding:0.75rem;">
            <div class="small font-weight-bold mb-2 text-muted">INSTALLIERTE MODELLE IM PROVIDER:</div>
            <div id="models-badges-container" style="display:flex;flex-wrap:wrap;gap:0.4rem;">
                <?php if (!empty($installedModels)): ?>
                    <?php foreach ($installedModels as $im): ?>
                        <span class="badge badge-outline" style="cursor:pointer;" title="Klicken zum Übernehmen" onclick="selectModel('<?= e($im->name) ?>')">
                            <?= e($im->name) ?><?= $im->size ? ' (' . e($im->size) . ')' : '' ?>
                        </span>
                    <?php endforeach; ?>
                <?php else: ?>
                    <span class="text-muted small">Klicken Sie auf <em>„Modelle abrufen“</em> zur Live-Erkennung.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Datalist für bequeme Modell-Auswahl -->
<datalist id="models-datalist">
    <?php foreach ($installedModels as $im): ?>
        <option value="<?= e($im->name) ?>"><?= $im->size ? e($im->size) : '' ?></option>
    <?php endforeach; ?>
</datalist>

<!-- Aufgabenspezifische KI-Profile (F-027) -->
<div class="card mb-lg">
    <div class="card-header">
        <h3>Aufgabenspezifische KI-Profile &amp; Prompt-Konfiguration</h3>
    </div>
    <div class="p-3" style="background:var(--bg-subtle,#f8fafc);border-bottom:1px solid var(--border-color,#e2e8f0);font-size:0.9rem;color:var(--text-muted);">
        Jede Fachaufgabe kann mit eigenem Sprachmodell, eigener Temperatur, Token-Länge und maßgeschneidertem System-Prompt betrieben werden.
    </div>
</div>

<div style="display:flex;flex-direction:column;gap:1.5rem;">
    <?php foreach ($tasks as $task): ?>
        <?php 
            $tc = $taskConfigs[$task->value] ?? null;
            $isEnabled = $tc ? $tc->isEnabled : true;
            $modelName = $tc ? $tc->modelName : $task->defaultModel();
            $temperature = $tc ? $tc->temperature : $task->defaultTemperature();
            $maxTokens = $tc ? $tc->maxTokens : $task->defaultMaxTokens();
            $timeout = $tc ? $tc->timeoutSeconds : $task->defaultTimeoutSeconds();
            $systemPrompt = $tc ? $tc->systemPrompt : $task->defaultSystemPrompt();
            $taskApiUrl = $tc ? ($tc->apiUrl ?? '') : '';
        ?>
        <div class="card" id="task-<?= e($task->value) ?>">
            <div class="card-header flex-between" style="background:var(--bg-subtle,#f8fafc);border-bottom:1px solid var(--border-color,#e2e8f0);">
                <div>
                    <h4 style="margin:0 0 0.25rem 0;">
                        <?= svg_icon('sparkles', ['style' => 'width:16px;height:16px;vertical-align:-2px;color:var(--primary);margin-right:6px;']) ?>
                        <?= e($task->label()) ?>
                        <code style="font-size:0.8rem;background:rgba(0,0,0,0.05);padding:2px 6px;border-radius:4px;margin-left:6px;"><?= e($task->value) ?></code>
                    </h4>
                    <div class="text-muted small"><?= e($task->description()) ?></div>
                </div>
                <div>
                    <?php if ($isEnabled): ?>
                        <span class="badge badge-success">Aktiv</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">Deaktiviert</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card-body p-4">
                <form method="post" action="/admin/llm/task" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="hidden" name="task_key" value="<?= e($task->value) ?>">

                    <div class="form-group mb-3">
                        <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;font-weight:600;margin:0;">
                            <input type="checkbox" name="is_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?> style="width:1.15rem;height:1.15rem;">
                            <span>Diese Aufgabe aktivieren</span>
                        </label>
                    </div>

                    <div class="grid-three-col" style="display:grid;grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));gap:1rem;">
                        <div class="form-group">
                            <label for="model_<?= e($task->value) ?>">Modell *</label>
                            <input type="text" id="model_<?= e($task->value) ?>" name="model_name" class="form-control" list="models-datalist" required
                                   value="<?= e($modelName) ?>" placeholder="<?= e($task->defaultModel()) ?>">
                            <small class="text-muted">Standard: <code><?= e($task->defaultModel()) ?></code></small>
                        </div>

                        <div class="form-group">
                            <label for="temp_<?= e($task->value) ?>">Temperatur: <span id="temp_val_<?= e($task->value) ?>" style="font-weight:bold;"><?= e(number_format($temperature, 2, '.', '')) ?></span></label>
                            <input type="range" id="temp_<?= e($task->value) ?>" name="temperature" class="form-control" min="0.0" max="1.0" step="0.05"
                                   value="<?= e($temperature) ?>" oninput="document.getElementById('temp_val_<?= e($task->value) ?>').textContent = parseFloat(this.value).toFixed(2)">
                            <small class="text-muted">Niedrig = deterministisch, Hoch = kreativ</small>
                        </div>

                        <div class="form-group">
                            <label for="tokens_<?= e($task->value) ?>">Max Tokens *</label>
                            <input type="number" id="tokens_<?= e($task->value) ?>" name="max_tokens" class="form-control" min="20" max="4096" required
                                   value="<?= e($maxTokens) ?>">
                        </div>

                        <div class="form-group">
                            <label for="timeout_<?= e($task->value) ?>">Timeout (Sek.) *</label>
                            <input type="number" id="timeout_<?= e($task->value) ?>" name="timeout_seconds" class="form-control" min="1" max="30" required
                                   value="<?= e($timeout) ?>">
                        </div>
                    </div>

                    <div class="form-group mt-3">
                        <div class="flex-between mb-1">
                            <label for="prompt_<?= e($task->value) ?>" style="font-weight:600;margin:0;">System-Prompt *</label>
                            <div class="small text-muted">
                                Verfügbare Variablen (Klicken zum Einfügen):
                            </div>
                        </div>

                        <!-- Klickbare Variablen-Badges -->
                        <div class="mb-2" style="display:flex;flex-wrap:wrap;gap:0.35rem;">
                            <?php foreach ($task->supportedVariables() as $var): ?>
                                <button type="button" class="badge badge-outline" style="cursor:pointer;border:1px dashed var(--primary);color:var(--primary);background:rgba(37,99,235,0.05);"
                                        onclick="insertVariable('prompt_<?= e($task->value) ?>', '<?= e($var) ?>')">
                                    <?= e($var) ?>
                                </button>
                            <?php endforeach; ?>
                        </div>

                        <textarea id="prompt_<?= e($task->value) ?>" name="system_prompt" class="form-control font-monospace" rows="4" required><?= e($systemPrompt) ?></textarea>
                    </div>

                    <div class="flex-between mt-3" style="gap:0.5rem;flex-wrap:wrap;">
                        <div>
                            <button type="submit" class="btn btn-primary btn-sm">Profil speichern</button>
                            <button type="button" class="btn btn-outline btn-sm" onclick="toggleTestRunner('<?= e($task->value) ?>')">
                                <?= svg_icon('zap', ['style' => 'width:12px;height:12px;vertical-align:-1px;margin-right:2px;']) ?>
                                Testlauf simulieren
                            </button>
                        </div>
                        <div>
                            <button type="button" class="btn btn-outline btn-sm text-danger" onclick="confirmResetPrompt('<?= e($task->value) ?>')">
                                Auf Standard-Prompt zurücksetzen
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Verstecktes Reset-Formular -->
                <form id="form-reset-<?= e($task->value) ?>" method="post" action="/admin/llm/task/reset-prompt" style="display:none;">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <input type="hidden" name="task_key" value="<?= e($task->value) ?>">
                </form>

                <!-- Inline Test-Simulator -->
                <div id="test-runner-<?= e($task->value) ?>" class="mt-4 p-3 rounded" style="display:none;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#e2e8f0);">
                    <div class="flex-between mb-2">
                        <strong>Testlauf für <?= e($task->label()) ?></strong>
                        <button type="button" class="btn btn-sm btn-outline" onclick="toggleTestRunner('<?= e($task->value) ?>')">&times; Schließen</button>
                    </div>
                    <div class="form-group mb-2">
                        <label for="sample_input_<?= e($task->value) ?>" class="small">Beispieleingabe / Meldertext:</label>
                        <input type="text" id="sample_input_<?= e($task->value) ?>" class="form-control" 
                               value="Der Drucker im Büro 204 reagiert nicht mehr und zeigt Fehlercode 50.1 an.">
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-run-test-<?= e($task->value) ?>" onclick="runTaskTest('<?= e($task->value) ?>')">
                        Test ausführen
                    </button>

                    <div id="test-output-<?= e($task->value) ?>" class="mt-3 p-3 rounded font-monospace small" style="display:none;background:#fff;border:1px solid #cbd5e1;white-space:pre-wrap;"></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
function selectModel(modelName) {
    const input = document.getElementById('model_name');
    if (input) {
        input.value = modelName;
    }
}

function insertVariable(textareaId, variableName) {
    const textarea = document.getElementById(textareaId);
    if (!textarea) return;

    const startPos = textarea.selectionStart;
    const endPos = textarea.selectionEnd;
    const value = textarea.value;

    textarea.value = value.substring(0, startPos) + variableName + value.substring(endPos);
    textarea.focus();
    textarea.selectionStart = textarea.selectionEnd = startPos + variableName.length;
}

async function confirmResetPrompt(taskKey) {
    const ok = window.ServiceAnker?.confirm
        ? await window.ServiceAnker.confirm('Möchten Sie den System-Prompt dieser Aufgabe wirklich auf die Werkseinstellung zurücksetzen?', {
            title: 'System-Prompt zurücksetzen',
            confirmText: 'Zurücksetzen',
            type: 'warning'
        })
        : confirm('Möchten Sie den System-Prompt dieser Aufgabe wirklich auf die Werkseinstellung zurücksetzen?');

    if (ok) {
        document.getElementById('form-reset-' + taskKey).submit();
    }
}

function toggleTestRunner(taskKey) {
    const box = document.getElementById('test-runner-' + taskKey);
    if (!box) return;
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
}

async function runTaskTest(taskKey) {
    const btn = document.getElementById('btn-run-test-' + taskKey);
    const input = document.getElementById('sample_input_<?= e($task->value) ?>') || document.getElementById('sample_input_' + taskKey);
    const output = document.getElementById('test-output-' + taskKey);
    if (!input || !output) return;

    btn.disabled = true;
    btn.textContent = 'Verarbeite...';
    output.style.display = 'block';
    output.textContent = 'Sende Anfrage an Modell...';
    output.style.color = 'var(--text-muted)';

    try {
        const csrfToken = '<?= e(\App\Core\Session::getCsrfToken()) ?>';
        const res = await fetch('/api/admin/llm/test-task', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                _csrf_token: csrfToken,
                task_key: taskKey,
                sample_input: input.value
            })
        });

        const data = await res.json();
        if (data.success && data.data) {
            output.style.color = 'var(--text-main)';
            let outText = 'Modell: ' + data.data.model_used + ' (Dauer: ' + data.data.duration_ms + 'ms)\n\n';
            if (data.data.structured_data) {
                outText += JSON.stringify(data.data.structured_data, null, 2);
            } else {
                outText += data.data.text_result || '(Keine Textausgabe)';
            }
            output.textContent = outText;
        } else {
            output.style.color = 'var(--danger)';
            output.textContent = 'Fehler: ' + (data.error || (data.data && data.data.error) || 'Unbekannter Fehler');
        }
    } catch (err) {
        output.style.color = 'var(--danger)';
        output.textContent = 'Netzwerkfehler: ' + err.message;
    } finally {
        btn.disabled = false;
        btn.textContent = 'Test ausführen';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const btnTest = document.getElementById('btn-test-connection');
    const btnFetchModels = document.getElementById('btn-fetch-models');
    const spinner = document.getElementById('btn-test-spinner');
    const badgeContainer = document.getElementById('test-status-badge');
    const messageBox = document.getElementById('test-message-box');
    const timestampBox = document.getElementById('test-timestamp');
    const badgesContainer = document.getElementById('models-badges-container');
    const datalist = document.getElementById('models-datalist');

    const svgCheck = '<?= addslashes(svg_icon('check', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';
    const svgWarning = '<?= addslashes(svg_icon('warning', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';
    const svgX = '<?= addslashes(svg_icon('x-circle', ['class' => 'icon', 'style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?>';

    if (btnTest) {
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
    }

    if (btnFetchModels) {
        btnFetchModels.addEventListener('click', async function() {
            btnFetchModels.disabled = true;
            btnFetchModels.textContent = 'Lade Modelle...';

            try {
                const res = await fetch('/api/admin/llm/models', {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (data.success && data.data && data.data.models) {
                    badgesContainer.innerHTML = '';
                    datalist.innerHTML = '';
                    if (data.data.models.length === 0) {
                        badgesContainer.innerHTML = '<span class="text-muted small">Keine installierten Modelle gefunden.</span>';
                    } else {
                        data.data.models.forEach(function(m) {
                            const span = document.createElement('span');
                            span.className = 'badge badge-outline';
                            span.style.cursor = 'pointer';
                            span.title = 'Klicken zum Übernehmen';
                            span.textContent = m.name + (m.size ? ' (' + m.size + ')' : '');
                            span.onclick = function() { selectModel(m.name); };
                            badgesContainer.appendChild(span);

                            const opt = document.createElement('option');
                            opt.value = m.name;
                            if (m.size) opt.textContent = m.size;
                            datalist.appendChild(opt);
                        });
                    }
                }
            } catch (e) {
                if (window.ServiceAnker?.toast?.error) {
                    window.ServiceAnker.toast.error('Fehler beim Abruf der Modelle: ' + e.message);
                } else {
                    console.error('Fehler beim Abruf der Modelle:', e);
                }
            } finally {
                btnFetchModels.disabled = false;
                btnFetchModels.innerHTML = '<?= addslashes(svg_icon('refresh', ['style' => 'width:14px;height:14px;vertical-align:-2px;margin-right:4px;'])) ?> <span>Modelle abrufen</span>';
            }
        });
    }
});
</script>
