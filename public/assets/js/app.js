import { apiRequest } from './modules/api.js';
import { initCollisionDetection } from './modules/collision.js';

window.ServiceAnker = {
    apiRequest,
};

document.addEventListener('DOMContentLoaded', () => {
    initCollisionDetection();
});
