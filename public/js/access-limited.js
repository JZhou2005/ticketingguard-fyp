(function (root) {
    'use strict';

    function pad(value) {
        return String(value).padStart(2, '0');
    }

    function formatRemaining(totalSeconds) {
        const seconds = Math.max(0, Math.floor(Number(totalSeconds) || 0));
        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        return `${pad(hours)}:${pad(minutes)}:${pad(seconds % 60)}`;
    }

    function init(documentRef, windowRef) {
        const card = documentRef.querySelector('[data-access-limited]');
        if (!card) return;

        const countdown = card.querySelector('[data-countdown]');
        const countdownBox = card.querySelector('.access-limited-countdown');
        const expiredMessage = card.querySelector('[data-countdown-expired]');
        const retryButton = card.querySelector('[data-retry-button]');
        const expiryText = card.dataset.countdownExpires;
        const retryUrl = card.dataset.retryUrl || windowRef.location.href;
        const expiry = expiryText ? Date.parse(expiryText) : NaN;
        const retryKey = `ticketingguard:429:auto-retry:${windowRef.location.origin}${windowRef.location.pathname}${windowRef.location.search}`;
        let intervalId = null;
        let finished = false;
        let autoRetryUsed = false;

        try {
            autoRetryUsed = windowRef.sessionStorage.getItem(retryKey) === '1';
        } catch (_) {
            // Storage can be unavailable in private browsing. window.name is
            // tab-scoped and survives this same-tab navigation, so a second
            // 429 still cannot create an automatic refresh loop.
            autoRetryUsed = typeof windowRef.name === 'string'
                && windowRef.name.includes('ticketingguard:429:auto-retry');
        }

        function sameOriginRetryUrl() {
            try {
                const url = new URL(retryUrl, windowRef.location.href);
                return url.origin === windowRef.location.origin ? url.href : null;
            } catch (_) {
                return null;
            }
        }

        function showManualRetry() {
            if (!retryButton) return;
            retryButton.hidden = false;
            retryButton.disabled = false;
        }

        function retry() {
            const target = sameOriginRetryUrl();
            if (!target || !retryButton || retryButton.disabled) return;
            retryButton.disabled = true;
            windowRef.location.replace(target);
        }

        function markAutoRetryUsed() {
            autoRetryUsed = true;
            try {
                windowRef.sessionStorage.setItem(retryKey, '1');
            } catch (_) {
                windowRef.name = `${windowRef.name || ''}|ticketingguard:429:auto-retry`;
            }
        }

        function finish() {
            if (finished) return;
            finished = true;
            if (intervalId !== null) windowRef.clearInterval(intervalId);
            intervalId = null;
            if (countdown) countdown.textContent = '00:00:00';
            if (countdownBox) countdownBox.hidden = true;
            if (expiredMessage) expiredMessage.hidden = false;

            if (!autoRetryUsed && sameOriginRetryUrl()) {
                markAutoRetryUsed();
                windowRef.setTimeout(retry, 0);
            } else {
                showManualRetry();
            }
        }

        function render() {
            if (!Number.isFinite(expiry)) return;
            const remaining = Math.max(0, Math.ceil((expiry - Date.now()) / 1000));
            if (countdown) countdown.textContent = formatRemaining(remaining);
            if (remaining === 0) finish();
        }

        function startTimer() {
            if (!Number.isFinite(expiry) || finished) return;
            render();
            if (finished || intervalId !== null) return;
            intervalId = windowRef.setInterval(render, 1000);
        }

        if (retryButton) retryButton.addEventListener('click', retry);

        if (!Number.isFinite(expiry)) {
            // An indefinite block cannot be timed safely. Keep the admin path
            // visible and do not manufacture a client-side expiry.
            return;
        }

        documentRef.addEventListener('visibilitychange', () => {
            if (documentRef.visibilityState === 'visible') {
                startTimer();
            } else if (intervalId !== null) {
                windowRef.clearInterval(intervalId);
                intervalId = null;
            }
        });

        startTimer();
    }

    root.TicketingGuardAccessLimited = { formatRemaining, init };

    if (root.document) {
        const boot = () => init(root.document, root);
        if (root.document.readyState === 'loading') {
            root.document.addEventListener('DOMContentLoaded', boot, { once: true });
        } else {
            boot();
        }
    }
}(window));
