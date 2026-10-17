import { apiRequest } from './modules/api.js';
import { initCollisionDetection } from './modules/collision.js';
import { initLdapAdmin } from './modules/ldap.js';
import { initSidebar } from './modules/sidebar.js';

window.ServiceAnker = {
    apiRequest,
};

document.addEventListener('DOMContentLoaded', () => {
    initSidebar();
    initCollisionDetection();
    initLdapAdmin();
});
