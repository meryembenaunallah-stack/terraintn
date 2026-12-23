<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MatchInvitationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Accepte les formats utilisés par les formulaires/API puis uniformise les adresses avant validation.
        $emails = $this->input('emails');
        if (is_string($emails) && str_contains($emails, ',')) {
            $emails = explode(',', $emails);
        }
        if (is_string($emails)) {
            $emails = [$emails];
        }
        if (! is_array($emails) && is_string($this->input('email'))) {
            $emails = [$this->input('email')];
        }
        if (is_array($emails)) {
            $this->merge([
                'emails' => array_values(array_unique(array_map(
                    fn ($email) => is_string($email) ? mb_strtolower(trim($email)) : $email,
                    $emails
                ))),
            ]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Une requête doit contenir au moins une adresse valide; le message est facultatif.
            'emails' => ['required', 'array', 'min:1', 'max:14'],
            'emails.*' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
