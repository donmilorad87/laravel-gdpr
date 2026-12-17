import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    parseConsentCookie,
    serializeConsentCookie,
    categoriesFor,
    allows,
    cookieDomains,
    matchCookieNames,
    consentModeState,
    expandKeys,
    isNarrowing,
} from '../consent-core.js';

const UUID = '0b6f3b0e-7b51-4d8f-9a63-3c3b1f6b9c11';
const SIG = 'a'.repeat(32);
const CATALOG = [
    { key: 'necessary', services: [{ key: 'consent', cookies: 'gdpr_consent' }, { key: 'session', cookies: 'laravel_session' }] },
    { key: 'statistics', services: [{ key: 'ga', cookies: '_ga,_ga_*' }, { key: 'matomo', cookies: '_pk_*' }] },
    { key: 'marketing', services: [] },
];

test('parses a well-formed cookie among others', () => {
    const header = `theme=dark; gdpr_consent=v3~${UUID}~1700000000~consent.ga.session~${SIG}; other=1`;
    assert.deepEqual(parseConsentCookie(header, 'gdpr_consent', 3), {
        version: 3, consentId: UUID, issuedAt: 1700000000, services: ['consent', 'ga', 'session'], signature: SIG,
    });
});

test('rejects other versions, bad uuids, bad signatures and junk', () => {
    const good = `v3~${UUID}~1700000000~consent~${SIG}`;
    assert.equal(parseConsentCookie(`gdpr_consent=${good}`, 'gdpr_consent', 4), null);
    assert.equal(parseConsentCookie(`gdpr_consent=v3~nope~1~consent~${SIG}`, 'gdpr_consent', 3), null);
    assert.equal(parseConsentCookie(`gdpr_consent=v3~${UUID}~1~consent~short`, 'gdpr_consent', 3), null);
    assert.equal(parseConsentCookie(`gdpr_consent=${good}~extra`, 'gdpr_consent', 3), null);
    assert.equal(parseConsentCookie('', 'gdpr_consent', 3), null);
    assert.equal(parseConsentCookie(`xgdpr_consent=${good}`, 'gdpr_consent', 3), null);
    assert.deepEqual(parseConsentCookie(`gdpr_consent=v3~${UUID}~1~~${SIG}`, 'gdpr_consent', 3).services, []);
});

test('serialises with sorted services in the server format', () => {
    const value = serializeConsentCookie({ version: 2, consentId: UUID, issuedAt: 1700000000, services: ['session', 'ga', 'consent'], signature: SIG });
    assert.equal(value, `v2~${UUID}~1700000000~consent.ga.session~${SIG}`);
    assert.deepEqual(parseConsentCookie(`gdpr_consent=${value}`, 'gdpr_consent', 2).services, ['consent', 'ga', 'session']);
});

test('a category is allowed only when all its services are; empty categories never', () => {
    assert.deepEqual(categoriesFor(['ga'], CATALOG), ['necessary']);
    assert.deepEqual(categoriesFor(['ga', 'matomo'], CATALOG), ['necessary', 'statistics']);
    assert.ok(!categoriesFor(['ga', 'matomo'], CATALOG).includes('marketing'));
});

test('service keys need the service, category keys the whole category', () => {
    assert.equal(allows(['ga'], CATALOG, 'ga'), true);
    assert.equal(allows(['ga'], CATALOG, 'statistics'), false);
    assert.equal(allows(['ga', 'matomo'], CATALOG, 'statistics'), true);
    assert.equal(allows([], CATALOG, 'necessary'), true);
    assert.equal(allows([], CATALOG, 'session'), true);
    assert.equal(allows([], CATALOG, 'unknown'), false);
});

test('expands a category key to its services (for "Allow" buttons)', () => {
    assert.deepEqual(expandKeys(['statistics', 'x'], CATALOG), ['ga', 'matomo']);
});

test('cookie domains cover the host and every parent suffix (co.uk bug)', () => {
    assert.deepEqual(cookieDomains('www.shop.example.co.uk'), ['', 'www.shop.example.co.uk', 'shop.example.co.uk', 'example.co.uk', 'co.uk', 'uk']);
    assert.deepEqual(cookieDomains('localhost'), ['', 'localhost']);
    assert.deepEqual(cookieDomains('192.168.0.10'), ['', '192.168.0.10']);
    assert.deepEqual(cookieDomains('[::1]'), ['']);
});

test('matches cookie names exactly or by prefix*', () => {
    assert.deepEqual(matchCookieNames(['_ga', '_ga_ABC', '_gat', 'theme'], '_ga, _ga_*'), ['_ga', '_ga_ABC']);
    assert.deepEqual(matchCookieNames(['a'], ''), []);
});

test('consent mode maps categories, security always granted', () => {
    assert.deepEqual(consentModeState(['necessary', 'statistics']), {
        ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied',
        analytics_storage: 'granted', functionality_storage: 'denied', personalization_storage: 'denied',
        security_storage: 'granted',
    });
});

test('a choice is narrowing only when it grants nothing new', () => {
    assert.equal(isNarrowing(['consent', 'session', 'ga'], ['consent', 'session']), true);
    assert.equal(isNarrowing(['consent', 'session'], ['consent', 'session']), true);
    assert.equal(isNarrowing(['consent', 'session'], ['consent', 'session', 'ga']), false);
    assert.equal(isNarrowing(['consent', 'ga'], ['consent', 'matomo']), false);
    assert.equal(isNarrowing([], []), true);
});
