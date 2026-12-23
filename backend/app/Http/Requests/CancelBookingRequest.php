<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'cancel_reason' => [$this->user()?->isOwner() ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }
}
