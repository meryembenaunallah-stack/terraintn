<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class NotificationReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'all' => ['sometimes', 'boolean'],
            'ids' => ['required_unless:all,1', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('all') && $this->filled('ids')) {
                    $validator->errors()->add('ids', 'Choisissez tous les avis ou une liste d’identifiants, pas les deux.');
                }
            },
        ];
    }
}
