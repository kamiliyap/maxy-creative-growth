@extends('layouts.app')
@section('title', 'Daily Analytics')
@section('page', 'daily')
@section('content')
    <header class="page-heading"><h1>Daily Analytics</h1><p>Snapshot harian dan perubahan metrik dari Social Blade.</p></header>
    @include('partials.dashboard-filter')
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    @include('partials.dashboard-table', ['tableTitle' => 'Performa harian', 'columns' => ['Tanggal', 'Followers', 'Δ Followers', 'Following', 'Δ Following', 'Likes', 'Δ Likes', 'Video', 'Δ Video', 'Status', 'Catatan']])
@endsection
