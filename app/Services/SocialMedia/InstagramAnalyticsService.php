<?php

namespace App\Services\SocialMedia;

use App\Models\SocialMediaAccount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class InstagramAnalyticsService
{
    public function engagement(?int $likes, ?int $comments, ?int $followers): ?float
    {
        return $followers > 0 && $likes !== null && $comments !== null
            ? (($likes + $comments) / $followers) * 100
            : null;
    }

    public function summarize(SocialMediaAccount $account, Collection $posts, CarbonInterface $start, CarbonInterface $end, string $source): array
    {
        $top = collect(['likes', 'comments', 'engagement_rate'])->mapWithKeys(fn ($metric) => [
            $metric => $posts->whereNotNull($metric)->sortByDesc($metric)->take(5)->values(),
        ]);
        $followers = $account->metrics()->where('source', $source)->where('period_type', 'daily')->whereNotNull('followers')
            ->whereBetween('recorded_date', [$start->toDateString(), $end->toDateString()])->orderBy('recorded_date')->get(['recorded_date', 'followers']);
        $first = $followers->first();
        $last = $followers->last();
        $groups = fn (Collection $group) => ['posts' => $group->count(), 'average_engagement' => $group->avg('engagement_rate')];
        $coverage = collect([...InstagramDataService::METRICS, 'engagement_rate'])->mapWithKeys(fn ($metric) => [
            $metric => $posts->whereNotNull($metric)->count(),
        ]);
        $complete = $coverage->get('engagement_rate');

        return [
            'sample_size' => $posts->count(),
            'average_likes' => $posts->avg('likes'), 'average_comments' => $posts->avg('comments'),
            'engagement_rate' => $posts->avg('engagement_rate'), 'top_posts' => $top,
            'content_distribution' => $posts->countBy('content_type'),
            'performance_by_type' => $posts->groupBy('content_type')->map($groups),
            'performance_by_day' => $posts->groupBy(fn ($post) => CarbonImmutable::parse($post['published_at'])->setTimezone('Asia/Jakarta')->format('l'))->map($groups),
            'posts_per_week' => $posts->count() * 7 / max(1, $start->diffInDays($end)),
            'frequent_hashtags' => $posts->flatMap(fn ($post) => $post['hashtags'] ?? [])->countBy()->sortDesc()->take(10),
            'followers_history' => $followers,
            'followers_growth' => $followers->count() < 2 ? null : $last->followers - $first->followers,
            'metric_coverage' => $coverage, 'complete_posts' => $complete, 'incomplete_posts' => $posts->count() - $complete,
            'limitations' => [
                'Engagement adalah estimasi terhadap followers saat pengambilan data, berdasarkan postingan dengan likes dan komentar tersedia.',
                'Frekuensi dihitung dari sampel dalam periode. Batas postingan dan ketersediaan provider dapat mengurangi cakupan.',
                'Hari publikasi menggunakan waktu Asia/Jakarta. Pertumbuhan followers memerlukan minimal dua snapshot harian dari sumber yang sama.',
                'Metrik yang tidak tersedia bernilai null. Data tidak mendukung kesimpulan demografi, retention, konversi, atau CTR.',
            ],
        ];
    }
}
