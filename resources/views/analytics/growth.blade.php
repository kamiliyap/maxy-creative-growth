@extends('layouts.app')
@section('title', 'Growth Analysis')
@section('page', 'growth')
@section('content')
    <header class="page-heading"><h1>Growth Analysis</h1><p>Ukur perubahan dari snapshot awal dan akhir pada satu frekuensi.</p></header>
    @include('partials.dashboard-filter', ['showPeriod' => true])
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    <section class="panel growth-panel"><div class="panel-heading"><h2>Pertumbuhan periode terpilih</h2></div><div id="growth-metrics" class="growth-grid"></div></section>
    <div class="two-charts">
        <section class="panel chart-panel"><div class="panel-heading"><h2>Tren followers</h2></div><div class="chart-box"><canvas id="followers-chart" role="img" aria-label="Tren followers"></canvas></div></section>
        <section class="panel chart-panel"><div class="panel-heading"><h2>Tren likes</h2></div><div class="chart-box"><canvas id="likes-chart" role="img" aria-label="Tren likes"></canvas></div></section>
    </div>
    <section class="panel growth-panel">
        <div class="panel-heading"><h2>Bandingkan dua periode</h2></div>
        <form id="comparison-form" class="comparison-form">
            @foreach(['first' => 'Periode pertama', 'second' => 'Periode kedua'] as $key => $label)
                <fieldset><legend>{{ $label }}</legend><div class="date-fields"><label>Tanggal awal<input required class="form-control" type="date" name="{{ $key }}_start_date"></label><label>Tanggal akhir<input required class="form-control" type="date" name="{{ $key }}_end_date"></label></div></fieldset>
            @endforeach
            <button class="btn btn-brand" type="submit">Bandingkan</button>
        </form>
        <div id="comparison-status" class="page-status" role="status" aria-live="polite"></div>
        <div id="comparison-result" class="comparison-result"></div>
    </section>
@endsection
