/**
 * Ticket-Kollaboration (Zuarbeiten) & Ad-hoc-Genehmigungen (F-077)
 * Dynamische Ziel-/Quellensteuerung in den Footer-Drawern ohne Inline-Skripte.
 */

export function initTicketCollaboration() {
    initCollaborationForm();
    initAdhocApprovalForm();
    initFocusAnchorOpeners();
}

function setFieldGroupActive(groupEl, isActive, optionalFieldNames = new Set()) {
    groupEl.style.display = isActive ? '' : 'none';
    groupEl.querySelectorAll('select[name], input[name], textarea[name]').forEach((field) => {
        const isOptional = optionalFieldNames.has(field.name);
        field.disabled = !isActive;
        field.required = isActive && !isOptional;

        const searchableWrap = field.closest('.searchable-select');
        if (searchableWrap) {
            searchableWrap.classList.toggle('is-disabled', !isActive);
            if (!isActive) {
                searchableWrap.classList.remove('is-invalid');
            }
        }
    });
}

function initCollaborationForm() {
    const form = document.querySelector('[data-collab-form="true"]');
    if (!form) {
        return;
    }

    const typeSelect = form.querySelector('[data-collab-target-type="true"]');
    const groups = Array.from(form.querySelectorAll('[data-collab-target-group]'));
    if (!typeSelect || groups.length === 0) {
        return;
    }

    const syncTargetFields = () => {
        const selected = typeSelect.value;
        groups.forEach((groupEl) => {
            const isMatch = groupEl.getAttribute('data-collab-target-group') === selected;
            setFieldGroupActive(groupEl, isMatch);
        });
    };

    typeSelect.addEventListener('change', syncTargetFields);
    syncTargetFields();
}

function initAdhocApprovalForm() {
    const form = document.querySelector('[data-adhoc-approval-form="true"]');
    if (!form) {
        return;
    }

    const sourceSelect = form.querySelector('[data-approval-source-select="true"]');
    const groups = Array.from(form.querySelectorAll('[data-approval-source-group]'));
    const quorumGroup = form.querySelector('[data-approval-quorum-group="true"]');
    const quorumInput = quorumGroup ? quorumGroup.querySelector('input[name="required_approvals_count"]') : null;
    if (!sourceSelect || groups.length === 0) {
        return;
    }

    const quorumSources = new Set(['irm_position', 'custom_group', 'ldap_group', 'service_center_lead']);
    const optionalFields = new Set(['deputy_user_id']);

    const syncSourceFields = () => {
        const selected = sourceSelect.value;

        groups.forEach((groupEl) => {
            const groupKey = groupEl.getAttribute('data-approval-source-group');
            const isMatch = groupKey === selected;
            setFieldGroupActive(groupEl, isMatch, optionalFields);
        });

        if (quorumGroup) {
            const supportsQuorum = quorumSources.has(selected);
            quorumGroup.style.display = supportsQuorum ? '' : 'none';
            if (quorumInput) {
                quorumInput.disabled = !supportsQuorum;
                if (!supportsQuorum) {
                    quorumInput.value = '1';
                }
            }
        }
    };

    sourceSelect.addEventListener('change', syncSourceFields);
    syncSourceFields();
}

function initFocusAnchorOpeners() {
    document.querySelectorAll('a[href="#ticket-collaborations-card"]').forEach((link) => {
        link.addEventListener('click', () => {
            const card = document.getElementById('ticket-collaborations-card');
            if (card && card.tagName === 'DETAILS') {
                card.open = true;
            }
        });
    });
}
