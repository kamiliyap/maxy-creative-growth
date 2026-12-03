<section class="panel table-panel">
    <div class="panel-heading"><h2>{{ $tableTitle }}</h2></div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr>@foreach($columns as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
            <tbody id="data-rows"><tr><td colspan="{{ count($columns) }}">Memuat data…</td></tr></tbody>
        </table>
    </div>
    @if($paginate ?? true)
        <nav class="table-pagination" aria-label="Pagination tabel"><span id="page-info"></span><div class="d-flex gap-2"><button id="prev-page" type="button" class="btn btn-light" disabled>Sebelumnya</button><button id="next-page" type="button" class="btn btn-light" disabled>Berikutnya</button></div></nav>
    @endif
</section>
