<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\Sport;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Database\Seeders\PlayerScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlayerClubSyncTest extends TestCase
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

    public function test_player_club_booking_match_payment_and_review_scenario_stays_synchronized(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $player1 = User::factory()->create(['role' => 'player']);
        $player2 = User::factory()->create(['role' => 'player']);

        $bookingResponse = $this->actingAs($player1)
            ->postJson('/api/v1/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '09:00',
            ])
            ->assertCreated()
            ->assertJsonPath('booking.payment_status', 'unpaid');
        $bookingId = $bookingResponse->json('booking.id');
        $this->assertNotification($owner, 'booking.created', 'Nouvelle réservation', $bookingId);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('bookings_count', 1)
            ->assertJsonPath('recent_bookings.0.id', $bookingId);

        $this->actingAs($player1)
            ->postJson("/api/v1/bookings/{$bookingId}/match", [
                'players_present' => 6,
                'players_needed' => 4,
                'level' => 'intermediate',
            ])
            ->assertOk()
            ->assertJsonPath('booking.is_open', true)
            ->assertJsonPath('booking.players_present', 6)
            ->assertJsonPath('booking.players_needed', 4)
            ->assertJsonPath('booking.level', 'intermediate');
        $this->assertNotification($owner, 'match.opened', 'Nouveau match ouvert', $bookingId);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('open_matches_count', 1)
            ->assertJsonPath('recent_bookings.0.is_open', true);

        $this->actingAs($player2)
            ->postJson("/api/v1/matches/{$bookingId}/players")
            ->assertOk()
            ->assertJsonPath('booking.players_count', 1)
            ->assertJsonPath('booking.share_per_player', 10);
        $this->assertNotification($player1, 'match.joined', 'Nouveau joueur inscrit', $bookingId);
        $this->assertNotification($owner, 'match.joined', 'Inscription à un match', $bookingId);

        $this->actingAs($player1)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.players_count', 1)
            ->assertJsonPath('data.0.share_per_player', 10);

        $this->actingAs($player2)
            ->deleteJson("/api/v1/matches/{$bookingId}/players")
            ->assertOk()
            ->assertJsonPath('booking.players_count', 0)
            ->assertJsonPath('booking.share_per_player', 10);
        $this->assertNotification($player1, 'match.left', 'Un joueur a quitté votre match', $bookingId);

        $this->actingAs($player1)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.players_count', 0)
            ->assertJsonPath('data.0.share_per_player', 10);

        $this->putJson("/api/v1/bookings/{$bookingId}", [
            'date' => '2030-01-02',
            'start_time' => '10:00',
        ])
            ->assertOk()
            ->assertJsonPath('booking.start_time', '10:00');
        $this->assertNotification($owner, 'booking.rescheduled', 'Réservation déplacée', $bookingId);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('recent_bookings.0.start_time', '10:00');

        $this->postJson("/api/v1/owner/bookings/{$bookingId}/mark-paid")
            ->assertOk()
            ->assertJsonPath('booking.payment_status', 'paid');
        $this->assertNotification($player1, 'booking.paid', 'Paiement enregistré', $bookingId);

        $this->actingAs($player1)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.payment_status', 'paid');

        Carbon::setTestNow(Carbon::parse('2030-01-02 11:00:00'));
        $reviewResponse = $this->postJson("/api/v1/bookings/{$bookingId}/review", [
            'rating' => 5,
            'comment' => 'Très bonne expérience.',
        ])->assertCreated()
            ->assertJsonPath('review.rating', 5);
        $reviewId = $reviewResponse->json('review.id');
        $this->assertNotification($owner, 'review.created', 'Nouvel avis reçu', $bookingId);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('unanswered_reviews_count', 1);

        $this->putJson("/api/v1/owner/reviews/{$reviewId}/reply", [
            'owner_reply' => 'Merci pour votre retour.',
        ])
            ->assertOk()
            ->assertJsonPath('review.owner_reply', 'Merci pour votre retour.');
        $this->assertNotification($player1, 'review.replied', 'Réponse à votre avis', $bookingId);

        $this->actingAs($player1)
            ->getJson('/api/v1/bookings?reviewable=0')
            ->assertOk()
            ->assertJsonPath('data.0.review.owner_reply', 'Merci pour votre retour.');

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('unanswered_reviews_count', 0);
    }

    public function test_player_scenario_seeder_can_be_replayed_without_duplicate_scenario_data(): void
    {
        $this->seed(PlayerScenarioSeeder::class);
        $scenarioPaymentRefs = [
            'SCENARIO-P1-UPCOMING',
            'SCENARIO-P1-REVIEW-PENDING',
            'SCENARIO-P1-REVIEWED',
            'SCENARIO-P1-CANCELLED',
        ];
        $initialBookingCount = Booking::query()->whereIn('payment_ref', $scenarioPaymentRefs)->count();

        $this->seed(PlayerScenarioSeeder::class);

        $this->assertSame(4, $initialBookingCount);
        $this->assertSame(4, Booking::query()->whereIn('payment_ref', $scenarioPaymentRefs)->count());
        $this->assertSame(2, User::query()
            ->where('email', 'player1@terrain.tn')
            ->firstOrFail()
            ->favoriteClubs()
            ->count());
        $this->assertSame(1, Booking::query()
            ->where('payment_ref', 'SCENARIO-P1-REVIEWED')
            ->firstOrFail()
            ->review()
            ->count());
    }

    public function test_player_cannot_cancel_outside_the_club_cancellation_window(): void
    {
        $court = $this->makeCourt([], ['cancellation_hours' => 48]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '09:00');

        $this->actingAs($player)
            ->deleteJson("/api/v1/bookings/{$booking->id}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.booking.0', 'L’annulation par un joueur est possible jusqu’à 48 heures avant le début.');

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'confirmed']);
    }

    public function test_player_cannot_read_or_cancel_another_players_booking(): void
    {
        $court = $this->makeCourt();
        $owner = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '09:00');

        $this->actingAs($otherPlayer)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonMissing(['id' => $booking->id]);

        $this->deleteJson("/api/v1/bookings/{$booking->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'confirmed']);
    }

    public function test_owner_cannot_mark_paid_a_booking_from_another_club(): void
    {
        $court = $this->makeCourt();
        $otherCourt = $this->makeCourt();
        $owner1 = $court->club->owner;
        $owner1->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($otherCourt, $player, '2030-01-02', '09:00');

        $this->actingAs($owner1)
            ->postJson("/api/v1/owner/bookings/{$booking->id}/mark-paid")
            ->assertForbidden();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'payment_status' => 'unpaid',
        ]);
    }

    private function assertNotification(User $user, string $type, string $title, int $bookingId): void
    {
        $notification = AppNotification::query()
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($title, $notification->title);
        $this->assertSame($bookingId, $notification->data['booking_id']);
    }

    private function makeCourt(array $courtOverrides = [], array $clubOverrides = []): Court
    {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create([
            'role' => 'owner',
            'onboarding_completed_at' => now(),
        ]);
        $city = City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'max_players' => 10]);
        $club = $owner->clubs()->create(array_merge([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'phone' => '23123456',
            'description' => 'Club de test.',
            'cancellation_hours' => 24,
            'status' => 'published',
        ], $clubOverrides));

        return $club->courts()->create(array_merge([
            'sport_id' => $sport->id,
            'name' => 'Terrain '.$suffix,
            'surface' => 'gazon synthétique',
            'price_per_hour' => 100,
            'is_indoor' => false,
            'has_lighting' => true,
            'has_parking' => false,
            'open_time' => '07:00',
            'close_time' => '23:00',
            'slot_duration' => 60,
            'payment_mode' => 'on_site',
            'is_active' => true,
        ], $courtOverrides));
    }
}
