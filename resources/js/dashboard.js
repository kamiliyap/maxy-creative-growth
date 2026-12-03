import Chart from 'chart.js/auto';

const byId = (id) => document.getElementById(id);
const page = document.body.dataset.dashboardPage;
const dateFilter = byId('date-filter');
const apiRoot = new URL('/api/', window.location.origin);
const charts = new Map();
const integer = new Intl.NumberFormat('id-ID');
const compact = new Intl.NumberFormat('id-ID', { notation: 'compact' });
const dateLabel = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeZone: 'UTC' });
const monthLabel = new Intl.DateTimeFormat('id-ID', { month: 'short', year: 'numeric', timeZone: 'UTC' });
const growthLabels = { followers: 'Followers', total_likes: 'Likes', total_videos: 'Video' };
const dateText = (value) => value ? dateLabel.format(new Date(value)) : '—';
const numberText = (value) => value == null ? '—' : integer.format(BigInt(value));
const signedText = (value) => value != null && BigInt(value) > 0n ? '+' + numberText(value) : numberText(value);
const pageSize = 10;
let currentPage = 1;
let activeRequest;
let comparisonRequest;

function node(tag, text, className) {
    const element = document.createElement(tag);
    if (text != null) element.textContent = text;
    if (className) element.className = className;
    return element;
}

function formValues(form) {
    return Object.fromEntries([...new FormData(form)].filter(([, value]) => value !== ''));
}

async function get(endpoint, filters, signal) {
    const url = new URL(endpoint, apiRoot);
    url.search = new URLSearchParams(filters);
    const response = await fetch(url, { headers: { Accept: 'application/json' }, signal });
    const payload = await response.json();
    if (!response.ok || !payload.success) {
        const errors = Object.values(payload.meta?.errors ?? {}).flat();
        throw new Error(errors.join(' ') || payload.message || 'Gagal mengambil data.');
    }
    return payload;
}

async function all(endpoint, filters, signal) {
    const first = await get(endpoint, { ...filters, page: 1, per_page: 100 }, signal);
    const remaining = [];
    for (let index = 2; index <= first.meta.last_page; index++) {
        remaining.push(await get(endpoint, { ...filters, page: index, per_page: 100 }, signal));
    }
    return first.data.concat(remaining.flatMap((payload) => payload.data));
}

function status(id, message, error = false) {
    const element = byId(id);
    element.textContent = message;
    element.classList.toggle('error', error);
}

function draw(id, config) {
    const canvas = byId(id);
    charts.get(id)?.destroy();
    charts.delete(id);
    canvas.parentElement.querySelector('.chart-empty')?.remove();
    canvas.hidden = !config;
    if (!config) {
        if (id !== 'coverage-chart') canvas.after(node('div', 'Data belum tersedia untuk periode ini.', 'chart-empty'));
        return;
    }
    charts.set(id, new Chart(canvas, config));
}

function line(id, rows, field, label, color, tint, video = false) {
    if (!rows.some((row) => row[field] != null)) {
        draw(id, null);
        return;
    }
    const point = (row, value) => ({ x: Date.parse(row.recorded_date), y: value == null ? null : Number(value) });
    const values = rows.map((row) => point(row, video && row.is_anomaly ? null : row[field]));
    const datasets = [{
        label, data: values, borderColor: color, backgroundColor: tint, fill: true,
        tension: 0.25, borderWidth: 2, pointRadius: values.length > 30 ? 0 : 2, pointHoverRadius: 5,
    }];
    if (video && rows.some((row) => row.is_anomaly && row[field] != null)) {
        datasets.push({
            label: 'Anomali', data: rows.filter((row) => row.is_anomaly).map((row) => point(row, row[field])),
            borderColor: '#a56a17', backgroundColor: '#dba244', showLine: false, pointRadius: 4,
        });
    }
    draw(id, {
        type: 'line', data: { datasets },
        options: {
            animation: false, responsive: true, maintainAspectRatio: false, spanGaps: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { title: ([item]) => dateText(item.parsed.x) } },
            },
            scales: {
                x: {
                    type: 'linear', grid: { display: false }, border: { display: false },
                    ticks: {
                        color: '#67738d', maxTicksLimit: 6,
                        callback: (value) => rows[0]?.period_type === 'monthly' ? monthLabel.format(value) : dateText(value),
                    },
                },
                y: {
                    grid: { color: '#edf0f6' }, border: { display: false },
                    ticks: { color: '#67738d', maxTicksLimit: 5, callback: (value) => compact.format(value) },
                },
            },
        },
    });
}

function trend(rows) {
    line('followers-chart', rows, 'followers', 'Followers', '#6958de', '#6958de20');
    line('likes-chart', rows, 'total_likes', 'Likes', '#ba4781', '#ba478119');
}

