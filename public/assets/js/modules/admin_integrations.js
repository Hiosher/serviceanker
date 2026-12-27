/**
 * ServiceAnker – Admin-Integrationen (Teilpaket 6D)
 * Steuert Interaktionen für CMDB-Typ-Vorlagen, KI/LLM-Konfiguration & Diagnose sowie Webhooks.
 */
import { initRequiredLabels } from './forms.js';
import { confirm, toast } from './modal.js';
import { getLocale, t } from './i18n.js';

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') || '' : '';
}

function extractErrorMessage(payload, fallback) {
    if (!payload) {
        return fallback;
    }
    if (typeof payload.error === 'string' && payload.error !== '') {
        return payload.error;
    }
    if (payload.error && typeof payload.error.message === 'string' && payload.error.message !== '') {
        return payload.error.message;
    }
    if (payload.data && typeof payload.data.error === 'string' && payload.data.error !== '') {
        return payload.data.error;
    }
    if (payload.data && typeof payload.data.message === 'string' && payload.data.message !== '') {
        return payload.data.message;
    }
    return fallback;
}

/**
 * 1. CMDB Typ-Vorlagen-Designer (views/admin/cmdb_templates/form.php)
 */
function initCmdbTypeTemplateBuilder() {
    const form = document.getElementById('cmdb-type-template-form');
    if (!form) {
        return;
    }

    const root = document.getElementById('cmdb-type-template-root') || form;
    const schemaInput = document.getElementById('form_schema_json');
    const container = document.getElementById('fields-container');
    const itemTemplate = document.getElementById('field-item-template');
    const emptyNotice = document.getElementById('no-fields-notice');
    const isCreateMode = form.getAttribute('data-cmdb-is-create') === '1';
    const isSystemType = form.getAttribute('data-cmdb-is-system') === '1';
    const typeLabelInput = document.getElementById('ci_type_label');
    const typeKeyInput = document.getElementById('ci_type_key');
    const typeIconSelect = document.getElementById('ci_type_icon');
    const iconPreviewEl = form.querySelector('[data-cmdb-icon-preview="true"]');
    const iconBankEl = form.querySelector('[data-cmdb-icon-bank="true"]');

    function slugifyCiTypeKey(raw) {
        return String(raw || '')
            .replace(/Ä/g, 'ae')
            .replace(/Ö/g, 'oe')
            .replace(/Ü/g, 'ue')
            .replace(/ä/g, 'ae')
            .replace(/ö/g, 'oe')
            .replace(/ü/g, 'ue')
            .replace(/ß/g, 'ss')
            .toLowerCase()
            .replace(/[^a-z0-9_-]+/g, '_')
            .replace(/_+/g, '_')
            .replace(/^[_-]+|[_-]+$/g, '')
            .slice(0, 40)
            .replace(/[_-]+$/g, '');
    }

    if (isCreateMode && typeLabelInput && typeKeyInput) {
        let keyManuallyEdited = typeKeyInput.value.trim() !== '';
        typeLabelInput.addEventListener('input', () => {
            if (!keyManuallyEdited) {
                typeKeyInput.value = slugifyCiTypeKey(typeLabelInput.value);
            }
        });
        typeKeyInput.addEventListener('input', () => {
            keyManuallyEdited = typeKeyInput.value.trim() !== '';
        });
    }

    if (typeIconSelect && iconPreviewEl && iconBankEl) {
        const updateIconPreview = () => {
            const selectedKey = typeIconSelect.value;
            const bankItem = iconBankEl.querySelector(`[data-icon-key="${CSS.escape(selectedKey)}"] svg`);
            if (bankItem) {
                iconPreviewEl.textContent = '';
                iconPreviewEl.appendChild(bankItem.cloneNode(true));
            }
        };
        typeIconSelect.addEventListener('change', updateIconPreview);
        updateIconPreview();
    }

    if (!schemaInput || !container || !itemTemplate) {
        return;
    }

    let fields = [];
    try {
        fields = JSON.parse(schemaInput.value || '[]') || [];
    } catch {
        fields = [];
    }

    function saveCurrentDomToFields() {
        const itemEls = container.querySelectorAll('.adm-cmdb-field-item');
        const collected = [];

        itemEls.forEach((itemEl) => {
            const keyEl = itemEl.querySelector('.field-key');
            const labelEl = itemEl.querySelector('.field-label');
            const typeEl = itemEl.querySelector('.field-type');
            const placeholderEl = itemEl.querySelector('.field-placeholder');
            const requiredEl = itemEl.querySelector('.field-required');
            const optionsEl = itemEl.querySelector('.field-options');

            const key = keyEl ? keyEl.value.trim() : '';
            const label = labelEl ? labelEl.value.trim() : '';
            const type = typeEl ? typeEl.value : 'text';
            const placeholder = placeholderEl ? placeholderEl.value.trim() : '';
            const required = Boolean(requiredEl && requiredEl.checked);
            const optionsStr = optionsEl ? optionsEl.value : '';

            let options = [];
            if (type === 'select' && optionsStr) {
                options = optionsStr
                    .split(',')
                    .map((s) => s.trim())
                    .filter((s) => s.length > 0);
            }

            collected.push({
                name: key,
                key,
                label,
                type,
                required,
                placeholder: placeholder || null,
                options,
            });
        });

        fields = collected;
    }

    function renderFields() {
        container.textContent = '';

        if (emptyNotice) {
            emptyNotice.classList.toggle('is-hidden', fields.length > 0);
        }

        if (fields.length === 0) {
            return;
        }

        fields.forEach((field, index) => {
            const clone = itemTemplate.content.cloneNode(true);
            const itemEl = clone.querySelector('.adm-cmdb-field-item');
            if (!itemEl) {
                return;
            }

            const badge = itemEl.querySelector('.field-index-badge');
            if (badge) {
                badge.textContent = t('admin_integrations.cmdb_field_badge', { num: index + 1 });
            }

            const keyEl = itemEl.querySelector('.field-key');
            if (keyEl) {
                keyEl.value = field.key || field.name || '';
            }

            const labelEl = itemEl.querySelector('.field-label');
            if (labelEl) {
                labelEl.value = field.label || '';
            }

            const typeEl = itemEl.querySelector('.field-type');
            if (typeEl) {
                typeEl.value = field.type || 'text';
            }

            const placeholderEl = itemEl.querySelector('.field-placeholder');
            if (placeholderEl) {
                placeholderEl.value = field.placeholder || '';
            }

            const requiredEl = itemEl.querySelector('.field-required');
            if (requiredEl) {
                requiredEl.checked = Boolean(field.required);
            }

            const optionsGroup = itemEl.querySelector('.field-options-group');
            const optionsInput = itemEl.querySelector('.field-options');
            const isSelect = field.type === 'select';

            if (optionsGroup) {
                optionsGroup.classList.toggle('is-hidden', !isSelect);
            }
            if (optionsInput && isSelect) {
                optionsInput.value = Array.isArray(field.options)
                    ? field.options.join(', ')
                    : field.options || '';
            }

            container.appendChild(itemEl);
        });

        initRequiredLabels();
    }

    root.addEventListener('click', (event) => {
        const addBtn = event.target.closest('[data-add-field-item]');
        if (addBtn) {
            event.preventDefault();
            saveCurrentDomToFields();
            const nextNum = fields.length + 1;
            fields.push({
                key: t('admin_integrations.cmdb_default_field_key', { num: nextNum }),
                label: t('admin_integrations.cmdb_default_field_label', { num: nextNum }),
                type: 'text',
                required: false,
                placeholder: '',
                options: [],
            });
            renderFields();
            const itemEls = container.querySelectorAll('.adm-cmdb-field-item');
            if (itemEls.length > 0) {
                const lastLabel = itemEls[itemEls.length - 1].querySelector('.field-label');
                if (lastLabel) {
                    lastLabel.focus();
                    lastLabel.select();
                }
            }
            return;
        }

        const removeBtn = event.target.closest('[data-field-remove]');
        if (removeBtn) {
            event.preventDefault();
            saveCurrentDomToFields();
            const itemEl = removeBtn.closest('.adm-cmdb-field-item');
            const idx = Array.from(container.children).indexOf(itemEl);
            if (idx > -1) {
                fields.splice(idx, 1);
                renderFields();
            }
            return;
        }

        const moveBtn = event.target.closest('[data-field-move]');
        if (moveBtn) {
            event.preventDefault();
            const direction = Number.parseInt(moveBtn.getAttribute('data-field-move') || '0', 10);
            if (!direction) {
                return;
            }
            saveCurrentDomToFields();
            const itemEl = moveBtn.closest('.adm-cmdb-field-item');
            const idx = Array.from(container.children).indexOf(itemEl);
            const targetIdx = idx + direction;
            if (idx > -1 && targetIdx >= 0 && targetIdx < fields.length) {
                const [moved] = fields.splice(idx, 1);
                fields.splice(targetIdx, 0, moved);
                renderFields();
            }
        }
    });

    container.addEventListener('change', (event) => {
        const selectEl = event.target.closest('.field-type');
        if (!selectEl) {
            return;
        }
        const itemEl = selectEl.closest('.adm-cmdb-field-item');
        const optionsGroup = itemEl ? itemEl.querySelector('.field-options-group') : null;
        if (optionsGroup) {
            optionsGroup.classList.toggle('is-hidden', selectEl.value !== 'select');
        }
    });

    form.addEventListener('submit', (event) => {
        if ((isCreateMode || !isSystemType) && typeLabelInput && typeLabelInput.value.trim() === '') {
            toast.error(t('admin_integrations.cmdb_err_type_label_required'));
            typeLabelInput.focus();
            event.preventDefault();
            return;
        }
        if (isCreateMode && typeKeyInput) {
            const normalizedKey = typeKeyInput.value.trim().toLowerCase();
            typeKeyInput.value = normalizedKey;
            if (!/^[a-z][a-z0-9_-]{1,39}$/.test(normalizedKey)) {
                toast.error(t('admin_integrations.cmdb_err_type_key_invalid'));
                typeKeyInput.focus();
                event.preventDefault();
                return;
            }
        }

        saveCurrentDomToFields();

        for (let i = 0; i < fields.length; i += 1) {
            if (!fields[i].key) {
                toast.error(t('admin_integrations.cmdb_err_key_required', { num: i + 1 }));
                event.preventDefault();
                return;
            }
            if (!fields[i].label) {
                toast.error(t('admin_integrations.cmdb_err_label_required', { num: i + 1 }));
                event.preventDefault();
                return;
            }
            if (fields[i].type === 'select' && (!fields[i].options || fields[i].options.length === 0)) {
                toast.error(t('admin_integrations.cmdb_err_options_required', { num: i + 1, label: fields[i].label }));
                event.preventDefault();
                return;
            }
        }

        schemaInput.value = JSON.stringify(fields);
    });

    initCmdbNumberingEditor(form);
}

