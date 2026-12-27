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
 * @var array<string, string> $taskDisplayPrompts
 * @var bool $isAiModuleEnabled
 * @var list<\App\DTOs\AiModelDto> $installedModels
 */
use App\Core\Session;

$csrfToken = Session::getCsrfToken();
$canManageLlm = !is_revisor() && (Session::hasPermission('llm_config.manage') || Session::hasPermission('system.settings'));
$canViewSettings = Session::hasPermission('system.settings');
$disabledAttr = $canManageLlm ? '' : ' disabled';
?>
<div id="llm-admin-root" data-admin-integrations="true">
    <?php if ($canViewSettings): ?>
        <div class="page-toolbar">
            <div class="page-toolbar-left">
                <a href="/admin/settings/platform" class="btn btn-outline btn-sm">
                    <?= svg_icon('arrow-left') ?> <?= _e('admin_settings.common.system_settings') ?>
                </a>
            </div>
            <div class="page-toolbar-right action-group">
                <a href="/admin/settings/platform?tab=modules" class="btn btn-outline btn-sm">
                    <?= svg_icon('sliders') ?> <?= _e('admin_settings.llm.module_management_btn') ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isAiModuleEnabled): ?>
        <div class="alert alert-warning mb-lg adm-llm-module-alert">
            <?= svg_icon('warning', ['class' => 'adm-llm-alert-icon']) ?>
            <div>
                <strong><?= _e('admin_settings.llm.module_disabled_prefix') ?></strong> <?= _e('admin_settings.llm.module_disabled_before') ?> <em><?= _e('admin_settings.llm.module_disabled_name') ?></em> (<code class="text-mono">SystemModule::AI_ASSISTANT</code>) <?= _e('admin_settings.llm.module_disabled_after') ?>
                <?php if ($canViewSettings): ?>
                    <a href="/admin/modules" class="adm-llm-alert-link">
                        <?= _e('admin_settings.llm.module_disabled_link') ?> <?= svg_icon('arrow-right') ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="grid-stats mb-lg">
        <div class="card stat-card">
            <div class="stat-label"><?= _e('admin_settings.llm.stat_deflection_rate') ?></div>
            <div class="stat-value text-success"><?= e(format_number((float) $stats['deflection_rate_pct'], 1)) ?>%</div>
            <div class="stat-meta"><?= _e('admin_settings.llm.stat_deflection_meta') ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('admin_settings.llm.stat_kb_resolved') ?></div>
            <div class="stat-value"><?= (int) $stats['resolved_by_kb'] ?></div>
            <div class="stat-meta"><?= _e('admin_settings.llm.stat_kb_meta') ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('admin_settings.llm.stat_templates_selected') ?></div>
            <div class="stat-value"><?= (int) $stats['service_selected'] ?></div>
            <div class="stat-meta"><?= _e('admin_settings.llm.stat_templates_meta') ?></div>
        </div>

        <div class="card stat-card">
            <div class="stat-label"><?= _e('admin_settings.llm.stat_ai_searches') ?></div>
            <div class="stat-value"><?= (int) $stats['llm_boosted'] ?></div>
            <div class="stat-meta"><?= _e('admin_settings.llm.stat_ai_searches_meta', ['count' => (int) $stats['total']]) ?></div>
        </div>
    </div>

    <div class="grid-two-col mb-lg">
        <div class="card">
            <div class="card-header flex-between">
                <h3><?= _e('admin_settings.llm.provider_heading') ?></h3>
                <?php if ($config->isEnabled): ?>
                    <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                <?php else: ?>
                    <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <form method="post" action="/admin/llm" class="form-stack">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="adm-int-toggle-box">
                        <label class="radio-inline-label text-bold">
                            <input type="checkbox" name="is_enabled" value="1" <?= $config->isEnabled ? 'checked' : '' ?><?= $disabledAttr ?>>
                            <span><?= _e('admin_settings.llm.enable_ai_label') ?></span>
                        </label>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="provider"><?= _e('admin_settings.llm.provider_label') ?></label>
                            <select id="provider" name="provider" class="form-control" required<?= $disabledAttr ?>>
                                <?php foreach ($providers as $p): ?>
                                    <option value="<?= e($p->value) ?>" <?= $config->provider === $p ? 'selected' : '' ?>>
                                        <?= e($p->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group mb-none">
                            <label for="api_url"><?= _e('admin_settings.llm.api_url_label') ?></label>
                            <input type="url" id="api_url" name="api_url" class="form-control text-mono" required
                                   value="<?= e($config->apiUrl) ?>"
                                   placeholder="http://localhost:11434"<?= $disabledAttr ?>>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="model_name"><?= _e('admin_settings.llm.default_model_label') ?></label>
                            <input type="text" id="model_name" name="model_name" class="form-control" list="models-datalist" required
                                   value="<?= e($config->modelName) ?>"
                                   placeholder="<?= _e('admin_settings.llm.default_model_placeholder') ?>"<?= $disabledAttr ?>>
                        </div>

                        <div class="form-group mb-none">
                            <label for="api_key"><?= _e('admin_settings.llm.api_key_label') ?></label>
                            <input type="password" id="api_key" name="api_key" class="form-control" autocomplete="new-password"
                                   value=""
                                   placeholder="<?= !empty($config->apiKey) ? _e('admin_settings.llm.api_key_stored') : _e('admin_settings.llm.api_key_placeholder') ?>"<?= $disabledAttr ?>>
                        </div>
                    </div>

                    <div class="grid-two-col">
                        <div class="form-group mb-none">
                            <label for="timeout_seconds"><?= _e('admin_settings.llm.timeout_label') ?></label>
                            <input type="number" id="timeout_seconds" name="timeout_seconds" class="form-control" min="1" max="5" required
                                   value="<?= (int) min(5, max(1, $config->timeoutSeconds)) ?>"<?= $disabledAttr ?>>
                            <small class="form-hint text-muted"><?= _e('admin_settings.llm.timeout_hint') ?></small>
                        </div>

                        <div class="form-group mb-none">
                            <label for="temperature"><?= _e('admin_settings.llm.temperature_label') ?></label>
                            <input type="number" id="temperature" name="temperature" class="form-control" min="0.0" max="1.0" step="0.05" required
                                   value="<?= e(number_format($config->temperature, 2, '.', '')) ?>"<?= $disabledAttr ?>>
                            <small class="form-hint text-muted"><?= _e('admin_settings.llm.temperature_hint') ?></small>
                        </div>
                    </div>

                    <div class="form-group mb-none">
                        <label for="system_prompt"><?= _e('admin_settings.llm.system_prompt_label') ?></label>
                        <textarea id="system_prompt" name="system_prompt" class="form-control text-mono" rows="2"
                                  placeholder="<?= _e('admin_settings.llm.system_prompt_placeholder') ?>"<?= $disabledAttr ?>><?= e($config->systemPrompt ?? '') ?></textarea>
                    </div>

                    <?php if ($canManageLlm): ?>
                        <div class="form-actions-end">
                            <button type="submit" class="btn btn-primary"><?= _e('admin_settings.llm.save_global_btn') ?></button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><?= _e('admin_settings.llm.test_card_heading') ?></h3>
            </div>

            <div class="card-body">
                <div class="adm-llm-status-box mb-lg">
                    <div class="flex-between">
                        <strong><?= _e('admin_settings.common.status_colon') ?></strong>
                        <span id="test-status-badge">
                            <?php if ($config->lastTestStatus === 'success'): ?>
                                <span class="badge badge-success"><?= _e('admin_settings.llm.status_reachable') ?></span>
                            <?php elseif ($config->lastTestStatus === 'model_not_found'): ?>
                                <span class="badge badge-warning"><?= _e('admin_settings.llm.status_model_not_found') ?></span>
                            <?php elseif ($config->lastTestStatus !== null): ?>
                                <span class="badge badge-danger"><?= _e('admin_settings.llm.status_failed') ?></span>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('admin_settings.llm.status_not_tested') ?></span>
                            <?php endif; ?>
                        </span>
                    </div>

                    <div class="text-muted adm-int-subtext" id="test-timestamp">
                        <?= _e('admin_settings.llm.test_timestamp', ['time' => $config->lastTestedAt ? format_datetime($config->lastTestedAt, true) : __('admin_settings.common.never')]) ?>
                    </div>

                    <div id="test-message-box" class="adm-llm-message-box text-mono">
                        <?= e($config->lastTestMessage ?? __('admin_settings.llm.no_test_run')) ?>
                    </div>
                </div>

                <?php if ($canManageLlm): ?>
                    <div class="adm-llm-test-actions mb-lg">
                        <button type="button" class="btn btn-secondary adm-llm-test-btn-grow" id="btn-test-connection">
                            <span id="btn-test-spinner" class="is-hidden"><?= svg_icon('spinner', ['class' => 'icon-spin']) ?></span>
                            <span id="btn-test-label"><?= _e('admin_settings.llm.test_conn_btn') ?></span>
                        </button>
                        <button type="button" class="btn btn-outline" id="btn-fetch-models">
                            <?= svg_icon('refresh') ?>
                            <span id="btn-fetch-models-label"><?= _e('admin_settings.llm.fetch_models_btn') ?></span>
                        </button>
                    </div>
                <?php endif; ?>

                <div id="models-list-card" class="adm-llm-models-box">
                    <div class="adm-llm-models-title text-muted"><?= _e('admin_settings.llm.installed_models_title') ?></div>
                    <div id="models-badges-container" class="adm-int-badge-wrap">
                        <?php if (!empty($installedModels)): ?>
                            <?php foreach ($installedModels as $im): ?>
                                <?php if ($canManageLlm): ?>
                                    <button type="button"
                                            class="badge badge-neutral adm-llm-model-chip"
                                            data-select-model="<?= e($im->name) ?>"
                                            title="<?= _e('admin_settings.llm.select_model_title') ?>">
                                        <?= e($im->name) ?><?= $im->size ? ' (' . e($im->size) . ')' : '' ?>
                                    </button>
                                <?php else: ?>
                                    <span class="badge badge-neutral">
                                        <?= e($im->name) ?><?= $im->size ? ' (' . e($im->size) . ')' : '' ?>
                                    </span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="text-muted adm-int-subtext"><?= _e('admin_settings.llm.fetch_models_hint') ?></span>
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

    <h3 class="adm-llm-section-heading"><?= _e('admin_settings.llm.tasks_heading') ?></h3>

    <div class="adm-llm-task-list">
        <?php foreach ($tasks as $task): ?>
            <?php
            $tc = $taskConfigs[$task->value] ?? null;
            $isEnabled = $tc ? $tc->isEnabled : true;
            $modelName = $tc ? $tc->modelName : $task->defaultModel();
            $temperature = $tc ? $tc->temperature : $task->defaultTemperature();
            $maxTokens = $tc ? $tc->maxTokens : $task->defaultMaxTokens();
            $timeout = $tc ? $tc->timeoutSeconds : $task->defaultTimeoutSeconds();
            $systemPrompt = $taskDisplayPrompts[$task->value] ?? ($tc ? $tc->systemPrompt : $task->defaultSystemPrompt());
            ?>
            <div class="card" id="task-<?= e($task->value) ?>">
                <div class="card-header flex-between">
                    <div class="adm-int-heading-icon">
                        <?= svg_icon('sparkles', ['class' => 'text-primary']) ?>
                        <h3><?= e($task->label()) ?></h3>
                        <code class="adm-int-code-chip text-mono"><?= e($task->value) ?></code>
                    </div>
                    <?php if ($isEnabled): ?>
                        <span class="badge badge-success"><?= _e('admin_settings.common.active') ?></span>
                    <?php else: ?>
                        <span class="badge badge-neutral"><?= _e('admin_settings.common.disabled') ?></span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <p class="text-muted adm-llm-task-desc"><?= e($task->description()) ?></p>

                    <form method="post" action="/admin/llm/task" class="form-stack">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="task_key" value="<?= e($task->value) ?>">

                        <div>
                            <label class="radio-inline-label text-bold">
                                <input type="checkbox" name="is_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?><?= $disabledAttr ?>>
                                <span><?= _e('admin_settings.llm.enable_task_label') ?></span>
                            </label>
                        </div>

                        <div class="adm-llm-task-grid">
                            <div class="form-group mb-none">
                                <label for="model_<?= e($task->value) ?>"><?= _e('admin_settings.llm.task_model_label') ?></label>
                                <input type="text" id="model_<?= e($task->value) ?>" name="model_name" class="form-control" list="models-datalist" required
                                       value="<?= e($modelName) ?>" placeholder="<?= e($task->defaultModel()) ?>"<?= $disabledAttr ?>>
                                <small class="form-hint text-muted"><?= _e('admin_settings.llm.task_default_prefix') ?> <code class="text-mono"><?= e($task->defaultModel()) ?></code></small>
                            </div>

                            <div class="form-group mb-none">
                                <label for="temp_<?= e($task->value) ?>"><?= _e('admin_settings.llm.task_temperature_label') ?> <span id="temp_val_<?= e($task->value) ?>" class="text-bold text-mono"><?= e(format_number($temperature, 2)) ?></span></label>
                                <input type="range" id="temp_<?= e($task->value) ?>" name="temperature" class="form-control adm-llm-range-input" min="0.0" max="1.0" step="0.05"
                                       value="<?= e((string) $temperature) ?>"
                                       data-range-output="temp_val_<?= e($task->value) ?>"<?= $disabledAttr ?>>
                                <small class="form-hint text-muted"><?= _e('admin_settings.llm.task_temperature_hint') ?></small>
                            </div>

                            <div class="form-group mb-none">
                                <label for="tokens_<?= e($task->value) ?>"><?= _e('admin_settings.llm.task_max_tokens_label') ?></label>
                                <input type="number" id="tokens_<?= e($task->value) ?>" name="max_tokens" class="form-control" min="20" max="4096" required
                                       value="<?= (int) $maxTokens ?>"<?= $disabledAttr ?>>
                            </div>

                            <div class="form-group mb-none">
                                <label for="timeout_<?= e($task->value) ?>"><?= _e('admin_settings.llm.task_timeout_label') ?></label>
                                <input type="number" id="timeout_<?= e($task->value) ?>" name="timeout_seconds" class="form-control" min="1" max="5" required
                                       value="<?= (int) min(5, max(1, $timeout)) ?>"<?= $disabledAttr ?>>
                            </div>
                        </div>

                        <div class="form-group mb-none">
                            <div class="flex-between adm-llm-prompt-head">
                                <label for="prompt_<?= e($task->value) ?>"><?= _e('admin_settings.llm.task_prompt_label') ?></label>
                                <?php if ($canManageLlm): ?>
                                    <span class="text-muted adm-int-subtext"><?= _e('admin_settings.llm.task_insert_vars_hint') ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if ($canManageLlm): ?>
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
                            <?php endif; ?>

                            <textarea id="prompt_<?= e($task->value) ?>" name="system_prompt" class="form-control text-mono" rows="4" required<?= $disabledAttr ?>><?= e($systemPrompt) ?></textarea>
                        </div>

                        <?php if ($canManageLlm): ?>
                            <div class="flex-between adm-llm-task-actions">
                                <div class="action-group">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= svg_icon('save') ?> <?= _e('admin_settings.llm.save_profile_btn') ?>
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" data-toggle-test-runner="test-runner-<?= e($task->value) ?>">
                                        <?= svg_icon('zap') ?> <?= _e('admin_settings.llm.simulate_test_btn') ?>
                                    </button>
                                </div>
                                <button type="button" class="btn btn-outline btn-sm text-danger" data-reset-task="<?= e($task->value) ?>">
                                    <?= svg_icon('rotate-ccw') ?> <?= _e('admin_settings.llm.reset_prompt_btn') ?>
                                </button>
                            </div>
                        <?php endif; ?>
                    </form>

                    <?php if ($canManageLlm): ?>
                        <form id="form-reset-<?= e($task->value) ?>" method="post" action="/admin/llm/task/reset-prompt" class="is-hidden">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="task_key" value="<?= e($task->value) ?>">
                        </form>

                        <div id="test-runner-<?= e($task->value) ?>" class="adm-llm-test-runner is-hidden">
                            <div class="flex-between">
                                <strong><?= _e('admin_settings.llm.test_runner_heading', ['task' => $task->label()]) ?></strong>
                                <button type="button" class="btn btn-outline btn-sm" data-toggle-test-runner="test-runner-<?= e($task->value) ?>">
                                    <?= svg_icon('x') ?> <?= _e('admin_settings.common.close') ?>
                                </button>
                            </div>
                            <div class="form-group mb-none">
                                <label for="sample_input_<?= e($task->value) ?>"><?= _e('admin_settings.llm.sample_input_label') ?></label>
                                <input type="text" id="sample_input_<?= e($task->value) ?>" class="form-control"
                                       value="<?= _e('admin_settings.llm.sample_input_default') ?>">
                            </div>
                            <div>
                                <button type="button" class="btn btn-secondary btn-sm" id="btn-run-test-<?= e($task->value) ?>" data-run-task-test="<?= e($task->value) ?>">
                                    <?= svg_icon('play') ?> <?= _e('admin_settings.llm.run_test_btn') ?>
                                </button>
                            </div>

                            <pre id="test-output-<?= e($task->value) ?>" class="adm-llm-test-output text-mono is-hidden"></pre>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
