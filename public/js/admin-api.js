export class AdminApiError extends Error {
    constructor(message, status = 0, errors = {}, retryAfter = 0) {
        super(message);
        this.name = 'AdminApiError';
        this.status = status;
        this.errors = errors;
        this.retryAfter = retryAfter;
    }
}

let csrfNeedsRefresh = false;

async function refreshCsrf() {
    const page = await fetch(window.location.href, {
        headers: { Accept: 'text/html' }, credentials: 'same-origin',
    });
    if (!page.ok || new URL(page.url).pathname !== window.location.pathname) {
        throw new AdminApiError('Please sign in in another tab, then retry here. Your unsaved entries remain on this page.', 419);
    }
    const documentCopy = new DOMParser().parseFromString(await page.text(), 'text/html');
    const fresh = documentCopy.querySelector('meta[name="csrf-token"]')?.content;
    if (!fresh) throw new AdminApiError('Could not refresh your session. Sign in in another tab, then retry here.', 419);
    document.querySelector('meta[name="csrf-token"]').content = fresh;
    csrfNeedsRefresh = false;
}

export async function requestJson(url, {method = 'GET', body, signal, headers = {}} = {}) {
    const requestHeaders = new Headers(headers);
    requestHeaders.set('Accept', 'application/json');
    requestHeaders.set('X-Requested-With', 'XMLHttpRequest');
    if (method.toUpperCase() !== 'GET' && method.toUpperCase() !== 'HEAD') {
        if (csrfNeedsRefresh) await refreshCsrf();
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (token) {
            requestHeaders.set('X-CSRF-TOKEN', token);
            if (body instanceof FormData && body.has('_token')) body.set('_token', token);
        }
    }
    const response = await fetch(url, {
        method, body, signal, headers: requestHeaders, credentials: 'same-origin',
    });
    let payload = null;
    if (response.headers.get('content-type')?.includes('application/json')) {
        try { payload = await response.json(); } catch (_) { /* A malformed response is handled below. */ }
    }
    if (!response.ok || payload?.ok === false) {
        const status = response.status;
        const retryAfter = Number(response.headers.get('Retry-After') || 0);
        if (status === 419) csrfNeedsRefresh = true;
        const message = status === 419 ? 'Your session expired. Sign in in another tab, then retry here; your unsaved entries stay on this page.'
            : status === 401 ? 'Please sign in again before continuing.'
            : status === 403 ? 'You do not have permission for this action.'
            : status === 409 ? (payload?.message || 'This record changed. Refresh it before trying again.')
            : status === 429 ? `Too many requests. Please try again${retryAfter > 0 ? ` in ${retryAfter} seconds` : ' shortly'}.`
            : status >= 500 ? 'The server could not complete this request. Please try again.'
            : payload?.message || 'The request could not be completed.';
        throw new AdminApiError(message, status, payload?.errors || {}, retryAfter);
    }
    if (!payload || payload.ok !== true) {
        throw new AdminApiError('The server returned an unexpected response. Your changes were not confirmed.', response.status);
    }
    return payload;
}

export function showAdminToast(message, tone = 'success') {
    let toast = document.querySelector('.tg-admin-toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.className = 'tg-admin-toast';
        toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        toast.setAttribute('aria-live', tone === 'error' ? 'assertive' : 'polite');
        const text = document.createElement('span');
        text.dataset.tgToastMessage = '';
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = '×';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.addEventListener('click', () => { toast.hidden = true; });
        toast.append(text, close);
        document.body.append(toast);
    }
    const existingClose = toast.querySelector('[data-tg-toast-close]');
    if (existingClose && !existingClose.dataset.tgBound) {
        existingClose.dataset.tgBound = 'true';
        existingClose.addEventListener('click', () => { toast.hidden = true; });
    }
    let signIn = toast.querySelector('[data-tg-toast-sign-in]');
    if (tone === 'error' && message.startsWith('Your session expired')) {
        if (!signIn) {
            signIn = document.createElement('a');
            signIn.dataset.tgToastSignIn = '';
            signIn.href = new URL('/login', window.location.origin).href;
            signIn.target = '_blank';
            signIn.rel = 'noopener';
            signIn.textContent = 'Open sign-in';
            toast.append(signIn);
        }
        signIn.hidden = false;
    } else if (signIn) signIn.hidden = true;
    toast.querySelector('[data-tg-toast-message]').textContent = message;
    toast.dataset.tone = tone;
    toast.hidden = false;
    clearTimeout(toast._hideTimer);
    toast._hideTimer = setTimeout(() => { toast.hidden = true; }, 7000);
}

export function setBusy(button, busy, label = 'Saving…') {
    if (!button) return;
    if (busy) button.dataset.originalLabel = button.textContent;
    button.disabled = busy;
    button.setAttribute('aria-busy', String(busy));
    button.textContent = busy ? label : button.dataset.originalLabel || button.textContent;
}

export function setText(node, value) {
    if (node) node.textContent = value == null ? '' : String(value);
}
