import { requestJson, showAdminToast } from './admin-api.js';

(() => {
    const rows = [...document.querySelectorAll('[data-tg-limit-row]')];
    if (!rows.length) return;
    const events = [...document.querySelectorAll('[data-tg-event]')];
    const bar = document.getElementById('tg-limit-save-bar');
    const saveButton = bar.querySelector('[data-tg-save]');
    const dialog = document.querySelector('[data-tg-confirm-dialog]');
    const showToast = (message, isError = false) => showAdminToast(message, isError ? 'error' : 'success');

    function changedRows() {
        return rows.filter(row => row.querySelector('[name=purchase_limit]').value !== row.dataset.tgOriginal);
    }
    function update() {
        rows.forEach(row => row.classList.toggle('is-changed',
            row.querySelector('[name=purchase_limit]').value !== row.dataset.tgOriginal));
        const count = changedRows().length;
        bar.hidden = count === 0;
        bar.querySelector('[data-tg-change-count]').textContent = count;
        if (bar.dataset.saving !== 'yes') saveButton.textContent = 'Save ' + count + ' change' + (count === 1 ? '' : 's');
    }
    function filterEvents() {
        const query = document.getElementById('tg-limit-search').value.trim().toLowerCase();
        const eventId = document.getElementById('tg-limit-event').value;
        const status = document.getElementById('tg-limit-status').value;
        let visibleEvents = 0;
        events.forEach(event => {
            const allowed = (eventId === 'all' || event.dataset.tgEventId === eventId) &&
                (status === 'all' || event.dataset.tgStatus === status);
            const eventNameMatches = event.dataset.tgEventTitle.includes(query);
            let visibleRows = 0;
            event.querySelectorAll('[data-tg-limit-row]').forEach(row => {
                const visible = allowed && (query === '' || eventNameMatches || row.dataset.tgCategory.includes(query));
                row.classList.toggle('tg-admin-hidden', !visible);
                if (visible) visibleRows++;
            });
            const visible = allowed && visibleRows > 0;
            event.classList.toggle('tg-admin-hidden', !visible);
            if (visible && query) event.open = true;
            if (visible) visibleEvents++;
        });
        document.getElementById('tg-limit-filter-empty').classList.toggle('tg-admin-hidden', visibleEvents !== 0);
    }
    ['tg-limit-search', 'tg-limit-event', 'tg-limit-status'].forEach(id => {
        document.getElementById(id)?.addEventListener(id === 'tg-limit-search' ? 'input' : 'change', filterEvents);
    });
    rows.forEach(row => {
        const input = row.querySelector('[name=purchase_limit]');
        row.querySelector('[data-tg-native-save]').hidden = true;
        input.addEventListener('input', update);
        row.querySelectorAll('[data-tg-step]').forEach(button => button.addEventListener('click', () => {
            input.value = Math.max(1, Math.min(20, Number(input.value || 1) + Number(button.dataset.tgStep)));
            update();
        }));
        row.querySelector('[data-tg-limit-form]').addEventListener('submit', event => {
            event.preventDefault();
            saveButton.click();
        });
    });
    events.forEach(event => {
        event.querySelector('[data-tg-apply-all]')?.addEventListener('click', () => {
            const input = event.querySelector('[data-tg-apply-value]');
            if (!input.checkValidity()) { input.reportValidity(); return; }
            const value = input.value;
            const name = event.querySelector('h2').textContent;
            const stage = () => {
                event.querySelectorAll('[data-tg-limit-row] [name=purchase_limit]').forEach(field => { field.value = value; });
                update();
                showToast('Staged ' + value + ' tickets for every category in ' + name + '. Save to apply.');
            };
            const message = 'Stage a per-account limit of ' + value + ' for every category in ' + name + '? Nothing is saved until you choose Save.';
            if (dialog?.showModal) {
                dialog.querySelector('[data-tg-confirm-message]').textContent = message;
                dialog.showModal();
                dialog.querySelector('[data-tg-confirm-cancel]').onclick = () => dialog.close();
                dialog.querySelector('[data-tg-confirm-accept]').onclick = () => { dialog.close(); stage(); };
            } else if (window.confirm(message)) stage();
        });
    });
    bar.querySelector('[data-tg-discard]').addEventListener('click', () => {
        rows.forEach(row => { row.querySelector('[name=purchase_limit]').value = row.dataset.tgOriginal; });
        update();
        showToast('Unsaved changes discarded.');
    });
    saveButton.addEventListener('click', async event => {
        event.preventDefault();
        const pending = changedRows();
        if (!pending.length) return;
        for (const row of pending) {
            const input = row.querySelector('[name=purchase_limit]');
            if (!input.checkValidity()) { input.reportValidity(); return; }
        }
        saveButton.disabled = true;
        bar.dataset.saving = 'yes';
        let saved = 0;
        try {
            for (const row of pending) {
                saveButton.textContent = 'Saving ' + (saved + 1) + ' of ' + pending.length + '…';
                const form = row.querySelector('[data-tg-limit-form]');
                const value = row.querySelector('[name=purchase_limit]').value;
                const errorLabel = row.querySelector('[data-tg-limit-error]');
                errorLabel.hidden = true;
                let response;
                try {
                    response = await requestJson(form.action, { method: 'POST', body: new FormData(form) });
                } catch (error) {
                    errorLabel.textContent = error.errors?.purchase_limit?.[0] || error.message || 'This category could not be saved.';
                    errorLabel.hidden = false;
                    throw error;
                }
                row.dataset.tgOriginal = String(response.data.purchase_limit ?? value);
                saved++;
                update();
            }
            showToast('Saved ' + saved + ' purchase limit' + (saved === 1 ? '' : 's') + '.');
        } catch (error) {
            showToast('Saved ' + saved + ' of ' + pending.length + '. The remaining rows stay highlighted. ' + (error.message || 'Try again.'), true);
        } finally {
            delete bar.dataset.saving;
            saveButton.disabled = false;
            update();
        }
    });
    update();
    filterEvents();
})();
