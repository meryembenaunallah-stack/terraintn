<?php

namespace App\Http\Requests;

use App\Models\Sport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CourtRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_indoor' => $this->boolean('is_indoor'),
            'has_lighting' => $this->boolean('has_lighting'),
            'has_parking' => $this->boolean('has_parking'),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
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
            'payment_mode' => ['sometimes', 'in:online,on_site'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $promoValues = [
                    $this->input('promo_percent'),
                    $this->input('promo_from'),
                    $this->input('promo_to'),
                ];

                if (count(array_filter($promoValues, fn ($value) => $value !== null && $value !== '')) !== 0
                    && count(array_filter($promoValues, fn ($value) => $value !== null && $value !== '')) !== 3) {
                    $validator->errors()->add('promo_percent', 'Les trois champs de promotion doivent être renseignés ensemble.');
                }

                $sport = Sport::query()->find($this->input('sport_id'));

                if ($sport === null || ! $this->input('surface')) {
                    return;
                }

                $surfaces = match ($sport->name) {
                    'Tennis' => ['terre battue', 'résine'],
                    'Padel' => ['gazon synthétique', 'moquette'],
                    'Football à 5', 'Football à 7' => ['gazon synthétique', 'gazon naturel'],
                    default => [],
                };

                if (! in_array($this->input('surface'), $surfaces, true)) {
                    $validator->errors()->add('surface', 'Cette surface ne correspond pas au sport choisi.');
                }
            },
        ];
    }
}
