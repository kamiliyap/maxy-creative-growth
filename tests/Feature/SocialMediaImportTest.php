<?php

namespace Tests\Feature;

use App\Models\ImportLog;
use App\Models\SocialMediaAccount;
use App\Models\SocialMediaMetric;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class SocialMediaImportTest extends TestCase
{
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
        SocialMediaAccount::create(['platform' => 'TikTok', 'username' => 'maxy.academy']);
    }

    public function test_dry_run_import_and_repeat_preserve_source_values(): void
    {
        $this->withWorkbook(function (string $path): void {
            $this->artisan('social-media:import', ['file' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('social_media_metrics', 0);
            $this->assertDatabaseCount('import_logs', 0);

            $this->artisan('social-media:import', ['file' => $path])->assertSuccessful();
            $daily = SocialMediaMetric::where('period_type', 'daily')->sole();
            $this->assertSame('2026-11-12', $daily->recorded_date->toDateString());
            $this->assertSame('11500', $daily->followers);
            $this->assertSame('-1015', (string) $daily->videos_change);
            $this->assertSame(-2, $daily->following_change);
            $this->assertSame(-100, $daily->likes_change);
            $this->assertSame(-10, $daily->followers_change);
            $this->assertSame('0', $daily->total_videos);
            $this->assertNull($daily->total_views);
            $this->assertTrue($daily->is_anomaly);
            $this->assertStringContainsString('Anomali', $daily->notes);
            $monthly = SocialMediaMetric::where('period_type', 'monthly')->orderBy('recorded_date')->get();
            $this->assertSame(['2026-10-31', '2026-11-01'], $monthly->map(
                fn (SocialMediaMetric $metric) => $metric->recorded_date->toDateString(),
            )->all());
            $this->assertDatabaseCount('social_media_metrics', 3);

            $this->artisan('social-media:import', ['file' => $path])->assertSuccessful();
            $this->assertDatabaseCount('social_media_metrics', 3);
            $this->assertDatabaseHas('import_logs', ['status' => 'success', 'success_rows' => 0, 'duplicate_rows' => 3]);

            $daily->update(['total_videos' => 42]);
            $this->artisan('social-media:import', ['file' => $path])->assertFailed();
            $this->assertSame('42', $daily->fresh()->total_videos);
            $this->assertDatabaseHas('import_logs', ['status' => 'failed', 'failed_rows' => 1, 'duplicate_rows' => 2]);
        });
    }

    public function test_failure_log_survives_a_metric_transaction_rollback(): void
    {
        SocialMediaMetric::creating(function (SocialMediaMetric $metric): void {
            if ($metric->period_type === 'monthly') {
                throw new RuntimeException('Simulated metric write error');
            }
        });

        $this->withWorkbook(function (string $path): void {
            $this->artisan('social-media:import', ['file' => $path])->assertFailed();
            $this->assertDatabaseCount('social_media_metrics', 0);
            $this->assertDatabaseHas('import_logs', [
                'status' => 'failed', 'total_rows' => 3, 'failed_rows' => 3,
                'success_rows' => 0, 'imported_at' => null, 'error_message' => 'Simulated metric write error',
            ]);
        });
    }

    public function test_inconsistent_tracker_blocks_actual_import(): void
    {
        $this->withWorkbook(function (string $path): void {
            $this->artisan('social-media:import', ['file' => $path, '--dry-run' => true])->assertFailed();
            $this->assertDatabaseCount('import_logs', 0);
            $this->artisan('social-media:import', ['file' => $path])->assertFailed();
            $this->assertDatabaseCount('social_media_metrics', 0);
            $this->assertStringContainsString('total_videos (0 / 539)', ImportLog::sole()->error_message);
        }, conflict: true);
    }

    public function test_known_tracker_conflict_uses_provisional_value_and_preserves_daily_metrics(): void
    {
        $this->withWorkbook(function (string $path): void {
            $this->artisan('social-media:import', ['file' => $path, '--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('social_media_metrics', 0);
            $this->artisan('social-media:import', ['file' => $path])->assertSuccessful();

            $daily = SocialMediaMetric::where('period_type', 'daily')->sole();
            $this->assertSame('539', $daily->total_videos);
            $this->assertNull($daily->videos_change);
            $this->assertSame(0, $daily->likes_change);
            $this->assertTrue($daily->is_anomaly);
            $this->assertStringContainsString('mencatat 0 video', $daily->notes);
            $this->assertStringContainsString('mencatat 539 video', $daily->notes);
            $this->assertDatabaseHas('import_logs', ['total_rows' => 3, 'success_rows' => 3, 'duplicate_rows' => 0]);
        }, conflict: true, knownConflict: true);
    }

    private function withWorkbook(callable $test, bool $conflict = false, bool $knownConflict = false): void
    {
        $book = new Spreadsheet;
        $daily = $book->getActiveSheet()->setTitle('Data Harian Social Blade');
        $daily->fromArray([
            'Tanggal', 'Hari', 'Followers', 'Perubahan Followers', 'Following', 'Likes', 'Perubahan Likes',
            'Videos', 'Perubahan Videos', 'Rasio Likes/Follower', 'Catatan', 'Sumber', 'Perubahan Following',
        ], null, 'A9');
        $daily->fromArray([
            Date::PHPToExcel(new \DateTimeImmutable('2026-11-12')), null, '11.5K', -10, 5, 189600, -100,
            0, -1015, null, null, 'Social Blade', -2,
        ], null, 'A10', true);
        $daily->getStyle('A10')->getNumberFormat()->setFormatCode('yyyy-mm-dd');

        $monthly = $book->createSheet()->setTitle('Data Bulanan (2024-2026)');
        $monthly->fromArray([
            'Periode (Bulan)', 'Tanggal Acuan', 'Followers', 'Pertumbuhan Followers (MoM)', null, 'Following',
            'Total Videos', 'Total Likes', 'Pertumbuhan Likes (MoM)', 'Total Views', 'Total Comments',
            'Total Shares', 'Total Saves', null, null, 'Sumber Data', 'Catatan',
        ], null, 'A4');
        $monthly->setCellValue('A5', 'November 2026')->setCellValue('C5', 11500)->setCellValue('P5', 'Social Blade');
        $monthly->setCellValue('A6', 'Desember 2026')->setCellValue('D6', '=IF(ISNUMBER(C6),C6-C5,"")');
        $monthly->setCellValue('A7', 'Oktober 2026')->setCellValue('B7', '2026-10-31');
        $monthly->setCellValue('C7', 11510)->setCellValue('P7', 'Social Blade');

        if ($conflict) {
            $tracker = $book->createSheet()->setTitle('Tracker Lengkap TikTok');
            $tracker->fromArray([
                'Tanggal', 'Followers', 'Perubahan Followers', 'Following', 'Total Videos', 'Total Views',
                'Total Likes', 'Total Comments', 'Total Shares', 'Total Saves', null, null, 'Sumber Data', 'Catatan',
            ], null, 'A6');
            $tracker->fromArray(['2026-11-12', 11500, -10, 5, 539, null, 189600, null, null, null, null, null, 'Social Blade'], null, 'A7');
            if ($knownConflict) {
                $daily->setCellValue('A10', '2026-11-20')->setCellValue('G10', 0)->setCellValue('I10', 0);
                $daily->setCellValue('K10', 'Anomali: 0 video')->setCellValue('M10', null);
                $tracker->setCellValue('A7', '2026-11-20');
            }
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'social-media-'.bin2hex(random_bytes(8)).'.xlsx';
        try {
            (new Xlsx($book))->save($path);
            $test($path);
        } finally {
            $book->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
