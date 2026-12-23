<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class OwnerCourtBlockDeleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return ['block_id' => ['required', 'integer', 'exists:court_blocks,id']];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->filled('block_id') && ! $this->user()->clubs()->whereHas(
                    'courts.blocks',
                    fn ($query) => $query->whereKey($this->input('block_id'))
                )->exists()) {
                    $validator->errors()->add('block_id', 'Ce blocage ne vous appartient pas.');
                }
            },
        ];
    }
}
