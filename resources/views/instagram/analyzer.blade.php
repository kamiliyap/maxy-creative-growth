@extends('layouts.app')
@section('title', 'AI Account Analyzer')
@section('content')
<div class="mb-4">
    <h1>AI Account Analyzer</h1>
    <p class="text-secondary">Analisis performa Instagram dan susun strategi konten edukasi AI untuk MAXY Academy.</p>
</div>
@if ($configError)
    <div class="alert alert-warning">{{ $configError }}</div>
@endif
<form class="card p-4 mb-4" id="instagram-analyze" data-endpoint="{{ route('instagram.api.analyze') }}"
    data-status-base="{{ url('/api/instagram/analyses') }}" action="{{ route('instagram.api.analyze') }}" method="post">
    @csrf
    <div class="row g-3 align-items-end">
        <div class="col-lg-5">
            <label class="form-label" for="ig-username">Username atau URL profil</label>
            <input class="form-control" name="username" id="ig-username" placeholder="maxy.academy" maxlength="500" required>
        </div>
        <div class="col-sm-6 col-lg-3">
            <label class="form-label" for="ig-days">Periode analisis</label>
            <select class="form-select" name="days" id="ig-days">
                @foreach ([7, 30, 60, 90, 180, 365] as $days)
                    <option value="{{ $days }}" @selected($days === 90)>{{ $days }} hari terakhir</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-6 col-lg-2">
            <label class="form-label" for="ig-limit">Batas postingan</label>
            <select class="form-select" name="limit" id="ig-limit">
                @foreach ([10, 30, 50] as $limit)
                    <option @selected($limit === 30)>{{ $limit }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-lg-2">
            <button type="submit" class="btn btn-primary w-100" @disabled($configError)>Analyze Account</button>
        </div>
    </div>
    <div id="instagram-progress" class="mt-3" role="status" aria-live="polite" hidden>
        <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span><span data-status-text></span>
    </div>
</form>
@if ($report)
    @include('instagram.result', ['showAi' => true])
@else
    <p class="text-secondary">Hasil profil, grafik, dan rekomendasi akan muncul setelah analisis dijalankan.</p>
@endif
<section class="mt-4">
    <h2 class="h4">Riwayat analisis</h2>
    @include('instagram.history')
    <a class="btn btn-outline-primary mt-3" href="{{ route('instagram.reports') }}">Lihat semua laporan</a>
</section>
@endsection
