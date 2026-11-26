<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Issue extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'pothole',
        'garbage',
        'waterlogging',
        'streetlight',
        'drainage',
        'footpath',
        'other',
    ];

    public const STATUSES = [
        'pending_review',
        'ai_verified',
        'acknowledged',
        'in_progress',
        'resolved',
        'rejected',
        'flagged',
    ];

    protected $fillable = [
        'ward_id',
        'category',
        'title',
        'description',
        'photo_path',
        'latitude',
        'longitude',
        'location_text',
        'status',
        'severity',
        'ai_summary',
        'grievance_text',
        'confirmations_count',
        'community_verified',
        'reported_at',
        'resolved_at',
        'days_open',
        'is_sample',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
            'community_verified' => 'boolean',
            'is_sample' => 'boolean',
        ];
    }

    /**
     * Live days-open count: days between reported_at and
     * resolved_at (or now, if still open). Overrides the cached
     * days_open column value when read as an attribute.
     */
    protected function daysOpen(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => isset($attributes['reported_at'])
                ? (int) \Carbon\Carbon::parse($attributes['reported_at'])
                    ->diffInDays($attributes['resolved_at'] ?? now())
                : 0,
        );
    }

    /**
     * Issues open for 30+ days and not resolved/rejected — the "ignored wall".
     */
    public function scopeIgnored(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['resolved', 'rejected'])
            ->where('reported_at', '<', now()->subDays(30));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['resolved', 'rejected']);
    }

    /**
     * Public URL for the issue photo. Seeded sample photos live under
     * public/images/seed/ ("seed/..."); uploads live under storage
     * ("issues/..."). Returns null when there is no photo.
     */
    public function photoUrl(): ?string
    {
        if (empty($this->photo_path)) {
            return null;
        }

        if (str_starts_with($this->photo_path, 'seed/')) {
            return asset('images/'.$this->photo_path);
        }

        return asset('storage/'.$this->photo_path);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(Verification::class);
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(Confirmation::class);
    }
}
