import { requestJson, showAdminToast } from './admin-api.js';

const root = document.querySelector('[data-tg-remote-table]');
if (root) {
    const mode = root.dataset.tgRemoteTable;
    const form = root.querySelector('[data-tg-table-filters]');
    const status = root.querySelector('[data-tg-table-status]');
    const loading = root.querySelector('[data-tg-loading]');
    let controller = null;
    let serial = 0;
    let debounce = null;

    const node = (tag, value, className = '') => {
        const result = document.createElement(tag);
        if (value !== undefined) result.textContent = String(value ?? '');
        if (className) result.className = className;
        return result;
    };
    const cell = (value, tag = 'td') => node(tag, value);
    const safeLink = (value, href) => {
        const anchor = node('a', value);
        try {
            const url = new URL(href, window.location.origin);
            if (url.origin === window.location.origin) anchor.href = url.href;
        } catch (_) { /* Invalid links are shown as plain text. */ }
        return anchor;
    };
    const badge = (value, kind = 'severity') => {
        const allowed = ['low', 'medium', 'high', 'critical', 'active', 'inactive', 'released', 'expired'];
        const key = String(value || '').toLowerCase();
        return node('span', value, kind === 'severity'
            ? `severity ${allowed.includes(key) ? key : 'low'}`
            : `status ${key === 'active' ? 'completed' : 'rolled_back'}`);
    };
    const twoLine = (primary, secondary, strong = false) => {
        const td = node('td');
        td.append(node(strong ? 'strong' : 'span', primary), node('small', secondary));
        return td;
    };
    const empty = (body, columns, message) => {
        const tr = node('tr');
        const td = cell(message);
        td.colSpan = columns;
        tr.append(td);
        body.replaceChildren(tr);
    };

    function renderAudit(data) {
        const body = root.querySelector('[data-tg-audit-body]');
        if (!data.rows.length) return empty(body, 5, 'No events match these filters.');
        body.replaceChildren(...data.rows.map(item => {
            const tr = node('tr');
            const eventCell = node('td');
            eventCell.append(node('code', item.event));
            const severityCell = node('td');
            severityCell.append(badge(item.severity));
            tr.append(twoLine(item.date, item.time), twoLine(item.actor, item.ip),
                eventCell, severityCell, cell(item.description));
            return tr;
        }));
    }
    function renderRisk(data) {
        const body = root.querySelector('[data-tg-risk-body]');
        if (!data.rows.length) return empty(body, 6, 'No risk assessments match these filters.');
        body.replaceChildren(...data.rows.map(item => {
            const tr = node('tr');
            const severityCell = node('td');
            severityCell.append(badge(item.level));
            const request = node('td');
            request.append(node('strong', `${item.method} ${item.endpoint}`),
                node('small', `${item.ip} · ${item.actor}`));
            tr.append(cell(item.time), cell(`${item.score}/10`), severityCell,
                cell(item.action), request, cell(item.signals));
            return tr;
        }));
    }
    function renderBlocks(data) {
        const ipBody = root.querySelector('[data-tg-ip-body]');
        const blockBody = root.querySelector('[data-tg-block-body]');
        if (!data.ips.length) empty(ipBody, 5, 'No IP blocks match these filters.');
        else ipBody.replaceChildren(...data.ips.map(item => {
            const tr = node('tr');
            const risk = node('td'); risk.append(badge(item.risk));
            const state = node('td'); state.append(badge(item.status, 'status'));
            const action = node('td'); action.append(safeLink('See evidence & actions', item.url));
            tr.append(twoLine(item.ip, item.reason, true), risk,
                twoLine(item.starts_at, `to ${item.ends_at}`), state, action);
            return tr;
        }));
        if (!data.subjects.length) empty(blockBody, 6, 'No device or account blocks match these filters.');
        else blockBody.replaceChildren(...data.subjects.map(item => {
            const tr = node('tr');
            const state = node('td'); state.append(badge(item.status, 'status'));
            const action = node('td'); action.append(safeLink(item.status === 'Active' ? 'Review / unblock' : 'View history', item.url));
            tr.append(twoLine(item.label, item.subject, true), cell(item.rule),
                cell(item.starts_at), cell(item.ends_at), state, action);
            return tr;
        }));
    }
    function pager(key, page, pages, total) {
        const holder = root.querySelector(`[data-tg-pager="${key}"]`);
        if (!holder) return;
        const previous = node('button', 'Previous', 'button secondary');
        previous.type = 'button';
        previous.disabled = page <= 1;
        previous.addEventListener('click', () => changePage(key, page - 1));
        const next = node('button', 'Next', 'button secondary');
        next.type = 'button';
        next.disabled = page >= pages;
        next.addEventListener('click', () => changePage(key, page + 1));
        const label = node('span', `Page ${page} of ${pages} · ${total} total`);
        holder.replaceChildren(previous, label, next);
    }
    function render(data) {
        if (mode === 'audit') {
            renderAudit(data);
            pager('audit', data.page, data.pages, data.total);
            status.textContent = `${data.total} event(s)`;
        } else if (mode === 'risk') {
            renderRisk(data);
            pager('risk', data.page, data.pages, data.total);
            status.textContent = `${data.total} assessment(s)`;
        } else {
            renderBlocks(data);
            pager('ip', data.ip_page, data.ip_pages, data.ip_total);
            pager('block', data.block_page, data.block_pages, data.block_total);
            status.textContent = `${data.ip_total} IP block(s) · ${data.block_total} device/account block(s)`;
        }
    }
    async function load(url) {
        const current = ++serial;
        controller?.abort();
        controller = new AbortController();
        loading.hidden = false;
        root.querySelectorAll('tbody').forEach(body => body.setAttribute('aria-busy', 'true'));
        try {
            const response = await requestJson(url.href, { signal: controller.signal });
            if (current !== serial) return;
            render(response.data);
            history.replaceState(null, '', url);
        } catch (error) {
            if (error.name !== 'AbortError' && current === serial) {
                status.textContent = error.message || 'Could not load these records.';
                showAdminToast(status.textContent, 'error');
            }
        } finally {
            if (current === serial) {
                loading.hidden = true;
                root.querySelectorAll('tbody').forEach(body => body.removeAttribute('aria-busy'));
            }
        }
    }
    function filterUrl() {
        const url = new URL(form.action || window.location.pathname, window.location.origin);
        url.search = '';
        for (const [key, value] of new FormData(form)) {
            if (String(value).trim()) url.searchParams.set(key, String(value).trim());
        }
        return url;
    }
    function changePage(key, page) {
        const url = new URL(window.location.href);
        url.searchParams.set(key === 'block' ? 'block_page' : 'page', String(page));
        load(url);
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        clearTimeout(debounce);
        load(filterUrl());
    });
    form.querySelectorAll('select, input[type="date"]').forEach(input =>
        input.addEventListener('change', () => load(filterUrl())));
    form.querySelectorAll('input[type="search"]').forEach(input =>
        input.addEventListener('input', () => {
            clearTimeout(debounce);
            debounce = setTimeout(() => load(filterUrl()), 350);
        }));
    root.querySelector('[data-tg-clear]')?.addEventListener('click', event => {
        event.preventDefault();
        form.reset();
        form.querySelectorAll('input').forEach(input => {
            if (input.type !== 'hidden') input.value = '';
        });
        form.querySelectorAll('select').forEach(select => { select.selectedIndex = 0; });
        const url = new URL(form.action || window.location.pathname, window.location.origin);
        url.search = '';
        load(url);
    });
    root.querySelectorAll('[data-tg-pager] a[href]').forEach(anchor => {
        anchor.addEventListener('click', event => {
            const url = new URL(anchor.href);
            if (url.origin !== window.location.origin) return;
            event.preventDefault();
            load(url);
        });
    });
}
