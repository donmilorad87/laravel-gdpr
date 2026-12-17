import {
    allows,
    categoriesFor,
    consentModeState,
    cookieDomains,
    expandKeys,
    isNarrowing,
    matchCookieNames,
    parseConsentCookie,
    serializeConsentCookie,
} from './consent-core.js';

const MAX_NODES = 500;

/**
 * Cookie banner, options dialog and re-open button (spec §3). Markup: <x-gdpr::banner />.
 * The server holds back optional content (BlockScripts middleware); this class
 *  - shows the banner until a choice is made, then a floating button to change it,
 *  - posts each choice to the consent endpoint and stores the signed id it returns in the gdpr_consent cookie;
 *    when that fails, a refusal still applies to this page, a grant does not (the banner/dialog stays open with an error),
 *  - activates allowed content: <template data-gdpr-consent>, <script type="text/plain" data-gdpr-consent>,
 *    and elements with data-gdpr-src / data-gdpr-srcset / data-gdpr-data / data-gdpr-href; blocked iframes get an "Allow <service>" button,
 *  - on withdrawal deletes the revoked services' cookies on this host and every parent domain, then reloads.
 * Public API: window.gdprConsent.open() / .has(key) / .services(); event "gdpr:consent" on document.
 */
export class CookieConsent {
    constructor(root) {
        this.root = root;
        this.dialog = root.querySelector('[data-gdpr-dialog]');
        this.version = Number(root.dataset.version || '1');
        this.cookieName = root.dataset.cookie || 'gdpr_consent';
        this.catalog = CookieConsent.readCatalog();
        this.consent = parseConsentCookie(document.cookie, this.cookieName, this.version);
        this.opener = null;

        const gpc = root.dataset.gpc === '1' && navigator.globalPrivacyControl === true;
        const optout = root.dataset.mode === 'optout';
        // Opt-out law: everything is allowed until refused; Global Privacy Control is that refusal.
        this.implied = this.consent === null && optout && !gpc;

        window.gdprConsent = {
            open: () => this.open(),
            has: (key) => this.has(key),
            services: () => this.services(),
        };
        this.bind();
        this.setBanner(this.consent === null);
        if (this.consent === null && optout && gpc) {
            this.store('gpc', []);
        }
        this.apply();
    }

    static readCatalog() {
        try {
            return JSON.parse(document.getElementById('gdpr-catalog')?.textContent || '[]');
        } catch (error) {
            console.error('GDPR: the cookie catalog is not valid JSON.', error);
            return [];
        }
    }

    allServiceKeys() {
        return this.catalog.flatMap((category) => category.services.map((service) => service.key));
    }

    services() {
        if (this.consent) {
            return [...this.consent.services];
        }
        return this.implied ? this.allServiceKeys() : expandKeys(['necessary'], this.catalog);
    }

    categories() {
        return categoriesFor(this.services(), this.catalog);
    }

    has(key) {
        return allows(this.services(), this.catalog, key);
    }

