<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ward extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'area_name',
        'open_issues_count',
        'avg_resolution_days',
        'resolution_rate',
    ];

    protected function casts(): array
    {
        return [
            'avg_resolution_days' => 'decimal:2',
            'resolution_rate' => 'decimal:2',
        ];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    public function weeklyReports(): HasMany
    {
        return $this->hasMany(WeeklyReport::class);
    }
}
