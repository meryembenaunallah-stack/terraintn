<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OwnerPlanningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'club' => ['nullable', 'integer', 'exists:clubs,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('club') && ! $this->user()->clubs()->whereKey($this->input('club'))->exists()) {
                    $validator->errors()->add('club', 'Ce club ne vous appartient pas.');
                }
            },
        ];
    }
}
