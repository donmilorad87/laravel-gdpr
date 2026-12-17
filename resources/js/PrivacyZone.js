/**
 * The user's privacy area (spec §4): turns the section links into tabs. Without JavaScript every section stays
 * visible and the links scroll to it.
 */
export class PrivacyZone {
    constructor(root) {
        this.root = root;
        this.tabs = Array.from(root.querySelectorAll('[data-gdpr-tab]'));
        this.sections = Array.from(root.querySelectorAll('[data-gdpr-section]'));
        if (this.tabs.length === 0) {
            return;
        }
        for (const tab of this.tabs) {
            tab.addEventListener('click', (event) => {
                event.preventDefault();
                this.show(tab.dataset.gdprTab, true);
                window.history.replaceState(null, '', `#${tab.dataset.gdprTab}`);
            });
        }
        // A section with a form error or a status message opens first.
        const fromHash = window.location.hash.slice(1);
        const initial = this.sections.some((section) => section.dataset.gdprSection === fromHash) ? fromHash : this.sections[0].dataset.gdprSection;
        this.show(initial, false);
    }

    show(id, focus) {
        for (const section of this.sections) {
            section.hidden = section.dataset.gdprSection !== id;
        }
        for (const tab of this.tabs) {
            if (tab.dataset.gdprTab === id) {
                tab.setAttribute('aria-current', 'true');
            } else {
                tab.removeAttribute('aria-current');
            }
        }
        if (focus) {
            const heading = this.root.querySelector(`[data-gdpr-section="${CSS.escape(id)}"] h3`);
            heading?.setAttribute('tabindex', '-1');
            heading?.focus();
        }
    }
}
