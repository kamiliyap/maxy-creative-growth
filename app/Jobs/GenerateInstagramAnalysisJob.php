<?php

namespace App\Jobs;

use App\Models\AiAnalysisReport;
use App\Services\AI\AiAnalysisService;
use App\Services\SocialMedia\InstagramProviderException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateInstagramAnalysisJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public function __construct(public int $analysisId) {}

    public function handle(AiAnalysisService $service): void
    {
        if (! AiAnalysisReport::claimQueuedStage($this->analysisId, 'ai_queued', 'generating')) {
            return;
        }

        $report = AiAnalysisReport::findOrFail($this->analysisId);
        $report->update([
            'analysis_result' => $service->generate($report),
            'status' => 'completed', 'stage' => 'completed', 'analyzed_at' => now()->utc(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        AiAnalysisReport::whereKey($this->analysisId)->whereIn('stage', ['ai_queued', 'generating'])->update([
            'status' => 'failed', 'stage' => 'failed',
            'error_message' => $exception instanceof InstagramProviderException ? $exception->getMessage() : 'Pembuatan laporan AI gagal.',
        ]);
        Log::warning('Instagram AI job failed.', ['analysis_id' => $this->analysisId, 'exception_type' => $exception ? $exception::class : null]);
    }
}
