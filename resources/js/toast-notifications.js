const installToastNotifications = () => {
    const viewport = document.querySelector('[data-toast-viewport]');
    const errorTemplate = document.querySelector('[data-toast-template="error"]');
    const deleteTemplate = document.querySelector('[data-toast-template="delete"]');
    if (!viewport || !errorTemplate || !deleteTemplate) {
        return;
    }

    document.body.appendChild(viewport);

    const activate = (toast) => {
        const timer = window.setTimeout(() => toast.remove(), 6000);
        toast.querySelector('[data-toast-close]').addEventListener('click', () => {
            window.clearTimeout(timer);
            toast.remove();
        });
    };

    viewport.querySelectorAll('[data-toast]').forEach((toast) => {
        document.querySelectorAll('[data-toast-fallback]').forEach((fallback) => {
            const fallbackType = toast.dataset.toastType === 'delete' ? 'success' : toast.dataset.toastType;
            if (fallback.dataset.toastFallback === fallbackType) {
                fallback.hidden = true;
            }
        });
        activate(toast);
    });

    document.addEventListener('invalid', (event) => {
        if (!event.target.form || viewport.querySelector('[data-toast-type="error"]')) {
            return;
        }

        const toast = errorTemplate.content.firstElementChild.cloneNode(true);
        viewport.appendChild(toast);
        activate(toast);
    }, true);

    document.addEventListener('toast:delete', (event) => {
        if (typeof event.detail?.message !== 'string' || !event.detail.message.trim()) {
            return;
        }

        const toast = deleteTemplate.content.firstElementChild.cloneNode(true);
        toast.querySelector('.toast__message').textContent = event.detail.message;
        viewport.appendChild(toast);
        activate(toast);
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', installToastNotifications, { once: true });
} else {
    installToastNotifications();
}
