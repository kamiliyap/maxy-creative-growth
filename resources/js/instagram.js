import Chart from 'chart.js/auto';

const form = document.getElementById('instagram-analyze');
const watch = document.querySelector('[data-instagram-watch]');
const progress = document.getElementById('instagram-progress');
const spinner = progress?.querySelector('.spinner-border');
const progressMessage = progress?.querySelector('[data-status-text]');
const submitButton = form?.querySelector('button[type="submit"]');
const stages = {
    queued: 'Menunggu worker antrean…',
    fetching: 'Mengambil dan menyimpan data Instagram…',
    ai_queued: 'Statistik tersimpan. Menunggu analisis AI…',
    generating: 'Menyusun insight dan rekomendasi AI…',
};

async function request(url, options = {}) {
    const response = await fetch(url, { ...options, headers: { Accept: 'application/json' } });
    const body = await response.json().catch(() => {
        throw new Error('Respons server Instagram tidak dapat dibaca.');
    });
    if (!response.ok || !body?.success) {
        throw new Error(Object.values(body?.meta?.errors ?? {}).flat().join(' ') || body?.message || 'Permintaan gagal.');
    }
    return body.data;
}

async function poll(url, update, done) {
    const timeout = AbortSignal.timeout(5 * 60 * 1000);
    while (!timeout.aborted) {
        const report = await request(url, { signal: timeout }).catch(error => {
            if (timeout.aborted) return null;
            throw error;
        });
        if (!report) break;

        if (['completed', 'failed'].includes(report.status)) {
            done();
            return;
        }
        update(stages[report.stage] ?? 'Sedang diproses…');
        await new Promise(resolve => setTimeout(resolve, 3000));
    }

    update('Pemantauan dihentikan setelah 5 menit. Periksa worker antrean instagram, lalu muat ulang halaman ini untuk melihat status terbaru.');
}

if (form && progress && spinner && progressMessage && submitButton) {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        progress.hidden = false;
        spinner.hidden = false;
        submitButton.disabled = true;
        progressMessage.textContent = 'Mengirim permintaan…';

        let analysisId;
        try {
            ({ analysis_id: analysisId } = await request(form.dataset.endpoint, { method: 'POST', body: new FormData(form) }));
            const result = new URL(window.location.href);
            result.searchParams.set('analysis', analysisId);
            window.history.replaceState(null, '', result);
            await poll(form.dataset.statusBase + '/' + analysisId, text => { progressMessage.textContent = text; }, () => window.location.reload());
        } catch (error) {
            progressMessage.textContent = error.message;
            if (!analysisId) submitButton.disabled = false;
        } finally {
            spinner.hidden = true;
        }
    });
}

if (watch) {
    poll(watch.dataset.instagramWatch, text => { watch.textContent = text; }, () => window.location.reload())
        .catch(error => { watch.textContent = error.message; });
}

const chartData = document.getElementById('ig-chart-data');
const performanceChart = document.getElementById('ig-performance');
const distributionChart = document.getElementById('ig-distribution');
if (chartData && performanceChart && distributionChart) {
    const { posts, distribution } = JSON.parse(chartData.textContent);
    const date = new Intl.DateTimeFormat('id-ID', { dateStyle: 'short', timeZone: 'Asia/Jakarta' });
    const options = { responsive: true, maintainAspectRatio: false };
    new Chart(performanceChart, {
        type: 'line',
        data: {
            labels: posts.map(post => date.format(new Date(post.published_at))),
            datasets: [
                { label: 'Likes', data: posts.map(post => post.likes), borderColor: '#6941c6' },
                { label: 'Komentar', data: posts.map(post => post.comments), borderColor: '#152441' },
            ],
        },
        options: { ...options, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
    new Chart(distributionChart, {
        type: 'doughnut',
        data: {
            labels: Object.keys(distribution),
            datasets: [{ data: Object.values(distribution), backgroundColor: ['#6941c6', '#152441', '#a78bfa', '#536a92', '#c3c9d6'] }],
        },
        options,
    });
}
