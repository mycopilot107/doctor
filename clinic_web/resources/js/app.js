import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

/**
 * Confirmation modal for destructive actions. Forms opt in with data-confirm
 * (see layouts/partials/confirm-modal.blade.php).
 */
document.addEventListener('DOMContentLoaded', () => {
    const element = document.getElementById('confirmModal');

    if (!element) {
        return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(element);
    const title = element.querySelector('[data-confirm-title]');
    const message = element.querySelector('[data-confirm-message]');
    const accept = element.querySelector('[data-confirm-accept]');
    const reasonWrap = element.querySelector('[data-confirm-reason-wrap]');
    const reasonLabel = element.querySelector('[data-confirm-reason-label]');
    const reason = element.querySelector('#confirmReason');
    let pendingForm = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') {
            return;
        }

        event.preventDefault();
        pendingForm = form;

        title.textContent = form.dataset.confirmTitle || 'Please confirm';
        message.textContent = form.dataset.confirm;
        accept.textContent = form.dataset.confirmButton || 'Confirm';
        accept.className = `btn btn-${form.dataset.confirmVariant || 'danger'}`;

        const hasReason = Boolean(form.dataset.confirmReason);
        reasonWrap.classList.toggle('d-none', !hasReason);
        reasonLabel.textContent = form.dataset.confirmReasonLabel || 'Reason';
        reason.value = '';

        modal.show();
    });

    accept.addEventListener('click', () => {
        if (!pendingForm) {
            return;
        }

        const form = pendingForm;
        pendingForm = null;

        if (form.dataset.confirmReason && reason.value.trim() !== '') {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = form.dataset.confirmReason;
            input.value = reason.value.trim();
            form.appendChild(input);
        }

        form.dataset.confirmed = '1';
        modal.hide();
        form.requestSubmit();
    });

    element.addEventListener('hidden.bs.modal', () => {
        pendingForm = null;
    });
});
