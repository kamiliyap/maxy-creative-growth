<?php

namespace App\Jobs;

use App\Models\AiAnalysisReport;
use App\Services\SocialMedia\InstagramDataService;
use App\Services\SocialMedia\InstagramProviderException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchInstagramDataJob implements ShouldQueue
{
    use Queueable;

    // Avoid automatically resubmitting paid Actor runs.
    public int $tries = 1;

    public int $timeout = 140;

    public bool $failOnTimeout = true;

    public function __construct(public int $analysisId) {}

    public function handle(InstagramDataService $service): void
    {
        if (AiAnalysisReport::claimQueuedStage($this->analysisId, 'queued', 'fetching')) {
            $service->sync(AiAnalysisReport::findOrFail($this->analysisId));
            GenerateInstagramAnalysisJob::dispatch($this->analysisId)->onQueue('instagram');
        }
    }

    public function failed(?Throwable $exception): void
    {
        AiAnalysisReport::whereKey($this->analysisId)->whereIn('stage', ['queued', 'fetching', 'ai_queued'])->update([
            'status' => 'failed', 'stage' => 'failed',
            'error_message' => $exception instanceof InstagramProviderException ? $exception->getMessage() : 'Pengambilan data Instagram gagal.',
        ]);
        Log::warning('Instagram fetch job failed.', ['analysis_id' => $this->analysisId, 'exception_type' => $exception ? $exception::class : null]);
    }
}
