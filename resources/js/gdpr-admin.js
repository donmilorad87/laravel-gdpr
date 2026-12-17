/**
 * Admin entry of the GDPR package (only needed on /adminportal/gdpr pages):
 *   import '../../vendor/blazingsun/laravel-gdpr/resources/js/gdpr-admin.js';
 * The cookie dialog preview and confirmations come from gdpr.js, which every page loads.
 */
import { GdprAdmin } from './GdprAdmin.js';

if (document.querySelector('.gdpr-admin')) {
    new GdprAdmin(document);
}

export { GdprAdmin };
