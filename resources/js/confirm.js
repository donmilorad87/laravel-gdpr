/** Forms with data-gdpr-confirm ask before submitting (account deletion, erasure, notifications). */
export function bindConfirm(root = document) {
    root.addEventListener('submit', (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target.closest('form[data-gdpr-confirm]') : null;
        if (form && !window.confirm(form.dataset.gdprConfirm)) {
            event.preventDefault();
        }
    });
}
