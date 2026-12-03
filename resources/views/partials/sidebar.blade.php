<aside class="workspace-sidebar" id="workspace-sidebar" aria-label="Navigasi utama">
    <a class="brand" href="{{ route('dashboard') }}">
        <strong>MAXY<span>.</span></strong>
        <span>CREATIVE GROWTH</span>
    </a>
    <div class="sidebar-label">WORKSPACE</div>
    <nav class="nav flex-column">
        @foreach ([
            ['dashboard', 'grid-1x2', 'Overview'],
            ['dashboard.daily', 'calendar3', 'Daily Analytics'],
            ['dashboard.monthly', 'calendar-range', 'Monthly Analytics'],
            ['dashboard.growth', 'graph-up-arrow', 'Growth Analysis'],
            ['dashboard.anomalies', 'exclamation-triangle', 'Data Anomalies'],
            ['dashboard.imports', 'clock-history', 'Import History'],
        ] as [$route, $icon, $label])
            <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($route)]) @if(request()->routeIs($route)) aria-current="page" @endif>
                <i class="bi bi-{{ $icon }}" aria-hidden="true"></i> {{ $label }}
            </a>
        @endforeach
        </nav>
    @if (app()->environment(['local', 'testing']))
        <div class="sidebar-label">INSTAGRAM</div>
        <nav class="nav flex-column" aria-label="Instagram">
            @foreach ([
                ['instagram.analytics', 'instagram.analytics', 'bar-chart', 'Instagram Analytics'],
                ['instagram.analyzer', 'instagram.analyzer', 'stars', 'AI Account Analyzer'],
                ['instagram.reports', 'instagram.reports*', 'clock-history', 'AI Analysis History'],
            ] as [$route, $pattern, $icon, $label])
                <a href="{{ route($route) }}" @class(['nav-link', 'active' => request()->routeIs($pattern)]) @if(request()->routeIs($pattern)) aria-current="page" @endif>
                    <i class="bi bi-{{ $icon }}" aria-hidden="true"></i> {{ $label }}
                </a>
            @endforeach
        </nav>
    @endif
    <div class="sidebar-signature"><i class="bi bi-layers" aria-hidden="true"></i><span>Creative Growth Studio</span></div>
</aside>
<button class="sidebar-backdrop" type="button" aria-label="Tutup navigasi" hidden></button>
