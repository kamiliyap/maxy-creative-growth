@extends('layouts.app')
@section('title', 'Overview')
@section('page', 'overview')
@section('content')
    <header class="page-heading">
        <h1>Social Media Analytics</h1>
        <p>Pantau performa dan pertumbuhan audiens TikTok MAXY Academy.</p>
    </header>
    @include('partials.dashboard-filter', ['showAccount' => true])
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    <div class="metric-grid" id="metric-grid">
        @foreach ([
            ['followers', 'Followers', 'people', 'violet'],
            ['total_likes', 'Total Likes', 'heart', 'rose'],
            ['total_videos', 'Total Videos', 'camera-video', 'blue'],
            ['following', 'Following', 'person-plus', 'amber'],
        ] as [$field, $label, $icon, $color])
            <article class="panel metric-card" data-metric="{{ $field }}">
                <div class="metric-label"><span class="metric-icon {{ $color }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>{{ $label }}</div>
                <strong data-value>—</strong>
                <div class="metric-context" data-context>Memuat snapshot…</div>
            </article>
        @endforeach
    </div>
    <div class="overview-grid">
        <section class="panel chart-panel">
            <div class="panel-heading"><div><h2>Pertumbuhan followers</h2><p>Snapshot bulanan</p></div></div>
            <div class="chart-box"><canvas id="followers-chart" role="img" aria-label="Grafik followers bulanan"></canvas></div>
        </section>
        <section class="panel chart-panel coverage-panel">
            <div class="panel-heading"><div><h2>Cakupan data</h2><p>Record per periode</p></div></div>
            <div class="coverage-chart"><canvas id="coverage-chart" role="img" aria-label="Grafik cakupan data"></canvas><div class="coverage-total"><strong id="coverage-total">—</strong><span>Record</span></div></div>
            <div class="coverage-legend"><span><i></i>Bulanan <strong id="monthly-count">—</strong></span><span><i></i>Harian <strong id="daily-count">—</strong></span></div>
        </section>
    </div>
    <section class="panel quality-panel">
        <div class="panel-heading"><div><h2>Kualitas data</h2><p id="last-recorded">Data terakhir —</p></div><a class="text-link" href="{{ route('dashboard.anomalies') }}">Lihat anomali</a></div>
        <div class="quality-banner"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span id="anomaly-summary">Memuat ringkasan anomali…</span></div>
    </section>
    <div class="two-charts">
        <section class="panel chart-panel"><div class="panel-heading"><div><h2>Pertumbuhan likes</h2><p>Snapshot bulanan</p></div></div><div class="chart-box"><canvas id="likes-chart" role="img" aria-label="Grafik likes bulanan"></canvas></div></section>
        <section class="panel chart-panel"><div class="panel-heading"><div><h2>Performa jumlah video</h2><p>Snapshot harian. Titik kuning menandai anomali.</p></div></div><div class="chart-box"><canvas id="videos-chart" role="img" aria-label="Grafik video harian"></canvas></div></section>
    </div>
    @include('partials.dashboard-table', ['tableTitle' => 'Performa harian terbaru', 'columns' => ['Tanggal', 'Followers', 'Following', 'Likes', 'Video', 'Status'], 'paginate' => false])
@endsection
