<?php

namespace Tests\Feature;

use App\Jobs\FetchInstagramDataJob;
use App\Jobs\GenerateInstagramAnalysisJob;
use App\Models\AiAnalysisReport;
use App\Models\SocialMediaAccount;
use App\Services\AI\AiAnalysisService;
use App\Services\SocialMedia\InstagramAnalyticsService;
use App\Services\SocialMedia\InstagramDataService;
use App\Services\SocialMedia\InstagramProviderException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InstagramAnalyzerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'services.instagram.provider' => 'apify',
            'services.apify.token' => 'test-apify',
            'services.ai.provider' => 'gemini',
            'services.gemini.key' => 'test-gemini',
        ]);
        DB::purge('sqlite');
        $this->artisan('migrate')->assertExitCode(0);
        $this->freezeTime();
        Http::preventStrayRequests();
        Queue::fake();
    }

    public function test_validation_normalization_and_queue_status(): void
    {
        $this->postJson('/api/instagram/analyze', ['username' => 'https://www.instagram.com.bad.test/maxy.academy/'])
            ->assertUnprocessable()->assertJsonValidationErrors('username', 'meta.errors');
        $this->postJson('/api/instagram/analyze', ['username' => 'https://www.instagram.com/p/abc/'])
            ->assertUnprocessable();
        $id = $this->startAnalysis('https://www.instagram.com/MAXY.Academy/?igsh=token');
        $this->assertDatabaseHas('social_media_accounts', ['platform' => 'instagram', 'username' => 'maxy.academy']);
        $this->getJson("/api/instagram/analyses/{$id}")->assertOk()->assertJsonPath('data.stage', 'queued');
        Queue::assertPushedOn('instagram', FetchInstagramDataJob::class, fn ($job) => $job->analysisId === $id);
        $this->postJson('/api/instagram/analyze', ['username' => '@maxy.academy'])->assertTooManyRequests();
    }

    public function test_apify_and_gemini_pipeline_and_read_endpoints(): void
    {
        $id = $this->startAnalysis();
        $post = [
            'id' => 'post-1', 'ownerUsername' => 'maxy.academy', 'type' => 'Image',
            'timestamp' => now()->subDay()->toIso8601String(), 'caption' => '<script>alert(1)</script> #AI #ai',
            'likesCount' => 0, 'commentsCount' => 5,
        ];
        Http::fake([
            'api.apify.com/*' => Http::sequence()->push([
                ['id' => 'ig-1', 'username' => 'maxy.academy', 'private' => false, 'followersCount' => 100, 'followsCount' => 0],
            ])->push([$post, $post, array_replace($post, ['id' => 'post-2', 'likesCount' => 10, 'commentsCount' => null])]),
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($this->validResult())]]]]],
            ]),
        ]);

        $job = new FetchInstagramDataJob($id);
        $job->handle(app(InstagramDataService::class));
        $job->handle(app(InstagramDataService::class));
        Queue::assertPushed(GenerateInstagramAnalysisJob::class, 1);
        $this->assertDatabaseHas('social_media_accounts', ['external_account_id' => 'ig-1', 'data_source' => 'apify']);
        $this->assertDatabaseCount('social_media_posts', 2);
        $this->assertDatabaseCount('social_media_post_metrics', 2);
        $this->assertDatabaseHas('social_media_post_metrics', ['likes' => 0, 'views' => null, 'engagement_rate' => 5]);
        $this->assertDatabaseHas('social_media_sync_logs', ['status' => 'completed', 'success_records' => 2]);
        $this->getJson("/api/instagram/analyses/{$id}")
            ->assertJsonPath('data.stage', 'ai_queued')->assertJsonPath('data.status', 'processing');

        $generate = new GenerateInstagramAnalysisJob($id);
        $generate->handle(app(AiAnalysisService::class));
        $generate->handle(app(AiAnalysisService::class));
        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => ($request->data()['resultsType'] ?? null) === 'details'
            && $request['directUrls'] === ['https://www.instagram.com/maxy.academy/']
            && $request['resultsLimit'] === 1 && ! isset($request['onlyPostsNewerThan']));
        Http::assertSent(fn ($request) => ($request->data()['resultsType'] ?? null) === 'posts'
            && $request['directUrls'] === ['https://www.instagram.com/maxy.academy/']
            && $request['resultsLimit'] === 10
            && $request['onlyPostsNewerThan'] === AiAnalysisReport::findOrFail($id)->period_start->utc()->toIso8601String());

        $account = SocialMediaAccount::firstOrFail();
        $this->getJson('/api/instagram/accounts')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson("/api/instagram/accounts/{$account->id}")->assertOk()->assertJsonPath('data.latest_snapshot.following', '0');
        $this->getJson("/api/instagram/accounts/{$account->id}/posts?per_page=1")->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("/api/instagram/accounts/{$account->id}/analytics")->assertOk()
            ->assertJsonPath('data.statistics.average_likes', 5)
            ->assertJsonPath('data.statistics.average_comments', 5)
            ->assertJsonPath('data.statistics.engagement_rate', 5)
            ->assertJsonPath('data.statistics.followers_growth', null)
            ->assertJsonPath('data.statistics.incomplete_posts', 1)
            ->assertJsonPath('data.statistics.frequent_hashtags.ai', 2);
        $this->getJson("/api/instagram/accounts/{$account->id}/reports")->assertOk()->assertJsonPath('data.0.status', 'completed');
        $this->getJson("/api/ai-analysis/{$id}")->assertOk()->assertJsonPath('data.analysis_result.seven_day_content_plan.6', 'Hari 7');
        $this->withoutVite()->get("/instagram/analyzer?analysis={$id}")->assertOk()
            ->assertSee('AI Generated Insights')->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $this->get("/instagram/reports/{$id}")->assertOk()->assertSee('Hari 7');
        $this->get('/instagram/analytics')->assertOk()->assertSee('Top Performing Content');
        $this->get('/instagram/reports')->assertOk()->assertSee('Buka laporan');
    }

    public function test_meta_uses_authorized_account_and_insights(): void
    {
        config(['services.instagram.provider' => 'meta', 'services.meta_instagram.token' => 'test-meta', 'services.meta_instagram.insights' => true]);
        $id = $this->startAnalysis();
        Http::fake([
            'graph.instagram.com/*/me?*' => Http::response(['id' => '123', 'username' => 'maxy.academy', 'followers_count' => 0]),
            'graph.instagram.com/*/123/media?*' => Http::response(['data' => [[
                'id' => '456', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS',
                'timestamp' => now()->subDay()->toIso8601String(), 'like_count' => 12, 'comments_count' => 0,
            ]]]),
            'graph.instagram.com/*/456/insights?*' => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 0]]],
                ['name' => 'saved', 'values' => [['value' => 2]]],
            ]]),
        ]);
        (new FetchInstagramDataJob($id))->handle(app(InstagramDataService::class));
        $this->assertDatabaseHas('social_media_posts', ['platform_post_id' => '456', 'content_type' => 'Reel']);
        $this->assertDatabaseHas('social_media_post_metrics', ['reach' => 0, 'saves' => 2, 'shares' => null, 'engagement_rate' => null]);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-meta'));
    }

    public function test_provider_errors_and_missing_credentials(): void
    {
        config(['services.apify.token' => null]);
        $this->postJson('/api/instagram/analyze', ['username' => 'maxy.academy'])->assertServiceUnavailable();
        $this->withoutVite()->get('/instagram/analyzer')->assertOk()->assertSee('Provider Apify belum dikonfigurasi.');
        Http::assertNothingSent();
        config(['services.apify.token' => 'test-apify']);
        $this->get('/instagram/analyzer')->assertOk()
            ->assertSee('>Analyze Account</button>', false)
            ->assertDontSee('disabled>Analyze Account', false);
        $job = new FetchInstagramDataJob($this->startAnalysis());
        Http::fake(['api.apify.com/*' => Http::response(['secret' => 'must not be exposed'], 429)]);

        try {
            $job->handle(app(InstagramDataService::class));
            $this->fail('Expected rate limit error.');
        } catch (InstagramProviderException $exception) {
            $job->failed($exception);
        }

        $this->assertDatabaseHas('ai_analysis_reports', ['status' => 'failed', 'error_message' => 'Kuota provider Instagram tercapai.']);
        $this->assertDatabaseHas('social_media_sync_logs', ['status' => 'failed']);
        Queue::assertNotPushed(GenerateInstagramAnalysisJob::class);
    }

    public function test_invalid_ai_response_is_rejected_and_access_is_local(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/instagram/analyzer')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson('/api/instagram/accounts')->assertForbidden();

        $service = app(AiAnalysisService::class);
        $this->assertSame($this->validResult(), $service->validateResult($this->validResult()));
        $this->expectException(InstagramProviderException::class);
        $service->validateResult(array_replace($this->validResult(), ['recommended_hooks' => ['Satu hook']]));
    }

    public function test_engagement_distinguishes_missing_values_from_zero(): void
    {
        $analytics = app(InstagramAnalyticsService::class);
        $this->assertSame(0.0, $analytics->engagement(0, 0, 100));
        $this->assertSame(10.0, $analytics->engagement(5, 5, 100));
        $this->assertNull($analytics->engagement(null, 0, 100));
        $this->assertNull($analytics->engagement(0, null, 100));
        $this->assertNull($analytics->engagement(0, 0, null));
        $this->assertNull($analytics->engagement(0, 0, 0));
    }

    public function test_database_worker_runs_both_jobs_with_openai(): void
    {
        Queue::swap(Queue::getFacadeRoot()->queue);

        config([
            'queue.default' => 'database', 'queue.connections.database.connection' => 'sqlite',
            'services.ai.provider' => 'openai', 'services.openai.key' => 'test-openai',
        ]);
        Http::fake([
            'api.apify.com/*' => Http::sequence()->push([
                ['id' => 'ig-1', 'username' => 'maxy.academy', 'private' => false, 'followersCount' => 100],
            ])->push([[
                'id' => 'post-1', 'ownerUsername' => 'maxy.academy', 'type' => 'Image',
                'timestamp' => now()->subDay()->toIso8601String(), 'likesCount' => 5, 'commentsCount' => 1,
            ]]),
            'api.openai.com/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => json_encode($this->validResult())]]],
            ]),
        ]);

        $id = $this->startAnalysis();
        $this->assertDatabaseHas('jobs', ['queue' => 'instagram']);
        $options = ['connection' => 'database', '--queue' => 'instagram', '--once' => true];
        $this->artisan('queue:work', $options)->assertExitCode(0);
        $this->assertDatabaseHas('ai_analysis_reports', ['id' => $id, 'stage' => 'ai_queued']);
        $this->artisan('queue:work', $options)->assertExitCode(0);
        $this->assertDatabaseHas('ai_analysis_reports', ['id' => $id, 'status' => 'completed', 'ai_provider' => 'openai']);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-openai')
            && $request['response_format']['type'] === 'json_schema');
    }

    public function test_gemini_failure_preserves_statistics_without_rescraping(): void
    {
        Queue::swap(Queue::getFacadeRoot()->queue);
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.failed.database' => 'sqlite',
        ]);
        Http::fake([
            'api.apify.com/*' => Http::sequence()->push([
                ['id' => 'ig-1', 'username' => 'maxy.academy', 'private' => false, 'followersCount' => 100],
            ])->push([[
                'id' => 'post-1', 'ownerUsername' => 'maxy.academy', 'type' => 'Image',
                'timestamp' => now()->subDay()->toIso8601String(), 'likesCount' => 5, 'commentsCount' => 1,
            ]]),
            'generativelanguage.googleapis.com/*' => Http::response([], 429),
        ]);

        $id = $this->startAnalysis();
        $options = ['connection' => 'database', '--queue' => 'instagram', '--once' => true];
        $this->artisan('queue:work', $options)->assertExitCode(0);
        $this->artisan('queue:work', $options)->assertExitCode(0);

        Http::assertSentCount(3);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('social_media_posts', 1);
        $this->assertDatabaseCount('social_media_post_metrics', 1);
        $this->assertDatabaseHas('social_media_sync_logs', ['status' => 'completed']);
        $this->getJson("/api/instagram/analyses/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.analysis_result', null)
            ->assertJsonPath('data.input_summary.statistics.engagement_rate', 6);
        $this->withoutVite()->get('/instagram/analytics')->assertOk()->assertSee('Top Performing Content');
        $this->get("/instagram/reports/{$id}")->assertOk()
            ->assertSee('Kuota provider AI tercapai.')
            ->assertSee('Top Performing Content');
    }

    public function test_expired_queue_stages_do_not_call_providers(): void
    {
        $fetchId = $this->startAnalysis();
        $aiId = $this->startAnalysis('another.account');
        AiAnalysisReport::findOrFail($aiId)->update(['status' => 'processing', 'stage' => 'ai_queued']);
        $this->travel(AiAnalysisReport::QUEUE_WAIT_MINUTES + 1)->minutes();

        (new FetchInstagramDataJob($fetchId))->handle(app(InstagramDataService::class));
        (new GenerateInstagramAnalysisJob($aiId))->handle(app(AiAnalysisService::class));

        Http::assertNothingSent();
        Queue::assertNotPushed(GenerateInstagramAnalysisJob::class);
        foreach ([$fetchId, $aiId] as $id) {
            $this->assertDatabaseHas('ai_analysis_reports', ['id' => $id, 'status' => 'failed', 'stage' => 'failed']);
        }
    }

    public function test_apify_does_not_fetch_posts_for_private_profile(): void
    {
        $id = $this->startAnalysis();
        Http::fake(['api.apify.com/*' => Http::response([
            ['id' => 'ig-1', 'username' => 'maxy.academy', 'private' => true],
        ])]);

        try {
            (new FetchInstagramDataJob($id))->handle(app(InstagramDataService::class));
            $this->fail('Expected private profile rejection.');
        } catch (InstagramProviderException $exception) {
            $this->assertStringContainsString('Profil publik', $exception->getMessage());
        }

        Http::assertSentCount(1);
        $this->assertDatabaseCount('social_media_posts', 0);
    }

    #[DataProvider('apifyPostFailures')]
    public function test_apify_post_failure_preserves_profile_without_restart(int $status, string $category, string $message, ?string $type): void
    {
        $id = $this->startAnalysis();
        $requests = 0;
        Log::spy();
        Http::fake(['api.apify.com/*' => function ($request) use ($status, $type, &$requests) {
            $requests++;
            if ($request['resultsType'] === 'details') {
                return Http::response([[
                    'id' => 'ig-1', 'username' => 'maxy.academy', 'private' => false,
                    'fullName' => 'MAXY Academy', 'followersCount' => 100,
                ]]);
            }

            $this->assertDatabaseHas('social_media_accounts', ['external_account_id' => 'ig-1']);
            $this->assertDatabaseHas('social_media_metrics', ['followers' => 100]);
            if ($status === 0) {
                return Http::failedConnection('cURL error 28: connection timed out');
            }
            if ($status === 200) {
                return Http::response($type === 'empty' ? [] : 'malformed JSON', 200);
            }

            return Http::response(['error' => [
                'type' => $type,
                'message' => 'API diagnostic: test-apify and Bearer test-other https://api.apify.com/?token=test-apify',
            ]], $status, ['x-apify-actor-run-id' => 'Hz5cMkk20dvYv2vzb']);
        }]);

        $job = new FetchInstagramDataJob($id);
        try {
            $job->handle(app(InstagramDataService::class));
            $this->fail('Expected the post fetch to fail.');
        } catch (InstagramProviderException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $job->failed($exception);
        }
        $job->handle(app(InstagramDataService::class));

        $this->assertSame(2, $requests);
        $this->assertSame(1, $job->tries);
        Queue::assertNotPushed(GenerateInstagramAnalysisJob::class);
        $this->assertDatabaseCount('social_media_sync_logs', 1);
        $this->assertDatabaseCount('social_media_posts', 0);
        $this->getJson("/api/instagram/analyses/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.input_summary.sync.profile', 'completed')
            ->assertJsonPath('data.input_summary.sync.posts', 'failed')
            ->assertJsonPath('data.input_summary.profile.followers', 100)
            ->assertJsonMissingPath('data.input_summary.statistics');
        $this->withoutVite()->get("/instagram/reports/{$id}")->assertOk()
            ->assertSee('MAXY Academy')->assertSee($message)->assertDontSee('AI Generated Insights');

        if ($category === 'empty') {
            Log::shouldHaveReceived('info')->with('Apify Instagram request completed.', \Mockery::on(
                fn ($context) => $context['request_type'] === 'posts' && $context['items_received'] === 0,
            ))->once();
        } else {
            Log::shouldHaveReceived('warning')->with('Apify Instagram request failed.', \Mockery::on(
                fn ($context) => $context['request_type'] === 'posts'
                    && $context['category'] === $category && $context['http_status'] === ($status ?: null)
                    && $context['timeout'] === ($status === 0)
                    && $context['duration_ms'] >= 0
                    && $context['payload']['resultsLimit'] === 10
                    && ! str_contains(json_encode($context), 'test-apify')
                    && ! str_contains(json_encode($context), 'test-other')
                    && ($status < 400 || ($context['error_type'] === $type && $context['actor_run_id'] === 'Hz5cMkk20dvYv2vzb')),
            ))->once();
        }
    }

    public static function apifyPostFailures(): array
    {
        return [
            '400 invalid input' => [400, 'invalid_input', 'Apify menolak input Instagram.', 'invalid-input'],
            '401 unauthenticated' => [401, 'authentication', 'Autentikasi atau izin akses Apify ditolak.', 'token-not-provided'],
            '403 forbidden' => [403, 'authentication', 'Autentikasi atau izin akses Apify ditolak.', 'forbidden'],
            '402 quota' => [402, 'quota', 'Paket atau kuota Apify tidak mencukupi.', 'quota-exceeded'],
            '429 throttled' => [429, 'rate_limit', 'Kuota provider Instagram tercapai.', 'rate-limit-exceeded'],
            'timeout' => [0, 'timeout', 'Waktu tunggu request Apify habis.', null],
            'invalid JSON' => [200, 'invalid_response', 'Format dataset Apify tidak valid.', null],
            'failed Actor run' => [400, 'actor_failed', 'Actor Apify gagal menyelesaikan run.', 'actor-run-failed'],
            'empty dataset' => [200, 'empty', 'Tidak ada postingan Instagram yang dapat dianalisis dalam periode ini.', 'empty'],
        ];
    }

    private function startAnalysis(string $username = '@Maxy.Academy'): int
    {
        return $this->postJson('/api/instagram/analyze', ['username' => $username, 'days' => 90, 'limit' => 10])
            ->assertAccepted()->assertJsonPath('data.status', 'pending')->json('data.analysis_id');
    }

    private function validResult(): array
    {
        return array_replace(array_fill_keys(array_keys(AiAnalysisService::SECTIONS), ['Data terbatas.']), [
            'recommended_content_ideas' => array_fill(0, 5, 'Hipotesis: Tutorial AI.'),
            'recommended_hooks' => array_fill(0, 3, 'Hipotesis: Coba teknik ini.'),
            'seven_day_content_plan' => array_map(fn ($day) => "Hari {$day}", range(1, 7)),
        ]);
    }
}
