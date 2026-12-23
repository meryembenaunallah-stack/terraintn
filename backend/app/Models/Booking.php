<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string|null $payment_ref
 * @property string $payment_status
 */
class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'court_id',
        'date',
        'start_time',
        'end_time',
        'price',
        'status',
        'payment_ref',
        'paid_at',
        'refunded_at',
        'cancelled_at',
        'no_show_at',
        'cancelled_by',
        'cancel_reason',
        'payment_status',
        'source',
        'customer_name',
        'customer_phone',
        'is_open',
        'players_present',
        'players_needed',
        'level',
        'match_mode',
        'invite_code',
        'share_per_player',
        'organizer_share',
        'min_players',
        'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'price' => 'decimal:3',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'no_show_at' => 'datetime',
            'is_open' => 'boolean',
            'players_present' => 'integer',
            'players_needed' => 'integer',
            'share_per_player' => 'decimal:3',
            'organizer_share' => 'decimal:3',
            'min_players' => 'integer',
            'reminded_at' => 'datetime',
        ];
    }

    public function court(): BelongsTo
    {
        return $this->belongsTo(Court::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isWalkIn(): bool
    {
        return $this->source === 'walk_in';
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'match_players')
            ->withPivot(['amount', 'payment_status', 'payment_ref', 'paid_at', 'refunded_at'])
            ->withTimestamps();
    }

    public function matchInvitations(): HasMany
    {
        return $this->hasMany(MatchInvitation::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function hasEnded(): bool
    {
        return $this->status === 'confirmed'
            && now()->greaterThanOrEqualTo($this->date->copy()->setTimeFromTimeString($this->end_time));
    }

    public function scopeBlocksSlot(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }
}
