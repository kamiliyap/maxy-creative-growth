<?php

namespace App\Services\SocialMedia;

use App\Models\AiAnalysisReport;
use App\Models\SocialMediaAccount;
use App\Models\SocialMediaSyncLog;
use App\Services\SocialMedia\Providers\ApifyInstagramProvider;
use App\Services\SocialMedia\Providers\MetaInstagramProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class InstagramDataService
{
    public const METRICS = ['likes', 'comments', 'views', 'reach', 'shares', 'saves'];

    public function __construct(private ApifyInstagramProvider $apify, private MetaInstagramProvider $meta, private InstagramAnalyticsService $analytics) {}

    public function configurationError(string $source): ?string
    {
        return match ($source) {
            'apify' => config('services.apify.token') && config('services.apify.actor') ? null : 'Provider Apify belum dikonfigurasi.',
            'meta' => config('services.meta_instagram.token') && config('services.meta_instagram.version') ? null : 'Provider Meta Instagram belum dikonfigurasi.',
            default => 'Provider Instagram tidak dikenali.',
        };
    }

    public function sync(AiAnalysisReport $report): void
    {
        $source = $report->input_summary['source'];
        $limit = $report->input_summary['limit'];
        $username = $report->account->username;
        $log = SocialMediaSyncLog::create([
            'account_id' => $report->account_id, 'provider' => $source, 'operation' => 'instagram_analysis',
            'status' => 'processing', 'started_at' => now(),
        ]);

        $profileSaved = false;
        try {
            $since = $report->period_start->toImmutable();
            if ($source === 'apify') {
                $profile = $this->persistProfile($report, $source, $this->apify->fetchProfile($username));
                $profileSaved = true;
                $rawPosts = $this->apify->fetchPosts($username, $profile['external_account_id'], $since, $limit);
            } elseif ($source === 'meta') {
                $data = $this->meta->fetch($username, $since, $limit);
                $profile = $this->persistProfile($report, $source, $data['profile']);
                $profileSaved = true;
                $rawPosts = $data['posts'];
            } else {
                throw new InstagramProviderException('Provider Instagram tidak dikenali.');
            }

            $recorded = now()->utc();
            $followers = $profile['followers'];
            $posts = collect($rawPosts)->map(fn ($post) => $this->normalize($post))->filter();
            $total = count($rawPosts);
            $invalid = $total - $posts->count();
            $posts = $posts->filter(fn ($post) => $post['published_at']->betweenIncluded($report->period_start, $report->period_end))
                ->sortByDesc('published_at')->unique('platform_post_id')->take($limit);
            if ($posts->isEmpty()) {
                throw new InstagramProviderException('Tidak ada postingan Instagram yang dapat dianalisis dalam periode ini.');
            }

            DB::transaction(function () use ($report, $source, $posts, $followers, $recorded, $log, $total, $invalid) {
                $account = SocialMediaAccount::lockForUpdate()->findOrFail($report->account_id);

                $sample = $posts->map(function ($entry) use ($account, $source, $recorded, $followers) {
                    $metrics = Arr::only($entry, self::METRICS);
                    $metrics['engagement_rate'] = $this->analytics->engagement($metrics['likes'], $metrics['comments'], $followers);
                    $post = $account->posts()->updateOrCreate(['platform_post_id' => $entry['platform_post_id']], Arr::except($entry, self::METRICS));
                    $post->metrics()->updateOrCreate(['recorded_at' => $recorded, 'source' => $source], $metrics);

                    return $post->only(['id', 'post_url', 'caption', 'hashtags', 'content_type', 'published_at']) + $metrics;
                })->values();
                $stats = $this->analytics->summarize($account, $sample, $report->period_start, $report->period_end, $source);
                $report->update([
                    'stage' => 'ai_queued', 'total_posts_analyzed' => $sample->count(),
                    'input_summary' => array_replace($report->input_summary, [
                        'sync' => ['profile' => 'completed', 'posts' => 'completed'],
                        'statistics' => $stats, 'posts' => $sample->all(),
                    ]),
                ]);
                $log->update([
                    'status' => 'completed', 'total_records' => $total, 'success_records' => $sample->count(),
                    'failed_records' => $invalid, 'finished_at' => now(),
                ]);
            }, 3);
        } catch (\Throwable $exception) {
            $report->update(['input_summary' => array_replace($report->input_summary, [
                'sync' => ['profile' => $profileSaved ? 'completed' : 'failed', 'posts' => $profileSaved ? 'failed' : 'not_started'],
            ])]);
            $log->update([
                'status' => 'failed', 'finished_at' => now(),
                'total_records' => $total ?? 0, 'failed_records' => $invalid ?? 0,
                'error_message' => $exception instanceof InstagramProviderException ? $exception->getMessage() : 'Sinkronisasi Instagram gagal.',
            ]);
            throw $exception;
        }
    }

    private function persistProfile(AiAnalysisReport $report, string $source, array $profile): array
    {
        $id = $this->text($profile['external_account_id'] ?? null, 255);
        if ($id === null) {
            throw new InstagramProviderException('ID profil Instagram tidak tersedia.');
        }

        $recorded = now()->utc();
        $followers = $this->count($profile['followers'] ?? null);
        $following = $this->count($profile['following'] ?? null);
        $mediaCount = $this->count($profile['media_count'] ?? null);

        return DB::transaction(function () use ($report, $source, $profile, $id, $recorded, $followers, $following, $mediaCount) {
            $account = SocialMediaAccount::lockForUpdate()->findOrFail($report->account_id);
            $account->update([
                'external_account_id' => $id,
                'account_name' => $this->text($profile['account_name'] ?? null, 150),
                'biography' => $this->text($profile['biography'] ?? null, 5000),
                'category' => $this->text($profile['category'] ?? null, 255),
                'verified' => is_bool($profile['verified'] ?? null) ? $profile['verified'] : null,
                'profile_picture_url' => $this->url($profile['profile_picture_url'] ?? null),
                'data_source' => $source, 'synced_at' => $recorded, 'media_count' => $mediaCount,
            ]);
            $account->metrics()->updateOrCreate([
                'source' => $source, 'recorded_date' => $recorded->toDateString(), 'period_type' => 'daily',
            ], ['followers' => $followers, 'following' => $following]);

            $summary = $account->only(['username', 'account_name', 'biography', 'external_account_id', 'profile_url', 'profile_picture_url', 'category', 'verified', 'synced_at'])
                + ['followers' => $followers, 'following' => $following, 'media_count' => $mediaCount];
            $report->update(['input_summary' => array_replace($report->input_summary, [
                'profile' => $summary, 'sync' => ['profile' => 'completed', 'posts' => 'processing'],
                'period' => ['start' => $report->period_start->toIso8601String(), 'end' => $report->period_end->toIso8601String()],
            ])]);

            return $summary;
        }, 3);
    }

    private function normalize(array $post): ?array
    {
        $id = $post['platform_post_id'] ?? null;
        $timestamp = $post['published_at'] ?? null;
        if ((! is_string($id) && ! is_int($id)) || trim((string) $id) === '' || strlen((string) $id) > 255
            || ! is_string($timestamp) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T/', $timestamp)) {
            return null;
        }

        try {
            $published = CarbonImmutable::parse($timestamp)->utc();
        } catch (\Exception) {
            return null;
        }

        $caption = is_string($post['caption'] ?? null) ? mb_substr($post['caption'], 0, 5000) : null;
        preg_match_all('/#([\p{L}\p{M}\p{N}_]+)/u', $caption ?? '', $hashtags);
        $type = $post['content_type'] ?? null;

        return [
            'platform_post_id' => (string) $id, 'shortcode' => $this->text($post['shortcode'] ?? null, 255),
            'post_url' => $this->url($post['post_url'] ?? null), 'caption' => $caption,
            'hashtags' => $caption === null ? null : array_values(array_unique(array_map('mb_strtolower', $hashtags[1] ?? []))),
            'content_type' => in_array($type, ['Image', 'Video', 'Carousel', 'Reel'], true) ? $type : 'Unknown',
            'thumbnail_url' => $this->url($post['thumbnail_url'] ?? null), 'published_at' => $published,
        ] + collect(self::METRICS)->mapWithKeys(fn ($key) => [$key => $this->count($post[$key] ?? null)])->all();
    }

    private function text(mixed $value, int $limit): ?string
    {
        return (is_string($value) || is_int($value)) && trim((string) $value) !== ''
            ? mb_substr((string) $value, 0, $limit)
            : null;
    }

    private function count(mixed $value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $count = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $count === false ? null : $count;
    }

    private function url(mixed $value): ?string
    {
        return is_string($value) && str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }
}