/**
 * Live-Vorschau, Plausibilitätsprüfung und Shared-Zählerkreis-Synchronisation im CMDB-Vorlagen-Formular (F-107).
 */
function initCmdbNumberingEditor(form) {
    if (!form || form.getAttribute('data-cmdb-numbering-editor') !== 'true') {
        return;
    }

    let meta = {};
    try {
        meta = JSON.parse(form.getAttribute('data-numbering-meta') || '{}') || {};
    } catch {
        meta = {};
    }

    const ALLOWED_TOKENS = ['{JJ}', '{YY}', '{JJJJ}', '{YYYY}', '{MM}', '{TT}', '{DD}'];

    const ciPatternEl = document.getElementById('ci_number_pattern');
    const ciResetEl = document.getElementById('ci_number_reset_period');
    const ciNextEl = document.getElementById('ci_number_next_counter');
    const ciPreviewEl = form.querySelector('[data-preview-output="ci_number"]');
    const ciErrorEl = form.querySelector('[data-preview-error="ci_number"]');

    const assetPatternEl = document.getElementById('asset_tag_pattern');
    const assetScopeEl = document.getElementById('asset_tag_counter_scope');
    const assetResetEl = document.getElementById('asset_tag_reset_period');
    const assetNextEl = document.getElementById('asset_tag_next_counter');
    const assetPreviewEl = form.querySelector('[data-preview-output="asset_tag"]');
    const assetErrorEl = form.querySelector('[data-preview-error="asset_tag"]');
    const assetCounterStatusEl = form.querySelector('[data-counter-status="asset_tag"]');
    const sharedNoticeEl = form.querySelector('[data-shared-scope-notice="true"]');

    let savedPerTypeReset = meta.asset_reset_period || (assetResetEl ? assetResetEl.value : 'never');
    let savedPerTypeNext = String(meta.asset_next_number || 1);

    function evaluatePattern(rawPattern, resetPeriod, nextCounter, maxLen) {
        const pattern = String(rawPattern || '').trim();
        if (pattern === '') {
            return { empty: true, preview: '–', error: '' };
        }

        const braces = pattern.match(/\{[^}]*\}/g) || [];
        for (let i = 0; i < braces.length; i += 1) {
            if (!ALLOWED_TOKENS.includes(braces[i])) {
                return {
                    empty: false,
                    preview: '–',
                    error: t('admin_integrations.cmdb_num_err_unknown_token', { token: braces[i] }),
                };
            }
        }

        let stripped = pattern;
        ALLOWED_TOKENS.forEach((tok) => {
            stripped = stripped.split(tok).join('');
        });

        if (stripped.includes('{') || stripped.includes('}')) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_braces'),
            };
        }

        if (!/^[A-Za-z0-9._:/#-]+$/.test(stripped)) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_chars'),
            };
        }

        const hashRuns = stripped.match(/#+/g) || [];
        if (hashRuns.length === 0) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_missing_hash'),
            };
        }
        if (hashRuns.length > 1) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_multiple_hash'),
            };
        }
        if (hashRuns[0].length > 10) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_hash_limit', { max: 10 }),
            };
        }

        const hasYear = pattern.includes('{JJ}') || pattern.includes('{YY}') || pattern.includes('{JJJJ}') || pattern.includes('{YYYY}');
        const hasMonth = pattern.includes('{MM}');

        if (resetPeriod === 'yearly' && !hasYear) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_yearly_token'),
            };
        }
        if (resetPeriod === 'monthly' && (!hasYear || !hasMonth)) {
            return {
                empty: false,
                preview: '–',
                error: t('admin_integrations.cmdb_num_err_monthly_token'),
            };
        }

        const now = new Date();
        const yyyy = String(now.getUTCFullYear());
        const yy = yyyy.slice(-2);
        const mm = String(now.getUTCMonth() + 1).padStart(2, '0');
        const dd = String(now.getUTCDate()).padStart(2, '0');
        const seqVal = Math.max(1, Number.parseInt(String(nextCounter || '1'), 10) || 1);

        let rendered = pattern
            .split('{JJJJ}').join(yyyy)
            .split('{YYYY}').join(yyyy)
            .split('{JJ}').join(yy)
            .split('{YY}').join(yy)
            .split('{MM}').join(mm)
            .split('{TT}').join(dd)
            .split('{DD}').join(dd);

        rendered = rendered.replace(/#+/, (m) => String(seqVal).padStart(m.length, '0'));

        if (rendered.length > maxLen) {
            return {
                empty: false,
                preview: rendered,
                error: t('admin_integrations.cmdb_num_err_max_len', { max: maxLen }),
            };
        }

        return { empty: false, preview: rendered, error: '' };
    }

    function refreshField(patternEl, resetEl, nextEl, previewEl, errorEl, maxLen) {
        if (!patternEl || !previewEl) {
            return;
        }
        const res = evaluatePattern(
            patternEl.value,
            resetEl ? resetEl.value : 'never',
            nextEl ? nextEl.value : '1',
            maxLen
        );
        previewEl.textContent = res.preview;
        if (errorEl) {
            if (res.error) {
                errorEl.textContent = res.error;
                errorEl.classList.remove('is-hidden');
            } else {
                errorEl.textContent = '';
                errorEl.classList.add('is-hidden');
            }
        }
    }

    function updateCiPreview() {
        refreshField(ciPatternEl, ciResetEl, ciNextEl, ciPreviewEl, ciErrorEl, 32);
    }

    function updateAssetPreview() {
        refreshField(assetPatternEl, assetResetEl, assetNextEl, assetPreviewEl, assetErrorEl, 60);
    }

    if (ciPatternEl) ciPatternEl.addEventListener('input', updateCiPreview);
    if (ciResetEl) ciResetEl.addEventListener('change', updateCiPreview);
    if (ciNextEl) ciNextEl.addEventListener('input', updateCiPreview);

    if (assetPatternEl) assetPatternEl.addEventListener('input', updateAssetPreview);
    if (assetResetEl) assetResetEl.addEventListener('change', updateAssetPreview);
    if (assetNextEl) assetNextEl.addEventListener('input', updateAssetPreview);

    if (assetScopeEl) {
        assetScopeEl.addEventListener('change', () => {
            const isShared = assetScopeEl.value === 'shared';
            if (sharedNoticeEl) {
                sharedNoticeEl.classList.toggle('is-hidden', !isShared);
            }
            if (isShared) {
                if (assetResetEl) {
                    savedPerTypeReset = assetResetEl.value;
                    assetResetEl.value = meta.shared_reset_period || 'never';
                }
                if (assetNextEl) {
                    savedPerTypeNext = assetNextEl.value;
                    assetNextEl.value = String(meta.shared_next_number || 1);
                }
                if (assetCounterStatusEl) {
                    assetCounterStatusEl.textContent = t('admin_integrations.cmdb_num_current_counter', {
                        last: Number(meta.shared_last_number || 0),
                    });
                }
            } else {
                if (assetResetEl) {
                    assetResetEl.value = savedPerTypeReset;
                }
                if (assetNextEl) {
                    assetNextEl.value = savedPerTypeNext;
                }
                if (assetCounterStatusEl) {
                    assetCounterStatusEl.textContent = t('admin_integrations.cmdb_num_current_counter', {
                        last: Number(meta.asset_last_number || 0),
                    });
                }
            }
            updateAssetPreview();
        });
    }

    updateCiPreview();
    updateAssetPreview();
}

