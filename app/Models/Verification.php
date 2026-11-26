<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Verification extends Model
{
    use HasFactory;

    protected $fillable = [
        'issue_id',
        'moderation_passed',
        'moderation_reason',
        'category_match',
        'severity',
        'is_duplicate',
        'duplicate_of_id',
        'notes',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'moderation_passed' => 'boolean',
            'category_match' => 'boolean',
            'is_duplicate' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'duplicate_of_id');
    }
}
