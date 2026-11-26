<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'ward_id',
        'week_start',
        'open_count',
        'resolved_count',
        'avg_days',
        'oldest_ignored_json',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'avg_days' => 'decimal:2',
        ];
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }
}
