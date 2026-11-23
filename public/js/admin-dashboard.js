(() => {
    const tabButtons = [...document.querySelectorAll('[data-tg-dashboard-tab]')];
    const panels = {
        overview: document.getElementById('tg-overview-panel'),
        risk: document.getElementById('tg-risk-panel'),
    };
    function showTab(name, updateUrl = true) {
        tabButtons.forEach(button => {
            const selected = button.dataset.tgDashboardTab === name;
            button.setAttribute('aria-selected', String(selected));
            button.tabIndex = selected ? 0 : -1;
        });
        Object.entries(panels).forEach(([key, panel]) => { if (panel) panel.hidden = key !== name; });
        if (updateUrl) {
            const url = new URL(window.location.href);
            if (name === 'risk') url.searchParams.set('tab', 'risk');
            else url.searchParams.delete('tab');
            history.replaceState(null, '', url);
        }
    }
    tabButtons.forEach((button, index) => {
        button.addEventListener('click', () => showTab(button.dataset.tgDashboardTab));
        button.addEventListener('keydown', event => {
            const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (!direction && event.key !== 'Home' && event.key !== 'End') return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End'
                ? tabButtons.length - 1 : (index + direction + tabButtons.length) % tabButtons.length;
            tabButtons[next].focus();
            showTab(tabButtons[next].dataset.tgDashboardTab);
        });
    });

    const range = document.getElementById('tg-dashboard-range');
    const chart = document.querySelector('[data-tg-chart]');
    const events = [...document.querySelectorAll('[data-tg-overview-event]')];
    const toggle = document.getElementById('tg-events-toggle');
    function rangeStart() {
        const now = Date.now();
        if (range?.value === 'today') {
            const midnight = new Date();
            midnight.setHours(0, 0, 0, 0);
            return midnight.getTime() / 1000;
        }
        return (now - (range?.value === '7d' ? 7 * 86400 : 86400) * 1000) / 1000;
    }
    function renderEvents() {
        const cutoff = rangeStart();
        const showAll = toggle?.getAttribute('aria-pressed') === 'true';
        let visible = 0;
        events.forEach(row => {
            const priority = ['high', 'critical', 'medium'].includes(row.dataset.tgSeverity);
            const inRange = Number(row.dataset.tgEventTime) >= cutoff;
            const show = inRange && (showAll || (priority && visible < 5));
            row.hidden = !show;
            if (show) visible++;
        });
        const empty = document.getElementById('tg-events-empty');
        if (empty) empty.hidden = visible > 0;
    }
    function renderChart() {
        if (!chart) return;
        let sample;
        try { sample = JSON.parse(chart.dataset.tgEvents || '[]'); } catch (_) { sample = []; }
        const start = rangeStart();
        const end = Date.now() / 1000;
        const count = range?.value === '7d' ? 7 : range?.value === 'today' ? 8 : 12;
        const buckets = Array(count).fill(0);
        sample.forEach(event => {
            if (event.time < start || event.time > end) return;
            const position = Math.min(count - 1, Math.floor(((event.time - start) / Math.max(1, end - start)) * count));
            buckets[position]++;
        });
        const total = buckets.reduce((sum, value) => sum + value, 0);
        const empty = chart.querySelector('[data-tg-chart-empty]');
        if (empty) empty.hidden = total !== 0;
        chart.classList.toggle('is-empty', total === 0);
        const maximum = Math.max(1, ...buckets);
        const points = buckets.map((value, index) => {
            const x = Math.round((index / Math.max(1, count - 1)) * 500);
            const y = Math.round(125 - (value / maximum) * 95);
            return x + ',' + y;
        }).join(' ');
        const series = chart.querySelector('[data-tg-chart-series]');
        const ns = 'http://www.w3.org/2000/svg';
        series.replaceChildren();
        const area = document.createElementNS(ns, 'polygon');
        area.setAttribute('class', 'area');
        area.setAttribute('points', '0,125 ' + points + ' 500,125');
        const line = document.createElementNS(ns, 'polyline');
        line.setAttribute('class', 'line');
        line.setAttribute('points', points);
        series.append(area, line);
        chart.querySelector('[data-tg-chart-start]').textContent =
            range?.value === 'today' ? 'Midnight' : range?.value === '7d' ? '7 days ago' : '24 hours ago';
        chart.querySelector('[data-tg-chart-end]').textContent =
            total + ' of ' + sample.length + ' recent events in range';
        const title = chart.querySelector('title');
        if (title) title.textContent = 'Security events over ' + (range?.value || '24h') +
            ' among the latest ' + sample.length + ' loaded records';
    }
    range?.addEventListener('change', () => { renderEvents(); renderChart(); });
    toggle?.addEventListener('click', () => {
        const active = toggle.getAttribute('aria-pressed') !== 'true';
        toggle.setAttribute('aria-pressed', String(active));
        toggle.textContent = active ? 'Show priority only' : 'Show all loaded';
        renderEvents();
    });
    renderEvents();
    renderChart();

    const riskRows = [...document.querySelectorAll('[data-tg-risk-row]')];
    const riskSearch = document.getElementById('tg-risk-search');
    const riskLevel = document.getElementById('tg-risk-level');
    const previous = document.getElementById('tg-risk-previous');
    const next = document.getElementById('tg-risk-next');
    const pageLabel = document.getElementById('tg-risk-page-label');
    let page = 1;
    function renderRisk() {
        if (!riskRows.length) return;
        const search = (riskSearch?.value || '').trim().toLowerCase();
        const level = riskLevel?.value || 'all';
        const filtered = riskRows.filter(row =>
            (level === 'all' || row.dataset.tgRiskLevel === level) &&
            row.dataset.tgRiskSearch.includes(search)
        );
        const pageCount = Math.max(1, Math.ceil(filtered.length / 5));
        page = Math.min(page, pageCount);
        riskRows.forEach(row => { row.hidden = true; });
        filtered.slice((page - 1) * 5, page * 5).forEach(row => { row.hidden = false; });
        const empty = document.getElementById('tg-risk-empty');
        if (empty) empty.hidden = filtered.length > 0;
        if (pageLabel) pageLabel.textContent = 'Page ' + page + ' of ' + pageCount + ' · ' + filtered.length + ' loaded match(es)';
        if (previous) previous.disabled = page <= 1;
        if (next) next.disabled = page >= pageCount;
    }
    [riskSearch, riskLevel].forEach(control => control?.addEventListener(
        control === riskSearch ? 'input' : 'change', () => { page = 1; renderRisk(); }
    ));
    previous?.addEventListener('click', () => { page--; renderRisk(); });
    next?.addEventListener('click', () => { page++; renderRisk(); });
    renderRisk();
})();
