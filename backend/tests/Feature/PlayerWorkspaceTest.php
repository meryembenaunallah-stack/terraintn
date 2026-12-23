<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\Sport;
use App\Models\User;
use App\Services\BookingService;
use App\Services\MatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlayerWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_closing_a_match_notifies_the_club_owner_with_its_booking_id(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $guest = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $organizer, '2030-01-02', '08:00');
        $matches = app(MatchService::class);
        $matches->open($booking, $organizer, 1, 2, 'beginner');
        $matches->join($booking, $guest);

        $matches->close($booking, $organizer);

        $notification = AppNotification::query()
            ->where('user_id', $court->club->owner_id)
            ->where('type', 'match.closed')
            ->firstOrFail();
        $this->assertSame($booking->id, $notification->data['booking_id']);
        $this->assertStringContainsString('fermé', $notification->body);
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
        ]);
    }

    public function test_leaving_a_match_notifies_its_organizer_with_the_booking_id(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $guest = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $organizer, '2030-01-02', '08:00');
        $matches = app(MatchService::class);
        $matches->open($booking, $organizer, 1, 2, 'beginner');
        $matches->join($booking, $guest);

        $matches->leave($booking, $guest);

        $notification = AppNotification::query()
            ->where('user_id', $organizer->id)
            ->where('type', 'match.left')
            ->firstOrFail();
        $this->assertSame($booking->id, $notification->data['booking_id']);
        $this->assertStringContainsString($guest->name, $notification->body);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $court->club->owner_id,
            'type' => 'match.left',
        ]);
        $this->assertDatabaseMissing('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
        ]);
    }

    public function test_player_can_join_and_leave_a_match_with_fixed_share_and_notifications(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $guest = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $organizer, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $organizer, 1, 3, 'beginner');

        $this->actingAs($guest)
            ->postJson('/api/v1/matches/'.$booking->id.'/players')
            ->assertOk()
            ->assertJsonPath('booking.players_count', 1)
            ->assertJsonPath('booking.share_per_player', 12.5);

        $joinedNotification = AppNotification::query()
            ->where('user_id', $organizer->id)
            ->where('type', 'match.joined')
            ->firstOrFail();
        $this->assertSame($booking->id, $joinedNotification->data['booking_id']);

        $this->deleteJson('/api/v1/matches/'.$booking->id.'/players')
            ->assertOk()
            ->assertJsonPath('booking.players_count', 0)
        ->assertJsonPath('booking.share_per_player', 12.5);

        $leftNotification = AppNotification::query()
            ->where('user_id', $organizer->id)
            ->where('type', 'match.left')
            ->firstOrFail();
        $this->assertSame($booking->id, $leftNotification->data['booking_id']);
        $this->assertDatabaseMissing('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $guest->id,
        ]);
    }

    public function test_marking_a_booking_paid_notifies_its_player_but_not_walk_ins(): void
    {
        $court = $this->makeCourt(['payment_mode' => 'on_site']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        $walkIn = $this->makeWalkInBooking($court);
        $service = app(BookingService::class);

        $service->markPaid($booking, $court->club->owner);
        $service->markPaid($walkIn, $court->club->owner);

        $notification = AppNotification::query()
            ->where('user_id', $player->id)
            ->where('type', 'booking.paid')
            ->firstOrFail();
        $this->assertSame($booking->id, $notification->data['booking_id']);
        $this->assertSame(1, AppNotification::query()->where('type', 'booking.paid')->count());
    }

    public function test_marking_a_no_show_notifies_the_player_with_its_booking_id(): void
    {
        $court = $this->makeCourt(['payment_mode' => 'on_site']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        Carbon::setTestNow(Carbon::parse('2030-01-02 10:00:00'));

        app(BookingService::class)->markNoShow($booking, $court->club->owner);

        $notification = AppNotification::query()
            ->where('user_id', $player->id)
            ->where('type', 'booking.no_show')
            ->firstOrFail();
        $this->assertSame($booking->id, $notification->data['booking_id']);
        $this->assertStringContainsString('absence', Str::lower($notification->body));
    }

    public function test_booking_list_filters_by_tab_club_sport_dates_and_reviewability(): void
    {
        $firstCourt = $this->makeCourt();
        $secondCourt = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $firstUpcoming = app(BookingService::class)->book($firstCourt, $player, '2030-01-02', '08:00');
        $secondUpcoming = app(BookingService::class)->book($firstCourt, $player, '2030-01-03', '08:00');
        $otherSportUpcoming = app(BookingService::class)->book($secondCourt, $player, '2030-01-02', '08:00');
        $pastReviewable = $this->makeBooking($player, $firstCourt, '2029-12-31', '06:00', '07:00');
        $pastReviewed = $this->makeBooking($player, $firstCourt, '2029-12-31', '07:00', '08:00');
        $pastReviewed->review()->create(['rating' => 5]);
        $cancelled = $this->makeBooking($player, $firstCourt, '2030-01-04', '08:00', '09:00', 'cancelled');

        $this->actingAs($player)
            ->getJson('/api/v1/bookings?tab=upcoming')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['id' => $firstUpcoming->id])
            ->assertJsonFragment(['id' => $secondUpcoming->id])
            ->assertJsonFragment(['id' => $otherSportUpcoming->id]);

        $this->getJson('/api/v1/bookings?tab=past')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $pastReviewable->id])
            ->assertJsonFragment(['id' => $pastReviewed->id]);

        $this->getJson('/api/v1/bookings?tab=cancelled')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cancelled->id);

        $this->getJson('/api/v1/bookings?club='.$firstCourt->club_id)
            ->assertOk()
            ->assertJsonCount(5, 'data');

        $this->getJson('/api/v1/bookings?sport='.$secondCourt->sport_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $otherSportUpcoming->id);

        $this->getJson('/api/v1/bookings?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/bookings?reviewable=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pastReviewable->id);

        $this->getJson('/api/v1/bookings?reviewable=0')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonMissing(['id' => $pastReviewable->id]);
    }

    public function test_booking_filters_are_validated_and_summary_uses_club_cancellation_hours(): void
    {
        $court = $this->makeCourt([], ['cancellation_hours' => 48]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '10:00');

        $this->actingAs($player)
            ->getJson('/api/v1/bookings?tab=waiting')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('tab');

        $this->getJson('/api/v1/bookings?from=2030-01-04&to=2030-01-02')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');

        $this->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.cancellation_hours', 48)
            ->assertJsonPath('data.0.cancel_deadline', Carbon::parse('2029-12-31 10:00:00')->toISOString())
            ->assertJsonPath('data.0.can_cancel', false)
            ->assertJsonPath('data.0.can_move', false);

        $this->putJson('/api/v1/bookings/'.$booking->id, [
            'date' => '2030-01-03',
            'start_time' => '10:00',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.booking.0', 'Le déplacement est possible jusqu’à 48 heures avant le début.');
    }

    public function test_favorites_include_the_next_free_slot_within_the_week(): void
    {
        $court = $this->makeCourt([
            'open_time' => '09:00',
            'close_time' => '10:00',
            'slot_duration' => 60,
        ]);
        $player = User::factory()->create(['role' => 'player']);
        $blocker = User::factory()->create(['role' => 'player']);
        $service = app(BookingService::class);
        Carbon::setTestNow(Carbon::parse('2029-12-31 08:00:00'));
        $service->book($court, $blocker, '2030-01-01', '09:00');
        $service->book($court, $blocker, '2030-01-02', '09:00');
        $player->favoriteClubs()->attach($court->club_id);

        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
        $this->actingAs($player)
            ->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonCount(1, 'favorites')
            ->assertJsonPath('favorites.0.id', $court->club_id)
            ->assertJsonPath('favorites.0.next_free_slot.date', '2030-01-03')
            ->assertJsonPath('favorites.0.next_free_slot.start_time', '09:00');
    }

    public function test_booking_summary_includes_a_club_reply_on_published_reviews(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $this->makeBooking($player, $court, '2029-12-31', '06:00', '07:00');
        $booking->review()->create([
            'rating' => 5,
            'comment' => 'Très bonne expérience.',
            'owner_reply' => 'Merci pour votre retour.',
            'owner_replied_at' => Carbon::parse('2030-01-01 08:00:00'),
        ]);

        $this->actingAs($player)
            ->getJson('/api/v1/bookings?reviewable=0')
            ->assertOk()
            ->assertJsonPath('data.0.review.owner_reply', 'Merci pour votre retour.')
            ->assertJsonPath('data.0.review.owner_replied_at', Carbon::parse('2030-01-01 08:00:00')->toISOString());
    }

    public function test_match_scopes_exclude_owned_and_full_matches_and_report_membership(): void
    {
        $ownedCourt = $this->makeCourt();
        $openCourt = $this->makeCourt();
        $fullCourt = $this->makeCourt();
        $viewer = User::factory()->create(['role' => 'player']);
        $organizer = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $ownedMatch = app(BookingService::class)->book($ownedCourt, $viewer, '2030-01-02', '10:00');
        app(MatchService::class)->open($ownedMatch, $viewer, 1, 2, 'beginner');

        $joinedMatch = app(BookingService::class)->book($openCourt, $organizer, '2030-01-02', '08:00');
        app(MatchService::class)->open($joinedMatch, $organizer, 1, 2, 'intermediate');
        app(MatchService::class)->join($joinedMatch, $viewer);

        $fullMatch = app(BookingService::class)->book($fullCourt, $organizer, '2030-01-02', '08:00');
        app(MatchService::class)->open($fullMatch, $organizer, 1, 1, 'advanced');
        app(MatchService::class)->join($fullMatch, $otherPlayer);

        $this->actingAs($viewer)
            ->getJson('/api/v1/matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $joinedMatch->id)
            ->assertJsonPath('data.0.is_organizer', false)
            ->assertJsonPath('data.0.has_joined', true);

        $this->getJson('/api/v1/matches?scope=mine')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $ownedMatch->id, 'is_organizer' => true, 'has_joined' => false])
            ->assertJsonFragment(['id' => $joinedMatch->id, 'is_organizer' => false, 'has_joined' => true]);

        $this->getJson('/api/v1/matches?scope=mine&level=beginner')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownedMatch->id);

        $this->getJson('/api/v1/matches?level=advanced')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/matches?scope=unknown')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('scope');
    }

    public function test_player_preferences_are_saved_returned_and_cleared_when_referenced_records_are_deleted(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $city = City::create(['name' => 'Préférence '.Str::random(8)]);
        $sport = Sport::create(['name' => 'Sport '.Str::random(8), 'max_players' => 4]);

        $this->actingAs($player)
            ->patchJson('/api/v1/profile', [
                'name' => $player->name,
                'email' => $player->email,
                'phone' => null,
                'default_city_id' => $city->id,
                'preferred_sport_id' => $sport->id,
            ])
            ->assertOk()
            ->assertJsonPath('user.default_city_id', $city->id)
            ->assertJsonPath('user.preferred_sport_id', $sport->id);

        $this->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('user.default_city_id', $city->id)
            ->assertJsonPath('user.preferred_sport_id', $sport->id);

        $city->delete();
        $sport->delete();

        $this->assertNull($player->fresh()->default_city_id);
        $this->assertNull($player->fresh()->preferred_sport_id);
    }

    private function makeCourt(array $courtOverrides = [], array $clubOverrides = []): Court
    {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'max_players' => 10]);
        $club = $owner->clubs()->create(array_merge([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'status' => 'published',
        ], $clubOverrides));

        return $club->courts()->create(array_merge([
            'sport_id' => $sport->id,
            'name' => 'Court '.$suffix,
            'surface' => 'surface',
            'price_per_hour' => 50,
            'is_indoor' => false,
            'has_lighting' => true,
            'has_parking' => false,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ], $courtOverrides));
    }

    private function makeBooking(
        User $player,
        Court $court,
        string $date,
        string $startTime,
        string $endTime,
        string $status = 'confirmed'
    ): Booking {
        return $player->bookings()->create([
            'court_id' => $court->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'price' => 50,
            'status' => $status,
            'payment_status' => 'paid',
            'payment_ref' => 'TEST-'.Str::upper(Str::random(20)),
        ]);
    }

    private function makeWalkInBooking(Court $court): Booking
    {
        return $court->bookings()->create([
            'date' => '2030-01-02',
            'start_time' => '09:00',
            'end_time' => '10:00',
            'price' => 50,
            'status' => 'confirmed',
            'payment_status' => 'unpaid',
            'payment_ref' => 'TEST-'.Str::upper(Str::random(20)),
            'source' => 'walk_in',
            'customer_name' => 'Client sur place',
        ]);
    }
}
