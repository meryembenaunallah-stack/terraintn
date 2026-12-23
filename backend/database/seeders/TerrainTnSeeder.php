<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\CourtBlock;
use App\Models\Sport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use RuntimeException;
use Illuminate\Support\Str;

class TerrainTnSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Le seeder TerrainTnSeeder contient uniquement des données de démonstration.');
        }
        $cities = collect(['Tunis', 'Sousse', 'Sfax', 'Nabeul', 'Monastir'])
            ->mapWithKeys(fn (string $name) => [$name => City::firstOrCreate(['name' => $name])]);

        $sports = collect([
            'Padel' => ['min_players' => 4, 'max_players' => 4],
            'Football à 5' => ['min_players' => 6, 'max_players' => 10],
            'Football à 7' => ['min_players' => 8, 'max_players' => 14],
            'Tennis' => ['min_players' => 2, 'max_players' => 4],
        ])->mapWithKeys(fn (array $limits, string $name) => [
            $name => Sport::updateOrCreate(['name' => $name], $limits),
        ]);

        $owners = collect(range(1, 3))->map(fn (int $number) => User::updateOrCreate(
            ['email' => "owner{$number}@terrain.tn"],
            [
                'name' => "Propriétaire {$number}",
                'phone' => '2100000'.(string) $number,
                'role' => 'owner',
                'password' => 'password',
                'onboarding_completed_at' => now(),
            ]
        ));

        User::updateOrCreate(
            ['email' => 'owner4@terrain.tn'],
            [
                'name' => 'Propriétaire sans club',
                'phone' => '21000004',
                'role' => 'owner',
                'password' => 'password',
                'onboarding_completed_at' => null,
            ]
        );

        $players = collect(range(1, 10))->map(fn (int $number) => User::firstOrCreate(
            ['email' => "player{$number}@terrain.tn"],
            ['name' => "Joueur {$number}", 'phone' => '220000'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'role' => 'player', 'password' => 'password']
        ));

        $clubDefinitions = [
            ['Atlas Padel Tunis', 'Tunis', 0],
            ['Carthage Sports', 'Tunis', 0],
            ['Sousse Arena', 'Sousse', 1],
            ['Sahel Tennis Club', 'Monastir', 1],
            ['Sfax Five', 'Sfax', 2],
            ['Nabeul Sport Center', 'Nabeul', 2],
            ['Medina Courts', 'Sousse', 0],
            ['La Marsa Padel Hub', 'Tunis', 0],
            ['Hammamet Active Center', 'Nabeul', 1],
            ['Ariana Five Arena', 'Tunis', 2],
            ['Bizerte Horizon Sports', 'Tunis', 0],
            ['Monastir Sports Park', 'Monastir', 1],
            ['Sfax Olympique', 'Sfax', 2],
            ['Kantaoui Racquet Club', 'Sousse', 0],
            ['Nabeul Rally Club', 'Nabeul', 1],
        ];

        $clubs = collect($clubDefinitions)->map(fn (array $club, int $index) => $owners[$club[2]]->clubs()->updateOrCreate(
            ['name' => $club[0]],
            [
                'city_id' => $cities[$club[1]]->id,
                'address' => 'Avenue principale, '.$club[1],
                'phone' => '230000'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'description' => 'Centre sportif convivial à '.$club[1].'.',
                'amenities' => ['parking', 'vestiaires', 'sanitaires'],
                'opening_days' => [1, 2, 3, 4, 5, 6, 7],
                'opening_hours' => [
                    'weekdays' => ['open' => '07:00', 'close' => '23:00'],
                    'weekend' => ['open' => '08:00', 'close' => '23:00'],
                ],
                'cancellation_hours' => 24,
                'status' => 'published',
                'onboarding_step' => 5,
            ]
        ));

        $courtDefinitions = [
            ['Padel', 'gazon synthétique', 60, true],
            ['Padel', 'moquette', 90, false],
            ['Football à 5', 'gazon synthétique', 60, false],
            ['Football à 5', 'gazon naturel', 90, true],
            ['Football à 7', 'gazon synthétique', 90, true],
            ['Football à 7', 'gazon naturel', 60, false],
            ['Tennis', 'terre battue', 60, true],
            ['Tennis', 'résine', 90, false],
            ['Padel', 'gazon synthétique', 60, false],
            ['Football à 5', 'gazon naturel', 90, false],
            ['Football à 7', 'gazon synthétique', 60, true],
            ['Tennis', 'résine', 60, false],
            ['Padel', 'moquette', 90, true],
            ['Football à 5', 'gazon synthétique', 60, true],
            ['Football à 7', 'gazon naturel', 90, false],
            ['Tennis', 'terre battue', 60, false],
            ['Padel', 'gazon synthétique', 90, true],
            ['Football à 5', 'gazon synthétique', 60, true],
            ['Tennis', 'résine', 60, false],
            ['Football à 7', 'gazon naturel', 90, true],
            ['Padel', 'moquette', 60, false],
            ['Tennis', 'terre battue', 90, true],
            ['Football à 5', 'gazon naturel', 90, false],
            ['Football à 7', 'gazon synthétique', 60, true],
            ['Padel', 'gazon synthétique', 60, false],
            ['Tennis', 'résine', 90, true],
            ['Football à 5', 'gazon synthétique', 90, false],
            ['Football à 7', 'gazon naturel', 60, false],
            ['Padel', 'moquette', 90, true],
            ['Tennis', 'terre battue', 60, true],
            ['Football à 5', 'gazon naturel', 60, true],
            ['Football à 7', 'gazon synthétique', 90, false],
        ];

        $courts = collect($courtDefinitions)->map(function (array $definition, int $index) use ($clubs, $sports): Court {
            $isPromo = $index % 3 === 0;
            $clubIndex = $index < 16
                ? $index % 7
                : 7 + (($index - 16) % ($clubs->count() - 7));

            return $clubs[$clubIndex]->courts()->updateOrCreate(
                ['name' => 'Terrain '.($index + 1)],
                [
                    'sport_id' => $sports[$definition[0]]->id,
                    'surface' => $definition[1],
                    'price_per_hour' => 35 + ($index % 8) * 7,
                    'is_indoor' => $definition[3],
                    'has_lighting' => $index % 2 === 0,
                    'has_parking' => $index % 3 !== 1,
                    'open_time' => '07:00',
                    'close_time' => '23:00',
                    'slot_duration' => $definition[2],
                    'promo_percent' => $isPromo ? 15 : null,
                    'promo_from' => $isPromo ? '14:00' : null,
                    'promo_to' => $isPromo ? '17:00' : null,
                    'payment_mode' => $index % 3 === 0 ? 'on_site' : 'online',
                    'is_active' => true,
                ]
            );
        });

        $baseDate = today();
        foreach ($courts as $courtIndex => $court) {
            foreach ([-10, 2, 6] as $dateIndex => $dayOffset) {
                $date = $baseDate->copy()->addDays($dayOffset);
                $start = ['09:00', '11:00', '14:00'][$dateIndex];
                $end = Carbon::parse($start)->addMinutes($court->slot_duration)->format('H:i');
                $combination = $courtIndex + $dateIndex;
                $cancelled = $combination % 7 === 0;
                $cancelledBy = $cancelled
                    ? ($combination % 14 === 0 ? 'owner' : 'player')
                    : null;
                $noShow = ! $cancelled && $dayOffset < 0 && $courtIndex % 3 === 0;
                $status = $cancelled ? 'cancelled' : 'confirmed';
                $paymentStatus = $court->payment_mode === 'on_site' ? 'unpaid' : 'paid';
                $open = $status === 'confirmed'
                    && $dayOffset > 0
                    && $combination % 4 === 0;
                $player = $players[($courtIndex + $dateIndex) % $players->count()];
                $price = round((float) $court->price_per_hour * ($court->slot_duration / 60) * ($dateIndex === 2 ? 0.85 : 1), 3);
                $present = null;
                $needed = null;
                $share = null;
                $organizerShare = null;
                $minPlayers = null;
                if ($open) {
                    $court->loadMissing('sport');
                    $sportName = mb_strtolower((string) $court->sport->name);
                    if (str_contains($sportName, 'padel')) {
                        $total = 4;
                    } elseif (str_contains($sportName, 'tennis')) {
                        $total = 4;
                    } else {
                        $total = (int) $court->sport->max_players;
                        $total = max((int) $court->sport->min_players, $total);
                    }
                    $present = (int) max(1, round($total * 0.4));
                    $needed = $total - $present;
                    $rounding = (float) config('terrain.share_rounding', 0.1);
                    $share = round(ceil(($price / $total) / $rounding) * $rounding, 3);
                    $organizerShare = round($price - ($share * $needed), 3);
                    $minPlayers = min(
                        $total,
                        max(2, (int) ceil($total * (float) config('terrain.match_min_ratio', 0.8)))
                    );
                }
                $bookingAttributes = [
                    'end_time' => $end,
                    'price' => $price,
                    'status' => $status,
                    'cancelled_by' => $cancelledBy,
                    'cancel_reason' => $cancelled ? ($cancelledBy === 'owner' ? 'Fermeture exceptionnelle.' : 'Changement de programme.') : null,
                    'payment_status' => $paymentStatus,
                    'source' => 'online',
                    'payment_ref' => Str::upper(Str::random(12)),
                    'paid_at' => $paymentStatus === 'paid' ? now()->subDays(2) : null,
                    'no_show_at' => $noShow ? now()->subDays(2) : null,
                    'cancelled_at' => $cancelled ? now() : null,
                    'refunded_at' => $cancelled && $paymentStatus === 'paid' ? now() : null,
                    'is_open' => $open,
                    'match_mode' => $open ? 'open' : 'solo',
                    'players_present' => $present,
                    'players_needed' => $needed,
                    'share_per_player' => $share,
                    'organizer_share' => $organizerShare,
                    'min_players' => $minPlayers,
                    'level' => $open ? ['beginner', 'intermediate', 'advanced'][$courtIndex % 3] : null,
                ];
                $booking = Booking::query()
                    ->where('court_id', $court->id)
                    ->whereDate('date', $date->toDateString())
                    ->where('start_time', $start)
                    ->first();

                if ($booking) {
                    $booking->fill($bookingAttributes)->save();
                } else {
                    $booking = $player->bookings()->create(array_merge(
                        [
                            'court_id' => $court->id,
                            'date' => $date->toDateString(),
                            'start_time' => $start,
                        ],
                        $bookingAttributes
                    ));
                }

                if ($open) {
                    $booking->players()->syncWithoutDetaching([
                        $players[($courtIndex + $dateIndex + 1) % $players->count()]->id,
                    ]);
                }

                if ($dayOffset < 0 && ! $cancelled) {
                    $booking->review()->updateOrCreate([], [
                        'rating' => ($courtIndex % 5) + 1,
                        'comment' => 'Bonne expérience, terrain bien entretenu.',
                        'owner_reply' => $courtIndex % 2 === 0 ? 'Merci pour votre retour, au plaisir de vous revoir !' : null,
                        'owner_replied_at' => $courtIndex % 2 === 0 ? now()->subDays(2) : null,
                    ]);
                }
            }
        }

        $walkInCourt = $courts->first();
        $walkInDate = $baseDate->copy()->addDays(4);
        $walkInBookingExists = $walkInCourt->bookings()
            ->whereDate('date', $walkInDate->toDateString())
            ->where('start_time', '21:00')
            ->exists();
        if (! $walkInBookingExists) {
            $walkInCourt->bookings()->create([
                'date' => $walkInDate->toDateString(),
                'start_time' => '21:00',
                'user_id' => null,
                'customer_name' => 'Client sur place',
                'customer_phone' => '23123456',
                'source' => 'walk_in',
                'end_time' => Carbon::parse('21:00')->addMinutes($walkInCourt->slot_duration)->format('H:i'),
                'price' => round((float) $walkInCourt->price_per_hour * ($walkInCourt->slot_duration / 60), 3),
                'status' => 'confirmed',
                'payment_ref' => 'LOCAL-'.Str::upper(Str::random(12)),
                'paid_at' => null,
                'is_open' => false,
            ]);
        }

        $blockExists = CourtBlock::query()
            ->where('court_id', $walkInCourt->id)
            ->whereDate('date', $walkInDate->toDateString())
            ->where('start_time', '18:00')
            ->exists();
        if (! $blockExists) {
            CourtBlock::create([
                'court_id' => $walkInCourt->id,
                'date' => $walkInDate->toDateString(),
                'start_time' => '18:00',
                'end_time' => '19:00',
                'reason' => 'Entretien du terrain',
            ]);
        }

        foreach ($players as $playerIndex => $player) {
            $player->favoriteClubs()->syncWithoutDetaching([
                $clubs[$playerIndex % $clubs->count()]->id,
                $clubs[($playerIndex + 2) % $clubs->count()]->id,
            ]);
        }
    }
}
