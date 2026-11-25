<?php
declare(strict_types=1);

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
use App\Core\Session;

$csrfToken = Session::getCsrfToken();
?>
<div id="llm-admin-root" data-admin-integrations="true">
    <div class="adm-int-toolbar">
        <div class="adm-int-heading-icon">
            <?= svg_icon('sparkles', ['class' => 'text-primary']) ?>
            <h2>Künstliche Intelligenz &amp; LLM-Core</h2>
        </div>
        <div class="action-group">
            <a href="/admin/modules" class="btn btn-outline btn-sm">
                <?= svg_icon('sliders') ?> Modulverwaltung
            </a>
            <a href="/admin/settings" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> Systemeinstellungen
            </a>
        </div>
    </div>

    <?php if (!$isAiModuleEnabled): ?>
        <div class="alert alert-warning mb-lg adm-llm-module-alert">
            <?= svg_icon('warning', ['class' => 'adm-llm-alert-icon']) ?>
            <div>
                <strong>Hinweis:</strong> Das Modul <em>Künstliche Intelligenz &amp; LLM-Assistenz</em> (<code class="text-mono">SystemModule::AI_ASSISTANT</code>) ist derzeit global deaktiviert.
                Alle KI-Funktionen im Ticket- und Melder-Portal fallen automatisch auf manuelle Standardabläufe zurück.
                <a href="/admin/modules" class="adm-llm-alert-link">
                    Jetzt in der Modulverwaltung aktivieren <?= svg_icon('arrow-right') ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid-stats mb-lg">
        <div class="card stat-card">
            <div class="stat-label">Lösungsquote</div>
            <div class="stat-value text-success"><?= e((string) $stats['deflection_rate_pct']) ?>%</div>
            <div class="stat-meta">Über Wissensdatenbank &amp; Katalog</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Gelöst durch Wissensdatenbank</div>
            <div class="stat-value"><?= (int) $stats['resolved_by_kb'] ?></div>
            <div class="stat-meta">Ohne neues Ticket</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">Vorlagen ausgewählt</div>
            <div class="stat-value"><?= (int) $stats['service_selected'] ?></div>
            <div class="stat-meta">Über Formularvorlagen</div>
        </div>

        <div class="card stat-card">
            <div class="stat-label">KI-Suchläufe</div>
            <div class="stat-value"><?= (int) $stats['llm_boosted'] ?></div>
            <div class="stat-meta">Von <?= (int) $stats['total'] ?> Suchen</div>
        </div>
    </div>

    <div class="grid-two-col mb-lg">
        <div class="card">
            <div class="card-header flex-between">
                <h3>Globale Provider-Basis</h3>
                <?php if ($config->isEnabled): ?>
                    <span class="badge badge-success">Aktiv</span>
                <?php else: ?>
                    <span class="badge badge-neutral">Inaktiv</span>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <form method="post" action="/admin/llm" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-int-toggle-box">
                        <label class="radio-inline-label fw-bold">
                            <input type="checkbox" name="is_enabled" value="1" <?= $config->isEnabled ? 'checked' : '' ?>>
                            <span>KI-Unterstützung im Gesamtsystem aktivieren</span>
                        </label>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="provider">Anbieter *</label>
                            <select id="provider" name="provider" class="form-control" required>
                                <?php foreach ($providers as $p): ?>
                                    <option value="<?= e($p->value) ?>" <?= $config->provider === $p ? 'selected' : '' ?>>
                                        <?= e($p->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-0">
                            <label for="api_url">API-Adresse *</label>
                            <input type="url" id="api_url" name="api_url" class="form-control text-mono" required
                                   value="<?= e($config->apiUrl) ?>"
                                   placeholder="http://localhost:11434">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="model_name">Standard-Modell *</label>
                            <input type="text" id="model_name" name="model_name" class="form-control" list="models-datalist" required
                                   value="<?= e($config->modelName) ?>"
                                   placeholder="z. B. llama3.2, mistral, phi3">
                        </div>

                        <div class="form-group mb-0">
                            <label for="api_key">API-Schlüssel (optional)</label>
                            <input type="password" id="api_key" name="api_key" class="form-control" autocomplete="new-password"
                                   value=""
                                   placeholder="<?= !empty($config->apiKey) ? 'API-Schlüssel hinterlegt (leer lassen zum Beibehalten)' : 'Nur bei externen APIs erforderlich' ?>">
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-0">
                            <label for="timeout_seconds">Zeitlimit in Sekunden *</label>
                            <input type="number" id="timeout_seconds" name="timeout_seconds" class="form-control" min="1" max="15" required
                                   value="<?= (int) $config->timeoutSeconds ?>">
                            <small class="form-hint text-muted">1 bis 15 Sekunden</small>
                        </div>

                        <div class="form-group mb-0">
                            <label for="temperature">Temperatur *</label>
                            <input type="number" id="temperature" name="temperature" class="form-control" min="0.0" max="1.0" step="0.05" required
                                   value="<?= e(number_format($config->temperature, 2, '.', '')) ?>">
                            <small class="form-hint text-muted">0.00 bis 1.00</small>
                        </div>
                    </div>

                    <div class="form-group mb-0">
                        <label for="system_prompt">Standard-Prompt (Fallback)</label>
                        <textarea id="system_prompt" name="system_prompt" class="form-control text-mono" rows="2"
                                  placeholder="Standard-Instruktionen..."><?= e($config->systemPrompt ?? '') ?></textarea>
                    </div>

                    <div class="form-actions-end">
                        <button type="submit" class="btn btn-primary">Globale Einstellungen speichern</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Verbindungstest &amp; Modell-Katalog</h3>
            </div>

            <div class="card-body">
                <div class="adm-llm-status-box mb-lg">
                    <div class="flex-between">
                        <strong>Status:</strong>
                        <span id="test-status-badge">
                            <?php if ($config->lastTestStatus === 'success'): ?>
                                <span class="badge badge-success">Erfolgreich erreichbar</span>
                            <?php elseif ($config->lastTestStatus === 'model_not_found'): ?>
                                <span class="badge badge-warning">Modell nicht gefunden</span>
                            <?php elseif ($config->lastTestStatus !== null): ?>
                                <span class="badge badge-danger">Fehlgeschlagen</span>
                            <?php else: ?>
                                <span class="badge badge-neutral">Nicht getestet</span>
                            <?php endif; ?>
                        </span>
                    </div>

                    <div class="text-muted adm-int-subtext" id="test-timestamp">
                        Zeitpunkt: <?= $config->lastTestedAt ? e(\App\Core\View::formatLocal($config->lastTestedAt, 'd.m.Y H:i:s')) : 'Nie' ?>
                    </div>

                    <div id="test-message-box" class="adm-llm-message-box text-mono">
                        <?= e($config->lastTestMessage ?? 'Kein Test durchgeführt.') ?>
                    </div>
                </div>

                <div class="adm-llm-test-actions mb-lg">
                    <button type="button" class="btn btn-secondary adm-llm-test-btn-grow" id="btn-test-connection">
                        <span id="btn-test-spinner" class="d-none"><?= svg_icon('spinner', ['class' => 'icon-spin']) ?></span>
                        <span id="btn-test-label">Verbindung testen</span>
                    </button>
                    <button type="button" class="btn btn-outline" id="btn-fetch-models">
                        <?= svg_icon('refresh') ?>
                        <span id="btn-fetch-models-label">Modelle abrufen</span>
                    </button>
                </div>

                <div id="models-list-card" class="adm-llm-models-box">
                    <div class="adm-llm-models-title text-muted">Installierte Modelle im Provider</div>
                    <div id="models-badges-container" class="adm-int-badge-wrap">
                        <?php if (!empty($installedModels)): ?>
                            <?php foreach ($installedModels as $im): ?>
                                <button type="button"
                                        class="badge badge-neutral adm-llm-model-chip"
                                        data-select-model="<?= e($im->name) ?>"
                                        title="Als Standard-Modell übernehmen">
                                    <?= e($im->name) ?><?= $im->size ? ' (' . e($im->size) . ')' : '' ?>
                                </button>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-muted adm-int-subtext">Klicke auf „Modelle abrufen“ zur Live-Erkennung.</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <datalist id="models-datalist">
        <?php foreach ($installedModels as $im): ?>
            <option value="<?= e($im->name) ?>"><?= $im->size ? e($im->size) : '' ?></option>
        <?php endforeach; ?>
    </datalist>

    <h3 class="adm-llm-section-heading">Aufgabenspezifische KI-Profile &amp; Prompt-Konfiguration</h3>

    <div class="adm-llm-task-list">
        <?php foreach ($tasks as $task): ?>
            <?php
            $tc = $taskConfigs[$task->value] ?? null;
            $isEnabled = $tc ? $tc->isEnabled : true;
            $modelName = $tc ? $tc->modelName : $task->defaultModel();
            $temperature = $tc ? $tc->temperature : $task->defaultTemperature();
            $maxTokens = $tc ? $tc->maxTokens : $task->defaultMaxTokens();
            $timeout = $tc ? $tc->timeoutSeconds : $task->defaultTimeoutSeconds();
            $systemPrompt = $tc ? $tc->systemPrompt : $task->defaultSystemPrompt();
            ?>
            <div class="card" id="task-<?= e($task->value) ?>">
                <div class="card-header flex-between">
                    <div class="adm-int-heading-icon">
                        <?= svg_icon('sparkles', ['class' => 'text-primary']) ?>
                        <h3><?= e($task->label()) ?></h3>
                        <code class="adm-int-code-chip text-mono"><?= e($task->value) ?></code>
                    </div>
                    <?php if ($isEnabled): ?>
                        <span class="badge badge-success">Aktiv</span>
                    <?php else: ?>
                        <span class="badge badge-neutral">Deaktiviert</span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <p class="text-muted adm-llm-task-desc"><?= e($task->description()) ?></p>

                    <form method="post" action="/admin/llm/task" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="task_key" value="<?= e($task->value) ?>">

                        <div>
                            <label class="radio-inline-label fw-bold">
                                <input type="checkbox" name="is_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
                                <span>Diese Aufgabe aktivieren</span>
                            </label>
                        </div>

                        <div class="adm-llm-task-grid">
                            <div class="form-group mb-0">
                                <label for="model_<?= e($task->value) ?>">Modell *</label>
                                <input type="text" id="model_<?= e($task->value) ?>" name="model_name" class="form-control" list="models-datalist" required
                                       value="<?= e($modelName) ?>" placeholder="<?= e($task->defaultModel()) ?>">
                                <small class="form-hint text-muted">Standard: <code class="text-mono"><?= e($task->defaultModel()) ?></code></small>
                            </div>

                            <div class="form-group mb-0">
                                <label for="temp_<?= e($task->value) ?>">Temperatur: <span id="temp_val_<?= e($task->value) ?>" class="fw-bold text-mono"><?= e(number_format($temperature, 2, '.', '')) ?></span></label>
                                <input type="range" id="temp_<?= e($task->value) ?>" name="temperature" class="form-control adm-llm-range-input" min="0.0" max="1.0" step="0.05"
                                       value="<?= e((string) $temperature) ?>"
                                       data-range-output="temp_val_<?= e($task->value) ?>">
                                <small class="form-hint text-muted">0.00 = deterministisch, 1.00 = kreativ</small>
                            </div>

                            <div class="form-group mb-0">
                                <label for="tokens_<?= e($task->value) ?>">Max. Tokens *</label>
                                <input type="number" id="tokens_<?= e($task->value) ?>" name="max_tokens" class="form-control" min="20" max="4096" required
                                       value="<?= (int) $maxTokens ?>">
                            </div>

                            <div class="form-group mb-0">
                                <label for="timeout_<?= e($task->value) ?>">Zeitlimit (Sek.) *</label>
                                <input type="number" id="timeout_<?= e($task->value) ?>" name="timeout_seconds" class="form-control" min="1" max="30" required
                                       value="<?= (int) $timeout ?>">
                            </div>
                        </div>

                        <div class="form-group mb-0">
                            <div class="flex-between adm-llm-prompt-head">
                                <label for="prompt_<?= e($task->value) ?>">System-Prompt *</label>
                                <span class="text-muted adm-int-subtext">Variablen per Klick einfügen:</span>
                            </div>

                            <div class="adm-llm-var-bar">
                                <?php foreach ($task->supportedVariables() as $var): ?>
                                    <button type="button"
                                            class="badge badge-primary adm-llm-var-chip"
                                            data-insert-var="<?= e($var) ?>"
                                            data-target-textarea="prompt_<?= e($task->value) ?>">
                                        <?= e($var) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <textarea id="prompt_<?= e($task->value) ?>" name="system_prompt" class="form-control text-mono" rows="4" required><?= e($systemPrompt) ?></textarea>
                        </div>

                        <div class="flex-between adm-llm-task-actions">
                            <div class="action-group">
                                <button type="submit" class="btn btn-secondary btn-sm">
                                    <?= svg_icon('save') ?> Profil speichern
                                </button>
                                <button type="button" class="btn btn-outline btn-sm" data-toggle-test-runner="test-runner-<?= e($task->value) ?>">
                                    <?= svg_icon('zap') ?> Testlauf simulieren
                                </button>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm text-danger" data-reset-task="<?= e($task->value) ?>">
                                <?= svg_icon('rotate-ccw') ?> Standard-Prompt wiederherstellen
                            </button>
                        </div>
                    </form>

                    <form id="form-reset-<?= e($task->value) ?>" method="post" action="/admin/llm/task/reset-prompt" class="d-none">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="task_key" value="<?= e($task->value) ?>">
                    </form>

                    <div id="test-runner-<?= e($task->value) ?>" class="adm-llm-test-runner d-none">
                        <div class="flex-between">
                            <strong>Testlauf für <?= e($task->label()) ?></strong>
                            <button type="button" class="btn btn-outline btn-sm" data-toggle-test-runner="test-runner-<?= e($task->value) ?>">
                                <?= svg_icon('x') ?> Schließen
                            </button>
                        </div>
                        <div class="form-group mb-0">
                            <label for="sample_input_<?= e($task->value) ?>">Beispieleingabe / Meldertext</label>
                            <input type="text" id="sample_input_<?= e($task->value) ?>" class="form-control"
                                   value="Der Drucker im Büro 204 reagiert nicht mehr und zeigt Fehlercode 50.1 an.">
                        </div>
                        <div>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn-run-test-<?= e($task->value) ?>" data-run-task-test="<?= e($task->value) ?>">
                                <?= svg_icon('play') ?> Test ausführen
                            </button>
                        </div>

                        <pre id="test-output-<?= e($task->value) ?>" class="adm-llm-test-output text-mono d-none"></pre>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
