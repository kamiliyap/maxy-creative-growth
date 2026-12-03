@php
    $summary = $report->input_summary;
    $profile = $summary['profile'] ?? null;
    $statistics = $summary['statistics'] ?? [];
    $format = fn ($value, $decimals = 0) => $value === null ? '—' : number_format($value, $decimals, ',', '.');
@endphp
@if ($showAi && $report->status === 'failed')
    <div class="alert alert-danger" role="alert">{{ $report->error_message }}</div>
@elseif ($showAi && in_array($report->status, ['pending', 'processing'], true))
    <div class="alert alert-info" role="status" data-instagram-watch="{{ route('instagram.api.analysis', $report->id) }}">
        {{ $report->status === 'pending' ? 'Menunggu antrean.' : 'Analisis sedang diproses.' }}
    </div>
@endif
@if ($profile)
    <section class="card p-4 mb-4">
        <div class="d-flex gap-3 align-items-center">
            @if ($profile['profile_picture_url'])
                <img class="rounded-circle" width="64" height="64" src="{{ $profile['profile_picture_url'] }}" alt="" referrerpolicy="no-referrer">
            @endif
            <div>
                <h2 class="h4 mb-1">{{ $profile['account_name'] ?? '@'.$profile['username'] }}</h2>
                <a href="{{ $profile['profile_url'] }}" target="_blank" rel="noopener noreferrer">{{ '@'.$profile['username'] }}</a>
                @if ($profile['category']) <span class="text-secondary ms-2">{{ $profile['category'] }}</span> @endif
                @if ($profile['verified']) <span class="text-secondary ms-2">Terverifikasi</span> @endif
            </div>
        </div>
        @if ($profile['biography']) <p class="mt-3 mb-1">{{ $profile['biography'] }}</p> @endif
        <p class="text-secondary small mb-0 mt-2">
            {{ ucfirst($summary['source']) }} · {{ $report->period_start->copy()->timezone('Asia/Jakarta')->format('d/m/Y') }}–{{ $report->period_end->copy()->timezone('Asia/Jakarta')->format('d/m/Y') }}
            · {{ $report->total_posts_analyzed }} postingan dalam sampel
        </p>
    </section>