function coverage(summary) {
    const total = summary.daily_count + summary.monthly_count;
    byId('coverage-total').textContent = numberText(total);
    byId('monthly-count').textContent = numberText(summary.monthly_count);
    byId('daily-count').textContent = numberText(summary.daily_count);
    draw('coverage-chart', total ? {
        type: 'doughnut',
        data: { labels: ['Bulanan', 'Harian'], datasets: [{
            data: [summary.monthly_count, summary.daily_count], backgroundColor: ['#6958de', '#c8bef9'],
            borderWidth: 0, hoverOffset: 2,
        }] },
        options: { animation: false, maintainAspectRatio: false, cutout: '77%', plugins: { legend: { display: false } } },
    } : null);
}

function pill(label, tone = '') {
    return node('span', label, 'status-pill ' + tone);
}

function metricStatus(row) {
    return row.is_anomaly ? pill('Anomali', 'warning') : pill('Tercatat');
}

const note = (text) => node('span', text ?? '—');
const metrics = {
    overview: (r) => [dateText(r.recorded_date), numberText(r.followers), numberText(r.following),
        numberText(r.total_likes), numberText(r.total_videos), metricStatus(r)],
    daily: (r) => [dateText(r.recorded_date), numberText(r.followers), signedText(r.followers_change),
        numberText(r.following), signedText(r.following_change), numberText(r.total_likes), signedText(r.likes_change),
        numberText(r.total_videos), signedText(r.videos_change), metricStatus(r), note(r.notes)],
    monthly: (r) => [monthLabel.format(new Date(r.recorded_date)), dateText(r.recorded_date), numberText(r.followers),
        signedText(r.followers_change), numberText(r.following), numberText(r.total_likes), signedText(r.likes_change),
        numberText(r.total_videos), metricStatus(r), note(r.notes)],
    anomalies: (r) => [dateText(r.recorded_date), r.period_type === 'daily' ? 'Harian' : 'Bulanan', r.source,
        numberText(r.followers), numberText(r.total_likes), numberText(r.total_videos), signedText(r.videos_change), note(r.notes)],
    imports: (r) => [note(r.file_name), note(r.sheet_name), numberText(r.total_rows), numberText(r.success_rows),
        numberText(r.duplicate_rows), numberText(r.failed_rows), pill(
            { success: 'Berhasil', failed: 'Gagal', partial: 'Sebagian', processing: 'Diproses', pending: 'Menunggu' }[r.status] ?? r.status,
            r.status === 'failed' ? 'error' : r.status === 'success' ? '' : 'warning',
        ), dateText(r.imported_at)],
};

function rowsToTable(rows, message = 'Data belum tersedia untuk periode ini.') {
    const tbody = byId('data-rows');
    if (!tbody) return;
    if (!rows.length) {
        const row = node('tr');
        const cell = node('td', message, 'muted text-center py-4');
        cell.colSpan = tbody.closest('table').tHead.rows[0].cells.length;
        row.append(cell);
        tbody.replaceChildren(row);
        return;
    }
    tbody.replaceChildren(...rows.map((row) => {
        const tr = node('tr');
        metrics[page](row).forEach((value, index, values) => {
            const cell = node('td');
            if (value instanceof Node) cell.append(value);
            else cell.textContent = value ?? '—';
            if (index === values.length - 1 && ['anomalies', 'monthly', 'daily'].includes(page)) cell.className = 'notes';
            if (page === 'imports' && index < 2) cell.className = 'file-name';
            tr.append(cell);
        });
        return tr;
    }));
}

function pagination(meta) {
    if (!byId('page-info')) return;
    byId('page-info').textContent = meta?.total
        ? meta.from + '–' + meta.to + ' dari ' + meta.total + ' record' : '';
    byId('prev-page').disabled = !meta || meta.current_page <= 1;
    byId('next-page').disabled = !meta || meta.current_page >= meta.last_page;
}

function oneSource(rows, selectedSource) {
    const sources = [...new Set(rows.map((row) => row.source))].sort();
    const source = selectedSource ?? (sources.includes('Social Blade') ? 'Social Blade' : sources[0]);
    return rows.filter((row) => row.source === source);
}

