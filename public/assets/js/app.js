import { apiRequest } from './modules/api.js';
import { initCatalog } from './modules/catalog.js';
import { initCollisionDetection } from './modules/collision.js';
import { initRequiredLabels } from './modules/forms.js';
import { initLdapAdmin } from './modules/ldap.js';
import { initSearchableSelect } from './modules/searchable_select.js';
import { initSidebar } from './modules/sidebar.js';
import { initSmartSearch } from './modules/smart_search.js';
import { initTicketDeflection } from './modules/deflection.js';
import { initTicketActions } from './modules/ticket_actions.js';
import { initUserMenu } from './modules/user_menu.js';
import { initMarkdownDocs } from './modules/docs.js';
import { initTopbar } from './modules/topbar.js';
import { confirm, alert, prompt, toast, initModalInterception } from './modules/modal.js';
import { initProcurement } from './modules/procurement.js';
import { initProcurementBlueprintDesigner } from './modules/procurement_blueprint_designer.js';

window.ServiceAnker = {
    apiRequest,
    initSearchableSelect,
    confirm,
    alert,
    prompt,
    toast,
    modal: { confirm, alert, prompt }
};

document.addEventListener('DOMContentLoaded', () => {
    initSidebar();
    initTopbar();
    initUserMenu();
    initRequiredLabels();
    initCollisionDetection();
    initTicketActions();
    initLdapAdmin();
    initSmartSearch();
    initTicketDeflection();
    initCatalog();
    initSearchableSelect();
    initMarkdownDocs();
    initModalInterception();
    initProcurement();
    initProcurementBlueprintDesigner();
});
