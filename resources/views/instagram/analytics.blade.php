@extends('layouts.app')
@section('title', 'Instagram Analytics')
@section('content')
<h1 class="mb-4">Instagram Analytics</h1>
@if ($accounts->isNotEmpty())
    <form class="d-flex gap-2 align-items-center mb-4 flex-wrap" method="get">
        <label for="ig-account">Akun Instagram</label>
        <select class="form-select w-auto" name="account" id="ig-account">
            @foreach ($accounts as $option)
                <option value="{{ $option->id }}" @selected($account?->id === $option->id)>{{ '@'.$option->username }}</option>
            @endforeach
        </select>
        <button class="btn btn-primary">Tampilkan</button>
    </form>
@endif
@if ($report)
    @include('instagram.result', ['showAi' => false])
@else
    <div class="card p-4">
        <p class="text-secondary">Belum ada hasil sinkronisasi untuk ditampilkan.</p>
        <a href="{{ route('instagram.analyzer') }}">Buka AI Account Analyzer</a>
    </div>
@endif
@endsection
