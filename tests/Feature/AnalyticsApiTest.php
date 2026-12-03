<?php

namespace Tests\Feature;

use App\Models\ImportLog;
use App\Models\SocialMediaAccount;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    private SocialMediaAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
        foreach (glob(database_path('migrations/*_create_*_table.php')) as $path) {
            if (preg_match('/create_(social_media_accounts|import_logs|social_media_metrics)_table/', $path)) {
                (require $path)->up();
            }
        }

        $this->account = SocialMediaAccount::create(['platform' => 'TikTok', 'username' => 'maxy.academy']);
    }

    public function test_accounts_and_empty_summary(): void
    {
        $this->getJson('/api/accounts?platform=TikTok')->assertOk()
            ->assertJsonPath('data.0.username', 'maxy.academy')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/analytics/summary')->assertOk()->assertJsonPath('data.daily_count', 0)
            ->assertJsonPath('data.monthly_count', 0)->assertJsonPath('data.followers.value', null);
    }

    public function test_summary_reports_latest_available_snapshots_and_video_provenance(): void
    {
        $this->metric('2026-11-19', ['following' => 5, 'followers' => 110]);
        $this->metric('2026-11-20', [
            'followers' => 100, 'followers_change' => -10, 'total_videos' => 0, 'is_anomaly' => true,
        ]);
        $this->metric('2026-11-20', [
            'period_type' => 'monthly', 'followers' => 90, 'total_videos' => 539,
            'total_likes' => 1000, 'notes' => 'Header profil TikTok',
        ]);
        $this->metric('2026-11-20', ['source' => 'Manual', 'followers' => 999]);

        $this->getJson('/api/analytics/summary')->assertOk()
            ->assertJsonPath('data.followers.value', '100')
            ->assertJsonPath('data.followers.recorded_date', '2026-11-20')
            ->assertJsonPath('data.following.value', '5')
            ->assertJsonPath('data.following.recorded_date', '2026-11-19')
            ->assertJsonPath('data.total_videos.value', '539')
            ->assertJsonPath('data.total_videos.is_anomaly', true)
            ->assertJsonPath('data.followers_change.value', -10)
            ->assertJsonPath('data.daily_count', 2)
            ->assertJsonPath('data.monthly_count', 1)
            ->assertJsonPath('data.anomaly_count', 1);
    }

    public function test_daily_monthly_date_and_anomaly_filters(): void
    {
        $this->metric('2026-11-20', ['is_anomaly' => true, 'notes' => 'Tracking anomaly']);
        $this->metric('2026-11-19', ['followers_change' => -3]);
        $this->metric('2026-11-01', ['period_type' => 'monthly']);
        $this->metric('2026-10-31', ['period_type' => 'monthly']);

        $this->getJson('/api/analytics/daily?start_date=2026-11-19&end_date=2026-11-20&per_page=1')
            ->assertOk()->assertJsonPath('data.0.followers_change', -3)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/analytics/daily?is_anomaly=false')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.recorded_date', '2026-11-19');
        $this->getJson('/api/analytics/monthly')->assertOk()
            ->assertJsonPath('data.0.recorded_date', '2026-10-31')
            ->assertJsonPath('data.1.recorded_date', '2026-11-01');
        $this->getJson('/api/analytics/anomalies?source=Social%20Blade')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.notes', 'Tracking anomaly')->assertJsonPath('data.0.is_anomaly', true);
    }

    public function test_growth_keeps_periods_and_sources_separate_and_does_not_invent_values(): void
    {
        $this->metric('2026-11-01', ['followers' => 100, 'total_likes' => 0, 'total_videos' => 9]);
        $this->metric('2026-11-10', ['followers' => 80, 'total_likes' => 20, 'total_videos' => 0, 'is_anomaly' => true]);
        $this->metric('2026-11-10', ['source' => 'Manual', 'followers' => 999]);
        $this->metric('2026-11-11', ['period_type' => 'monthly', 'followers' => 500]);

        $this->getJson('/api/analytics/growth')->assertOk()
            ->assertJsonPath('data.snapshot_count', 2)
            ->assertJsonPath('data.metrics.followers.change', '-20')
            ->assertJsonPath('data.metrics.followers.direction', 'negative')
            ->assertJsonPath('data.metrics.followers.growth_percentage', -20)
            ->assertJsonPath('data.metrics.total_likes.change', '20')
            ->assertJsonPath('data.metrics.total_likes.direction', 'positive')
            ->assertJsonPath('data.metrics.total_likes.growth_percentage', null)
            ->assertJsonPath('data.metrics.total_videos.reason', 'video_snapshot_anomaly')
            ->assertJsonPath('data.metrics.total_videos.change', null);

        $this->metric('2026-11-12');
        $this->getJson('/api/analytics/growth')->assertOk()
            ->assertJsonPath('data.metrics.followers.end.value', null)
            ->assertJsonPath('data.metrics.followers.change', null);
    }

    public function test_comparison_uses_start_and_end_of_each_requested_period(): void
    {
        $this->metric('2026-09-30', ['period_type' => 'monthly', 'followers' => 100]);
        $this->metric('2026-10-31', ['period_type' => 'monthly', 'followers' => 125]);
        $this->metric('2026-11-20', ['period_type' => 'monthly', 'followers' => 120]);
        $this->metric('2026-12-31', ['period_type' => 'monthly', 'followers' => 110]);

        $this->getJson('/api/analytics/comparison?period_type=monthly&first_start_date=2026-09-01&first_end_date=2026-10-31&second_start_date=2026-11-01&second_end_date=2026-12-31')
            ->assertOk()->assertJsonPath('data.first_period.metrics.followers.change', '25')
            ->assertJsonPath('data.second_period.metrics.followers.change', '-10');
    }

    public function test_logs_are_paginated_and_internal_errors_are_omitted(): void
    {
        foreach (['first.xlsx', 'second.xlsx'] as $file) {
            ImportLog::create(['file_name' => $file, 'source' => 'Social Blade', 'error_message' => 'private query']);
        }
        $this->getJson('/api/import-logs?per_page=1&page=2&source=Social%20Blade')->assertOk()
            ->assertJsonPath('data.0.file_name', 'first.xlsx')->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.error_message');
    }

    public function test_invalid_filters_missing_account_and_nonlocal_access(): void
    {
        $this->getJson('/api/analytics/daily?per_page=101&period_type=monthly&is_anomaly=maybe&start_date=2026-02-30')
            ->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonStructure(['meta' => ['errors' => ['per_page', 'period_type', 'is_anomaly', 'start_date']]]);
        $this->getJson('/api/analytics/growth?start_date=2026-11-20&end_date=2026-11-01')->assertUnprocessable();
        $this->getJson('/api/analytics/comparison')->assertUnprocessable();
        $this->getJson('/api/analytics/daily?account_id=9999')->assertNotFound()->assertJsonPath('data', null);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->getJson('/api/accounts')
            ->assertForbidden()->assertJsonPath('success', false);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('X-Forwarded-For', '192.0.2.1')->getJson('/api/accounts')->assertForbidden();
    }

    private function metric(string $date, array $attributes = []): void
    {
        $this->account->metrics()->create($attributes + ['recorded_date' => $date, 'period_type' => 'daily']);
    }
}
