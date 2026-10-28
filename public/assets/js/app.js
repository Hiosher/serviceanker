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

window.ServiceAnker = {
    apiRequest,
    initSearchableSelect,
};

document.addEventListener('DOMContentLoaded', () => {
    initSidebar();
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
});
