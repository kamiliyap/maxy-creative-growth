@extends('layouts.app')
@section('title', 'Monthly Analytics')
@section('page', 'monthly')
@section('content')
    <header class="page-heading"><h1>Monthly Analytics</h1><p>Performa TikTok berdasarkan snapshot bulanan.</p></header>
    @include('partials.dashboard-filter')
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    <div class="two-charts">
        <section class="panel chart-panel"><div class="panel-heading"><h2>Followers bulanan</h2></div><div class="chart-box"><canvas id="followers-chart" role="img" aria-label="Followers bulanan"></canvas></div></section>
        <section class="panel chart-panel"><div class="panel-heading"><h2>Likes bulanan</h2></div><div class="chart-box"><canvas id="likes-chart" role="img" aria-label="Likes bulanan"></canvas></div></section>
    </div>
    @include('partials.dashboard-table', ['tableTitle' => 'Performa bulanan', 'columns' => ['Periode', 'Tanggal acuan', 'Followers', 'Δ Followers', 'Following', 'Likes', 'Δ Likes', 'Video', 'Status', 'Catatan']])
@endsection
