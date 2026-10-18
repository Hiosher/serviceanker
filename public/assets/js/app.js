import { apiRequest } from './modules/api.js';
import { initCatalog } from './modules/catalog.js';
import { initCollisionDetection } from './modules/collision.js';
import { initLdapAdmin } from './modules/ldap.js';
import { initSidebar } from './modules/sidebar.js';
import { initSmartSearch } from './modules/smart_search.js';
import { initTicketDeflection } from './modules/deflection.js';

window.ServiceAnker = {
    apiRequest,
};

document.addEventListener('DOMContentLoaded', () => {
    initSidebar();
    initCollisionDetection();
    initLdapAdmin();
    initSmartSearch();
    initTicketDeflection();
    initCatalog();
});
