@extends('layouts.app')
@section('title', 'Data Anomalies')
@section('page', 'anomalies')
@section('content')
    <header class="page-heading"><h1>Data Anomalies</h1><p>Tinjau nilai yang ditandai serta catatan sumber dan acuan sementara.</p></header>
    @include('partials.dashboard-filter')
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    @include('partials.dashboard-table', ['tableTitle' => 'Record anomali', 'columns' => ['Tanggal', 'Periode', 'Sumber', 'Followers', 'Likes', 'Video', 'Δ Video', 'Catatan sumber']])
@endsection
