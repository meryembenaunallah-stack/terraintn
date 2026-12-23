<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\City;
use App\Models\Club;
use App\Models\Court;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class PlayerScenarioSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Le seeder PlayerScenarioSeeder contient uniquement des données de démonstration.');
        }
        $this->call(TerrainTnSeeder::class);

        $owner = User::query()->where('email', 'owner1@terrain.tn')->firstOrFail();
        $player1 = User::query()->where('email', 'player1@terrain.tn')->firstOrFail();
        $city = City::query()->where('name', 'Tunis')->firstOrFail();
        $sport = Sport::query()->where('name', 'Football à 5')->firstOrFail();

        $club = $owner->clubs()->updateOrCreate(
            ['name' => 'TerrainTN Scénario Joueur'],
            [
                'city_id' => $city->id,
                'address' => 'Avenue du Scénario, Tunis',
                'phone' => '23123456',
                'description' => 'Club de démonstration pour le scénario joueur et propriétaire.',
                'amenities' => ['parking', 'vestiaires'],
                'opening_days' => [1, 2, 3, 4, 5, 6, 7],
                'opening_hours' => [
                    'weekdays' => ['open' => '07:00', 'close' => '23:00'],
                    'weekend' => ['open' => '07:00', 'close' => '23:00'],
                ],
                'cancellation_hours' => 24,
                'status' => 'published',
                'onboarding_step' => 5,
            ]
        );

        $court = $club->courts()->updateOrCreate(
            ['name' => 'Terrain de démonstration'],
            [
                'sport_id' => $sport->id,
                'surface' => 'gazon synthétique',
                'price_per_hour' => 100,
                'is_indoor' => false,
                'has_lighting' => true,
                'has_parking' => true,
                'open_time' => '07:00',
                'close_time' => '23:00',
                'slot_duration' => 60,
                'promo_percent' => null,
                'promo_from' => null,
                'promo_to' => null,
                'payment_mode' => 'on_site',
                'is_active' => true,
            ]
        );

        $today = today();
        $this->upsertBooking($player1, $court, 'SCENARIO-P1-UPCOMING', [
            'date' => $today->copy()->addDays(3)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'price' => 100,
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
            'payment_ref' => 'SCENARIO-P1-UPCOMING',
            'source' => 'online',
            'paid_at' => null,
            'is_open' => true,
            'match_mode' => 'open',
            'players_present' => 6,
            'players_needed' => 4,
            'min_players' => 8,
            'level' => 'intermediate',
        ]);

        $this->upsertBooking($player1, $court, 'SCENARIO-P1-REVIEW-PENDING', [
            'date' => $today->copy()->subDays(3)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'price' => 100,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_ref' => 'SCENARIO-P1-REVIEW-PENDING',
            'source' => 'online',
            'paid_at' => now()->subDays(3),
            'is_open' => false,
        ]);

        $reviewedBooking = $this->upsertBooking($player1, $court, 'SCENARIO-P1-REVIEWED', [
            'date' => $today->copy()->subDays(5)->toDateString(),
            'start_time' => '11:00',
            'end_time' => '12:00',
            'price' => 100,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_ref' => 'SCENARIO-P1-REVIEWED',
            'source' => 'online',
            'paid_at' => now()->subDays(5),
            'is_open' => false,
        ]);
        $reviewedBooking->review()->updateOrCreate([], [
            'rating' => 5,
            'comment' => 'Très bonne expérience sur ce terrain.',
            'owner_reply' => 'Merci pour votre retour, à bientôt !',
            'owner_replied_at' => now()->subDays(4),
        ]);

        $this->upsertBooking($player1, $court, 'SCENARIO-P1-CANCELLED', [
            'date' => $today->copy()->addDays(5)->toDateString(),
            'start_time' => '13:00',
            'end_time' => '14:00',
            'price' => 100,
            'status' => 'cancelled',
            'cancelled_by' => 'owner',
            'cancel_reason' => 'Fermeture exceptionnelle du club.',
            'cancelled_at' => now(),
            'refunded_at' => now(),
            'payment_status' => 'paid',
            'payment_ref' => 'SCENARIO-P1-CANCELLED',
            'source' => 'online',
            'paid_at' => now()->subDay(),
            'is_open' => false,
        ]);

        $secondFavorite = Club::query()
            ->where('owner_id', $owner->id)
            ->where('name', 'Atlas Padel Tunis')
            ->firstOrFail();
        $player1->favoriteClubs()->sync([$club->id, $secondFavorite->id]);
    }

    private function upsertBooking(User $player, Court $court, string $key, array $attributes): Booking
    {
        $attributes['court_id'] = $court->id;

        return $player->bookings()->updateOrCreate(
            ['payment_ref' => $key],
            $attributes
        );
    }
}
