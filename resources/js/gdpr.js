/**
 * Front-end entry of the GDPR package: import it from the host's Vite entry, e.g.
 *   import '../../vendor/blazingsun/laravel-gdpr/resources/js/gdpr.js';
 */
import { CookieConsent, openReconsent } from './CookieConsent.js';
import { PrivacyZone } from './PrivacyZone.js';
import { bindConfirm } from './confirm.js';

const consentRoot = document.getElementById('gdpr-consent');
if (consentRoot) {
    new CookieConsent(consentRoot);
}
const reconsent = document.querySelector('[data-gdpr-reconsent]');
if (reconsent instanceof HTMLDialogElement) {
    openReconsent(reconsent);
}
const zone = document.querySelector('[data-gdpr-zone]');
if (zone) {
    new PrivacyZone(zone);
}
bindConfirm();

export { CookieConsent, PrivacyZone };
