<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invitation à un match, liée à une adresse e-mail et éventuellement à un compte joueur.
 */
class MatchInvitation extends Model
{
    protected $fillable = [
        'booking_id',
     'inviter_id',
     'invitee_email',
     'invitee_id',
     'message',
     'status',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function inviter(): BelongsTo
    {
     return $this->belongsTo(User::class, 'inviter_id');
    }

    public function invitee(): BelongsTo
    {
     return $this->belongsTo(User::class, 'invitee_id');
    }
}