@endif
@if ($statistics)
    <div class="row g-3 mb-4">
        @foreach ([
            ['Followers', $profile['followers'], 0, ''],
            ['Following', $profile['following'], 0, ''],
            ['Total postingan', $profile['media_count'], 0, ''],
            ['Rata-rata likes', $statistics['average_likes'], 1, ''],
            ['Rata-rata komentar', $statistics['average_comments'], 1, ''],
            ['Engagement rate', $statistics['engagement_rate'], 2, '%'],
        ] as [$label, $value, $decimals, $suffix])
            <div class="col-6 col-md-4 col-xl-2">
                <div class="card h-100 border-start border-4 p-3 instagram-stat">
                    <span class="small text-secondary">{{ $label }}</span>
                    <strong class="h4 mb-0">{{ $format($value, $decimals) }}{{ $value === null ? '' : $suffix }}</strong>
                </div>
            </div>
        @endforeach
    </div>
    @if ($summary['posts'])
        <div class="row g-3 mb-4">
            <section class="col-lg-7">
                <div class="card p-3 h-100">
                    <h2 class="h5">Performa postingan</h2>
                    <div class="instagram-chart"><canvas id="ig-performance" role="img" aria-label="Grafik likes dan komentar per postingan"></canvas></div>
                </div>
            </section>
            <section class="col-lg-5">
                <div class="card p-3 h-100">
                    <h2 class="h5">Distribusi jenis konten</h2>
                    <div class="instagram-chart"><canvas id="ig-distribution" role="img" aria-label="Grafik distribusi jenis konten"></canvas></div>
                </div>
            </section>
        </div>
        <script type="application/json" id="ig-chart-data">{!! \Illuminate\Support\Js::encode([
            'posts' => array_map(fn ($post) => \Illuminate\Support\Arr::only($post, ['published_at', 'likes', 'comments']), array_reverse($summary['posts'])),
            'distribution' => $statistics['content_distribution'],
        ]) !!}</script>
        <section class="card p-3 mb-4">
            <h2 class="h5">Top Performing Content</h2>
            @foreach (['engagement_rate' => 'Engagement', 'likes' => 'Likes', 'comments' => 'Komentar'] as $metric => $label)
                <details class="mb-2" @if ($loop->first) open @endif>
                    <summary class="fw-semibold">{{ $label }}</summary>
                    @if ($statistics['top_posts'][$metric])
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Konten</th><th>Jenis</th><th>Likes</th><th>Komentar</th><th>Engagement</th></tr></thead>
                                <tbody>
                                @foreach ($statistics['top_posts'][$metric] as $post)
                                    <tr>
                                        <td>
                                            @if ($post['post_url'])
                                                <a href="{{ $post['post_url'] }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($post['caption'] ?: 'Buka postingan', 95) }}</a>
                                            @else
                                                {{ \Illuminate\Support\Str::limit($post['caption'] ?: '—', 95) }}
                                            @endif
                                        </td>
                                        <td>{{ $post['content_type'] }}</td>
                                        <td>{{ $format($post['likes']) }}</td>
                                        <td>{{ $format($post['comments']) }}</td>
                                        <td>{{ $format($post['engagement_rate'], 2) }}{{ $post['engagement_rate'] === null ? '' : '%' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-secondary mb-0">Metrik ini belum tersedia pada sampel.</p>
                    @endif
                </details>
            @endforeach
        </section>
    @else
        <p class="text-secondary">Provider tidak mengembalikan postingan dalam periode ini.</p>
    @endif
    @if ($summary['posts'])
        <div class="row g-3 mb-4">
            @foreach ([
                'performance_by_type' => 'Engagement menurut jenis konten',
                'performance_by_day' => 'Engagement menurut hari publikasi',
            ] as $key => $heading)
                <section class="col-lg-6">
                    <div class="card p-3 h-100">
                        <h2 class="h5">{{ $heading }}</h2>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Kelompok</th><th>Postingan</th><th>Rata-rata engagement</th></tr></thead>
                                <tbody>
                                @foreach ($statistics[$key] as $group => $performance)
                                    <tr>
                                        <td>{{ $key === 'performance_by_day' ? \Carbon\CarbonImmutable::parse($group)->locale('id')->isoFormat('dddd') : $group }}</td>
                                        <td>{{ $performance['posts'] }}</td>
                                        <td>{{ $format($performance['average_engagement'], 2) }}{{ $performance['average_engagement'] === null ? '' : '%' }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endforeach
        </div>
    @endif
    <section class="card p-3 mb-4">
        <h2 class="h5">Cakupan data</h2>
        <p class="mb-2">{{ $statistics['complete_posts'] }} postingan memenuhi syarat engagement · {{ $statistics['incomplete_posts'] }} tidak lengkap · {{ $format($statistics['posts_per_week'], 1) }} postingan sampel per minggu</p>
        <p class="mb-2">Perubahan followers {{ $format($statistics['followers_growth']) }}</p>
        @if ($statistics['frequent_hashtags'])
            <p class="mb-2">Hashtag teratas
                @foreach ($statistics['frequent_hashtags'] as $tag => $count)
                    <span class="d-inline-block me-2">{{ '#'.$tag }} ({{ $count }})</span>
                @endforeach
            </p>
        @endif
        <ul class="small text-secondary mb-0">
            @foreach ($statistics['limitations'] as $limitation)
                <li>{{ $limitation }}</li>
            @endforeach
        </ul>
    </section>
@endif
@if ($showAi && $report->analysis_result)
    <section>
        <h2 class="h4 mb-3">AI Generated Insights</h2>
        <div class="row g-3">
            @foreach (\App\Services\AI\AiAnalysisService::SECTIONS as $key => $label)
                <div class="{{ in_array($key, ['executive_summary', 'seven_day_content_plan'], true) ? 'col-12' : 'col-lg-6' }}">
                    <article class="card p-3 h-100">
                        <h3 class="h5">{{ $label }}</h3>
                        <ul class="mb-0">
                            @foreach ($report->analysis_result[$key] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </article>
                </div>
            @endforeach
        </div>
    </section>
@endif
