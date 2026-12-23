<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\Sport;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Database\Seeders\TerrainTnSeeder;
use Tests\TestCase;

class PlayerDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2030-01-15 08:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_keys_have_empty_values_when_the_player_has_no_activity(): void
    {
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)
            ->getJson('/api/v1/player/dashboard')
            ->assertOk()
            ->assertJsonPath('next_booking', null)
            ->assertJsonPath('stats.matches_played_this_month', 0)
            ->assertJsonPath('stats.spent_this_month', 0)
            ->assertJsonPath('stats.upcoming_count', 0)
            ->assertJsonCount(0, 'open_matches')
            ->assertJsonPath('reviews_to_write_count', 0)
            ->assertJsonCount(0, 'favorites');
    }

    public function test_dashboard_returns_the_next_confirmed_booking_in_booking_summary_format(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $later = $this->makeBooking($player, $court, '2030-01-20', '10:00', '11:00');
        $next = $this->makeBooking($player, $court, '2030-01-16', '09:00', '10:00');
        $this->makeBooking($player, $court, '2030-01-16', '08:00', '09:00', ['status' => 'cancelled']);

        $this->actingAs($player)
            ->getJson('/api/v1/player/dashboard')
            ->assertOk()
            ->assertJsonPath('next_booking.id', $next->id)
            ->assertJsonPath('next_booking.status', 'confirmed')
            ->assertJsonPath('next_booking.court.name', $court->name)
            ->assertJsonPath('next_booking.court.club.name', $court->club->name)
            ->assertJsonPath('next_booking.court.club.city', $court->club->city->name)
            ->assertJsonPath('next_booking.payment_status', 'paid')
            ->assertJsonStructure([
                'next_booking' => [
                    'id', 'user_id', 'date', 'start_time', 'end_time', 'price',
                    'payment_status', 'cancellation_hours', 'cancel_deadline',
                    'can_cancel', 'can_move', 'court' => ['id', 'name', 'club', 'sport'],
                ],
            ]);

        $this->assertNotSame($later->id, $next->id);
    }

    public function test_dashboard_monthly_stats_include_finished_joined_matches_and_confirmed_spend(): void
    {
        $court = $this->makeCourt();
        $otherCourt = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $organizer = User::factory()->create(['role' => 'player']);

        $this->makeBooking($player, $court, '2030-01-10', '08:00', '09:00', ['price' => 33.333]);
        $this->makeBooking($player, $court, '2030-01-16', '10:00', '11:00', ['price' => 55.555]);
        $this->makeBooking($player, $court, '2030-01-17', '10:00', '11:00', [
            'status' => 'cancelled',
            'price' => 90,
        ]);
        $this->makeBooking($player, $court, '2029-12-30', '08:00', '09:00', ['price' => 100]);

        $joinedMatch = $this->makeBooking($organizer, $otherCourt, '2030-01-12', '08:00', '09:00', [
            'is_open' => true,
            'players_present' => 1,
            'players_needed' => 2,
            'level' => 'beginner',
        ]);
        $joinedMatch->players()->attach($player->id);

        $this->actingAs($player)
            ->getJson('/api/v1/player/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.matches_played_this_month', 2)
            ->assertJsonPath('stats.spent_this_month', 88.888)
            ->assertJsonPath('stats.upcoming_count', 1);
    }

    public function test_dashboard_open_matches_are_limited_joinable_and_filtered_by_default_city(): void
    {
        $city = City::create(['name' => 'Tunis dashboard']);
        $otherCity = City::create(['name' => 'Sousse dashboard']);
        $player = User::factory()->create(['role' => 'player', 'default_city_id' => $city->id]);
        $organizer = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $openMatches = collect(range(1, 4))->map(function (int $number) use ($city, $organizer): Booking {
            $court = $this->makeCourt($city);

            return $this->makeBooking($organizer, $court, '2030-01-16', sprintf('%02d:00', 8 + $number), sprintf('%02d:00', 9 + $number), [
                'is_open' => true,
                'players_present' => 1,
                'players_needed' => 2,
                'level' => 'beginner',
            ]);
        });
        $joinedMatch = $openMatches->first();
        $joinedMatch->players()->attach($player->id);

        $ownCourt = $this->makeCourt($city);
        $ownMatch = $this->makeBooking($player, $ownCourt, '2030-01-16', '14:00', '15:00', [
            'is_open' => true,
            'players_present' => 1,
            'players_needed' => 2,
            'level' => 'intermediate',
        ]);

        $fullCourt = $this->makeCourt($city);
        $fullMatch = $this->makeBooking($organizer, $fullCourt, '2030-01-16', '15:00', '16:00', [
            'is_open' => true,
            'players_present' => 1,
            'players_needed' => 1,
            'level' => 'advanced',
        ]);
        $fullMatch->players()->attach($otherPlayer->id);

        $otherCityCourt = $this->makeCourt($otherCity);
        $otherCityMatch = $this->makeBooking($organizer, $otherCityCourt, '2030-01-16', '16:00', '17:00', [
            'is_open' => true,
            'players_present' => 1,
            'players_needed' => 2,
            'level' => 'beginner',
        ]);

        $response = $this->actingAs($player)->getJson('/api/v1/player/dashboard')->assertOk();
        $matches = $response->json('open_matches');

        $this->assertCount(3, $matches);
        $this->assertNotContains($joinedMatch->id, array_column($matches, 'id'));
        $this->assertNotContains($ownMatch->id, array_column($matches, 'id'));
        $this->assertNotContains($fullMatch->id, array_column($matches, 'id'));
        $this->assertNotContains($otherCityMatch->id, array_column($matches, 'id'));
        $this->assertSame(
            [$openMatches[1]->id, $openMatches[2]->id, $openMatches[3]->id],
            array_column($matches, 'id')
        );
        $this->assertFalse($matches[0]['can_cancel']);
        $this->assertFalse($matches[0]['can_move']);
    }

    public function test_dashboard_counts_only_completed_reservations_waiting_for_a_review(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $awaitingReview = $this->makeBooking($player, $court, '2029-12-30', '08:00', '09:00');
        $reviewed = $this->makeBooking($player, $court, '2029-12-30', '10:00', '11:00');
        $reviewed->review()->create(['rating' => 5, 'comment' => 'Très bien.']);
        $this->makeBooking($player, $court, '2030-01-16', '08:00', '09:00');

        $this->actingAs($player)
            ->getJson('/api/v1/player/dashboard')
            ->assertOk()
            ->assertJsonPath('reviews_to_write_count', 1);

        $this->assertDatabaseHas('bookings', ['id' => $awaitingReview->id]);
    }

    public function test_dashboard_favorites_include_the_next_slot_at_least_24_hours_ahead(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $todayCourt = $this->makeCourt(null, ['open_time' => '08:00', 'close_time' => '12:00']);
        $tomorrowCourt = $this->makeCourt(null, ['open_time' => '08:00', 'close_time' => '09:00']);
        $player->favoriteClubs()->attach([$todayCourt->club_id, $tomorrowCourt->club_id]);
        $blocker = User::factory()->create(['role' => 'player']);
        $this->makeBooking($blocker, $todayCourt, '2030-01-15', '09:00', '10:00');

        $response = $this->actingAs($player)->getJson('/api/v1/player/dashboard')->assertOk();
        $favorites = collect($response->json('favorites'))->keyBy('id');

        $this->assertSame([
            'date' => '2030-01-16',
            'start_time' => '08:00',
            'court_id' => $todayCourt->id,
            'price' => 60,
        ], $favorites[$todayCourt->club_id]['next_free_slot']);
        $this->assertSame([
            'date' => '2030-01-16',
            'start_time' => '08:00',
            'court_id' => $tomorrowCourt->id,
            'price' => 60,
        ], $favorites[$tomorrowCourt->club_id]['next_free_slot']);
    }

    public function test_seeded_player_one_sees_a_next_booking_and_monthly_figures(): void
    {
        $this->seed(TerrainTnSeeder::class);
        $player = User::query()->where('email', 'player1@terrain.tn')->firstOrFail();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $expectedSpend = (float) $player->bookings()
            ->where('status', 'confirmed')
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->sum('price');
        $upcomingBookings = Booking::query()
            ->where('user_id', $player->id)
            ->where('status', 'confirmed')
            ->where(fn ($query) => $query
                ->whereDate('date', '>', today())
                ->orWhere(fn ($todayQuery) => $todayQuery
                    ->whereDate('date', today())
                    ->where('start_time', '>', now()->format('H:i:s'))));
        $expectedNextBooking = (clone $upcomingBookings)
            ->orderBy('date')
            ->orderBy('start_time')
            ->firstOrFail();
        $expectedUpcomingCount = (clone $upcomingBookings)->count();
        $monthToDate = now()->toDateString();
        $completedInMonth = fn () => Booking::query()
            ->where('status', 'confirmed')
            ->whereBetween('date', [$monthStart, $monthToDate])
            ->where(fn ($query) => $query
                ->whereDate('date', '<', today())
                ->orWhere(fn ($todayQuery) => $todayQuery
                    ->whereDate('date', today())
                    ->where('end_time', '<=', now()->format('H:i:s'))));
        $expectedPlayedCount = $completedInMonth()->where('user_id', $player->id)->count()
            + $completedInMonth()
                ->whereHas('players', fn ($query) => $query->whereKey($player->id))
                ->where('user_id', '!=', $player->id)
                ->count();

        $this->actingAs($player)
            ->getJson('/api/v1/player/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'next_booking' => ['id', 'date', 'start_time', 'court'],
                'stats' => ['matches_played_this_month', 'spent_this_month', 'upcoming_count'],
            ])
            ->assertJsonPath('next_booking.id', $expectedNextBooking->id)
            ->assertJsonPath('stats.matches_played_this_month', $expectedPlayedCount)
            ->assertJsonPath('stats.spent_this_month', round($expectedSpend, 3))
            ->assertJsonPath('stats.upcoming_count', $expectedUpcomingCount);
    }

    private function makeCourt(?City $city = null, array $courtOverrides = []): Court
    {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create(['role' => 'owner']);
        $city ??= City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'max_players' => 4]);
        $club = $owner->clubs()->create([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'status' => 'published',
        ]);

        return $club->courts()->create(array_merge([
            'sport_id' => $sport->id,
            'name' => 'Terrain '.$suffix,
            'surface' => 'Gazon',
            'price_per_hour' => 60,
            'open_time' => '08:00',
            'close_time' => '12:00',
            'slot_duration' => 60,
            'is_active' => true,
        ], $courtOverrides));
    }

    private function makeBooking(
        User $player,
        Court $court,
        string $date,
        string $startTime,
        string $endTime,
        array $overrides = []
    ): Booking {
        return $player->bookings()->create(array_merge([
            'court_id' => $court->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'price' => 60,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_ref' => 'DASH-'.Str::upper(Str::random(16)),
        ], $overrides));
    }
}
