import { apiRequest } from './modules/api.js';
import { initRequiredLabels, initDeclarativeUiActions } from './modules/forms.js';
import { initSearchableSelect } from './modules/searchable_select.js';
import { initSidebar } from './modules/sidebar.js';
import { initUserMenu } from './modules/user_menu.js';
import { initTopbar } from './modules/topbar.js';
import { initTheme, setTheme } from './modules/theme.js';
import { confirm, alert, prompt, toast, initModalInterception } from './modules/modal.js';

window.ServiceAnker = {
    apiRequest,
    initSearchableSelect,
    setTheme,
    confirm,
    alert,
    prompt,
    toast,
    modal: { confirm, alert, prompt }
};

document.addEventListener('DOMContentLoaded', () => {
    // Globale Kernmodule
    initTheme();
    initSidebar();
    initTopbar();
    initUserMenu();
    initRequiredLabels();
    initDeclarativeUiActions();
    initSearchableSelect();
    initModalInterception();

    // Fach- & Admin-Module bedarfsgesteuert nach DOM-Markern nachladen
    if (document.getElementById('notificationsForm') || document.getElementById('csat-form')) {
        import('./modules/portal_profile.js').then((m) => {
            m.initProfileNotifications();
            m.initCsatFeedback();
        });
    }
    if (document.getElementById('smart-search-input')) {
        import('./modules/smart_search.js').then((m) => m.initSmartSearch());
    }
    if (document.getElementById('deflection-suggestions')) {
        import('./modules/deflection.js').then((m) => m.initTicketDeflection());
    }
    if (document.getElementById('catalog-grid')) {
        import('./modules/catalog.js').then((m) => m.initCatalog());
    }
    if (document.getElementById('ticket-collaboration-root')) {
        import('./modules/collision.js').then((m) => m.initCollisionDetection());
    }
    if (document.getElementById('ticket-comment-stream') || document.getElementById('ticket-action-bar-wrap')) {
        import('./modules/ticket_actions.js').then((m) => m.initTicketActions());
    }
    if (
        document.querySelector(
            '.ticket-table-main, form[action="/tickets/incident"], form[action="/tickets/request"], #create-change-form, #ticket-collaboration-root'
        )
    ) {
        import('./modules/tickets.js').then((m) => m.initTickets());
    }
    if (document.getElementById('war-room-root')) {
        import('./modules/major_incidents.js').then((m) => m.initMajorIncidents());
    }
    if (document.getElementById('ldap-config-form')) {
        import('./modules/ldap.js').then((m) => m.initLdapAdmin());
    }
    if (document.querySelector('.markdown-body, .doc-toc, .tab-btn[data-tab="tab-documentation"]')) {
        import('./modules/docs.js').then((m) => m.initMarkdownDocs());
    }
    if (
        window.location.pathname.startsWith('/app-procurement') ||
        window.location.pathname.startsWith('/procurement') ||
        document.querySelector('select[data-auto-submit="true"], #proc-wizard-form, #procurement-dossier-root, .proc-test-matrix')
    ) {
        import('./modules/procurement.js').then((m) => m.initProcurement());
    }
    if (document.getElementById('blueprint-designer-form')) {
        import('./modules/procurement_blueprint_designer.js').then((m) => m.initProcurementBlueprintDesigner());
    }
    if (
        document.querySelector('[data-cmdb-attr-form], #topology-root, #modal-assign-license, #template-form:not([data-admin-template-form])')
    ) {
        import('./modules/cmdb_assets.js').then((m) => m.initCmdbAndAssets());
    }
    if (
        document.querySelector(
            '[data-irm-request-form], [data-irm-campaign-form], [data-irm-regularize-toggle], .ci-tab-btn[data-ci-tab]'
        )
    ) {
        import('./modules/irm.js').then((m) => m.initIrm());
    }
    if (document.querySelector('[data-admin-users-rbac]')) {
        import('./modules/admin_users_rbac.js').then((m) => m.initAdminUsersRbac());
    }
    if (document.querySelector('[data-admin-service-routing]')) {
        import('./modules/admin_service_routing.js').then((m) => m.initAdminServiceRouting());
    }
    if (document.querySelector('[data-admin-template-form]')) {
        import('./modules/admin_templates.js').then((m) => m.initAdminTemplates());
    }
    if (
        document.querySelector(
            '#admin-category-form-root, #admin-canned-responses-root, #admin-macros-root, #admin-csat-root, [data-progress-width], #dag-graph-wrapper'
        )
    ) {
        import('./modules/admin_catalog_macros.js').then((m) => m.initAdminCatalogMacros());
    }
    if (document.querySelector('[data-admin-mail-root]')) {
        import('./modules/admin_mail.js').then((m) => m.initAdminMail());
    }
    if (document.querySelector('[data-admin-integrations], #cmdb-type-template-form, #llm-admin-root, #webhooks-admin-root')) {
        import('./modules/admin_integrations.js').then((m) => m.initAdminIntegrations());
    }
    if (document.querySelector('[data-admin-settings]')) {
        import('./modules/admin_settings.js').then((m) => m.initAdminSettings());
    }
});
