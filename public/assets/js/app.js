import { apiRequest } from './modules/api.js';
import { initI18n, t, getLocale } from './modules/i18n.js';
import { initRequiredLabels, initDeclarativeUiActions } from './modules/forms.js';
import { initSearchableSelect } from './modules/searchable_select.js';
import { initSidebar } from './modules/sidebar.js';
import { initUserMenu } from './modules/user_menu.js';
import { initTopbar } from './modules/topbar.js';
import { initTheme, setTheme } from './modules/theme.js';
import { confirm, alert, prompt, toast, initModalInterception, initServerErrorModal, initServerFlashToasts } from './modules/modal.js';
import { initScrollPreservation, preserveScroll, reapplyPreservedScroll, restoreSidebarStateEarly } from './modules/scroll_restoration.js';

window.ServiceAnker = {
    apiRequest,
    t,
    getLocale,
    initSearchableSelect,
    setTheme,
    preserveScroll,
    reapplyPreservedScroll,
    confirm,
    alert,
    prompt,
    toast,
    modal: { confirm, alert, prompt }
};

const MODULE_ASSET_QUERY = (() => {
    try {
        return new URL(import.meta.url).search || '';
    } catch {
        return '';
    }
})();

const importModule = (relPath) => import(`${relPath}${MODULE_ASSET_QUERY}`);

