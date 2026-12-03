<form id="date-filter" class="dashboard-filter">
    @if($showAccount ?? false)
        <div class="account-profile">
            <span class="account-icon"><i class="bi bi-tiktok" aria-hidden="true"></i></span>
            <div><strong id="account-handle">Memuat akun…</strong><div id="account-name" class="small muted">TikTok</div></div>
        </div>
    @endif
    <div class="date-fields">
        @if($showPeriod ?? false)
            <label>Frekuensi<select class="form-select" name="period_type"><option value="monthly">Bulanan</option><option value="daily">Harian</option></select></label>
        @endif
        <label>Tanggal awal<input class="form-control" type="date" name="start_date"></label>
        <label>Tanggal akhir<input class="form-control" type="date" name="end_date"></label>
        <button class="btn btn-brand" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Terapkan</button>
        <button class="btn btn-light reset-filter" type="reset">Reset</button>
    </div>
</form>
