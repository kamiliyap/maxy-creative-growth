<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialMediaAccount extends Model
{
    protected $table = 'social_media_accounts';

    protected $fillable = [
        'platform',
        'username',
        'account_name',
        'profile_url',
        'description',
        'is_active',
        'external_account_id', 'biography', 'profile_picture_url', 'category', 'verified', 'data_source', 'synced_at', 'media_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'verified' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialMediaPost::class, 'account_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AiAnalysisReport::class, 'account_id');
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SocialMediaSyncLog::class, 'account_id');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SocialMediaMetric::class, 'account_id');
    }
}
