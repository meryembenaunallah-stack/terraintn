<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OwnerReviewsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'club' => ['nullable', 'integer'],
            'court' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('club') && ! $this->user()->clubs()->whereKey($this->input('club'))->exists()) {
                    $validator->errors()->add('club', 'Ce club ne vous appartient pas.');
                }

                if ($this->filled('court') && ! $this->user()->clubs()->whereHas(
                    'courts',
                    fn ($query) => $query->whereKey($this->input('court'))
                )->exists()) {
                    $validator->errors()->add('court', 'Ce terrain ne vous appartient pas.');
                }
            },
        ];
    }
}
