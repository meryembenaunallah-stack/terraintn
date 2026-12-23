<?php

namespace App\Http\Requests;

use App\Models\Club;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class OwnerOnboardingPublishRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                $club = $this->draftClub();
                foreach ($this->fieldErrorsFor($club) as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            },
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Complétez les informations requises avant de publier votre club.',
                'errors' => $validator->errors()->toArray(),
                'missing' => $this->missingFieldsFor($this->draftClub()),
            ], 422));
        }

        parent::failedValidation($validator);
    }

    public function publicationFailurePayload(?Club $club): array
    {
        return [
            'message' => 'Complétez les informations requises avant de publier votre club.',
            'errors' => $this->fieldErrorsFor($club),
            'missing' => $this->missingFieldsFor($club),
        ];
    }

    private function draftClub(): ?Club
    {
        return $this->user()->clubs()
            ->where('status', 'draft')
            ->orderByDesc('id')
            ->first();
    }

    private function requirementsFor(?Club $club): array
    {
        $address = trim((string) $club?->address);
        $addressIsEmail = $address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
        $hasActiveCourt = $club?->courts()->where('is_active', true)->exists() ?? false;

        return [
            [
                'field' => 'name',
                'step' => 1,
                'label' => 'Nom du club',
                'missing' => ! $club || blank($club->name),
                'message' => 'Le nom du club est obligatoire.',
            ],
            [
                'field' => 'city_id',
                'step' => 1,
                'label' => 'Ville',
                'missing' => ! $club || ! $club->city_id,
                'message' => 'La ville du club est obligatoire.',
            ],
            [
                'field' => 'address',
                'step' => 1,
                'label' => 'Adresse',
                'missing' => ! $club || blank($address) || $addressIsEmail,
                'message' => blank($address)
                    ? 'L’adresse du club est obligatoire.'
                    : ($addressIsEmail ? "Saisissez l'adresse postale du club, pas une adresse e-mail." : null),
            ],
            [
                'field' => 'phone',
                'step' => 1,
                'label' => 'Téléphone',
                'missing' => ! $club || ! preg_match('/^[0-9]{8}$/', (string) $club->phone),
                'message' => 'Le téléphone du club doit contenir exactement 8 chiffres.',
            ],
            [
                'field' => 'courts',
                'step' => 4,
                'label' => 'Au moins un terrain actif',
                'missing' => ! $hasActiveCourt,
                'message' => 'Ajoutez au moins un terrain actif avant de publier votre club.',
            ],
        ];
    }

    private function missingFieldsFor(?Club $club): array
    {
        return collect($this->requirementsFor($club))
            ->filter(fn (array $requirement) => $requirement['missing'])
            ->map(fn (array $requirement) => [
                'field' => $requirement['field'],
                'step' => $requirement['step'],
                'label' => $requirement['label'],
            ])
            ->values()
            ->all();
    }

    private function fieldErrorsFor(?Club $club): array
    {
        $errors = [];
        foreach ($this->requirementsFor($club) as $requirement) {
            if ($requirement['missing'] && $requirement['message']) {
                $errors[$requirement['field']][] = $requirement['message'];
            }
        }

        return $errors;
    }
}
