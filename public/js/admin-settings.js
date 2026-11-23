import { requestJson, showAdminToast, setBusy } from './admin-api.js';

(() => {
    const presets = {
        login: {
            relaxed: {failed_login_limit: 7, login_attempt_limit: 15, login_window_minutes: 5},
            balanced: {failed_login_limit: 5, login_attempt_limit: 10, login_window_minutes: 5},
            strict: {failed_login_limit: 4, login_attempt_limit: 8, login_window_minutes: 5},
        },
        traffic: {
            relaxed: {general_request_limit: 150, checkout_request_limit: 15, blacklist_after_rate_limits: 5},
            balanced: {general_request_limit: 100, checkout_request_limit: 10, blacklist_after_rate_limits: 3},
            strict: {general_request_limit: 75, checkout_request_limit: 8, blacklist_after_rate_limits: 2},
        },
        risk: {
            relaxed: {risk_monitor_threshold: 3, risk_throttle_threshold: 5, risk_challenge_threshold: 7, risk_block_threshold: 10},
            balanced: {risk_monitor_threshold: 2, risk_throttle_threshold: 4, risk_challenge_threshold: 6, risk_block_threshold: 9},
            strict: {risk_monitor_threshold: 1, risk_throttle_threshold: 3, risk_challenge_threshold: 5, risk_block_threshold: 8},
        },
    };
    const effects = {
        failed_login_limit: value => `A device can be blocked after ${value} failed sign-ins within the login window.`,
        login_attempt_limit: value => `The login request cap is ${value} submissions within the login window.`,
        login_window_minutes: value => `Login activity is counted over a rolling ${value}-minute window.`,
        general_request_limit: value => `Normal requests are limited to ${value} per minute per account or device.`,
        checkout_request_limit: value => `Checkout submissions are limited to ${value} per minute per account.`,
        blacklist_after_rate_limits: value => `After ${value} rate-limit events in 10 minutes, a device or account can be blocked.`,
        risk_monitor_threshold: value => `Risk scores from ${value} upward are recorded as elevated activity.`,
        risk_throttle_threshold: value => `Throttling is recommended at a risk score of ${value} or higher.`,
        risk_challenge_threshold: value => `A CAPTCHA challenge is recommended at a risk score of ${value} or higher.`,
        risk_block_threshold: value => `A temporary device/account block can start at a risk score of ${value} or higher.`,
    };
    const dialog = document.querySelector('[data-tg-confirm-dialog]');

    document.querySelectorAll('.tg-admin-setting-form').forEach(form => {
        const group = form.dataset.tgSettingGroup;
        const cards = [...form.querySelectorAll('[data-tg-setting-card]')];
        const bar = form.querySelector('.tg-admin-save-bar');
        const footer = form.querySelector('.tg-admin-section-footer');
        const nativeSave = form.querySelector('[data-tg-native-save]');
        if (nativeSave) nativeSave.hidden = true;
        const presetRow = form.parentElement.querySelector('[data-tg-presets]');
        const riskWarning = form.querySelector('[data-tg-risk-warning]');

        function update() {
            let changed = 0;
            let invalid = 0;
            const values = {};
            cards.forEach(card => {
                const number = card.querySelector('[data-tg-number]');
                const slider = card.querySelector('[data-tg-slider]');
                const error = card.querySelector('[data-tg-error]');
                const value = Number(number.value);
                const isValid = number.value.trim() !== '' && Number.isInteger(value) && value >= 1 && value <= 10000;
                const isChanged = number.value !== card.dataset.tgOriginal;
                values[card.dataset.tgKey] = value;
                changed += isChanged ? 1 : 0;
                invalid += isValid ? 0 : 1;
                card.classList.toggle('is-changed', isChanged);
                number.setAttribute('aria-invalid', String(!isValid));
                error.textContent = isValid ? '' : 'Enter a whole number from 1 to 10,000.';
                error.hidden = isValid;
                if (isValid) slider.value = Math.min(value, Number(slider.max));
                const effect = card.querySelector('[data-tg-effect]');
                if (isValid && effects[card.dataset.tgKey]) effect.textContent = effects[card.dataset.tgKey](value);
            });
            if (riskWarning) {
                const keys = ['risk_monitor_threshold', 'risk_throttle_threshold', 'risk_challenge_threshold', 'risk_block_threshold'];
                riskWarning.hidden = !keys.every(key => Number.isFinite(values[key])) ||
                    (values[keys[0]] < values[keys[1]] && values[keys[1]] < values[keys[2]] && values[keys[2]] < values[keys[3]]);
            }
            bar.hidden = changed === 0;
            bar.querySelector('[data-tg-change-count]').textContent = changed;
            bar.querySelector('[data-tg-save]').disabled = invalid > 0;
            footer.hidden = changed > 0;
            if (presetRow && presets[group]) {
                const selected = Object.keys(presets[group]).find(name =>
                    Object.entries(presets[group][name]).every(([key, value]) => values[key] === value)
                ) || 'custom';
                presetRow.querySelectorAll('[data-tg-preset]').forEach(button =>
                    button.setAttribute('aria-pressed', String(button.dataset.tgPreset === selected))
                );
            }
        }
        cards.forEach(card => {
            const number = card.querySelector('[data-tg-number]');
            const slider = card.querySelector('[data-tg-slider]');
            slider.addEventListener('input', () => { number.value = slider.value; update(); });
            number.addEventListener('input', update);
            card.querySelector('[data-tg-reset]')?.addEventListener('click', () => {
                number.value = card.dataset.tgDefault;
                update();
            });
        });
        presetRow?.querySelectorAll('[data-tg-preset]').forEach(button => {
            button.addEventListener('click', () => {
                const values = presets[group]?.[button.dataset.tgPreset];
                if (!values) return;
                cards.forEach(card => {
                    if (Object.hasOwn(values, card.dataset.tgKey)) card.querySelector('[data-tg-number]').value = values[card.dataset.tgKey];
                });
                update();
            });
        });
        bar.querySelector('[data-tg-discard]').addEventListener('click', () => {
            cards.forEach(card => { card.querySelector('[data-tg-number]').value = card.dataset.tgOriginal; });
            update();
        });
        form.addEventListener('submit', async event => {
            if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
            if (riskWarning && !riskWarning.hidden && form.dataset.tgConfirmed !== 'yes') {
                event.preventDefault();
                const message = dialog?.querySelector('[data-tg-confirm-message]');
                if (message) message.textContent = 'These risk thresholds overlap and may block ordinary users. Save them anyway?';
                if (dialog?.showModal) {
                    dialog.showModal();
                    dialog.querySelector('[data-tg-confirm-cancel]').onclick = () => dialog.close();
                    dialog.querySelector('[data-tg-confirm-accept]').onclick = () => {
                        form.dataset.tgConfirmed = 'yes';
                        dialog.close();
                        form.requestSubmit();
                    };
                } else if (window.confirm(message?.textContent || 'Save overlapping thresholds?')) {
                    form.dataset.tgConfirmed = 'yes';
                    form.requestSubmit();
                }
                return;
            }
            event.preventDefault();
            const save = bar.querySelector('[data-tg-save]');
            const payload = new FormData(form);
            setBusy(save, true, 'Saving…');
            try {
                const response = await requestJson(form.action, { method: 'POST', body: payload });
                cards.forEach(card => {
                    const number = card.querySelector('[data-tg-number]');
                    const saved = payload.get(number.name);
                    if (saved !== null) card.dataset.tgOriginal = String(saved);
                    card.querySelector('[data-tg-error]').hidden = true;
                });
                form.dataset.tgConfirmed = 'no';
                update();
                showAdminToast(response.message);
            } catch (error) {
                Object.entries(error.errors || {}).forEach(([name, messages]) => {
                    const card = cards.find(item => item.querySelector('[data-tg-number]')?.name === name.replace(/settings\.(\d+)/, 'settings[$1]'));
                    if (!card) return;
                    const field = card.querySelector('[data-tg-number]');
                    field.setAttribute('aria-invalid', 'true');
                    const message = card.querySelector('[data-tg-error]');
                    message.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                    message.hidden = false;
                });
                showAdminToast(error.message || 'The settings could not be saved.', 'error');
            } finally {
                setBusy(save, false);
            }
        });
        update();
    });
})();
