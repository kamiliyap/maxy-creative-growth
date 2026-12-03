@extends('layouts.app')
@section('title', 'Import History')
@section('page', 'imports')
@section('content')
    <header class="page-heading"><h1>Import History</h1><p>Riwayat pemrosesan workbook Social Blade.</p></header>
    @include('partials.dashboard-filter')
    <div id="page-status" class="page-status" role="status" aria-live="polite"></div>
    @include('partials.dashboard-table', ['tableTitle' => 'Riwayat import Excel', 'columns' => ['Nama file', 'Sheet', 'Total baris', 'Berhasil', 'Duplikat', 'Gagal', 'Status', 'Tanggal import']])
@endsection
