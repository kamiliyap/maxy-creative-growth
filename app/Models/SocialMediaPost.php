<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SocialMediaPost extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hashtags' => 'array', 'published_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SocialMediaAccount::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SocialMediaPostMetric::class, 'post_id');
    }

    public function latestMetric(): HasOne
    {
        return $this->hasOne(SocialMediaPostMetric::class, 'post_id')->ofMany(['recorded_at' => 'max', 'id' => 'max']);
    }
}
