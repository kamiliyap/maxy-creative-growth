@if ($history->isEmpty())
    <p class="text-secondary">Belum ada laporan analisis Instagram.</p>
@else
    <div class="card table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Akun</th><th>Waktu permintaan</th><th>Sampel</th><th>Status</th><th>Laporan</th></tr></thead>
            <tbody>
            @foreach ($history as $entry)
                <tr>
                    <td>{{ '@'.$entry->account->username }}</td>
                    <td>{{ $entry->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                    <td>{{ $entry->total_posts_analyzed }}</td>
                    <td>{{ __('instagram.'.$entry->status) }}</td>
                    <td><a href="{{ route('instagram.reports.show', $entry->id) }}">Buka laporan #{{ $entry->id }}</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