/**
 * 2. KI / LLM-Administration & Diagnose (views/admin/llm/index.php)
 */
function initLlmAdmin() {
    const root = document.getElementById('llm-admin-root');
    if (!root) {
        return;
    }

    function setMessageTone(el, tone) {
        if (!el) {
            return;
        }
        el.classList.remove('text-muted', 'text-success', 'text-danger');
        if (tone === 'success') {
            el.classList.add('text-success');
        } else if (tone === 'danger') {
            el.classList.add('text-danger');
        } else if (tone === 'muted') {
            el.classList.add('text-muted');
        }
    }

    function renderStatusBadge(containerEl, variant, label) {
        if (!containerEl) {
            return;
        }
        containerEl.textContent = '';
        const span = document.createElement('span');
        span.className = `badge badge-${variant}`;
        span.textContent = label;
        containerEl.appendChild(span);
    }

    root.addEventListener('input', (event) => {
        const rangeEl = event.target.closest('input[data-range-output]');
        if (!rangeEl) {
            return;
        }
        const outId = rangeEl.getAttribute('data-range-output');
        const outEl = outId ? document.getElementById(outId) : null;
        if (outEl) {
            const parsed = Number.parseFloat(rangeEl.value);
            if (!Number.isNaN(parsed)) {
                outEl.textContent = parsed.toFixed(2);
            }
        }
    });

    root.addEventListener('click', async (event) => {
        const modelBtn = event.target.closest('[data-select-model]');
        if (modelBtn) {
            event.preventDefault();
            const modelName = modelBtn.getAttribute('data-select-model') || '';
            const modelInput = document.getElementById('model_name');
            if (modelInput && modelName) {
                modelInput.value = modelName;
                modelInput.focus();
                toast.info(t('admin_integrations.llm_model_selected', { name: modelName }));
            }
            return;
        }

        const varBtn = event.target.closest('[data-insert-var]');
        if (varBtn) {
            event.preventDefault();
            const variableName = varBtn.getAttribute('data-insert-var') || '';
            const targetId = varBtn.getAttribute('data-target-textarea') || '';
            const textarea = targetId ? document.getElementById(targetId) : null;
            if (textarea && variableName) {
                const startPos = textarea.selectionStart ?? textarea.value.length;
                const endPos = textarea.selectionEnd ?? textarea.value.length;
                const val = textarea.value;
                textarea.value = val.slice(0, startPos) + variableName + val.slice(endPos);
                textarea.focus();
                const cursor = startPos + variableName.length;
                textarea.selectionStart = cursor;
                textarea.selectionEnd = cursor;
            }
            return;
        }

        const toggleRunnerBtn = event.target.closest('[data-toggle-test-runner]');
        if (toggleRunnerBtn) {
            event.preventDefault();
            const runnerId = toggleRunnerBtn.getAttribute('data-toggle-test-runner') || '';
            const runnerBox = runnerId ? document.getElementById(runnerId) : null;
            if (runnerBox) {
                runnerBox.classList.toggle('is-hidden');
            }
            return;
        }

        const resetBtn = event.target.closest('[data-reset-task]');
        if (resetBtn) {
            event.preventDefault();
            const taskKey = resetBtn.getAttribute('data-reset-task') || '';
            const resetForm = taskKey ? document.getElementById(`form-reset-${taskKey}`) : null;
            if (!resetForm) {
                return;
            }
            const confirmed = await confirm(
                t('admin_integrations.llm_reset_confirm_msg'),
                {
                    title: t('admin_integrations.llm_reset_confirm_title'),
                    confirmText: t('admin_integrations.llm_reset_confirm_btn'),
                    type: 'warning',
                }
            );
            if (confirmed) {
                resetForm.submit();
            }
            return;
        }

        const runTestBtn = event.target.closest('[data-run-task-test]');
        if (runTestBtn) {
            event.preventDefault();
            const taskKey = runTestBtn.getAttribute('data-run-task-test') || '';
            const sampleInput = document.getElementById(`sample_input_${taskKey}`);
            const outputBox = document.getElementById(`test-output-${taskKey}`);
            if (!taskKey || !sampleInput || !outputBox) {
                return;
            }

            const originalNodes = Array.from(runTestBtn.childNodes).map((n) => n.cloneNode(true));
            runTestBtn.disabled = true;
            runTestBtn.textContent = t('admin_integrations.llm_test_running');

            outputBox.classList.remove('is-hidden');
            setMessageTone(outputBox, 'muted');
            outputBox.textContent = t('admin_integrations.llm_sending_request');

            try {
                const csrfToken = getCsrfToken();
                const res = await fetch('/api/admin/llm/test-task', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
                    },
                    body: JSON.stringify({
                        _csrf_token: csrfToken,
                        task_key: taskKey,
                        sample_input: sampleInput.value,
                    }),
                });

                const payload = await res.json();
                if (res.ok && payload.success && payload.data && payload.data.success !== false) {
                    setMessageTone(outputBox, 'normal');
                    let outText = `${t('admin_integrations.llm_result_header', {
                        model: payload.data.model_used,
                        duration: payload.data.duration_ms,
                    })}\n\n`;
                    if (payload.data.structured_data) {
                        outText += JSON.stringify(payload.data.structured_data, null, 2);
                    } else {
                        outText += payload.data.text_result || t('admin_integrations.llm_no_text_output');
                    }
                    outputBox.textContent = outText;
                } else {
                    setMessageTone(outputBox, 'danger');
                    outputBox.textContent = t('admin_integrations.llm_error_prefix', {
                        message: extractErrorMessage(payload, t('admin_integrations.llm_unknown_error')),
                    });
                }
            } catch (err) {
                setMessageTone(outputBox, 'danger');
                outputBox.textContent = t('admin_integrations.llm_network_error', { message: err.message });
            } finally {
                runTestBtn.disabled = false;
                runTestBtn.textContent = '';
                originalNodes.forEach((n) => runTestBtn.appendChild(n));
            }
        }
    });

    const btnTest = document.getElementById('btn-test-connection');
    const btnTestLabel = document.getElementById('btn-test-label');
    const spinner = document.getElementById('btn-test-spinner');
    const badgeContainer = document.getElementById('test-status-badge');
    const messageBox = document.getElementById('test-message-box');
    const timestampBox = document.getElementById('test-timestamp');

    if (btnTest) {
        btnTest.addEventListener('click', async () => {
            btnTest.disabled = true;
            if (spinner) {
                spinner.classList.remove('is-hidden');
            }
            if (btnTestLabel) {
                btnTestLabel.textContent = t('admin_integrations.llm_testing_connection');
            }
            if (messageBox) {
                setMessageTone(messageBox, 'muted');
                messageBox.textContent = t('admin_integrations.llm_checking_ollama');
            }

            try {
                const csrfToken = getCsrfToken();
                const res = await fetch('/api/admin/llm/test-connection', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
                    },
                    body: JSON.stringify({ _csrf_token: csrfToken }),
                });

                const payload = await res.json();
                const now = new Date().toLocaleTimeString(getLocale() === 'en' ? 'en-GB' : 'de-DE');

                if (res.ok && payload.success && payload.data) {
                    renderStatusBadge(badgeContainer, 'success', t('admin_integrations.llm_status_reachable'));
                    if (messageBox) {
                        setMessageTone(messageBox, 'success');
                        messageBox.textContent = payload.data.message || t('admin_integrations.llm_connection_success');
                    }
                    if (timestampBox) {
                        timestampBox.textContent = t('admin_integrations.llm_last_checked', { time: now });
                    }
                } else {
                    const errStatus =
                        payload?.error?.details?.status ||
                        payload?.data?.status ||
                        'connection_failed';

                    if (errStatus === 'model_not_found') {
                        renderStatusBadge(badgeContainer, 'warning', t('admin_integrations.llm_status_model_not_found'));
                    } else {
                        renderStatusBadge(badgeContainer, 'danger', t('admin_integrations.llm_status_connection_failed'));
                    }
                    if (messageBox) {
                        setMessageTone(messageBox, 'danger');
                        messageBox.textContent = extractErrorMessage(payload, t('admin_integrations.llm_connection_error_fallback'));
                    }
                    if (timestampBox) {
                        timestampBox.textContent = t('admin_integrations.llm_last_checked', { time: now });
                    }
                }
            } catch (err) {
                renderStatusBadge(badgeContainer, 'danger', t('admin_integrations.llm_status_network_error'));
                if (messageBox) {
                    setMessageTone(messageBox, 'danger');
                    messageBox.textContent = t('admin_integrations.llm_network_api_error', { message: err.message });
                }
            } finally {
                btnTest.disabled = false;
                if (spinner) {
                    spinner.classList.add('is-hidden');
                }
                if (btnTestLabel) {
                    btnTestLabel.textContent = t('admin_integrations.llm_test_connection');
                }
            }
        });
    }

    const btnFetchModels = document.getElementById('btn-fetch-models');
    const btnFetchLabel = document.getElementById('btn-fetch-models-label');
    const badgesContainer = document.getElementById('models-badges-container');
    const datalist = document.getElementById('models-datalist');

    if (btnFetchModels) {
        btnFetchModels.addEventListener('click', async () => {
            btnFetchModels.disabled = true;
            if (btnFetchLabel) {
                btnFetchLabel.textContent = t('admin_integrations.llm_loading_models');
            }

            try {
                const res = await fetch('/api/admin/llm/models', {
                    headers: { 'Accept': 'application/json' },
                });
                const payload = await res.json();
                if (res.ok && payload.success && payload.data && Array.isArray(payload.data.models)) {
                    if (badgesContainer) {
                        badgesContainer.textContent = '';
                    }
                    if (datalist) {
                        datalist.textContent = '';
                    }

                    const models = payload.data.models;
                    if (models.length === 0) {
                        if (badgesContainer) {
                            const emptySpan = document.createElement('span');
                            emptySpan.className = 'text-muted adm-int-subtext';
                            emptySpan.textContent = t('admin_integrations.llm_no_models_found');
                            badgesContainer.appendChild(emptySpan);
                        }
                    } else {
                        models.forEach((m) => {
                            if (badgesContainer) {
                                const chip = document.createElement('button');
                                chip.type = 'button';
                                chip.className = 'badge badge-neutral adm-llm-model-chip';
                                chip.setAttribute('data-select-model', m.name);
                                chip.title = t('admin_integrations.llm_use_as_default_model');
                                chip.textContent = m.name + (m.size ? ` (${m.size})` : '');
                                badgesContainer.appendChild(chip);
                            }

                            if (datalist) {
                                const opt = document.createElement('option');
                                opt.value = m.name;
                                if (m.size) {
                                    opt.textContent = m.size;
                                }
                                datalist.appendChild(opt);
                            }
                        });
                    }
                } else {
                    toast.error(extractErrorMessage(payload, t('admin_integrations.llm_fetch_models_failed')));
                }
            } catch (err) {
                toast.error(t('admin_integrations.llm_fetch_models_error', { message: err.message }));
            } finally {
                btnFetchModels.disabled = false;
                if (btnFetchLabel) {
                    btnFetchLabel.textContent = t('admin_integrations.llm_fetch_models');
                }
            }
        });
    }
}

