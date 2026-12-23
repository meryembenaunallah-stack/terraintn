<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CourtSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'price_min' => ['nullable', 'numeric', 'between:20,180'],
            'price_max' => ['nullable', 'numeric', 'between:20,180', 'gte:price_min'],
            'sport' => ['nullable', 'integer', 'exists:sports,id'],
            'club' => ['nullable', 'integer', 'exists:clubs,id'],
            'city' => ['nullable', 'integer', 'exists:cities,id'],
            'surface' => ['nullable', 'string', 'max:40'],
            'indoor' => ['nullable', 'boolean'],
            'promo' => ['nullable', 'boolean'],
            'available' => ['nullable', 'boolean'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tomorrow'],
            'sort' => ['nullable', 'in:price,name,city,rating,popular'],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('available') && ! $this->filled('date')) {
                    $validator->errors()->add('date', 'Choisissez une date pour filtrer les disponibilités.');
                }
            },
        ];
    }
}
