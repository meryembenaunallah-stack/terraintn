<?php

namespace App\Http\Requests;

use App\Models\Sport;
use Illuminate\Foundation\Http\FormRequest;

class OwnerOnboardingStepRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ((int) $this->route('step') === 4) {
            $this->merge([
                'is_indoor' => $this->boolean('is_indoor'),
                'has_lighting' => $this->boolean('has_lighting'),
                'has_parking' => $this->boolean('has_parking'),
            ]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return match ((int) $this->route('step')) {
            1 => [
                'name' => ['required', 'string', 'max:120'],
                'city_id' => ['required', 'integer', 'exists:cities,id'],
                'address' => ['required', 'string', 'max:255', 'not_regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/'],
                'phone' => ['required', 'regex:/^[0-9]{8}$/'],
                'description' => ['nullable', 'string', 'max:5000'],
            ],
            2 => [
                'amenities' => ['sometimes', 'array', 'max:20'],
                'amenities.*' => ['string', 'max:80'],
                'opening_days' => ['sometimes', 'array', 'max:7'],
                'opening_days.*' => ['integer', 'between:1,7'],
                'opening_hours' => ['sometimes', 'array'],
                'opening_hours.open' => ['required_with:opening_hours', 'date_format:H:i'],
                'opening_hours.close' => ['required_with:opening_hours', 'date_format:H:i', 'after:opening_hours.open'],
            ],
            3 => [
                'cancellation_hours' => ['sometimes', 'required', 'integer', 'between:1,720'],
                'default_payment_mode' => ['sometimes', 'required', 'in:online,on_site'],
                'allow_open_matches' => ['sometimes', 'required', 'boolean'],
            ],
            4 => [
                'sport_id' => ['required', 'integer', 'exists:sports,id'],
                'name' => ['required', 'string', 'max:80'],
                'surface' => ['required', 'string', 'max:40'],
                'price_per_hour' => ['required', 'numeric', 'between:20,120'],
                'is_indoor' => ['required', 'boolean'],
                'has_lighting' => ['required', 'boolean'],
                'has_parking' => ['required', 'boolean'],
                'open_time' => ['required', 'date_format:H:i'],
                'close_time' => ['required', 'date_format:H:i', 'after:open_time'],
                'slot_duration' => ['required', 'integer', 'in:60,90'],
                'promo_percent' => ['nullable', 'integer', 'between:5,50'],
                'promo_from' => ['nullable', 'date_format:H:i'],
                'promo_to' => ['nullable', 'date_format:H:i', 'after:promo_from'],
            ],
            5 => [],
            default => ['step' => ['prohibited']],
        };
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                if ((int) $this->route('step') === 4 && $this->input('sport_id')) {
                    $sport = Sport::query()->find($this->input('sport_id'));
                    $surfaces = match ($sport?->name) {
                        'Tennis' => ['terre battue', 'résine'],
                        'Padel' => ['gazon synthétique', 'moquette'],
                        'Football à 5', 'Football à 7' => ['gazon synthétique', 'gazon naturel'],
                        default => [],
                    };

                    if ($surfaces && ! in_array($this->input('surface'), $surfaces, true)) {
                        $validator->errors()->add('surface', 'Cette surface ne correspond pas au sport choisi.');
                    }

                    $promoValues = [
                        $this->input('promo_percent'),
                        $this->input('promo_from'),
                        $this->input('promo_to'),
                    ];
                    $filledPromoValues = array_filter($promoValues, fn ($value) => $value !== null && $value !== '');

                    if ($filledPromoValues && count($filledPromoValues) !== 3) {
                        $validator->errors()->add('promo_percent', 'Les trois champs de promotion doivent être renseignés ensemble.');
                    }
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Le champ :attribute est obligatoire.',
            'exists' => 'La valeur sélectionnée pour :attribute est invalide.',
            'regex' => 'Le :attribute doit contenir exactement 8 chiffres.',
            'address.not_regex' => "Saisissez l'adresse postale du club, pas une adresse e-mail.",
            'date_format' => 'Le format du champ :attribute est invalide.',
            'after' => 'Le champ :attribute doit être postérieur à l’heure de début.',
            'between' => 'La valeur du champ :attribute est hors limites.',
            'in' => 'La valeur sélectionnée pour :attribute est invalide.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nom du club ou du terrain',
            'city_id' => 'ville',
            'address' => 'adresse',
            'phone' => 'téléphone',
            'sport_id' => 'sport',
            'price_per_hour' => 'prix par heure',
            'open_time' => 'heure d’ouverture',
            'close_time' => 'heure de fermeture',
        ];
    }
}
