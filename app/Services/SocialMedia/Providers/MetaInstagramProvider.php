<?php

namespace App\Services\SocialMedia\Providers;

use App\Services\SocialMedia\InstagramProviderException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MetaInstagramProvider extends InstagramProvider
{
    public function fetch(string $username, CarbonImmutable $since, int $limit): array
    {
        $token = config('services.meta_instagram.token');
        $version = config('services.meta_instagram.version');
        if (! $token || ! preg_match('/\Av\d+\.\d+\z/', (string) $version)) {
            throw new InstagramProviderException('Provider Meta Instagram belum dikonfigurasi.');
        }

        $client = $this->client($token, 8)->retry(2, 250, fn (\Exception $error) => $error instanceof ConnectionException
            || ($error instanceof RequestException && $error->response->serverError()), throw: false);
        $base = "https://graph.instagram.com/{$version}";
        $row = $this->read(fn () => $client->get($base.'/me', [
            'fields' => 'id,username,name,biography,profile_picture_url,followers_count,follows_count,media_count',
        ]));
        if (strtolower((string) ($row['username'] ?? '')) !== $username || ! preg_match('/\A\d+\z/', (string) ($row['id'] ?? ''))) {
            throw new InstagramProviderException('Username harus cocok dengan akun profesional yang mengotorisasi token Meta.');
        }

        $fields = 'id,caption,media_type,media_product_type,media_url,thumbnail_url,permalink,shortcode,timestamp,like_count,comments_count';
        $rows = [];
        $after = null;
        for ($page = 0; $page < 5 && count($rows) < $limit; $page++) {
            $response = $this->read(fn () => $client->get($base.'/'.$row['id'].'/media', array_filter([
                'fields' => $fields, 'limit' => $limit - count($rows), 'after' => $after,
            ])));
            if (! is_array($response['data'] ?? null)) {
                throw new InstagramProviderException('Daftar postingan Meta tidak valid.');
            }
            array_push($rows, ...$response['data']);
            $after = isset($response['paging']['next']) ? data_get($response, 'paging.cursors.after') : null;
            if (! $after) {
                break;
            }
        }

        $profile = [
            'external_account_id' => $row['id'], 'account_name' => $row['name'] ?? null,
            'biography' => $row['biography'] ?? null, 'profile_picture_url' => $row['profile_picture_url'] ?? null,
            'followers' => $row['followers_count'] ?? null, 'following' => $row['follows_count'] ?? null,
            'media_count' => $row['media_count'] ?? null,
        ];
        $posts = [];
        foreach (array_slice($rows, 0, $limit) as $post) {
            $type = match (true) {
                ($post['media_product_type'] ?? '') === 'REELS' => 'Reel',
                ($post['media_type'] ?? '') === 'CAROUSEL_ALBUM' => 'Carousel',
                default => ucfirst(strtolower($post['media_type'] ?? '')),
            };
            $posts[] = [
                'platform_post_id' => $post['id'] ?? null, 'shortcode' => $post['shortcode'] ?? null,
                'post_url' => $post['permalink'] ?? null, 'caption' => $post['caption'] ?? null, 'content_type' => $type,
                'thumbnail_url' => $post['thumbnail_url'] ?? ($type === 'Image' ? ($post['media_url'] ?? null) : null),
                'published_at' => $post['timestamp'] ?? null, 'likes' => $post['like_count'] ?? null,
                'comments' => $post['comments_count'] ?? null,
            ];
        }

        if (config('services.meta_instagram.insights')) {
            $posts = $this->withInsights($posts, $base, $token, $since);
        }

        return compact('profile', 'posts');
    }

    private function withInsights(array $posts, string $base, string $token, CarbonImmutable $since): array
    {
        $ids = [];
        foreach ($posts as $index => $post) {
            if (! preg_match('/\A\d+\z/', (string) $post['platform_post_id']) || empty($post['published_at'])) {
                continue;
            }

            try {
                if (CarbonImmutable::parse($post['published_at'])->lt($since)) {
                    continue;
                }
            } catch (\Exception) {
                continue;
            }

            $ids[$index] = $post['platform_post_id'];
        }

        foreach (array_chunk($ids, 10, true) as $batch) {
            $responses = Http::pool(function (Pool $pool) use ($batch, $base, $token): array {
                $requests = [];
                foreach ($batch as $index => $id) {
                    $requests[] = $pool->as((string) $index)->withToken($token)->acceptJson()
                        ->connectTimeout(4)->timeout(6)->withoutRedirecting()
                        ->get("{$base}/{$id}/insights", ['metric' => 'views,reach,shares,saved']);
                }

                return $requests;
            });

            $quotaReached = false;
            foreach ($responses as $index => $response) {
                if (! $response instanceof Response) {
                    continue;
                }

                $quotaReached = $quotaReached || $response->status() === 429;
                if (! $response->successful()) {
                    continue;
                }

                $metrics = collect($response->json('data', []))->keyBy('name');
                foreach (['views' => 'views', 'reach' => 'reach', 'shares' => 'shares', 'saves' => 'saved'] as $column => $metric) {
                    $posts[$index][$column] = data_get($metrics->get($metric), 'values.0.value') ?? data_get($metrics->get($metric), 'total_value.value');
                }
            }
            if ($quotaReached) {
                break;
            }
        }

        return $posts;
    }
}