    bind() {
        // On document: "change your choices" buttons also live outside the banner (cookie declaration, privacy page).
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            if (!target) {
                return;
            }
            const opener = target.closest('[data-gdpr-consent-open]');
            if (opener) {
                event.preventDefault();
                this.open(opener);
                return;
            }
            const grant = target.closest('[data-gdpr-grant]');
            if (grant) {
                this.store('save', [...this.services(), ...expandKeys([grant.dataset.gdprGrant], this.catalog)]);
                return;
            }
            const panel = target.closest('[data-gdpr-show]');
            if (panel && this.root.contains(panel)) {
                this.showPanel(panel.dataset.gdprShow);
                return;
            }
            const action = target.closest('[data-gdpr-action]');
            if (action && this.root.contains(action)) {
                this.onAction(action.dataset.gdprAction);
            }
        });
        this.root.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement) {
                this.onSwitch(event.target);
            }
        });
        this.dialog?.addEventListener('close', () => {
            this.opener?.focus();
            this.opener = null;
        });
    }

    onAction(action) {
        if (action === 'accept_all') {
            this.store('accept_all', this.allServiceKeys());
        } else if (action === 'reject_all') {
            this.store('reject_all', []);
        } else if (action === 'save') {
            this.store('save', this.switches('[data-gdpr-service]').filter((input) => input.checked).map((input) => input.dataset.gdprService));
        } else if (action === 'back') {
            this.showPanel('');
        } else if (action === 'close') {
            this.dialog?.close();
        }
    }

    open(opener = null) {
        if (!this.dialog) {
            return;
        }
        this.opener = opener instanceof HTMLElement ? opener : document.activeElement;
        this.syncSwitches();
        this.showPanel('');
        if (!this.dialog.open) {
            this.dialog.showModal();
        }
    }

    /** Main list for '', else one category's services. */
    showPanel(category) {
        for (const panel of Array.from(this.root.querySelectorAll('[data-gdpr-panel]')).slice(0, MAX_NODES)) {
            panel.hidden = panel.dataset.gdprPanel !== category;
            if (!panel.hidden) {
                panel.querySelector('.gdpr-dialog__title')?.focus();
            }
        }
    }

    switches(selector) {
        return Array.from(this.root.querySelectorAll(selector)).filter((input) => !input.disabled).slice(0, MAX_NODES);
    }

    /** A category switch drives its services; a category is on only when all its services are (spec §3.3). */
    onSwitch(input) {
        const category = input.dataset.gdprCategory;
        if (category !== undefined) {
            for (const child of this.switches(`[data-gdpr-parent="${CSS.escape(category)}"]`)) {
                child.checked = input.checked;
            }
            input.indeterminate = false;
            return;
        }
        this.syncCategorySwitch(input.dataset.gdprParent ?? '');
    }

    syncCategorySwitch(category) {
        const parent = this.switches(`[data-gdpr-category="${CSS.escape(category)}"]`)[0];
        const children = this.switches(`[data-gdpr-parent="${CSS.escape(category)}"]`);
        if (!parent) {
            return;
        }
        const on = children.filter((child) => child.checked).length;
        parent.checked = children.length > 0 && on === children.length;
        parent.indeterminate = on > 0 && on < children.length;
    }

    syncSwitches() {
        const allowed = this.services();
        for (const input of this.switches('[data-gdpr-service]')) {
            input.checked = allowed.includes(input.dataset.gdprService);
        }
        for (const input of this.switches('[data-gdpr-category]')) {
            this.syncCategorySwitch(input.dataset.gdprCategory);
        }
    }

    /** Records the choice on the server, writes the signed cookie and applies it. */
    async store(action, requested) {
        const before = this.services();
        let services = [...new Set([...expandKeys(requested, this.catalog), ...expandKeys(['necessary'], this.catalog)])];
        // Taking back something allowed before is a withdrawal (spec §3.8).
        const withdrawn = this.consent !== null && before.some((key) => !services.includes(key));
        const loggedAction = withdrawn && action !== 'gpc' ? 'withdraw' : action;

        try {
            const issued = await this.post(loggedAction, services);
            services = issued.services;
            this.consent = { version: this.version, consentId: issued.consent_id, issuedAt: issued.issued_at, services, signature: issued.signature };
            this.writeCookie();
        } catch (error) {
            console.warn('GDPR: the consent could not be recorded.', error);
            if (!isNarrowing(before, services)) {
                // No proof, no grant (Art. 7(1)): keep the choice open and say so.
                this.showError(true);
                return;
            }
            // A refusal still applies to this page; without a signed id it is asked again on the next one.
            this.consent = { version: this.version, consentId: '', issuedAt: 0, services, signature: '' };
        }
        this.showError(false);
        this.implied = false;
        this.dialog?.close();
        this.setBanner(false);

        const removed = before.filter((key) => !this.consent.services.includes(key));
        if (removed.length > 0) {
            // A script that already ran cannot be unloaded: delete its cookies and start clean.
            this.removeCookies(removed);
            window.location.reload();
            return;
        }
        this.apply();
    }

    async post(action, services) {
        const response = await fetch(this.root.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({
                action,
                services,
                consent_version: this.version,
                banner_hash: this.root.dataset.hash || null,
                page: window.location.pathname,
            }),
        });
        if (!response.ok) {
            throw new Error(`Consent endpoint answered ${response.status}`);
        }
        return response.json();
    }

    writeCookie() {
        const days = Number(this.root.dataset.days || '180');
        const secure = window.location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = `${this.cookieName}=${serializeConsentCookie(this.consent)}; path=/; max-age=${days * 86400}; SameSite=Lax${secure}`;
    }

    removeCookies(serviceKeys) {
        const present = document.cookie.split(';').map((pair) => pair.split('=')[0].trim()).filter((name) => name !== '');
        const domains = cookieDomains(window.location.hostname);
        for (const category of this.catalog) {
            for (const service of category.services) {
                if (!serviceKeys.includes(service.key)) {
                    continue;
                }
                for (const name of matchCookieNames(present, service.cookies).slice(0, MAX_NODES)) {
                    for (const domain of domains) {
                        document.cookie = `${name}=; path=/; max-age=0${domain === '' ? '' : `; domain=${domain}`}`;
                    }
                }
            }
        }
    }

    showError(visible) {
        for (const node of Array.from(this.root.querySelectorAll('[data-gdpr-error]')).slice(0, MAX_NODES)) {
            node.hidden = !visible;
        }
        // A grant from an embed placeholder has neither banner nor dialog on screen: open the dialog to show the error.
        if (visible && this.dialog && !this.dialog.open && this.root.querySelector('[data-gdpr-banner]')?.hidden !== false) {
            this.open();
        }
    }

    setBanner(visible) {
        const bar = this.root.querySelector('[data-gdpr-banner]');
        const fab = this.root.querySelector('.gdpr-fab');
        if (bar) {
            bar.hidden = !visible;
        }
        if (fab) {
            fab.hidden = visible;
        }
    }

    apply() {
        this.activate();
        if (this.root.dataset.consentMode === '1' && typeof window.gtag === 'function') {
            window.gtag('consent', 'update', consentModeState(this.categories()));
        }
        document.dispatchEvent(new CustomEvent('gdpr:consent', { detail: { services: this.services(), categories: this.categories() } }));
    }

    /** Switches on every held-back element whose key is allowed. */
    activate() {
        const held = document.querySelectorAll('template[data-gdpr-consent], script[type="text/plain"][data-gdpr-consent], [data-gdpr-src][data-gdpr-consent], '
            + '[data-gdpr-srcset][data-gdpr-consent], object[data-gdpr-data][data-gdpr-consent], link[data-gdpr-href][data-gdpr-consent]');
        for (const node of Array.from(held).slice(0, MAX_NODES)) {
            const key = node.dataset.gdprConsent ?? '';
            if (!this.has(key)) {
                if (node instanceof HTMLIFrameElement) {
                    this.placeholder(node, key);
                }
                continue;
            }
            if (node instanceof HTMLTemplateElement) {
                const content = node.content.cloneNode(true);
                for (const script of Array.from(content.querySelectorAll('script')).slice(0, MAX_NODES)) {
                    script.replaceWith(CookieConsent.runnable(script));
                }
                document.body.appendChild(content);
                node.remove();
            } else if (node instanceof HTMLScriptElement) {
                node.replaceWith(CookieConsent.runnable(node));
            } else if (node instanceof HTMLLinkElement) {
                node.href = node.dataset.gdprHref;
                node.removeAttribute('data-gdpr-href');
            } else {
                // srcset before src, so an <img> does not fetch the fallback first.
                for (const name of ['srcset', 'src', 'data']) {
                    const value = node.getAttribute(`data-gdpr-${name}`);
                    if (value !== null) {
                        node.setAttribute(name, value);
                        node.removeAttribute(`data-gdpr-${name}`);
                    }
                }
                node.hidden = false;
                if (node.previousElementSibling?.matches('.gdpr-embed')) {
                    node.previousElementSibling.remove();
                }
                if (node instanceof HTMLSourceElement && node.parentElement instanceof HTMLMediaElement) {
                    node.parentElement.load(); // a media element picks its source only when (re)loaded
                }
            }
        }
    }

    placeholder(frame, key) {
        if (frame.previousElementSibling?.matches('.gdpr-embed')) {
            return;
        }
        const name = this.catalog.find((category) => category.key === key)?.label
            ?? this.catalog.flatMap((category) => category.services).find((service) => service.key === key)?.name
            ?? key;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'gdpr-embed';
        button.dataset.gdprGrant = key;
        const text = document.createElement('span');
        text.textContent = this.root.dataset.embedText || '';
        const allow = document.createElement('strong');
        allow.className = 'gdpr-embed__action';
        allow.textContent = (this.root.dataset.embedAllow || 'Allow :service').replace(':service', name);
        button.append(text, allow);
        frame.hidden = true;
        frame.before(button);
    }

    /** An inert script only runs when re-created. */
    static runnable(source) {
        const script = document.createElement('script');
        for (const attribute of Array.from(source.attributes)) {
            if (!['type', 'data-gdpr-consent', 'data-gdpr-type', 'data-gdpr-src'].includes(attribute.name)) {
                script.setAttribute(attribute.name, attribute.value);
            }
        }
        if (source.dataset.gdprType) {
            script.type = source.dataset.gdprType;
        } else if (source.type && source.type !== 'text/plain') {
            script.type = source.type;
        }
        if (source.dataset.gdprSrc) {
            script.src = source.dataset.gdprSrc;
        } else {
            script.textContent = source.textContent;
        }
        return script;
    }
}

/** Blocking notice after a policy change (spec §3.5): opened modal and not dismissable with Escape. */
export function openReconsent(dialog) {
    dialog.close();
    dialog.addEventListener('cancel', (event) => event.preventDefault());
    dialog.showModal();
}