document.addEventListener('DOMContentLoaded', async () => {
    // Scroll-Positionen & Sidebar-Zustand sofort synchron wiederherstellen (vor asynchronem i18n-Laden, Zero-Jump, F-111 / F-130)
    initScrollPreservation();
    restoreSidebarStateEarly();

    // Sprachkatalog vor der Initialisierung interaktiver Module laden (CSP-konformes ES6-Modul)
    await initI18n();

    // Globale Kernmodule
    initTheme();
    initSidebar();
    initTopbar();
    initUserMenu();
    initRequiredLabels();
    initDeclarativeUiActions();
    initSearchableSelect();
    initModalInterception();
    initServerFlashToasts();
    initServerErrorModal();

    // Fach- & Admin-Module bedarfsgesteuert nach DOM-Markern nachladen
    if (
        document.querySelector(
            '[data-table-viewport="true"], [data-table-fullscreen-card="true"], [data-table-fullscreen-toggle="true"], [data-table-footer-bar="true"]'
        )
    ) {
        importModule('./modules/table_viewport.js').then((m) => m.initTableViewport());
    }
    if (document.getElementById('notificationsForm') || document.getElementById('csat-form')) {
        importModule('./modules/portal_profile.js').then((m) => {
            m.initProfileNotifications();
            m.initCsatFeedback();
        });
    }
    if (document.getElementById('smart-search-input')) {
        importModule('./modules/smart_search.js').then((m) => m.initSmartSearch());
    }
    if (document.getElementById('deflection-suggestions')) {
        importModule('./modules/deflection.js').then((m) => m.initTicketDeflection());
    }
    if (document.getElementById('catalog-grid')) {
        importModule('./modules/catalog.js').then((m) => m.initCatalog());
    }
    if (document.getElementById('ticket-collaboration-root')) {
        importModule('./modules/collision.js').then((m) => m.initCollisionDetection());
        importModule('./modules/ticket_collaboration.js').then((m) => m.initTicketCollaboration());
    }
    if (document.getElementById('ticket-comment-stream') || document.getElementById('ticket-action-bar-wrap')) {
        importModule('./modules/ticket_actions.js').then((m) => m.initTicketActions());
    }
    if (
        document.querySelector(
            '.ticket-table-main, form[action="/tickets/incident"], form[action="/tickets/request"], #create-change-form, #ticket-collaboration-root'
        )
    ) {
        importModule('./modules/tickets.js').then((m) => m.initTickets());
    }
    if (
        document.querySelector(
            '[data-co-requester-picker="true"], #ticket-co-requesters-card, #email-cc[data-default-co-requester-cc], #transfer-co-requester-warning'
        )
    ) {
        importModule('./modules/ticket_co_requesters.js').then((m) => m.initTicketCoRequesters());
    }
    if (
        document.getElementById('drawer-panel-reclassify')
        || document.querySelector('[data-reclassify-escalation="true"]')
    ) {
        importModule('./modules/ticket_reclassification.js').then((m) => m.initTicketReclassification());
    }
    if (document.getElementById('war-room-root')) {
        importModule('./modules/major_incidents.js').then((m) => m.initMajorIncidents());
    }
    if (document.getElementById('ldap-config-form')) {
        importModule('./modules/ldap.js').then((m) => m.initLdapAdmin());
    }
    if (document.querySelector('.markdown-body, .doc-toc')) {
        importModule('./modules/docs.js').then((m) => m.initMarkdownDocs());
    }
    if (
        window.location.pathname.startsWith('/app-procurement') ||
        window.location.pathname.startsWith('/procurement') ||
        document.querySelector('#proc-wizard-form, #procurement-dossier-root, .proc-test-matrix')
    ) {
        importModule('./modules/procurement.js').then((m) => m.initProcurement());
    }
    if (document.getElementById('procurement-emails')) {
        importModule('./modules/procurement_email.js').then((m) => m.initProcurementEmail());
    }
    if (document.getElementById('blueprint-designer-form')) {
        importModule('./modules/procurement_blueprint_designer.js').then((m) => m.initProcurementBlueprintDesigner());
    }
    if (
        document.querySelector('[data-cmdb-attr-form], [data-sbom-assistant], #topology-root, #modal-assign-license, #template-form:not([data-admin-template-form])')
    ) {
        importModule('./modules/cmdb_assets.js').then((m) => m.initCmdbAndAssets());
    }
    if (document.querySelector('[data-data-mgmt-root="true"]')) {
        importModule('./modules/data_management.js').then((m) => m.initDataManagement());
    }
    if (document.querySelector('[data-cmdb-health-root="true"]')) {
        importModule('./modules/cmdb_health.js').then((m) => m.initCmdbHealth());
    }
    if (document.querySelector('[data-locations-root="true"], [data-cmdb-detail-cards="true"]')) {
        importModule('./modules/locations.js').then((m) => m.initLocationsAndCmdbDetails());
    }
    if (document.querySelector('[data-contract-cost-toggle="true"], [data-contract-health-root="true"]')) {
        importModule('./modules/contracts.js').then((m) => m.initContracts());
    }
    if (
        document.querySelector(
            '[data-irm-request-form], [data-irm-campaign-form], [data-irm-certification-root], [data-irm-certification-show-root], [data-irm-schedule-form], [data-access-control-form], [data-irm-regularize-toggle], [data-irm-bulk-form], [data-irm-blueprint-root], [data-irm-positions-root], [data-irm-position-detail-root], [data-irm-templates-root], [data-irm-entitlements-root], [data-irm-connectors-root], .ci-tab-btn[data-ci-tab]'
        )
    ) {
        importModule('./modules/irm.js').then((m) => m.initIrm());
    }
    if (document.querySelector('[data-admin-users-rbac]')) {
        importModule('./modules/admin_users_rbac.js').then((m) => m.initAdminUsersRbac());
    }
    if (document.querySelector('[data-admin-custom-groups="true"]')) {
        importModule('./modules/admin_groups.js').then((m) => m.initAdminCustomGroups());
    }
    if (document.querySelector('[data-admin-service-routing]')) {
        importModule('./modules/admin_service_routing.js').then((m) => m.initAdminServiceRouting());
    }
    if (document.querySelector('[data-admin-template-form]')) {
        importModule('./modules/admin_templates.js').then((m) => m.initAdminTemplates());
    }
    if (
        document.querySelector(
            '#admin-category-form-root, #admin-canned-responses-root, #admin-macros-root, #admin-csat-root, [data-progress-width], #dag-graph-wrapper'
        )
    ) {
        importModule('./modules/admin_catalog_macros.js').then((m) => m.initAdminCatalogMacros());
    }
    if (document.querySelector('[data-admin-mail-root]')) {
        importModule('./modules/admin_mail.js').then((m) => m.initAdminMail());
    }
    if (document.querySelector('[data-admin-integrations], #cmdb-type-template-form, #llm-admin-root, #webhooks-admin-root')) {
        importModule('./modules/admin_integrations.js').then((m) => m.initAdminIntegrations());
    }
    if (document.querySelector('[data-admin-settings]')) {
        importModule('./modules/admin_settings.js').then((m) => m.initAdminSettings());
    }
    if (document.querySelector('[data-system-logs="true"]')) {
        importModule('./modules/system_logs.js').then((m) => m.initSystemLogs());
    }
    if (
        document.getElementById('vulnerability-advisory-root')
        || document.getElementById('vulnerability-cockpit-root')
        || document.getElementById('vulnerability-triage-root')
        || document.getElementById('vulnerability-finding-root')
        || document.getElementById('vulnerability-exceptions-root')
        || document.getElementById('vuln-admin-root')
        || document.querySelector('[data-vuln-scanner-form="true"]')
    ) {
        importModule('./modules/vulnerability.js').then((m) => m.initVulnerabilityModule());
    }
});
