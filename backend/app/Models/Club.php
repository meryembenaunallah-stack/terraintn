<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Club extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'city_id',
        'name',
        'address',
        'description',
        'phone',
        'logo_path',
        'cover_path',
        'amenities',
        'opening_days',
        'opening_hours',
        'cancellation_hours',
        'default_payment_mode',
        'status',
        'onboarding_step',
        'allow_open_matches',
    ];

    protected function casts(): array
    {
        return [
            'amenities' => 'array',
            'opening_days' => 'array',
            'opening_hours' => 'array',
            'cancellation_hours' => 'integer',
            'onboarding_step' => 'integer',
            'allow_open_matches' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function courts(): HasMany
    {
        return $this->hasMany(Court::class);
    }

    public function bookings(): HasManyThrough
    {
        return $this->hasManyThrough(Booking::class, Court::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ClubPhoto::class)->orderBy('position');
    }

    public function profileCompletionPercent(): int
    {
        $checks = [
            filled($this->name),
            (bool) $this->city_id,
            filled($this->address),
            preg_match('/^[0-9]{8}$/', (string) $this->phone) === 1,
            filled($this->description),
            filled($this->logo_path),
            (int) ($this->photos_count ?? $this->photos()->count()) > 0,
            ! empty($this->amenities),
            ! empty($this->opening_days),
            ! empty($this->opening_hours),
            (int) $this->cancellation_hours > 0,
            in_array($this->default_payment_mode, ['online', 'on_site'], true),
            (int) ($this->active_courts_count ?? $this->courts()->where('is_active', true)->count()) > 0,
        ];

        return (int) round(count(array_filter($checks)) / count($checks) * 100);
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }
}
