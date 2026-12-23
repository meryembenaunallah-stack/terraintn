<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OwnerOnboardingPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:logo,photo'],
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'kind.required' => 'Choisissez le type d’image à envoyer.',
            'kind.in' => 'Le type d’image est invalide.',
            'file.required' => 'Sélectionnez une image.',
            'file.image' => 'Le fichier doit être une image.',
            'file.mimes' => 'Seuls les formats JPG, PNG et WEBP sont acceptés.',
            'file.max' => 'L’image ne doit pas dépasser 2 Mo.',
        ];
    }
}
