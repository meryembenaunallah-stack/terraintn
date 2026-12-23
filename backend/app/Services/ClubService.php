<?php

namespace App\Services;

use App\Models\Club;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClubService
{
    public function createDraft(User $owner, array $attributes): Club
    {
        return DB::transaction(function () use ($owner, $attributes): Club {
            $lockedOwner = User::query()->lockForUpdate()->findOrFail($owner->id);

            return $lockedOwner->clubs()->create(array_merge($attributes, ['status' => 'draft']));
        }, attempts: 3);
    }

    public function canPublish(Club $club): bool
    {
        if ($club->status !== 'draft') {
            return false;
        }

        $hasActiveCourt = array_key_exists('active_courts_count', $club->getAttributes())
            ? (int) $club->active_courts_count > 0
            : $club->courts()->where('is_active', true)->exists();

        return $this->publicationErrors($club, $hasActiveCourt) === [];
    }

    public function publish(Club $club): Club
    {
        return DB::transaction(function () use ($club): Club {
            $locked = Club::query()->lockForUpdate()->findOrFail($club->id);

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages([
                    'club' => 'Seul un club en brouillon peut être publié.',
                ]);
            }

            $activeCourt = $locked->courts()
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            $errors = $this->publicationErrors($locked, $activeCourt !== null);

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $locked->update(['status' => 'published']);

            return $locked->refresh();
        }, attempts: 3);
    }

    private function publicationErrors(Club $club, bool $hasActiveCourt): array
    {
        $errors = [];
        $address = trim((string) $club->address);

        if (blank($club->name)) {
            $errors['name'][] = 'Le nom du club est obligatoire.';
        }
        if (! $club->city_id) {
            $errors['city_id'][] = 'La ville du club est obligatoire.';
        }
        if ($address === '') {
            $errors['address'][] = 'L’adresse du club est obligatoire.';
        } elseif (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
            $errors['address'][] = "Saisissez l'adresse postale du club, pas une adresse e-mail.";
        }
        if (! preg_match('/^[0-9]{8}$/', (string) $club->phone)) {
            $errors['phone'][] = 'Le téléphone du club doit contenir exactement 8 chiffres.';
        }
        if (! $hasActiveCourt) {
            $errors['courts'][] = 'Ajoutez au moins un terrain actif avant de publier votre club.';
        }

        return $errors;
    }
}
