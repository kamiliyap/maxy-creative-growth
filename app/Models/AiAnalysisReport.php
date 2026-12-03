<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiAnalysisReport extends Model
{
    public const QUEUE_WAIT_MINUTES = 5;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input_summary' => 'array', 'analysis_result' => 'array', 'period_start' => 'datetime', 'period_end' => 'datetime', 'analyzed_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAccount::class);
    }

    public static function claimQueuedStage(int $id, string $queuedStage, string $runningStage): bool
    {
        $cutoff = now()->subMinutes(self::QUEUE_WAIT_MINUTES);
        $queued = self::whereKey($id)->where('stage', $queuedStage);

        if ((clone $queued)->where('updated_at', '>=', $cutoff)->update([
            'status' => 'processing', 'stage' => $runningStage,
        ])) {
            return true;
        }

        $queued->where('updated_at', '<', $cutoff)->update([
            'status' => 'failed', 'stage' => 'failed',
            'error_message' => 'Waktu tunggu antrean Instagram habis sebelum worker memulai tahap ini.',
        ]);

        return false;
    }
}
