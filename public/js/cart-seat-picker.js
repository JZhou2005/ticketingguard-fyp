(function () {
    'use strict';

    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

    function initPicker(card) {
        const quantity = Number(card.dataset.quantity || 1);
        const buttons = Array.from(card.querySelectorAll('[data-cart-seat]'));
        const modeInputs = Array.from(card.querySelectorAll('[data-seat-mode]'));
        const editor = card.querySelector('[data-seat-editor]');
        const savedSummary = card.querySelector('[data-seat-saved-summary]');
        const manualControls = card.querySelector('[data-manual-seat-controls]');
        const saveButton = card.querySelector('[data-seat-save]');
        const clearButton = card.querySelector('[data-seat-clear]');
        const changeButton = card.querySelector('[data-seat-change]');
        const feedback = card.querySelector('[data-seat-feedback]');
        const selectedCount = card.querySelector('[data-seat-count]');
        const status = card.querySelector('[data-seat-picker-status]');
        const savedLabel = card.querySelector('[data-seat-saved-label]');
        const savedNote = card.querySelector('[data-seat-saved-note]');
        const rowTabs = Array.from(card.querySelectorAll('[data-seat-row-filter]'));
        const currentMode = card.dataset.currentMode || 'pending';
        const seatKey = button => `${button.dataset.seatSection}::${button.dataset.seatLabel}`;
        const keyParts = key => {
            const separator = key.indexOf('::');
            return {section: separator >= 0 ? key.slice(0, separator) : '', label: separator >= 0 ? key.slice(separator + 2) : key};
        };
        const selected = new Set(buttons.filter(button => button.classList.contains('is-selected')).map(seatKey));
        let activeRow = 'all';
        let activeSection = card.dataset.currentSection || card.querySelector('[data-seat-section-filter]')?.dataset.seatSectionFilter || '';
        let mode = currentMode === 'manual' ? 'manual' : 'auto';

        function setFeedback(message, isError) {
            if (!feedback) return;
            feedback.textContent = message || '';
            feedback.classList.toggle('is-error', Boolean(isError));
        }

        function checkedMode() {
            return modeInputs.find(input => input.checked)?.value || mode;
        }

        function render() {
            mode = checkedMode();
            const manual = mode === 'manual';
            if (manualControls) manualControls.hidden = !manual;
            buttons.forEach(button => {
                const unavailable = button.dataset.seatStatus !== 'available';
                const sectionVisible = !activeSection || button.dataset.seatSection === activeSection;
                const rowVisible = activeRow === 'all' || button.dataset.seatRow === activeRow;
                button.closest('[data-cart-seat-row]')?.classList.toggle('is-filtered-out', !sectionVisible || !rowVisible);
                const key = seatKey(button);
                button.classList.toggle('is-selected', selected.has(key));
                button.setAttribute('aria-pressed', selected.has(key) ? 'true' : 'false');
                button.disabled = unavailable || !manual;
            });
            if (selectedCount) selectedCount.textContent = `${selected.size}/${quantity} selected`;
            if (saveButton) saveButton.disabled = manual && selected.size !== quantity;
            if (status) {
                status.textContent = manual && selected.size === quantity ? '✓ Seats selected' : (manual ? 'Choose seats' : 'Auto assignment');
                status.classList.toggle('is-ready', manual && selected.size === quantity);
                status.classList.toggle('is-auto', !manual);
                status.classList.toggle('is-needed', manual && selected.size !== quantity);
            }
            card.querySelectorAll('[data-seat-row-filter]').forEach(tab => {
                const active = tab.dataset.seatRowFilter === activeRow && (!tab.dataset.seatSection || tab.dataset.seatSection === activeSection);
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            card.querySelectorAll('[data-seat-section-filter]').forEach(tab => {
                const active = tab.dataset.seatSectionFilter === activeSection;
                tab.classList.toggle('is-active', active);
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
                tab.disabled = mode === 'manual' && tab.dataset.seatSectionFilter === '';
            });
            rowTabs.forEach(tab => {
                const row = tab.dataset.seatRowFilter || 'all';
                const availableInRow = row === 'all'
                    ? buttons.filter(button => (!activeSection || button.dataset.seatSection === activeSection) && button.dataset.seatStatus === 'available').length
                    : buttons.filter(button => button.dataset.seatSection === activeSection && button.dataset.seatRow === row && button.dataset.seatStatus === 'available').length;
                const count = tab.querySelector('[data-seat-row-available]');
                if (count) count.textContent = availableInRow;
                tab.disabled = row !== 'all' && mode === 'manual' && availableInRow < quantity;
            });
        }

        function chooseSeat(button) {
            if (mode !== 'manual' || button.disabled) return;
            const key = seatKey(button);
            const row = button.dataset.seatRow;
            const section = button.dataset.seatSection;
            const existingRows = new Set(Array.from(selected).map(item => keyParts(item).label.replace(/\d+$/, '')));
            const existingSections = new Set(Array.from(selected).map(item => keyParts(item).section));
            if (existingSections.size > 0 && (!existingSections.has(section) || !existingRows.has(row))) {
                setFeedback('Choose adjacent seats in the same row. Clear the current choice before changing rows.', true);
                return;
            }
            if (selected.has(key)) {
                selected.delete(key);
            } else if (selected.size < quantity) {
                selected.add(key);
            } else {
                setFeedback(`You need exactly ${quantity} seat${quantity === 1 ? '' : 's'}. Remove one before choosing another.`, true);
            }
            setFeedback('', false);
            render();
        }

        async function save() {
            mode = checkedMode();
            if (mode === 'manual' && selected.size !== quantity) {
                setFeedback(`Choose exactly ${quantity} seat${quantity === 1 ? '' : 's'} before confirming.`, true);
                return;
            }
            const labels = Array.from(selected)
                .map(keyParts)
                .filter(({section}) => !activeSection || section === activeSection)
                .map(({label}) => label)
                .sort((left, right) => left.localeCompare(right, undefined, { numeric: true }));
            const body = new URLSearchParams({
                _method: 'PATCH',
                seat_mode: mode,
                seat_section: activeSection || '',
            });
            labels.forEach(label => body.append('seat_labels[]', label));
            if (saveButton) saveButton.disabled = true;
            setFeedback('Checking availability and saving your choice…', false);
            try {
                const response = await fetch(card.dataset.updateUrl, {
                    method: 'PATCH',
                    headers: {'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-TOKEN': token},
                    body,
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(data.message || 'The seats could not be saved. Please choose again.');
                window.location.reload();
            } catch (error) {
                setFeedback(error.message, true);
                render();
            }
        }

        changeButton?.addEventListener('click', function () {
            if (editor) editor.hidden = false;
            if (savedSummary) savedSummary.hidden = true;
            render();
            card.querySelector('[data-seat-mode][value="manual"]')?.focus();
        });

        modeInputs.forEach(input => input.addEventListener('change', function () {
            mode = input.value;
            if (mode === 'manual' && !activeSection) {
                activeSection = card.querySelector('[data-seat-section-filter]:not([data-seat-section-filter=""])')?.dataset.seatSectionFilter || '';
            }
            if (mode === 'auto') selected.clear();
            setFeedback('', false);
            render();
        }));

        buttons.forEach(button => {
            button.addEventListener('click', () => chooseSeat(button));
            button.addEventListener('keydown', function (event) {
                if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
                event.preventDefault();
                const available = buttons.filter(item => item.dataset.seatSection === button.dataset.seatSection && item.dataset.seatRow === button.dataset.seatRow && !item.disabled);
                const index = available.indexOf(button);
                const step = event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -1 : 1;
                available[(index + step + available.length) % available.length]?.focus();
            });
        });

        card.querySelectorAll('[data-seat-row-filter]').forEach(tab => tab.addEventListener('click', function () {
            if (tab.disabled) return;
            activeRow = tab.dataset.seatRowFilter || 'all';
            render();
        }));

        card.querySelectorAll('[data-seat-section-filter]').forEach(tab => tab.addEventListener('click', function () {
            activeSection = tab.dataset.seatSectionFilter || '';
            activeRow = 'all';
            selected.clear();
            setFeedback('', false);
            render();
        }));

        clearButton?.addEventListener('click', function () {
            selected.clear();
            modeInputs.find(input => input.value === 'manual')?.click();
            setFeedback('Seat selection cleared. Choose a row and confirm a new selection.', false);
            render();
        });

        saveButton?.addEventListener('click', save);
        card.querySelector('[data-seat-editor]')?.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && savedSummary && currentMode !== 'pending') {
                editor.hidden = true;
                savedSummary.hidden = false;
            }
        });

        render();
    }

    document.querySelectorAll('[data-cart-seat-picker]').forEach(initPicker);
    document.querySelectorAll('[data-seat-line-tabs]').forEach(function (tabs) {
        const scope = tabs.closest('[data-seat-selection-panel]') || tabs.parentElement;
        tabs.querySelectorAll('[data-seat-line-tab]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                tabs.querySelectorAll('[data-seat-line-tab]').forEach(item => {
                    const active = item === tab;
                    item.classList.toggle('is-active', active);
                    item.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                (scope || document).querySelectorAll('[data-seat-line-panel]').forEach(panel => {
                    panel.hidden = panel.dataset.seatLinePanel !== tab.dataset.seatLineTab;
                });
            });
        });
    });
    document.querySelectorAll('[data-quantity-form]').forEach(form => form.addEventListener('submit', function (event) {
        const input = form.querySelector('input[name="quantity"]');
        if (form.dataset.hasSeatState === '1' && input && input.value !== input.defaultValue && !window.confirm('Changing the quantity will clear this seat selection. Continue?')) {
            event.preventDefault();
        }
    }));
}());
