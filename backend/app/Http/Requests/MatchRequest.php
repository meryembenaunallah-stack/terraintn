<?php

namespace App\Http\Requests;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class MatchRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['match_mode' => $this->input('match_mode', 'open')]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'players_present' => ['required_unless:match_mode,solo', 'nullable', 'integer', 'between:1,14'],
            'players_needed' => ['required_unless:match_mode,solo', 'nullable', 'integer', 'between:1,14'],
            'level' => ['required_unless:match_mode,solo', 'nullable', 'in:beginner,intermediate,advanced'],
            'match_mode' => ['required', 'in:solo,open,closed'],
            'min_players' => ['nullable', 'integer', 'between:2,14'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('match_mode') === 'solo') {
                return;
            }

            $present = $this->input('players_present');
            $needed = $this->input('players_needed');
            $booking = $this->route('booking');

            if (! is_numeric($present) || ! is_numeric($needed) || ! $booking instanceof Booking) {
                return;
            }

            $booking->loadMissing('court.sport');

            if ((int) $present + (int) $needed > $booking->court->sport->max_players) {
                $validator->errors()->add(
                    'players_needed',
                    'Le nombre de joueurs présents et recherchés dépasse la capacité de ce sport.'
                );
            }

            if ((int) $needed < $booking->players()->count()) {
                $validator->errors()->add(
                    'players_needed',
                    'Le nombre de places recherchées ne peut pas être inférieur aux joueurs déjà inscrits.'
                );
            }

            $total = (int) $present + (int) $needed;
            $sportName = mb_strtolower(trim((string) $booking->court->sport->name));
            if (str_contains($sportName, 'padel') && $total !== 4) {
                $validator->errors()->add('players_needed', 'Une partie de padel doit compter exactement 4 joueurs au total.');
            }
            if (str_contains($sportName, 'tennis') && ! in_array($total, [2, 4], true)) {
                $validator->errors()->add('players_needed', 'Une partie de tennis doit compter 2 ou 4 joueurs au total.');
            }
            if ($this->filled('min_players') && (int) $this->input('min_players') > $total) {
                $validator->errors()->add('min_players', 'Le minimum de joueurs ne peut pas dépasser la capacité du match.');
            }
        });
    }
}
