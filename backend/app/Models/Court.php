<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Court extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'sport_id',
        'name',
        'surface',
        'price_per_hour',
        'is_indoor',
        'has_lighting',
        'has_parking',
        'open_time',
        'close_time',
        'slot_duration',
        'promo_percent',
        'promo_from',
        'promo_to',
        'payment_mode',
        'is_active',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'price_per_hour' => 'decimal:3',
            'is_indoor' => 'boolean',
            'has_lighting' => 'boolean',
            'has_parking' => 'boolean',
            'promo_percent' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        if (! empty($filters['q'])) {
            $term = $filters['q'];
            $query->where(fn (Builder $search) => $search
                ->where('courts.name', 'like', "%{$term}%")
                ->orWhereHas('club', fn (Builder $club) => $club->where('name', 'like', "%{$term}%"))
                ->orWhereHas('sport', fn (Builder $sport) => $sport->where('name', 'like', "%{$term}%")));
        }

        if (isset($filters['price_min'])) {
            $query->whereRaw('(courts.price_per_hour * courts.slot_duration / 60.0) >= CAST(? AS DECIMAL(10,3))', [$filters['price_min']]);
        }
        if (isset($filters['price_max'])) {
            $query->whereRaw('(courts.price_per_hour * courts.slot_duration / 60.0) <= CAST(? AS DECIMAL(10,3))', [$filters['price_max']]);
        }
        if (isset($filters['sport'])) {
            $query->where('courts.sport_id', $filters['sport']);
        }
        if (isset($filters['club'])) {
            $query->where('courts.club_id', $filters['club']);
        }
        if (isset($filters['city'])) {
            $query->where('clubs.city_id', $filters['city']);
        }
        if (isset($filters['surface'])) {
            $query->where('courts.surface', $filters['surface']);
        }
        if (! empty($filters['indoor'])) {
            $query->where('courts.is_indoor', true);
        }
        if (! empty($filters['promo'])) {
            $query->whereNotNull('courts.promo_percent');
        }

        return $query;
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class)->withTrashed();
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(CourtBlock::class);
    }

    public function reviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Booking::class);
    }
}
