<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SocialMediaMetricResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'recorded_date' => $this->recorded_date->toDateString(),
            'period_type' => $this->period_type,
            'followers' => $this->followers,
            'following' => $this->following,
            'total_likes' => $this->total_likes,
            'total_videos' => $this->total_videos,
            'followers_change' => $this->followers_change,
            'following_change' => $this->following_change,
            'likes_change' => $this->likes_change,
            'videos_change' => $this->videos_change,
            'total_views' => $this->total_views,
            'total_reach' => $this->total_reach,
            'total_comments' => $this->total_comments,
            'total_shares' => $this->total_shares,
            'total_saves' => $this->total_saves,
            'source' => $this->source,
            'is_anomaly' => $this->is_anomaly,
            'notes' => $this->notes,
        ];
    }
}
