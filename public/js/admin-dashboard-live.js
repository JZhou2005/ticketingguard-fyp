import { requestJson, showAdminToast } from './admin-api.js';

const root = document.querySelector('[data-tg-dashboard-live]');
if (root) {
    const range = document.getElementById('tg-dashboard-range');
    const refresh = root.querySelector('[data-tg-refresh]');
    const connection = root.querySelector('[data-tg-connection]');
    const updated = root.querySelector('[data-tg-updated]');
    const toggle = document.getElementById('tg-events-toggle');
    let snapshot = null;
    let timer = null;
    let controller = null;
    let failures = 0;
    let requestId = 0;
    let skeletonTimer = null;
    const skeleton = root.querySelector('[data-tg-dashboard-loading]');
    const interval = 20000;
    const number = value => Number(value || 0).toLocaleString();
    const safeUrl = value => {
        if (!value) return null;
        try {
            const url = new URL(value, window.location.origin);
            return url.origin === window.location.origin ? url.href : null;
        } catch (_) { return null; }
    };
    const element = (tag, className, value) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (value !== undefined) node.textContent = String(value);
        return node;
    };
    const link = (text, href) => {
        const url = safeUrl(href);
        if (!url) return element('span', '', text);
        const node = element('a', '', text);
        node.href = url;
        return node;
    };
    const markChanged = (node, value) => {
        if (!node) return;
        const next = String(value);
        if (node.textContent !== next) {
            node.textContent = next;
            node.classList.remove('tg-admin-value-changed');
            void node.offsetWidth;
            node.classList.add('tg-admin-value-changed');
        }
    };

    function renderKpis(data) {
        Object.entries(data.kpis || {}).forEach(([key, item]) => {
            const card = root.querySelector(`[data-tg-kpi="${key}"]`);
            if (!card) return;
            markChanged(card.querySelector('.tg-admin-stat-value'), number(item.value));
            const context = card.querySelector('.tg-admin-stat-context');
            if (context) context.textContent = key === 'active_blocks' ? 'Active now' : range.options[range.selectedIndex].text;
            const trend = card.querySelector('.tg-admin-stat-trend');
            if (trend) {
                const difference = Number(item.value || 0) - Number(item.previous || 0);
                trend.textContent = item.previous === null ? 'No historical snapshot' :
                    `${difference > 0 ? '+' : ''}${number(difference)} vs ${range.value === 'today' ? 'yesterday' : 'previous period'}`;
            }
            if (key === 'active_blocks' && item.breakdown) {
                const tooltip = card.querySelector('.tg-admin-stat-help');
                const description = `${number(item.breakdown.device_account)} device/account · ${number(item.breakdown.ip)} IP`;
                if (tooltip) {
                    tooltip.setAttribute('aria-label', description);
                    const span = tooltip.querySelector('[role="tooltip"]');
                    if (span) span.textContent = description;
                }
            }
        });
        const note = root.querySelector('[data-tg-comparison-note]');
        if (note) note.textContent = 'Active blocks are a current snapshot. Other cards compare with the equivalent previous period.';
        Object.entries(data.more_metrics || {}).forEach(([key, value]) => {
            const card = [...root.querySelectorAll('[data-tg-more-metric]')].find(node => node.dataset.tgMoreMetric === key);
            if (card) markChanged(card.querySelector('.tg-admin-stat-value'), number(value));
        });
    }

    function renderChart(data) {
        const chart = root.querySelector('[data-tg-chart]');
        if (!chart) return;
        const points = data.chart || [];
        const total = points.reduce((sum, point) => sum + Number(point.count || 0), 0);
        const empty = chart.querySelector('[data-tg-chart-empty]');
        if (empty) empty.hidden = total !== 0;
        chart.classList.toggle('is-empty', total === 0);
        const maximum = Math.max(1, ...points.map(point => Number(point.count || 0)));
        const coordinates = points.map((point, index) => {
            const x = Math.round(index / Math.max(1, points.length - 1) * 500);
            const y = Math.round(125 - Number(point.count || 0) / maximum * 95);
            return `${x},${y}`;
        }).join(' ');
        const series = chart.querySelector('[data-tg-chart-series]');
        const ns = 'http://www.w3.org/2000/svg';
        const area = document.createElementNS(ns, 'polygon');
        area.setAttribute('class', 'area');
        area.setAttribute('points', `0,125 ${coordinates} 500,125`);
        const line = document.createElementNS(ns, 'polyline');
        line.setAttribute('class', 'line');
        line.setAttribute('points', coordinates);
        series.replaceChildren(area, line);
        chart.querySelector('[data-tg-chart-start]').textContent = points[0]?.label || 'Start';
        chart.querySelector('[data-tg-chart-end]').textContent = points[points.length - 1]?.label || 'Now';
        chart.querySelector('title').textContent = `${total} security events over ${range.options[range.selectedIndex].text}`;
        const summary = root.querySelector('[data-tg-chart-summary]');
        if (summary) summary.textContent = `${number(total)} events in this range · ${number(data.suspicious_today)} high-severity events today`;
        const mix = data.event_mix || {};
        const texts = {
            high: `High/Critical ${number(Number(mix.high || 0) + Number(mix.critical || 0))}`,
            medium: `Medium ${number(mix.medium)}`,
            low: `Low ${number(Number(mix.low || 0) + Number(mix.info || 0))}`,
        };
        Object.entries(texts).forEach(([key, value]) => {
            const node = root.querySelector(`[data-tg-mix="${key}"]`);
            if (node) node.textContent = value;
        });
    }

    function renderAttention(data) {
        const attention = data.attention || {};
        const count = Number(attention.count || 0);
        const status = root.querySelector('[data-tg-attention-status]');
        if (status) status.textContent = count ? `${number(count)} items need attention` : 'No active alerts';
        const badge = root.querySelector('[data-tg-attention-badge]');
        if (badge) {
            const existing = badge.firstElementChild;
            if (existing) {
                existing.textContent = count ? '⚠ Attention' : '✓ All clear';
                existing.className = count ? 'tg-admin-severity tg-admin-severity--warning' : 'tg-admin-severity tg-admin-severity--success';
            }
        }
        root.querySelector('.tg-admin-overview-banner')?.classList.toggle('tg-admin-overview-banner--active', count > 0);
        const navBadge = document.getElementById('admin-alert-count');
        if (navBadge) {
            navBadge.textContent = number(count);
            navBadge.hidden = count === 0;
        }
        const list = root.querySelector('[data-tg-attention-list]');
        if (!list) return;
        const entries = [];
        const blockCount = Number(data.kpis?.active_blocks?.value || 0);
        if (blockCount) entries.push({ label: `${number(blockCount)} active block(s)`, detail: `${number(attention.device_account_blocks)} device/account · ${number(attention.ip_blocks)} IP`, url: '/admin/blacklist' });
        if (attention.recovery_requests) entries.push({ label: `${number(attention.recovery_requests)} recovery request(s)`, detail: 'Awaiting admin review', url: '/admin/alerts' });
        entries.push(...(attention.alerts || []));
        if (!entries.length) {
            list.replaceChildren(element('p', 'tg-admin-inline-empty', 'All clear. There are no active blocks or unreviewed alerts.'));
            return;
        }
        list.replaceChildren(...entries.map(entry => {
            const article = element('article');
            const details = element('div');
            details.append(element('strong', '', entry.label), element('small', '', entry.detail));
            article.append(details, link('Review', entry.url));
            return article;
        }));
    }

    function renderEvents(previousIds = null) {
        if (!snapshot) return;
        const body = root.querySelector('[data-tg-events-body]');
        if (!body) return;
        const showAll = toggle?.getAttribute('aria-pressed') === 'true';
        const events = snapshot.recent_events || [];
        const selected = showAll ? events : events.filter(event => ['high', 'critical', 'medium'].includes(String(event.severity).toLowerCase())).slice(0, 5);
        if (!selected.length) {
            const row = element('tr');
            const cell = element('td', '', showAll ? 'No security events in this time range.' : 'No high or medium events in this time range. Select “Show all” for lower-severity activity.');
            cell.colSpan = 4;
            row.append(cell);
            body.replaceChildren(row);
            return;
        }
        body.replaceChildren(...selected.map(event => {
            const row = element('tr');
            if (previousIds && !previousIds.has(event.id)) row.classList.add('tg-admin-row-new');
            row.append(element('td', '', event.time));
            const source = element('td', '', event.ip);
            if (event.device_id) source.append(element('small', '', `Device #${event.device_id}`));
            row.append(source);
            const detail = element('td');
            detail.append(element('strong', '', event.rule));
            if (event.block_url) {
                const secondary = element('small');
                secondary.append(link('Review block →', event.block_url));
                detail.append(secondary);
            }
            row.append(detail);
            const severity = String(event.severity || 'low').toLowerCase();
            const cell = element('td');
            cell.append(element('span', `tg-admin-severity tg-admin-severity--${['critical', 'high', 'medium', 'low', 'info'].includes(severity) ? severity : 'low'}`, `${severity === 'critical' || severity === 'high' ? '⚠ ' : '● '}${severity}`));
            row.append(cell);
            return row;
        }));
    }

    function schedule(delay = interval) {
        clearTimeout(timer);
        if (!document.hidden) timer = setTimeout(load, delay);
    }
    async function load() {
        if (document.hidden) return;
        const current = ++requestId;
        clearTimeout(timer);
        controller?.abort();
        controller = new AbortController();
        refresh.disabled = true;
        refresh.setAttribute('aria-busy', 'true');
        clearTimeout(skeletonTimer);
        skeletonTimer = setTimeout(() => { if (current === requestId) skeleton.hidden = false; }, 250);
        const url = new URL(root.dataset.tgDataUrl, window.location.origin);
        url.searchParams.set('range', range.value);
        try {
            const response = await requestJson(url.href, { signal: controller.signal });
            if (current !== requestId) return;
            const previousIds = snapshot ? new Set((snapshot.recent_events || []).map(item => item.id)) : null;
            snapshot = response.data;
            renderKpis(snapshot);
            renderChart(snapshot);
            renderAttention(snapshot);
            renderEvents(previousIds);
            const when = new Date(snapshot.updated_at);
            updated.textContent = `Updated ${when.toLocaleString(undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}`;
            if (failures) showAdminToast('Dashboard connection restored.', 'success');
            failures = 0;
            connection.hidden = true;
            schedule();
        } catch (error) {
            if (error.name !== 'AbortError' && current === requestId) {
                failures++;
                connection.hidden = false;
                connection.textContent = error.status === 429 ? 'Refresh limited; retrying shortly…' : 'Connection lost, retrying…';
                if (failures === 1) showAdminToast(error.message || 'Dashboard refresh failed.', 'error');
                const retry = error.retryAfter ? Number(error.retryAfter) * 1000 : interval * Math.min(4, 2 ** failures);
                schedule(Math.max(interval, retry));
            }
        } finally {
            if (current === requestId) {
                clearTimeout(skeletonTimer);
                skeleton.hidden = true;
                refresh.disabled = false;
                refresh.removeAttribute('aria-busy');
            }
        }
    }
    range?.addEventListener('change', () => {
        const url = new URL(window.location.href);
        url.searchParams.set('range', range.value);
        history.replaceState(null, '', url);
        load();
    });
    refresh?.addEventListener('click', load);
    toggle?.addEventListener('click', () => {
        const active = toggle.getAttribute('aria-pressed') !== 'true';
        toggle.setAttribute('aria-pressed', String(active));
        toggle.textContent = active ? 'Show priority only' : 'Show all loaded';
        renderEvents();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            ++requestId;
            clearTimeout(timer);
            clearTimeout(skeletonTimer);
            controller?.abort();
            skeleton.hidden = true;
            refresh.disabled = false;
            refresh.removeAttribute('aria-busy');
        }
        else load();
    });
    load();

    const tabs = [...root.querySelectorAll('[data-tg-dashboard-tab]')];
    const panels = { overview: document.getElementById('tg-overview-panel'), risk: document.getElementById('tg-risk-panel') };
    function showTab(name) {
        tabs.forEach(button => {
            const selected = button.dataset.tgDashboardTab === name;
            button.setAttribute('aria-selected', String(selected));
            button.tabIndex = selected ? 0 : -1;
        });
        Object.entries(panels).forEach(([key, panel]) => { if (panel) panel.hidden = key !== name; });
        const url = new URL(window.location.href);
        if (name === 'risk') url.searchParams.set('tab', 'risk'); else url.searchParams.delete('tab');
        history.replaceState(null, '', url);
    }
    tabs.forEach((button, index) => {
        button.addEventListener('click', () => showTab(button.dataset.tgDashboardTab));
        button.addEventListener('keydown', event => {
            const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (!direction && event.key !== 'Home' && event.key !== 'End') return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + direction + tabs.length) % tabs.length;
            tabs[next].focus();
            showTab(tabs[next].dataset.tgDashboardTab);
        });
    });
    const riskRows = [...root.querySelectorAll('[data-tg-risk-row]')];
    const search = document.getElementById('tg-risk-search');
    const level = document.getElementById('tg-risk-level');
    const previous = document.getElementById('tg-risk-previous');
    const next = document.getElementById('tg-risk-next');
    const pageLabel = document.getElementById('tg-risk-page-label');
    let page = 1;
    function renderRisk() {
        if (!riskRows.length) return;
        const matching = riskRows.filter(row =>
            (level.value === 'all' || row.dataset.tgRiskLevel === level.value) &&
            row.dataset.tgRiskSearch.includes(search.value.trim().toLowerCase()));
        const pages = Math.max(1, Math.ceil(matching.length / 5));
        page = Math.min(page, pages);
        riskRows.forEach(row => { row.hidden = true; });
        matching.slice((page - 1) * 5, page * 5).forEach(row => { row.hidden = false; });
        document.getElementById('tg-risk-empty').hidden = matching.length > 0;
        pageLabel.textContent = `Page ${page} of ${pages} · ${matching.length} loaded match(es)`;
        previous.disabled = page <= 1;
        next.disabled = page >= pages;
    }
    search?.addEventListener('input', () => { page = 1; renderRisk(); });
    level?.addEventListener('change', () => { page = 1; renderRisk(); });
    previous?.addEventListener('click', () => { page--; renderRisk(); });
    next?.addEventListener('click', () => { page++; renderRisk(); });
    renderRisk();
}
