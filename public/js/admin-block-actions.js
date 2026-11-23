import { requestJson, showAdminToast, setBusy } from './admin-api.js';

const forms = [...document.querySelectorAll('[data-tg-block-action]')];
if (forms.length) {
    const dialog = document.createElement('dialog');
    dialog.className = 'tg-admin-confirm-dialog';
    const modalForm = document.createElement('form');
    modalForm.method = 'dialog';
    const title = document.createElement('h2');
    title.id = 'tg-block-confirm-title';
    const explanation = document.createElement('p');
    explanation.textContent = 'This decision is recorded in the audit log. Other device, account, or IP protections remain in force.';
    const label = document.createElement('label');
    label.textContent = 'Reason for this decision';
    const note = document.createElement('textarea');
    note.required = true;
    note.minLength = 8;
    note.maxLength = 500;
    note.rows = 4;
    label.append(note);
    const buttons = document.createElement('div');
    buttons.className = 'tg-admin-confirm-buttons';
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'button secondary';
    cancel.textContent = 'Cancel';
    const confirm = document.createElement('button');
    confirm.type = 'submit';
    confirm.className = 'button';
    confirm.textContent = 'Confirm';
    buttons.append(cancel, confirm);
    modalForm.append(title, explanation, label, buttons);
    dialog.append(modalForm);
    dialog.setAttribute('aria-labelledby', title.id);
    document.body.append(dialog);

    let selectedForm = null;
    let selectedButton = null;
    cancel.addEventListener('click', () => dialog.close());
    forms.forEach(form => {
        const field = form.querySelector('[name="note"]');
        if (!field) return;
        field.required = false;
        const wrapper = field.closest('label');
        if (wrapper) wrapper.hidden = true;
        else field.hidden = true;
        form.addEventListener('submit', event => {
            event.preventDefault();
            selectedForm = form;
            selectedButton = event.submitter || form.querySelector('[type="submit"]');
            title.textContent = form.querySelector('h2')?.textContent?.trim() || selectedButton?.textContent?.trim() || 'Confirm action';
            confirm.textContent = selectedButton?.textContent?.trim() || 'Confirm';
            note.value = field.value;
            dialog.showModal();
            note.focus();
        });
    });
    modalForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!selectedForm || !note.reportValidity()) return;
        const form = selectedForm;
        const button = selectedButton;
        form.querySelector('[name="note"]').value = note.value.trim();
        if (form.querySelector('[name="note"]').value.length < 8) {
            note.setCustomValidity('Please enter at least 8 characters.');
            note.reportValidity();
            note.setCustomValidity('');
            return;
        }
        dialog.close();
        setBusy(button, true, 'Saving…');
        try {
            const response = await requestJson(form.action, { method: 'POST', body: new FormData(form) });
            const data = response.data || {};
            showAdminToast(response.message || 'Decision saved.');
            if (data.version) {
                document.querySelectorAll('[name="_version"]').forEach(input => { input.value = data.version; });
            }
            if (data.state === 'released') {
                const status = document.querySelector('[data-tg-block-status]');
                if (status) status.textContent = 'Status: Released';
                document.querySelectorAll('[data-tg-block-action="release"], [data-tg-block-action="extend"]').forEach(node => node.remove());
            } else if (data.ends_at) {
                const ends = document.querySelector('[data-tg-block-ends]');
                if (ends) ends.textContent = data.ends_at;
                const status = document.querySelector('[data-tg-block-status]');
                if (status) status.textContent = 'Status: Active';
            } else if (data.block_url) {
                try {
                    const url = new URL(data.block_url, window.location.origin);
                    if (url.origin === window.location.origin) {
                        const review = document.createElement('a');
                        review.href = url.href;
                        review.textContent = 'Review block';
                        form.replaceWith(review);
                    }
                } catch (_) { /* The saved action is still confirmed by the server. */ }
            }
        } catch (error) {
            showAdminToast(error.message || 'Action could not be saved.', 'error');
            if (error.status === 409) window.setTimeout(() => window.location.reload(), 1500);
        } finally {
            setBusy(button, false);
        }
    });
}
