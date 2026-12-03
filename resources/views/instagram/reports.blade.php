@extends('layouts.app')
@section('title', 'AI Analysis History')
@section('content')
<h1 class="mb-4">AI Analysis History</h1>
@if ($report)
    <a href="{{ route('instagram.reports') }}" class="btn btn-outline-primary mb-3">Kembali ke riwayat</a>
    @include('instagram.result', ['showAi' => true])
@else
    @include('instagram.history')
    {{ $history->links('pagination::bootstrap-5') }}
@endif
@endsection
