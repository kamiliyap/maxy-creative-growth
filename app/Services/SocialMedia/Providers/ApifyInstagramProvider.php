<?php

namespace App\Services\SocialMedia\Providers;

use App\Services\SocialMedia\InstagramProviderException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

class ApifyInstagramProvider extends InstagramProvider
{
    public function fetch(string $username, CarbonImmutable $since, int $limit): array
    {
        $profile = $this->fetchProfile($username);
        $posts = $this->fetchPosts($username, (string) $profile['external_account_id'], $since, $limit);

        return compact('profile', 'posts');
    }

    public function fetchProfile(string $username): array
    {
        $row = $this->dataset($username, 'profile', ['resultsType' => 'details', 'resultsLimit' => 1])[0] ?? [];
        if (strtolower((string) ($row['username'] ?? '')) !== $username || empty($row['id']) || ($row['private'] ?? null) !== false) {
            throw new InstagramProviderException('Profil publik Instagram tidak dapat dikonfirmasi.');
        }

        return [
            'external_account_id' => $row['id'],
            'account_name' => $row['fullName'] ?? null,
            'biography' => $row['biography'] ?? null,
            'profile_picture_url' => $row['profilePicUrl'] ?? null,
            'followers' => $row['followersCount'] ?? null,
            'following' => $row['followsCount'] ?? null,
            'media_count' => $row['postsCount'] ?? null,
            'category' => $row['businessCategoryName'] ?? null,
            'verified' => $row['verified'] ?? null,
        ];
    }

    public function fetchPosts(string $username, string $profileId, CarbonImmutable $since, int $limit): array
    {
        $rows = $this->dataset($username, 'posts', [
            'resultsType' => 'posts', 'resultsLimit' => $limit, 'onlyPostsNewerThan' => $since->utc()->toIso8601String(),
        ]);

        return collect($rows)->filter(fn ($post) => strtolower((string) ($post['ownerUsername'] ?? '')) === $username || (isset($post['ownerId']) && (string) $post['ownerId'] === $profileId))
            ->map(fn ($post) => [
                'platform_post_id' => $post['id'] ?? null,
                'shortcode' => $post['shortCode'] ?? null,
                'post_url' => $post['url'] ?? null,
                'caption' => $post['caption'] ?? null,
                'content_type' => match (true) {
                    ($post['productType'] ?? '') === 'clips' => 'Reel',
                    ($post['type'] ?? '') === 'Sidecar' => 'Carousel',
                    default => $post['type'] ?? null,
                },
                'thumbnail_url' => $post['displayUrl'] ?? null,
                'published_at' => $post['timestamp'] ?? null,
                'likes' => $post['likesCount'] ?? null,
                'comments' => $post['commentsCount'] ?? null,
                'views' => $post['igPlayCount'] ?? $post['videoPlayCount'] ?? $post['videoViewCount'] ?? null,
            ])->values()->all();
    }

