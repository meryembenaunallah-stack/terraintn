<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OwnerBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'court' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'club' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:confirmed,cancelled'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'booking' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('court') && ! $this->user()->clubs()->whereHas(
                    'courts',
                    fn ($query) => $query->whereKey($this->input('court'))
                )->exists()) {
                    $validator->errors()->add('court', 'Ce terrain ne vous appartient pas.');
                }

                if ($this->filled('club') && ! $this->user()->clubs()->whereKey($this->input('club'))->exists()) {
                    $validator->errors()->add('club', 'Ce club ne vous appartient pas.');
                }

                if ($this->filled('booking') && ! $this->user()->clubs()->whereHas(
                    'courts.bookings',
                    fn ($query) => $query->whereKey($this->input('booking'))
                )->exists()) {
                    $validator->errors()->add('booking', 'Cette réservation ne vous appartient pas.');
                }

                if ($this->filled('from') && $this->filled('to') && $this->input('to') < $this->input('from')) {
                    $validator->errors()->add('to', 'La date de fin doit suivre la date de début.');
                }
            },
        ];
    }
}
