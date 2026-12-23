<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OwnerDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'club' => ['nullable', 'integer', 'exists:clubs,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('club') && ! $this->user()->clubs()->whereKey($this->input('club'))->exists()) {
                    $validator->errors()->add('club', 'Ce club ne vous appartient pas.');
                }

                if ($this->filled('from') && $this->filled('to') && $this->input('to') < $this->input('from')) {
                    $validator->errors()->add('to', 'La date de fin doit suivre la date de début.');
                }
            },
        ];
    }
}
