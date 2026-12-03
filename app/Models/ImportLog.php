<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportLog extends Model
{
    protected $table = 'import_logs';

    protected $fillable = [
        'file_name',
        'sheet_name',
        'source',
        'total_rows',
        'success_rows',
        'failed_rows',
        'duplicate_rows',
        'status',
        'error_message',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'success_rows' => 'integer',
            'failed_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'imported_at' => 'datetime',
        ];
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(SocialMediaMetric::class, 'import_log_id');
    }
}
