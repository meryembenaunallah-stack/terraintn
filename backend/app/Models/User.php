<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'role',
        'onboarding_completed_at',
        'default_city_id',
        'preferred_sport_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function clubs(): HasMany
    {
        return $this->hasMany(Club::class, 'owner_id');
    }

    public function defaultCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'default_city_id');
    }

    public function preferredSport(): BelongsTo
    {
        return $this->belongsTo(Sport::class, 'preferred_sport_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function receivedMatchInvitations(): HasMany
    {
        return $this->hasMany(MatchInvitation::class, 'invitee_id');
    }

    public function sentMatchInvitations(): HasMany
    {
        return $this->hasMany(MatchInvitation::class, 'inviter_id');
    }

    public function joinedMatches(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'match_players')->withTimestamps();
    }

    public function favoriteClubs(): BelongsToMany
    {
        return $this->belongsToMany(Club::class, 'favorites')->withTimestamps();
    }

    public function isPlayer(): bool
    {
        return $this->role === 'player';
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }
}
