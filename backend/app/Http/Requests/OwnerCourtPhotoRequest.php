<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OwnerCourtPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Sélectionnez une photo du terrain.',
            'photo.image' => 'Le fichier doit être une image.',
            'photo.mimes' => 'Seuls les formats JPG, PNG et WEBP sont acceptés.',
            'photo.max' => 'La photo ne doit pas dépasser 2 Mo.',
        ];
    }
}