async function overview(filters, signal) {
    const accounts = await get('accounts', { platform: 'TikTok', username: 'maxy.academy' }, signal);
    const account = accounts.data[0];
    if (!account) throw new Error('Akun TikTok tidak ditemukan.');
    byId('account-handle').textContent = '@' + account.username;
    byId('account-name').textContent = account.account_name ?? account.platform;
    const scoped = { ...filters, account_id: account.id };
    const [summary, daily, monthly] = await Promise.all([
        get('analytics/summary', scoped, signal),
        all('analytics/daily', scoped, signal),
        all('analytics/monthly', scoped, signal),
    ]);
    document.querySelectorAll('[data-metric]').forEach((card) => {
        const snapshot = summary.data[card.dataset.metric];
        const context = card.querySelector('[data-context]');
        card.querySelector('[data-value]').textContent = numberText(snapshot.value);
        context.textContent = snapshot.value == null ? 'Data belum tersedia'
            : dateText(snapshot.recorded_date) + (card.dataset.metric === 'total_videos' && snapshot.is_anomaly ? ' · Acuan sementara' : '');
        context.classList.toggle('provisional', Boolean(snapshot.is_anomaly && card.dataset.metric === 'total_videos'));
        context.title = snapshot.notes ?? '';
    });
    coverage(summary.data);
    const dailySource = oneSource(daily);
    trend(oneSource(monthly));
    line('videos-chart', dailySource, 'total_videos', 'Video', '#3187b7', '#3187b720', true);
    const last = [daily.at(-1)?.recorded_date, monthly.at(-1)?.recorded_date].filter(Boolean).sort().at(-1);
    byId('last-recorded').textContent = 'Data terakhir ' + dateText(last);
    const anomaly = summary.data.anomaly_count;
    byId('anomaly-summary').textContent = anomaly
        ? numberText(anomaly) + ' record anomali pada periode ini. Catatan sumber tersedia di Data Anomalies.'
        : 'Tidak ada anomali tercatat pada periode ini.';
    rowsToTable(dailySource.slice(-5).reverse());
}

function growthCards(container, model) {
    container.replaceChildren(...Object.entries(growthLabels).map(([field, label]) => {
        const value = model.metrics[field];
        const card = node('article', null, 'growth-result');
        const percentage = value.growth_percentage == null ? '—' :
            new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4, signDisplay: 'exceptZero' }).format(value.growth_percentage) + '%';
        card.append(node('h3', label), node('strong', signedText(value.change) + ' · ' + percentage, value.direction));
        card.append(node('p', numberText(value.start.value) + ' → ' + numberText(value.end.value)),
            node('p', dateText(value.start.recorded_date) + ' – ' + dateText(value.end.recorded_date)));
        if (value.reason === 'video_snapshot_anomaly') card.append(node('p', 'Pertumbuhan video tidak dihitung karena snapshot anomali.'));
        if (value.reason && (value.end.notes || value.start.notes)) card.append(node('p', value.end.notes ?? value.start.notes));
        return card;
    }));
}

async function load() {
    activeRequest?.abort();
    const controller = new AbortController();
    activeRequest = controller;
    const { signal } = controller;
    const filters = formValues(dateFilter);
    pagination(null);
    status('page-status', 'Memuat data…');

    try {
        if (page === 'overview') {
            await overview(filters, signal);
        } else if (page === 'growth') {
            const { period_type: period, ...dates } = filters;
            const [growth, series] = await Promise.all([
                get('analytics/growth', filters, signal),
                all('analytics/' + period, dates, signal),
            ]);
            growthCards(byId('growth-metrics'), growth.data);
            trend(oneSource(series, growth.data.source));
        } else {
            const endpoint = page === 'imports' ? 'import-logs' : 'analytics/' + page;
            const listing = get(endpoint, { ...filters, page: currentPage, per_page: pageSize }, signal);
            const [payload, series] = await Promise.all([
                listing,
                page === 'monthly' ? all(endpoint, filters, signal) : null,
            ]);
            rowsToTable(payload.data);
            pagination(payload.meta);
            if (series) trend(oneSource(series));
        }
        if (!signal.aborted) status('page-status', '');
    } catch (error) {
        if (signal.aborted) return;
        rowsToTable([], 'Data tidak dapat dimuat.');
        status('page-status', error.message || 'Data tidak dapat dimuat.', true);
    }
}

const comparisonForm = page && dateFilter ? byId('comparison-form') : null;
comparisonForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    comparisonRequest?.abort();
    const controller = new AbortController();
    comparisonRequest = controller;
    const result = byId('comparison-result');
    result.replaceChildren();
    status('comparison-status', 'Memuat perbandingan…');
    try {
        const { data } = await get('analytics/comparison', {
            ...formValues(event.currentTarget),
            period_type: dateFilter.elements.period_type.value,
        }, controller.signal);
        for (const [key, label] of [['first_period', 'Periode pertama'], ['second_period', 'Periode kedua']]) {
            const group = node('section');
            const cards = node('div', null, 'growth-grid');
            growthCards(cards, data[key]);
            group.append(node('h3', label), cards);
            result.append(group);
        }
        status('comparison-status', '');
    } catch (error) {
        if (!controller.signal.aborted) status('comparison-status', error.message, true);
    }
});

if (page && dateFilter) {
    dateFilter.addEventListener('submit', (event) => {
        event.preventDefault();
        currentPage = 1;
        load();
    });
    dateFilter.addEventListener('reset', () => {
        currentPage = 1;
        setTimeout(load, 0);
    });
    byId('prev-page')?.addEventListener('click', () => { currentPage--; load(); });
    byId('next-page')?.addEventListener('click', () => { currentPage++; load(); });
    load();
}
