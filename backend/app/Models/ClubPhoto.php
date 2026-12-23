<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ClubPhoto extends Model
{
    protected $fillable = ['club_id', 'path', 'position'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (ClubPhoto $photo): void {
            if ($photo->position < 0 || $photo->position > 4) {
                throw ValidationException::withMessages([
                    'position' => 'Un club peut enregistrer au maximum cinq photos.',
                ]);
            }
        });
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
