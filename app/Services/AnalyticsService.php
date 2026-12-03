<?php

namespace App\Services;

use App\Models\ImportLog;
use App\Models\SocialMediaAccount;
use App\Models\SocialMediaMetric;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AnalyticsService
{
    private const SNAPSHOTS = ['followers', 'following', 'total_likes', 'total_videos'];

    private const CHANGES = ['followers_change', 'likes_change', 'videos_change'];

    public function accounts(array $filters): LengthAwarePaginator
    {
        return $this->accountQuery($filters)->orderBy('id')->paginate($filters['per_page'] ?? 25);
    }

    public function account(array $filters): SocialMediaAccount
    {
        $query = $this->accountQuery($filters);
        if (array_intersect_key($filters, array_flip(['account_id', 'platform', 'username'])) === []) {
            $query->where(['platform' => 'TikTok', 'username' => 'maxy.academy']);
        }

        $accounts = $query->orderBy('id')->limit(2)->get();
        abort_if($accounts->isEmpty(), 404);
        abort_if($accounts->count() > 1, 422, 'Filter akun cocok dengan beberapa akun. Gunakan account_id.');

        return $accounts->first();
    }

    public function metrics(array $filters, ?string $period = null, ?bool $anomaly = null): LengthAwarePaginator
    {
        $account = $this->account($filters);
        $filters['period_type'] = $period ?? ($filters['period_type'] ?? null);
        if ($anomaly !== null) {
            $filters['is_anomaly'] = $anomaly;
        }

        return $this->metricQuery($account, $filters)
            ->orderBy('recorded_date')->orderBy('period_type')->orderBy('source')->orderBy('id')
            ->paginate($filters['per_page'] ?? 25);
    }

    public function summary(array $filters): array
    {
        $account = $this->account($filters);
        $rows = $this->timeline($account, $filters)
            ->groupBy(fn (SocialMediaMetric $row) => $row->recorded_date->toDateString().'|'.$row->period_type)
            ->map(fn (Collection $group) => $group->first());
        $recent = $rows->sortBy([
            [fn (SocialMediaMetric $a, SocialMediaMetric $b) => $b->recorded_date <=> $a->recorded_date],
            [fn (SocialMediaMetric $a, SocialMediaMetric $b) => ($a->period_type !== 'daily') <=> ($b->period_type !== 'daily')],
        ]);
        $snapshots = [];
        foreach ([...self::SNAPSHOTS, ...self::CHANGES] as $field) {
            $available = $recent->filter(fn (SocialMediaMetric $row) => $row->$field !== null);
            if (in_array($field, ['total_videos', 'videos_change'], true)) {
                $available = $available->reject(fn (SocialMediaMetric $row) => $row->is_anomaly
                    && ! ($field === 'total_videos' && $this->isProvisionalVideo($row)));
            }
            $snapshots[$field] = $this->snapshot($available->first(), $field);
        }

        return [
            'account' => $account,
            ...$snapshots,
            'daily_count' => $rows->where('period_type', 'daily')->count(),
            'monthly_count' => $rows->where('period_type', 'monthly')->count(),
            'anomaly_count' => $rows->where('is_anomaly', true)->count(),
        ];
    }

    public function growth(array $filters): array
    {
        $account = $this->account($filters);
        $filters['period_type'] ??= 'daily';
        $rows = $this->timeline($account, $filters);
        $source = $this->preferredSource($rows, $filters);

        return ['account' => $account, ...$this->growthFor($rows, $filters, $source)];
    }

    public function comparison(array $filters): array
    {
        $account = $this->account($filters);
        $filters['period_type'] ??= 'daily';
        $first = $this->periodFilters($filters, 'first');
        $second = $this->periodFilters($filters, 'second');
        $firstRows = $this->timeline($account, $first);
        $secondRows = $this->timeline($account, $second);
        $source = $this->preferredSource($firstRows->concat($secondRows), $filters);

        return [
            'account' => $account,
            'first_period' => $this->growthFor($firstRows, $first, $source),
            'second_period' => $this->growthFor($secondRows, $second, $source),
        ];
    }

    public function logs(array $filters): LengthAwarePaginator
    {
        $query = ImportLog::query()->select([
            'id', 'file_name', 'sheet_name', 'source', 'total_rows', 'success_rows',
            'failed_rows', 'duplicate_rows', 'status', 'imported_at', 'created_at',
        ]);
        if (isset($filters['source'])) {
            $query->where('source', $filters['source']);
        }
        $this->dateBounds($query, 'created_at', $filters);

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 25);
    }

    private function accountQuery(array $filters): Builder
    {
        $criteria = array_intersect_key($filters, array_flip(['platform', 'username']));
        $query = SocialMediaAccount::query()->where($criteria);
        if (isset($filters['account_id'])) {
            $query->whereKey($filters['account_id']);
        }

        return $query;
    }

    private function metricQuery(SocialMediaAccount $account, array $filters): Builder
    {
        $query = SocialMediaMetric::query()->where('account_id', $account->getKey());
        foreach (['source', 'period_type'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['is_anomaly'])) {
            $query->where('is_anomaly', filter_var($filters['is_anomaly'], FILTER_VALIDATE_BOOLEAN));
        }
        $this->dateBounds($query, 'recorded_date', $filters);

        return $query;
    }

    private function dateBounds(Builder $query, string $column, array $filters): void
    {
        if (isset($filters['start_date'])) {
            $query->whereDate($column, '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->whereDate($column, '<=', $filters['end_date']);
        }
    }

    private function timeline(SocialMediaAccount $account, array $filters): Collection
    {
        return $this->metricQuery($account, $filters)
            ->orderBy('recorded_date')->orderByRaw('CASE WHEN source = ? THEN 0 ELSE 1 END', ['Social Blade'])
            ->orderBy('source')->orderBy('id')->get();
    }

    private function preferredSource(Collection $rows, array $filters): ?string
    {
        if (isset($filters['source'])) {
            return $rows->first()?->source ?? $filters['source'];
        }

        $sources = $rows->pluck('source')->unique()->sort(SORT_STRING);

        return $sources->containsStrict('Social Blade') ? 'Social Blade' : $sources->first();
    }

    private function periodFilters(array $filters, string $prefix): array
    {
        return ['start_date' => $filters[$prefix.'_start_date'], 'end_date' => $filters[$prefix.'_end_date']] + $filters;
    }

    private function growthFor(Collection $rows, array $filters, ?string $source): array
    {
        $rows = $rows->whereStrict('source', $source)
            ->unique(fn (SocialMediaMetric $row) => $row->recorded_date->toDateString());
        $first = $rows->first();
        $last = $rows->last();
        $growth = [];
        foreach (['followers', 'total_likes', 'total_videos'] as $field) {
            $start = $this->snapshot($first, $field);
            $end = $this->snapshot($last, $field);
            $blocked = $field === 'total_videos'
                && (($start['is_anomaly'] ?? false) || ($end['is_anomaly'] ?? false));
            $delta = null;
            $percent = null;
            if ($rows->count() >= 2 && ! $blocked && $start['value'] !== null && $end['value'] !== null) {
                $initial = BigDecimal::of($start['value']);
                $change = BigDecimal::of($end['value'])->minus($initial);
                $delta = (string) $change;
                if (! $initial->isZero()) {
                    $percent = (float) (string) $change->multipliedBy(100)->dividedBy($initial, 4, RoundingMode::HalfUp);
                }
            }

            $growth[$field] = [
                'start' => $start,
                'end' => $end,
                'change' => $delta,
                'growth_percentage' => $percent,
                'direction' => $delta === null ? null : match ($change->getSign()) {
                    -1 => 'negative',
                    1 => 'positive',
                    default => 'unchanged',
                },
                'reason' => $blocked ? 'video_snapshot_anomaly' : null,
            ];
        }

        return [
            'period_type' => $filters['period_type'],
            'source' => $source,
            'start_date' => $filters['start_date'] ?? null,
            'end_date' => $filters['end_date'] ?? null,
            'snapshot_count' => $rows->count(),
            'metrics' => $growth,
        ];
    }

    private function snapshot(?SocialMediaMetric $row, string $field): array
    {
        $notes = $row?->notes;
        $provisional = $field === 'total_videos' && $this->isProvisionalVideo($row);
        if ($provisional) {
            $notes = trim($notes."\nSnapshot sementara 539 video dari header profil TikTok. Seri harian Social Blade mencatat 0.");
        }

        return [
            'value' => $row?->$field,
            'recorded_date' => $row?->recorded_date->toDateString(),
            'period_type' => $row?->period_type,
            'source' => $row?->source,
            'is_anomaly' => $row === null ? null : ($row->is_anomaly || $provisional),
            'notes' => $notes,
        ];
    }

    private function isProvisionalVideo(?SocialMediaMetric $row): bool
    {
        return $row?->total_videos === '539'
            && $row->source === 'Social Blade'
            && $row->recorded_date->toDateString() === '2026-11-20';
    }
}
