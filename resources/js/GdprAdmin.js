const MAX_ROWS = 60;

/**
 * Admin helpers: "add a row" for categories/services (clones the row <template>) and the live 72-hour breach countdown.
 */
export class GdprAdmin {
    constructor(root = document) {
        this.root = root;
        this.bindRows();
        this.startCountdowns();
    }

    bindRows() {
        this.root.addEventListener('click', (event) => {
            const button = event.target instanceof Element ? event.target.closest('[data-gdpr-add-row]') : null;
            const group = button?.closest('[data-gdpr-rows]');
            const template = group?.querySelector('template[data-gdpr-row-template]');
            if (!template || group.querySelectorAll('[data-gdpr-row]').length >= MAX_ROWS) {
                return;
            }
            const index = `n${Date.now()}`;
            const row = template.content.cloneNode(true);
            for (const element of row.querySelectorAll('[name], [id], [for]')) {
                for (const attribute of ['name', 'id', 'for']) {
                    if (element.hasAttribute(attribute)) {
                        element.setAttribute(attribute, element.getAttribute(attribute).replaceAll('__INDEX__', index));
                    }
                }
            }
            template.before(row);
            group.querySelector(`[id$="-${index}"]`)?.focus();
        });
    }

    /** Elements with data-gdpr-countdown="<ISO date>" show the time left, in the page language. */
    startCountdowns() {
        const nodes = Array.from(this.root.querySelectorAll('[data-gdpr-countdown]'));
        if (nodes.length === 0) {
            return;
        }
        const format = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, { numeric: 'always' });
        const update = () => {
            for (const node of nodes) {
                const minutes = Math.round((Date.parse(node.dataset.gdprCountdown) - Date.now()) / 60000);
                node.textContent = Math.abs(minutes) >= 120 ? format.format(Math.round(minutes / 60), 'hour') : format.format(minutes, 'minute');
            }
        };
        update();
        window.setInterval(update, 60000);
    }
}
