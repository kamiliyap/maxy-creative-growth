<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialMediaPostMetric extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'engagement_rate' => 'float'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(SocialMediaPost::class);
    }
}
