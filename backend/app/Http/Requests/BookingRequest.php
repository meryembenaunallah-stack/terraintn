<?php

namespace App\Http\Requests;

use App\Models\Court;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class BookingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $emails = $this->input('match_emails');
        if (is_string($emails)) {
            // Le formulaire Blade envoie les adresses dans un seul champ, séparées par des virgules.
            $this->merge([
                'match_emails' => array_values(array_filter(array_map(
                    fn (string $email): string => mb_strtolower(trim($email)),
                    explode(',', $emails)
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
            'court_id' => ['sometimes', 'required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'is_open' => ['sometimes', 'boolean'],
            'match_mode' => ['nullable', 'in:solo,open,closed'],
            'players_present' => ['nullable', 'integer', 'between:1,14'],
            'players_needed' => ['nullable', 'integer', 'between:1,14'],
            'level' => ['nullable', 'in:beginner,intermediate,advanced'],
            'min_players' => ['nullable', 'integer', 'between:2,14'],
            // Les invitations ne sont permises que pour un match et sont limitées à 14 adresses.
            'match_emails' => ['nullable', 'array', 'max:14'],
            'match_emails.*' => ['email', 'max:255', 'distinct:ignore_case'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $mode = $this->input('match_mode', $this->boolean('is_open') ? 'open' : 'solo');
            if ($mode === 'solo') {
                return;
            }

            $present = $this->input('players_present');
            $needed = $this->input('players_needed');
            $courtId = $this->input('court_id');

            if (! is_numeric($present) || ! is_numeric($needed) || ! is_numeric($courtId)) {
                foreach (['players_present', 'players_needed', 'level'] as $required) {
                    if (blank($this->input($required))) {
                        $validator->errors()->add($required, 'Ce champ est obligatoire pour un match.');
                    }
                }

                return;
            }

            $court = Court::query()->with('sport')->find($courtId);

            if ($court && (int) $present + (int) $needed > $court->sport->max_players) {
                $validator->errors()->add(
                    'players_needed',
                    'Le nombre de joueurs présents et recherchés dépasse la capacité de ce sport.'
                );
            }

            $total = (int) $present + (int) $needed;
            if ($court) {
                $sportName = mb_strtolower(trim((string) $court->sport->name));
                if (str_contains($sportName, 'padel') && $total !== 4) {
                    $validator->errors()->add('players_needed', 'Une partie de padel doit compter exactement 4 joueurs au total.');
                }
                if (str_contains($sportName, 'tennis') && ! in_array($total, [2, 4], true)) {
                    $validator->errors()->add('players_needed', 'Une partie de tennis doit compter 2 ou 4 joueurs au total.');
                }
            }
            if ($this->filled('min_players') && ((int) $this->input('min_players') < 2 || (int) $this->input('min_players') > $total)) {
                $validator->errors()->add('min_players', 'Le minimum de joueurs doit être compris entre 2 et la capacité du match.');
            }
        });
    }
}
