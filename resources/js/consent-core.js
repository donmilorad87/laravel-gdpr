/**
 * Pure helpers of the cookie consent (no DOM), shared by CookieConsent and the node tests.
 * Cookie format (spec §3.4), written by the browser with the id and signature the server issued:
 *   v{version}~{uuid}~{unix}~{service.service…}~{signature (32 hex)}
 */

export const KEY_PATTERN = /^[a-z0-9_-]{1,40}$/;
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const MAX_KEYS = 100;
const MAX_DOMAIN_PARTS = 20;

/** Google Consent Mode v2 signals per category (spec §3.6). */
const CONSENT_MODE = {
    marketing: ['ad_storage', 'ad_user_data', 'ad_personalization'],
    statistics: ['analytics_storage'],
    preferences: ['functionality_storage', 'personalization_storage'],
};

/** Null when missing, malformed or from another consent version. The server alone verifies the signature. */
export function parseConsentCookie(cookieHeader, name, version) {
    const pair = String(cookieHeader)
        .split(';')
        .map((part) => part.trim())
        .find((part) => part.startsWith(`${name}=`));
    const parts = pair ? pair.slice(name.length + 1).split('~') : [];
    if (parts.length !== 5 || parts[0] !== `v${version}` || !UUID_PATTERN.test(parts[1])
        || !/^\d{1,12}$/.test(parts[2]) || !/^[a-f0-9]{32}$/.test(parts[4])) {
        return null;
    }
    const services = parts[3] === '' ? [] : parts[3].split('.');
    if (!services.every((key) => KEY_PATTERN.test(key))) {
        return null;
    }

    return { version, consentId: parts[1], issuedAt: Number(parts[2]), services: services.slice(0, MAX_KEYS), signature: parts[4] };
}

export function serializeConsentCookie({ version, consentId, issuedAt, services, signature }) {
    return [`v${version}`, consentId, String(issuedAt), [...services].sort().join('.'), signature].join('~');
}

/** Categories fully allowed (spec §3.3): necessary always; others only when non-empty and every service is allowed. */
export function categoriesFor(services, catalog) {
    return catalog
        .filter((category) => category.key === 'necessary'
            || (category.services.length > 0 && category.services.every((service) => services.includes(service.key))))
        .map((category) => category.key);
}

export function allows(services, catalog, key) {
    const category = catalog.find((item) => item.key === key);
    if (category) {
        return categoriesFor(services, catalog).includes(key);
    }
    const necessary = catalog.find((item) => item.key === 'necessary')?.services.map((service) => service.key) ?? [];

    return services.includes(key) || necessary.includes(key);
}

/** True when a choice grants nothing that was not already allowed (a refusal or withdrawal). */
export function isNarrowing(before, after) {
    return after.every((key) => before.includes(key));
}

/** Service keys behind a list of service and/or category keys. */
export function expandKeys(keys, catalog) {
    const known = catalog.flatMap((category) => category.services.map((service) => service.key));
    const expanded = keys.flatMap((key) => catalog.find((category) => category.key === key)?.services.map((service) => service.key) ?? [key]);

    return [...new Set(expanded.filter((key) => known.includes(key)))];
}

/**
 * Domain attributes to try when deleting a cookie: host-only (''), the host, then every parent suffix.
 * Browsers ignore the ones they may not set (public suffixes such as co.uk), so trying all of them is safe (spec §3.8).
 */
export function cookieDomains(hostname) {
    if (hostname.startsWith('[') || hostname === '') {
        return [''];
    }
    if (/^\d{1,3}(\.\d{1,3}){3}$/.test(hostname) || !hostname.includes('.')) {
        return ['', hostname];
    }
    const parts = hostname.split('.').slice(-MAX_DOMAIN_PARTS);

    return ['', ...parts.map((_, index) => parts.slice(index).join('.'))];
}

/** Present cookie names matching a comma-separated list of names and prefix* patterns. */
export function matchCookieNames(present, patterns) {
    const list = String(patterns).split(',').map((pattern) => pattern.trim()).filter((pattern) => pattern !== '');

    return present.filter((name) => list.some((pattern) => (pattern.endsWith('*') ? name.startsWith(pattern.slice(0, -1)) : name === pattern)));
}

export function consentModeState(categories) {
    const state = {};
    for (const [category, signals] of Object.entries(CONSENT_MODE)) {
        for (const signal of signals) {
            state[signal] = categories.includes(category) ? 'granted' : 'denied';
        }
    }
    state.security_storage = 'granted';

    return state;
}
