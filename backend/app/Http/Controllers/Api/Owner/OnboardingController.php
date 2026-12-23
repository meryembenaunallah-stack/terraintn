<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\OwnerOnboardingPhotoRequest;
use App\Http\Requests\OwnerOnboardingPublishRequest;
use App\Http\Requests\OwnerOnboardingStepRequest;
use App\Models\Club;
use App\Models\ClubPhoto;
use App\Models\Court;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class OnboardingController extends Controller
{
    /** Retourne l'état actuel de l'assistant de création du club. */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->onboardingState($request->user()));
    }

    /** Enregistre une étape de l'assistant et met à jour la progression du club. */
    public function saveStep(OwnerOnboardingStepRequest $request, int $step): JsonResponse
    {
        abort_unless($step >= 1 && $step <= 5, 404);
        $data = $request->validated();
        $ownerId = $request->user()->id;

        DB::transaction(function () use ($ownerId, $step, $data): void {
            $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
            $club = $this->onboardingClub($owner);

            if ($step === 1 && ! $club) {
                $club = $owner->clubs()->create([
                    ...$data,
                    'status' => 'draft',
                    'onboarding_step' => 2,
                ]);
            } else {
                if (! $club) {
                    throw ValidationException::withMessages([
                        'club' => 'Commencez par enregistrer les informations du club.',
                    ]);
                }

                $club = Club::query()->lockForUpdate()->findOrFail($club->id);
                if ((int) $club->onboarding_step !== $step) {
                    throw ValidationException::withMessages([
                        'step' => 'Reprenez l’assistant à l’étape enregistrée.',
                    ]);
                }

                if ($step === 1) {
                    $club->update($data);
                } elseif ($step === 2) {
                    $club->update($data);
                } elseif ($step === 3) {
                    $club->update($data);
                } elseif ($step === 4) {
                    $court = $club->courts()->orderBy('id')->lockForUpdate()->first();
                    $courtData = [
                        ...$data,
                        'payment_mode' => $club->default_payment_mode,
                        'is_active' => true,
                    ];

                    if ($court) {
                        $court->update($courtData);
                    } else {
                        $club->courts()->create($courtData);
                    }
                }

                $club->update(['onboarding_step' => min(5, $step + 1)]);
            }
        }, attempts: 3);

        return response()->json($this->onboardingState($request->user()->fresh()));
    }

    /** Enregistre le logo ou une photo du club pendant l'assistant de configuration. */
    public function uploadPhoto(OwnerOnboardingPhotoRequest $request): JsonResponse
    {
        $owner = $request->user();
        $club = $this->onboardingClub($owner);
        abort_unless($club, 404, 'Enregistrez d’abord les informations du club.');

        $storedPath = $request->file('file')->store("clubs/{$club->id}", 'public');
        if ($storedPath === false) {
            throw new RuntimeException('Impossible d’enregistrer le fichier sur le disque public.');
        }
        $previousLogoPath = null;

        try {
            $result = DB::transaction(function () use ($request, $owner, $club, $storedPath, &$previousLogoPath): array {
                User::query()->lockForUpdate()->findOrFail($owner->id);
                $lockedClub = Club::query()->lockForUpdate()->findOrFail($club->id);
                abort_unless($lockedClub->owner_id === $owner->id && $lockedClub->status === 'draft', 403);

                if ($request->validated('kind') === 'logo') {
                    $previousLogoPath = $lockedClub->logo_path;
                    $lockedClub->update(['logo_path' => $storedPath]);

                    return ['kind' => 'logo'];
                }

                if ($lockedClub->photos()->count() >= 5) {
                    throw ValidationException::withMessages([
                        'file' => 'Un club ne peut pas contenir plus de cinq photos.',
                    ]);
                }

                $occupiedPositions = $lockedClub->photos()->pluck('position')->all();
                $position = collect(range(0, 4))->first(
                    fn (int $candidate) => ! in_array($candidate, $occupiedPositions)
                );
                $photo = $lockedClub->photos()->create([
                    'path' => $storedPath,
                    'position' => $position,
                ]);

                return ['kind' => 'photo', 'photo_id' => $photo->id];
            }, attempts: 3);
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPath);
            throw $exception;
        }

        if ($previousLogoPath) {
            if (! Storage::disk('public')->delete($previousLogoPath)) {
                throw new RuntimeException('Le nouveau logo a été enregistré, mais l’ancien fichier n’a pas pu être supprimé.');
            }
        }

        return response()->json([
            ...$this->onboardingState($owner->fresh()),
            'uploaded' => $result,
        ], 201);
    }

    /** Supprime une photo d'un club encore en brouillon. */
    public function deletePhoto(Request $request, ClubPhoto $photo): JsonResponse
    {
        $club = $photo->club;
        $this->authorize('manage', $club);
        abort_unless($club->status === 'draft', 404);
        $path = $photo->path;

        DB::transaction(function () use ($photo, $club): void {
            Club::query()->lockForUpdate()->findOrFail($club->id);
            ClubPhoto::query()->lockForUpdate()->findOrFail($photo->id)->delete();
        }, attempts: 3);

        if (! Storage::disk('public')->delete($path)) {
            throw new RuntimeException('La photo a été retirée du club, mais son fichier n’a pas pu être supprimé.');
        }

        return response()->json([
            ...$this->onboardingState($request->user()->fresh()),
            'message' => 'Photo supprimée.',
        ]);
    }

    /** Valide les informations du club et le publie avec notification au propriétaire. */
    public function publish(
        OwnerOnboardingPublishRequest $request,
        NotificationService $notifications
    ): JsonResponse {
        $ownerId = $request->user()->id;
        $published = DB::transaction(function () use ($ownerId, $notifications, $request): Club {
            $owner = User::query()->lockForUpdate()->findOrFail($ownerId);
            $club = $owner->clubs()
                ->where('status', 'draft')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (
                ! $club
                || blank($club->name)
                || ! $club->city_id
                || blank($club->address)
                || filter_var(trim((string) $club->address), FILTER_VALIDATE_EMAIL) !== false
                || ! preg_match('/^[0-9]{8}$/', (string) $club->phone)
                || ! $club->courts()->where('is_active', true)->exists()
            ) {
                throw new HttpResponseException(response()->json(
                    $request->publicationFailurePayload($club),
                    422
                ));
            }

            $club->update(['status' => 'published', 'onboarding_step' => 5]);
            $owner->update(['onboarding_completed_at' => now()]);
            $notifications->notify(
                $owner,
                'club.published',
                'Votre club est publié',
                "La fiche « {$club->name} » est maintenant visible par les joueurs.",
                ['club_id' => $club->id]
            );

            return $club->fresh(['city', 'photos'])->loadCount([
                'photos',
                'courts as active_courts_count' => fn ($courts) => $courts->where('is_active', true),
            ]);
        }, attempts: 3);

        return response()->json([
            'club' => $this->clubSummary($published),
            'user' => $this->userSummary($request->user()->fresh()),
            'profile_completion' => $published->profileCompletionPercent(),
            'message' => 'Votre club est publié. Il est maintenant visible par les joueurs.',
        ]);
    }

    /** Retrouve le brouillon de club courant, ou le dernier club de l'utilisateur. */
    private function onboardingClub(User $owner): ?Club
    {
        return $owner->clubs()
            ->where('status', 'draft')
            ->orderByDesc('id')
            ->first()
            ?? $owner->clubs()->orderByDesc('id')->first();
    }

    /** Assemble les données du club et sa progression pour l'assistant de configuration. */
    private function onboardingState(User $owner): array
    {
        $club = $this->onboardingClub($owner);
        if (! $club) {
            return [
                'current_step' => 1,
                'club' => null,
                'courts' => [],
                'missing_fields' => [
                    ['field' => 'name', 'step' => 1, 'label' => 'Nom du club'],
                    ['field' => 'city_id', 'step' => 1, 'label' => 'Ville'],
                    ['field' => 'address', 'step' => 1, 'label' => 'Adresse'],
                    ['field' => 'phone', 'step' => 1, 'label' => 'Téléphone valide à 8 chiffres'],
                    ['field' => 'courts', 'step' => 4, 'label' => 'Au moins un terrain actif'],
                ],
                'profile_completion' => 0,
            ];
        }

        $club->load(['city', 'photos', 'courts.sport'])->loadCount([
            'photos',
            'courts as active_courts_count' => fn ($courts) => $courts->where('is_active', true),
        ]);

        return [
            'current_step' => min(5, max(1, (int) $club->onboarding_step)),
            'club' => $this->clubSummary($club),
            'courts' => $club->courts->map(fn (Court $court) => [
                'id' => $court->id,
                'name' => $court->name,
                'sport_id' => $court->sport_id,
                'sport' => $court->sport?->name,
                'surface' => $court->surface,
                'price_per_hour' => (float) $court->price_per_hour,
                'open_time' => substr((string) $court->open_time, 0, 5),
                'close_time' => substr((string) $court->close_time, 0, 5),
                'slot_duration' => $court->slot_duration,
                'is_active' => $court->is_active,
            ])->values(),
            'missing_fields' => $this->missingFields($club),
            'profile_completion' => $club->profileCompletionPercent(),
        ];
    }

    /** Liste les informations requises qui manquent avant de pouvoir publier le club. */
    private function missingFields(Club $club): array
    {
        $missing = [];
        foreach ([
            'name' => ['Nom du club', fn () => filled($club->name)],
            'city_id' => ['Ville', fn () => (bool) $club->city_id],
            'address' => ['Adresse', fn () => filled($club->address) && filter_var(trim((string) $club->address), FILTER_VALIDATE_EMAIL) === false],
            'phone' => ['Téléphone valide à 8 chiffres', fn () => preg_match('/^[0-9]{8}$/', (string) $club->phone) === 1],
            'courts' => ['Au moins un terrain actif', fn () => $club->active_courts_count > 0],
        ] as $field => [$label, $isComplete]) {
            if (! $isComplete()) {
                $missing[] = [
                    'field' => $field,
                    'step' => in_array($field, ['name', 'city_id', 'address', 'phone'], true) ? 1 : 4,
                    'label' => $label,
                ];
            }
        }

        return $missing;
    }

    /** Formate les informations du club utilisées dans les réponses de l'assistant. */
    private function clubSummary(Club $club): array
    {
        return [
            'id' => $club->id,
            'city_id' => $club->city_id,
            'city' => $club->city?->name,
            'name' => $club->name,
            'address' => $club->address,
            'phone' => $club->phone,
            'description' => $club->description,
            'logo_url' => $club->logo_path ? url(Storage::disk('public')->url($club->logo_path)) : null,
            'photos' => $club->photos->map(fn (ClubPhoto $photo) => [
                'id' => $photo->id,
                'url' => url(Storage::disk('public')->url($photo->path)),
                'position' => $photo->position,
            ])->values(),
            'amenities' => $club->amenities ?? [],
            'opening_days' => $club->opening_days ?? [],
            'opening_hours' => $club->opening_hours ?? [],
            'cancellation_hours' => $club->cancellation_hours,
            'default_payment_mode' => $club->default_payment_mode,
            'allow_open_matches' => (bool) $club->allow_open_matches,
            'status' => $club->status,
        ];
    }

    /** Formate les informations du propriétaire retournées par l'assistant. */
    private function userSummary(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'onboarding_completed_at' => $user->onboarding_completed_at?->toISOString(),
        ];
    }
}
