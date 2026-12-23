<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255', 'not_regex:/^[^@\s]+@[^@\s]+\.[^@\s]+$/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'regex:/^[0-9]{8}$/'],
            'amenities' => ['sometimes', 'array'],
            'amenities.*' => ['string', 'max:80'],
            'opening_days' => ['sometimes', 'array'],
            'opening_days.*' => ['integer', 'between:1,7'],
            'opening_hours' => ['sometimes', 'array'],
            'opening_hours.open' => ['required_with:opening_hours', 'date_format:H:i'],
            'opening_hours.close' => ['required_with:opening_hours', 'date_format:H:i', 'after:opening_hours.open'],
            'cancellation_hours' => ['sometimes', 'integer', 'between:0,168'],
            'default_payment_mode' => ['sometimes', 'in:online,on_site'],
            'allow_open_matches' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'address.not_regex' => "Saisissez l'adresse postale du club, pas une adresse e-mail.",
        ];
    }
}
