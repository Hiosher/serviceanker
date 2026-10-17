import { apiRequest } from './modules/api.js';
import { initCollisionDetection } from './modules/collision.js';
import { initLdapAdmin } from './modules/ldap.js';

window.ServiceAnker = {
    apiRequest,
};

document.addEventListener('DOMContentLoaded', () => {
    initCollisionDetection();
    initLdapAdmin();
});