/**
 * 3. Webhooks & Monitoring Tabs (views/admin/webhooks.php)
 */
function initWebhooksAdmin() {
    const root = document.getElementById('webhooks-admin-root');
    if (!root) {
        return;
    }

    const tabButtons = root.querySelectorAll('[data-wh-tab]');
    const tabPanes = root.querySelectorAll('.adm-wh-tab-pane');

    function activateTab(tabId) {
        const targetPane = root.querySelector(`[id="${tabId}"]`);
        if (!targetPane) {
            return;
        }

        tabButtons.forEach((btn) => {
            const isActive = btn.getAttribute('data-wh-tab') === tabId;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });

        tabPanes.forEach((pane) => {
            pane.classList.toggle('is-hidden', pane.id !== tabId);
        });
    }

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.preventDefault();
            const tabId = btn.getAttribute('data-wh-tab');
            if (tabId) {
                activateTab(tabId);
            }
        });
    });

    if (window.location.hash && window.location.hash.length > 1) {
        const hashId = window.location.hash.slice(1);
        activateTab(hashId);
    }

    // Webhook-Bearbeiten-Modal (F-094): wiederverwendet dasselbe Modal für Anlegen und Bearbeiten
    const modal = document.getElementById('modal-create-webhook');
    const form = document.getElementById('webhook-subscription-form');
    const titleEl = document.getElementById('createWebhookModalTitle');
    const nameInput = document.getElementById('sub_name');
    const urlInput = document.getElementById('sub_url');
    const formatSelect = document.getElementById('payload_format');
    const centerSelect = document.getElementById('filter_center');
    const secretInput = document.getElementById('secret_token');
    const activeGroup = document.getElementById('webhook-active-group');
    const activeCheckbox = document.getElementById('webhook_is_active');

    function resetWebhookFormForCreate() {
        if (!form) return;
        form.action = '/admin/webhooks';
        if (titleEl && titleEl.dataset.titleCreate) {
            titleEl.textContent = titleEl.dataset.titleCreate;
        }
        if (nameInput) nameInput.value = '';
        if (urlInput) urlInput.value = '';
        if (formatSelect) formatSelect.value = 'generic_json';
        if (centerSelect) centerSelect.value = '';
        if (secretInput) {
            secretInput.value = '';
            if (secretInput.dataset.placeholderCreate) {
                secretInput.placeholder = secretInput.dataset.placeholderCreate;
            }
        }
        if (activeGroup) activeGroup.classList.add('is-hidden');
        if (activeCheckbox) activeCheckbox.checked = true;
        const defaults = new Set(['ticket.created', 'ticket.status_changed', 'sla.breached']);
        form.querySelectorAll('input[name="subscribed_events[]"]').forEach((cb) => {
            if (cb instanceof HTMLInputElement) {
                cb.checked = defaults.has(cb.value);
            }
        });
    }

    root.querySelectorAll('[data-modal-open="modal-create-webhook"]').forEach((btn) => {
        btn.addEventListener('click', () => {
            resetWebhookFormForCreate();
        });
    });

    root.querySelectorAll('[data-webhook-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!modal || !form) return;
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-webhook-payload') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) return;

            form.action = '/admin/webhooks/' + encodeURIComponent(String(data.id));
            if (titleEl && titleEl.dataset.titleEdit) {
                titleEl.textContent = titleEl.dataset.titleEdit;
            }
            if (nameInput) nameInput.value = data.name || '';
            if (urlInput) urlInput.value = data.target_url || '';
            if (formatSelect && data.payload_format) formatSelect.value = data.payload_format;
            if (centerSelect) centerSelect.value = data.filter_service_center_id || '';
            if (secretInput) {
                secretInput.value = '';
                if (secretInput.dataset.placeholderEdit) {
                    secretInput.placeholder = secretInput.dataset.placeholderEdit;
                }
            }
            if (activeGroup) activeGroup.classList.remove('is-hidden');
            if (activeCheckbox) activeCheckbox.checked = Boolean(data.is_active);

            const selectedEvents = new Set(Array.isArray(data.subscribed_events) ? data.subscribed_events : []);
            form.querySelectorAll('input[name="subscribed_events[]"]').forEach((cb) => {
                if (cb instanceof HTMLInputElement) {
                    cb.checked = selectedEvents.has(cb.value);
                }
            });

            modal.classList.add('is-open');
            if (nameInput) nameInput.focus();
        });
    });
}

export function initAdminIntegrations() {
    initCmdbTypeTemplateBuilder();
    initLlmAdmin();
    initWebhooksAdmin();
}