    private function dataset(string $username, string $requestType, array $options): array
    {
        $token = config('services.apify.token');
        $actor = str_replace('/', '~', (string) config('services.apify.actor'));
        if (! $token || ! preg_match('/\A[a-zA-Z0-9_~.-]+\z/', $actor)) {
            throw new InstagramProviderException('Provider Apify belum dikonfigurasi.');
        }
        if (! preg_match('/\A[a-z0-9_.]{1,30}\z/', $username)) {
            throw new InstagramProviderException('Username Instagram tidak valid.');
        }

        $payload = ['directUrls' => ["https://www.instagram.com/{$username}/"]] + $options;
        $url = 'https://api.apify.com/v2/acts/'.$actor.'/run-sync-get-dataset-items?timeout=50';
        $started = hrtime(true);
        $context = [
            'request_type' => $requestType, 'payload' => $payload, 'http_status' => null,
            'error_type' => null, 'error_message' => null, 'actor_run_id' => null,
            'timeout' => false, 'items_received' => null,
        ];

        try {
            $response = $this->client($token, 60)->post($url, $payload);
        } catch (ConnectionException $exception) {
            $timedOut = preg_match('/cURL error 28\b|timed?\s*out|\btimeout\b/i', $exception->getMessage()) === 1;
            $message = $timedOut ? 'Waktu tunggu request Apify habis.' : 'Koneksi ke Apify gagal.';
            Log::warning('Apify Instagram request failed.', array_replace($context, [
                'category' => $timedOut ? 'timeout' : 'connection', 'error_message' => $message,
                'timeout' => $timedOut, 'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            ]));
            throw new InstagramProviderException($message);
        }

        $body = $response->json();
        $isList = is_array($body) && array_is_list($body) && str_starts_with(ltrim($response->body()), '[');
        $error = $isList
            ? collect($body)->first(fn ($item) => is_array($item) && isset($item['error']))
            : data_get($body, 'error');
        $type = $this->publicIdentifier(data_get($error, 'type') ?? data_get($error, 'error'), '/\A[a-z][a-z0-9_-]{0,79}\z/i');
        $runId = $response->header('x-apify-actor-run-id') ?: $response->header('x-apify-run-id');
        $runId = $runId ?: (data_get($error, 'runId') ?? data_get($error, 'details.runId') ?? data_get($body, 'data.id'));
        $context = array_replace($context, [
            'http_status' => $response->status(), 'error_type' => $type,
            'error_message' => $this->safeErrorMessage(data_get($error, 'message') ?? data_get($error, 'errorDescription')),
            'actor_run_id' => $this->publicIdentifier($runId, '/\A[a-z0-9]{10,40}\z/i'),
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'items_received' => $isList ? count($body) : null,
        ]);
        $failure = match (true) {
            $response->status() === 402,
            in_array($type, ['quota-exceeded', 'apify-plan-required-to-use-paid-actor'], true) => ['quota', 'Paket atau kuota Apify tidak mencukupi.'],
            in_array($response->status(), [401, 403], true) => ['authentication', 'Autentikasi atau izin akses Apify ditolak.'],
            $response->status() === 429 => ['rate_limit', 'Kuota provider Instagram tercapai.'],
            in_array($response->status(), [408, 504], true), $type === 'actor-run-timeout-exceeded' => ['timeout', 'Waktu tunggu request Apify habis.'],
            $type === 'actor-run-failed' => ['actor_failed', 'Actor Apify gagal menyelesaikan run.'],
            in_array($response->status(), [400, 422], true) => ['invalid_input', 'Apify menolak input Instagram.'],
            ! $response->successful() => ['http_error', 'Apify menolak permintaan Instagram.'],
            ! $isList || collect($body)->contains(fn ($item) => ! is_array($item) || array_is_list($item)) => ['invalid_response', 'Format dataset Apify tidak valid.'],
            $error !== null => ['dataset_error', 'Dataset Apify memuat kesalahan pengambilan data Instagram.'],
            default => null,
        };

        if ($failure) {
            [$category, $message] = $failure;
            Log::warning('Apify Instagram request failed.', array_replace($context, [
                'category' => $category, 'timeout' => $category === 'timeout',
                'error_message' => $context['error_message'] ?? $message,
            ]));
            throw new InstagramProviderException($message);
        }

        Log::info('Apify Instagram request completed.', $context);

        return $body;
    }

    private function publicIdentifier(mixed $value, string $pattern): ?string
    {
        return is_string($value) && preg_match($pattern, $value) && $this->safeErrorMessage($value) === $value
            ? $value
            : null;
    }

    private function safeErrorMessage(mixed $message): ?string
    {
        if (! is_string($message)) {
            return null;
        }

        $secrets = array_filter([
            config('services.apify.token'), config('services.gemini.key'),
            config('services.openai.key'), config('services.meta_instagram.token'),
        ], fn ($secret) => is_string($secret) && $secret !== '');
        foreach ($secrets as $secret) {
            $message = str_ireplace([$secret, rawurlencode($secret)], '[redacted]', $message);
        }
        $message = preg_replace('~https?://\S+|\bBearer\s+[^\s,;]+|\b(?:apify_api_|AIza)[a-z0-9_-]+|\b(?:authorization|token|api[_ -]?key|secret|password)\s*[:=]\s*[^\s,;]+~i', '[redacted]', $message);

        return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message)), 0, 300);
    }
}
