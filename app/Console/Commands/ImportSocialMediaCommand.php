<?php

namespace App\Console\Commands;

use App\Services\SocialMediaImportService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

class ImportSocialMediaCommand extends Command
{
    protected $signature = 'social-media:import {file : Path file .xlsx} {--dry-run : Validasi tanpa menulis ke database}';

    protected $description = 'Import metrik TikTok MAXY Academy dari workbook Social Blade';

    public function handle(SocialMediaImportService $service): int
    {
        $path = $this->argument('file');
        if (! is_file($path) && ! preg_match('~^(?:[A-Za-z]:|/|\\\\)~', $path)) {
            $path = base_path($path);
        }

        try {
            $result = $service->run($path, (bool) $this->option('dry-run'));
        } catch (Throwable $exception) {
            $this->error(OutputFormatter::escape($exception->getMessage()));

            return self::FAILURE;
        }

        $this->info($this->option('dry-run') ? 'Dry-run' : 'Import');
        $this->table(['Pemeriksaan', 'Jumlah'], [
            ['Baris performa diperiksa', $result['total'] + $result['resolved']],
            ['Konflik diselesaikan', $result['resolved']],
            ['Kandidat harian unik', $result['daily']],
            ['Kandidat bulanan unik', $result['monthly']],
            ['Kandidat baru', $result['new']],
            ['Duplikat', $result['duplicates']],
            ['Baris bermasalah', $result['failed']],
            ['Kandidat anomali', $result['anomalies']],
            ['Baris tanpa metrik', $result['skipped']],
        ]);
        foreach ($result['errors'] as $error) {
            $this->error(OutputFormatter::escape($error));
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
