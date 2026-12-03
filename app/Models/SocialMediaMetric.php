<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialMediaMetric extends Model
{
    protected $table = 'social_media_metrics';

    protected $fillable = [
        'account_id',
        'import_log_id',
        'recorded_date',
        'period_type',
        'followers',
        'following',
        'total_likes',
        'total_videos',
        'followers_change',
        'following_change',
        'likes_change',
        'videos_change',
        'total_views',
        'total_reach',
        'total_comments',
        'total_shares',
        'total_saves',
        'source',
        'is_anomaly',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'recorded_date' => 'date',
            'followers_change' => 'integer',
            'following_change' => 'integer',
            'likes_change' => 'integer',
            'videos_change' => 'integer',
            'is_anomaly' => 'boolean',
            // Preserve unsigned BIGINT values above PHP_INT_MAX.
            'followers' => 'string',
            'following' => 'string',
            'total_likes' => 'string',
            'total_videos' => 'string',
            'total_views' => 'string',
            'total_reach' => 'string',
            'total_comments' => 'string',
            'total_shares' => 'string',
            'total_saves' => 'string',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAccount::class, 'account_id');
    }

    public function importLog(): BelongsTo
    {
        return $this->belongsTo(ImportLog::class, 'import_log_id');
    }
}
