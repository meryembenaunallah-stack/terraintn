<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\Review;
use App\Models\Sport;
use App\Models\User;
use App\Services\BookingService;
use App\Services\MatchService;
use App\Services\SlotService;
use Carbon\Carbon;
use Database\Seeders\TerrainTnSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TerrainTnTest extends TestCase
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

    public function test_blade_home_lists_popular_and_new_published_clubs(): void
    {
        $popularCourt = $this->makeCourt();
        $popularCourt->club->update(['name' => 'Club populaire Blade']);
        $player = User::factory()->create(['role' => 'player']);
        app(BookingService::class)->book($popularCourt, $player, '2030-01-02', '08:00');

        $newCourt = $this->makeCourt();
        $newCourt->club->update(['name' => 'Club nouveau Blade']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Clubs populaires')
            ->assertSee('Nouveaux clubs')
            ->assertSee('Club populaire Blade')
            ->assertSee('Club nouveau Blade')
            ->assertSee('1 réservation(s)');
    }

    public function test_blade_court_filters_use_slot_price_category_promo_availability_and_sorting(): void
    {
        $court = $this->makeCourt([
            'price_per_hour' => 60,
            'slot_duration' => 90,
            'promo_percent' => 20,
        ]);

        $this->get(route('courts.index', [
            'sport' => $court->sport_id,
            'promo' => 1,
            'available' => 1,
            'date' => '2030-01-02',
            'price_min' => 60,
            'price_max' => 180,
            'sort' => 'price',
            'direction' => 'asc',
        ]))->assertOk()
            ->assertSee('Prix minimum du créneau')
            ->assertSee('Catégorie / sport')
            ->assertSee('réservation avec 24 h de préavis');

        $this->get(route('courts.show', $court))
            ->assertOk()
            ->assertSee('Tarif du créneau')
            ->assertSee('TND');

        $this->assertSame(90.0, (float) $court->price_per_hour * ((int) $court->slot_duration / 60));
    }

    public function test_owner_can_reply_to_a_five_star_review_in_blade(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        $review = Review::query()->create([
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Excellent terrain.',
        ]);

        $this->actingAs($owner)
            ->get(route('owner.reviews.index'))
            ->assertOk()
            ->assertSee('Excellent terrain.')
            ->assertSee('5/5 ★');

        $this->post(route('owner.reviews.reply', $review), [
            'owner_reply' => 'Merci beaucoup pour votre avis.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'owner_reply' => 'Merci beaucoup pour votre avis.',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $player->id,
            'type' => 'review.replied',
        ]);
    }

    public function test_blade_match_forms_submit_match_mode_and_minimum_player_count(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
        ]);

        $this->actingAs($player)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee(route('matches.store', $booking), false)
            ->assertSee('name="match_mode"', false)
            ->assertSee('name="min_players"', false);

        $this->post(route('matches.store', $booking), [
            'match_mode' => 'closed',
            'players_present' => 1,
            'players_needed' => 3,
            'level' => 'beginner',
            'min_players' => 3,
        ])->assertRedirect();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'match_mode' => 'closed',
            'min_players' => 3,
            'is_open' => false,
        ]);

        $this->get(route('bookings.index'))
            ->assertOk()
            ->assertSee(route('matches.update', $booking), false)
            ->assertSee('name="match_mode"', false)
            ->assertSee('name="min_players"', false);

        $this->put(route('matches.update', $booking), [
            'match_mode' => 'open',
            'players_present' => 1,
            'players_needed' => 3,
            'level' => 'intermediate',
            'min_players' => 2,
        ])->assertRedirect();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'match_mode' => 'open',
            'min_players' => 2,
            'is_open' => true,
        ]);
    }

    public function test_booking_store_rejects_inactive_courts_and_unpublished_clubs(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $inactiveCourt = $this->makeCourt(['is_active' => false]);
        $draftClubCourt = $this->makeCourt([], 'draft');

        foreach ([$inactiveCourt, $draftClubCourt] as $court) {
            $this->actingAs($player)
                ->post(route('bookings.store'), [
                    'court_id' => $court->id,
                    'date' => '2030-01-02',
                    'start_time' => '10:00',
                ])
                ->assertNotFound();
        }

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_private_booking_uses_only_the_fields_enabled_in_the_form(): void
    {
        $court = $this->makeCourt();
        $court->club->update(['allow_open_matches' => false]);
        $player = User::factory()->create(['role' => 'player']);
        $bookingFields = [
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '10:00',
            'is_open' => '0',
        ];

        $this->actingAs($player)
            ->get(route('bookings.create', [
                'court' => $court,
                'date' => $bookingFields['date'],
                'start_time' => $bookingFields['start_time'],
            ]))
            ->assertOk()
            ->assertSee('name="match_mode" value="open" x-model="matchMode" :disabled="isOpen !== \'1\'"', false)
            ->assertSee('name="match_mode" value="closed" x-model="matchMode" :disabled="isOpen !== \'1\'"', false);

        $this->post(route('bookings.store'), $bookingFields)
            ->assertRedirect();

        $this->assertDatabaseHas('bookings', [
            'user_id' => $player->id,
            'court_id' => $court->id,
            'match_mode' => 'solo',
            'is_open' => false,
        ]);
    }

    public function test_match_forms_default_to_valid_sport_specific_compositions(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $sports = [
            ['Padel TerrainTN', 2, 4, 3],
            ['Tennis TerrainTN', 2, 4, 1],
            ['Football TerrainTN', 8, 10, 7],
        ];

        foreach ($sports as [$name, $minimum, $maximum, $needed]) {
            $court = $this->makeCourt();
            $court->sport()->update([
                'name' => $name,
                'min_players' => $minimum,
                'max_players' => $maximum,
            ]);

            $this->actingAs($player)
                ->get(route('bookings.create', [
                    'court' => $court,
                    'date' => '2030-01-02',
                    'start_time' => '10:00',
                ]))
                ->assertOk()
                ->assertSee('name="players_needed" min="1" max="'.($maximum - 1).'" value="'.$needed.'"', false);

            app(BookingService::class)->book($court, $player, '2030-01-02', '10:00');
        }

        $index = $this->get(route('bookings.index'))->assertOk();
        foreach ([3, 1, 7] as $needed) {
            $index->assertSee('name="players_needed"', false)->assertSee('value="'.$needed.'"', false);
        }
    }

    public function test_owner_created_club_stays_draft_until_complete_and_can_be_published(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Ville publication']);

        $this->actingAs($owner)
            ->post(route('owner.clubs.store'), [
                'name' => 'Club en brouillon',
                'city_id' => $city->id,
                'address' => '10 avenue du Sport',
            ])
            ->assertRedirect(route('owner.clubs.index'));

        $club = $owner->clubs()->firstOrFail();
        $this->assertDatabaseHas('clubs', ['id' => $club->id, 'status' => 'draft']);

        $sport = Sport::create(['name' => 'Tennis publication', 'max_players' => 4]);
        $court = $club->courts()->create([
            'sport_id' => $sport->id,
            'name' => 'Terrain principal',
            'surface' => 'terre battue',
            'price_per_hour' => 50,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
            'is_active' => false,
        ]);

        $this->get(route('owner.clubs.index'))
            ->assertOk()
            ->assertDontSee('Publier');

        $this->actingAs($owner)
            ->post(route('owner.clubs.publish', $club))
            ->assertSessionHasErrors(['phone', 'courts']);
        $this->assertDatabaseHas('clubs', ['id' => $club->id, 'status' => 'draft']);

        $court->update(['is_active' => true]);
        $this->get(route('owner.clubs.index'))
            ->assertOk()
            ->assertDontSee('Publier');

        $club->update(['phone' => '23123456']);
        $this->get(route('owner.clubs.index'))
            ->assertOk()
            ->assertSee('Publier')
            ->assertSee(route('owner.clubs.publish', $club), false);

        $this->post(route('owner.clubs.publish', $club))
            ->assertRedirect(route('owner.clubs.index'));
        $this->assertDatabaseHas('clubs', ['id' => $club->id, 'status' => 'published']);
    }

    public function test_booking_uses_the_discount_and_prevents_double_booking(): void
    {
        $court = $this->makeCourt([
            'price_per_hour' => 60,
            'promo_percent' => 25,
            'promo_from' => '14:00',
            'promo_to' => '16:00',
        ]);
        $firstPlayer = User::factory()->create(['role' => 'player']);
        $secondPlayer = User::factory()->create(['role' => 'player']);
        $service = app(BookingService::class);

        $booking = $service->book($court, $firstPlayer, '2030-01-02', '14:00');

        $this->assertSame('45.000', $booking->price);
        $this->assertSame('confirmed', $booking->status);
        $this->assertNotEmpty($booking->payment_ref);
        $this->assertNotNull($booking->paid_at);
        $this->expectException(ValidationException::class);
        $service->book($court, $secondPlayer, '2030-01-02', '14:00');
    }

    public function test_json_api_lists_courts_and_exposes_available_slots(): void
    {
        $court = $this->makeCourt();

        $this->getJson('/api/v1/courts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $court->id)
            ->assertJsonPath('data.0.club.city', $court->club->city->name)
            ->assertJsonPath('data.0.club.allow_open_matches', true);

        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('court.id', $court->id)
            ->assertJsonPath('court.club.allow_open_matches', true)
            ->assertJsonPath('slots.0.start_time', '08:00');
    }

    public function test_booking_requires_at_least_24_hours_notice(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);

        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-01')
            ->assertOk()
            ->assertJsonCount(0, 'slots');

        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('slots.0.start_time', '08:00');

        $this->actingAs($player)
            ->postJson('/api/v1/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-01',
                'start_time' => '20:00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_time')
            ->assertJsonPath(
                'errors.start_time.0',
                'Une réservation doit être effectuée au moins 24 heures à l’avance.'
            );
    }

    public function test_json_search_matches_a_city_name(): void
    {
        $court = $this->makeCourt();

        $this->getJson('/api/v1/courts?q='.urlencode($court->club->city->name))
            ->assertOk()
            ->assertJsonPath('data.0.id', $court->id);
    }

    public function test_court_list_searches_sport_club_and_court_names_with_combined_filters(): void
    {
        $court = $this->makeCourt(['promo_percent' => 20]);
        $court->update(['name' => 'Stade des Oliviers']);
        $court->sport()->update(['name' => 'Football']);
        $court->club->update(['name' => 'Club des Oliviers']);
        $otherCourt = $this->makeCourt();

        foreach (['Football', 'Club des Oliviers', 'Stade des Oliviers'] as $term) {
            $this->get(route('courts.index', [
                'q' => $term,
                'sport' => $court->sport_id,
                'club' => $court->club_id,
                'promo' => 1,
            ]))
                ->assertOk()
                ->assertSee($court->name)
                ->assertDontSee($otherCourt->name)
                ->assertSee('Promo -20 %');
        }
    }

    public function test_court_list_shows_regular_and_discounted_prices_for_promotions(): void
    {
        $this->makeCourt([
            'price_per_hour' => 35,
            'promo_percent' => 15,
        ]);

        $this->get(route('courts.index', ['promo' => 1]))
            ->assertOk()
            ->assertSee('35,000 TND / créneau')
            ->assertSee('29,750 TND / créneau');
    }

    public function test_homepage_renders_carousel_with_neutral_image_fallback(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Terrain TN')
            ->assertSee('images/hero/hero-placeholder.svg')
            ->assertSee('data-hero-next', false)
            ->assertSee('data-hero-previous', false);
    }

    public function test_rescheduling_availability_includes_the_booking_being_moved(): void
    {
        $court = $this->makeCourt(['open_time' => '08:00', 'close_time' => '10:00', 'slot_duration' => 60]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $this->actingAs($player)
            ->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02&booking_id='.$booking->id)
            ->assertOk()
            ->assertJsonPath('slots.0.start_time', '08:00')
            ->assertJsonPath('week.1.slots.0.start_time', '08:00');
    }

    public function test_json_booking_api_uses_transactional_service_and_rejects_owners(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $bookingDetails = [
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '08:00',
        ];

        $this->actingAs($player)
            ->postJson('/api/v1/bookings', $bookingDetails)
            ->assertCreated()
            ->assertJsonPath('booking.price', 50)
            ->assertJsonPath('booking.is_open', false)
            ->assertJsonPath('booking.players_present', null)
            ->assertJsonPath('message', 'Réservation confirmée. Paiement simulé accepté.');

        $owner = $court->club->owner;
        $this->actingAs($owner)
            ->postJson('/api/v1/bookings', $bookingDetails)
            ->assertForbidden();
    }

    public function test_padel_booking_rejects_a_team_larger_than_the_court_capacity(): void
    {
        $court = $this->makeCourt();
        $court->sport()->update(['name' => 'Padel', 'max_players' => 4]);
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)
            ->postJson('/api/v1/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'is_open' => true,
                'players_present' => 3,
                'players_needed' => 2,
                'level' => 'beginner',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('players_needed');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_can_be_created_as_an_open_match_with_team_counts(): void
    {
        $court = $this->makeCourt();
        $court->sport()->update(['name' => 'Padel', 'max_players' => 4]);
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)
            ->postJson('/api/v1/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'is_open' => true,
                'players_present' => 2,
                'players_needed' => 2,
                'level' => 'intermediate',
            ])
            ->assertCreated()
            ->assertJsonPath('booking.is_open', true)
            ->assertJsonPath('booking.players_present', 2)
            ->assertJsonPath('booking.players_needed', 2)
            ->assertJsonPath('booking.remaining_players', 2)
            ->assertJsonPath('booking.share_per_player', 12.5);
    }

    public function test_private_booking_can_later_be_opened_with_sport_capacity_validation(): void
    {
        $court = $this->makeCourt();
        $court->sport()->update(['name' => 'Padel', 'max_players' => 4]);
        $owner = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '08:00');

        $this->actingAs($owner)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match', [
                'players_present' => 3,
                'players_needed' => 2,
                'level' => 'beginner',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('players_needed');

        $this->postJson('/api/v1/bookings/'.$booking->id.'/match', [
            'players_present' => 2,
            'players_needed' => 2,
            'level' => 'beginner',
        ])
            ->assertOk()
            ->assertJsonPath('booking.is_open', true)
            ->assertJsonPath('booking.players_present', 2);
    }

    public function test_full_match_rejects_additional_players(): void
    {
        $court = $this->makeCourt();
        $owner = User::factory()->create(['role' => 'player']);
        $firstGuest = User::factory()->create(['role' => 'player']);
        $secondGuest = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $owner, 1, 1, 'beginner');

        $this->actingAs($firstGuest)
            ->postJson('/api/v1/matches/'.$booking->id.'/players')
            ->assertOk();
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $court->club->owner_id,
            'type' => 'match.opened',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $court->club->owner_id,
            'type' => 'match.joined',
        ]);
        $this->actingAs($secondGuest)
            ->postJson('/api/v1/matches/'.$booking->id.'/players')
            ->assertUnprocessable();

        $this->assertDatabaseCount('match_players', 1);
    }

    public function test_player_cannot_join_the_same_match_twice(): void
    {
        $court = $this->makeCourt();
        $owner = User::factory()->create(['role' => 'player']);
        $guest = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $owner, 1, 2, 'beginner');

        $this->actingAs($guest)->postJson('/api/v1/matches/'.$booking->id.'/players')->assertOk();
        $this->postJson('/api/v1/matches/'.$booking->id.'/players')->assertUnprocessable();

        $this->assertDatabaseCount('match_players', 1);
    }

    public function test_booking_owner_cannot_reduce_needed_players_below_current_registrations(): void
    {
        $court = $this->makeCourt();
        $owner = User::factory()->create(['role' => 'player']);
        $guests = User::factory()->count(2)->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $owner, 1, 2, 'beginner');
        foreach ($guests as $guest) {
            $this->actingAs($guest)->postJson('/api/v1/matches/'.$booking->id.'/players')->assertOk();
        }
        $this->assertDatabaseCount('match_players', 2);

        $this->actingAs($owner)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match', [
                'players_present' => 1,
                'players_needed' => 1,
                'level' => 'beginner',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('players_needed');

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'players_needed' => 2]);
    }

    public function test_another_player_cannot_manage_the_booking_owners_match(): void
    {
        $court = $this->makeCourt();
        $owner = User::factory()->create(['role' => 'player']);
        $otherPlayer = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $owner, '2030-01-02', '08:00');

        $this->actingAs($otherPlayer)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match', [
                'players_present' => 1,
                'players_needed' => 1,
                'level' => 'beginner',
            ])
            ->assertForbidden();
    }

    public function test_json_favorites_api_persists_the_players_club_favorites(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $favoriteUrl = '/api/v1/clubs/'.$court->club->id.'/favorite';

        $this->actingAs($player)
            ->postJson($favoriteUrl)
            ->assertOk()
            ->assertJsonPath('favorites.0.id', $court->club->id)
            ->assertJsonPath('favorites.0.courts.0.id', $court->id)
            ->assertJsonPath('favorites.0.next_free_slot.date', '2030-01-02')
            ->assertJsonPath('favorites.0.next_free_slot.start_time', '08:00')
            ->assertJsonPath('favorites.0.next_free_slot.court_id', $court->id)
            ->assertJsonPath('favorites.0.next_free_slot.price', 50);

        $this->deleteJson($favoriteUrl)
            ->assertOk()
            ->assertJsonCount(0, 'favorites');
    }

    public function test_availability_filter_excludes_a_full_court_before_rendering_results(): void
    {
        $court = $this->makeCourt(['open_time' => '08:00', 'close_time' => '09:00', 'slot_duration' => 60]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $this->assertFalse(app(SlotService::class)->hasAvailableSlot($court, '2030-01-02'));
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'date' => '2030-01-02 00:00:00',
            'status' => 'confirmed',
        ]);

        $this->get('/courts?available=1&date=2030-01-02')
            ->assertOk()
            ->assertDontSee($court->name)
            ->assertSee('Aucun terrain ne correspond');
    }

    public function test_booking_confirmation_shows_the_discount_before_simulated_payment(): void
    {
        $court = $this->makeCourt([
            'price_per_hour' => 60,
            'promo_percent' => 25,
            'promo_from' => '14:00',
            'promo_to' => '16:00',
        ]);
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)
            ->get(route('bookings.create', [
                'court' => $court,
                'date' => '2030-01-02',
                'start_time' => '14:00',
            ]))
            ->assertOk()
            ->assertSee('Récapitulatif avant confirmation')
            ->assertSee('45,000 TND')
            ->assertSee('Confirmer et payer (simulation)');
    }

    public function test_player_cannot_manage_another_owners_club(): void
    {
        $club = $this->makeCourt()->club;
        $otherOwner = User::factory()->create(['role' => 'owner']);

        $this->actingAs($otherOwner)
            ->get(route('owner.clubs.edit', $club))
            ->assertForbidden();
    }

    public function test_player_cannot_cancel_a_booking_within_twenty_four_hours(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-01',
            'start_time' => '17:00',
            'end_time' => '18:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
            'paid_at' => now(),
        ]);

        $this->expectException(ValidationException::class);
        app(BookingService::class)->cancel($booking, $player);
    }

    public function test_match_creator_cannot_join_their_own_match(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
            'paid_at' => now(),
        ]);
        $service = app(MatchService::class);
        $service->open($booking, $player, 1, 1, 'beginner');

        $this->expectException(ValidationException::class);
        $service->join($booking, $player);
    }

    public function test_player_and_owner_workspaces_render(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '10:00',
            'end_time' => '11:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
            'paid_at' => now(),
            'is_open' => true,
            'players_needed' => 2,
            'level' => 'beginner',
        ]);

        $this->actingAs($player)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee($court->name);
        $this->get(route('matches.index'))->assertOk()->assertSee($court->name);
        $this->get(route('favorites.index'))->assertOk();
        $this->get(route('bookings.edit', $booking))->assertOk()->assertSee('Déplacer la réservation');

        $this->actingAs($owner)
            ->get(route('owner.clubs.index'))
            ->assertOk()
            ->assertSee($court->club->name);
        $this->get(route('owner.clubs.courts.index', $court->club))->assertOk()->assertSee($court->name);
        $this->get(route('owner.bookings.index'))->assertOk()->assertSee($player->name);
    }

    public function test_rescheduling_can_keep_the_same_time_or_choose_another_open_slot(): void
    {
        $court = $this->makeCourt(['open_time' => '08:00', 'close_time' => '10:00', 'slot_duration' => 60]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $moved = app(BookingService::class)->reschedule($booking, '2030-01-02', '08:00');

        $this->assertSame('08:00', substr($moved->start_time, 0, 5));
        $this->assertSame('50.000', $moved->price);
    }

    public function test_booking_in_progress_is_still_listed(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        Carbon::setTestNow(Carbon::parse('2030-01-02 08:30:00'));

        $this->actingAs($player)
            ->get(route('bookings.index'))
            ->assertOk()
            ->assertSee($court->name)
            ->assertSee('Confirmée');

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertFalse($booking->fresh()->hasEnded());
    }

    public function test_available_filter_requires_tomorrow_or_later_and_explains_the_notice(): void
    {
        $this->get(route('courts.index', [
            'available' => 1,
            'date' => '2030-01-01',
        ]))->assertSessionHasErrors('date');

        $this->get(route('courts.index'))
            ->assertOk()
            ->assertSee('réservation avec 24 h de préavis')
            ->assertSee('min="'.today()->addDay()->toDateString().'"', false);
    }

    public function test_court_blocks_hide_player_slots_and_cannot_overlap_confirmed_bookings(): void
    {
        $court = $this->makeCourt(['open_time' => '08:00', 'close_time' => '10:00', 'slot_duration' => 60]);
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($owner)
            ->postJson('/api/v1/owner/courts/'.$court->id.'/blocks', [
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'end_time' => '09:00',
                'reason' => 'Entretien',
            ])
            ->assertCreated();

        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('slots.0.start_time', '09:00');
        $this->actingAs($player)
            ->postJson('/api/v1/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
            ])
            ->assertUnprocessable();

        app(BookingService::class)->book($court, $player, '2030-01-02', '09:00');
        $this->actingAs($owner)
            ->postJson('/api/v1/owner/courts/'.$court->id.'/blocks', [
                'date' => '2030-01-02',
                'start_time' => '08:30',
                'end_time' => '09:30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_time');
    }

    public function test_owner_can_record_walk_in_booking_without_a_user_and_it_blocks_player_slot(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);

        $this->actingAs($owner)
            ->postJson('/api/v1/owner/bookings', [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'customer_name' => 'Client sur place',
                'customer_phone' => '23123456',
            ])
            ->assertCreated()
            ->assertJsonPath('booking.user', null)
            ->assertJsonPath('booking.customer_name', 'Client sur place')
            ->assertJsonPath('booking.source', 'walk_in');

        $this->assertDatabaseHas('bookings', [
            'court_id' => $court->id,
            'user_id' => null,
            'source' => 'walk_in',
            'customer_phone' => '23123456',
        ]);
        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('slots.0.start_time', '09:00');
    }

    public function test_owner_cancellation_requires_a_reason_and_notifies_the_player(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $this->actingAs($owner)
            ->putJson('/api/v1/bookings/'.$booking->id, [
                'date' => '2030-01-03',
                'start_time' => '09:00',
            ])
            ->assertForbidden();
        $this->actingAs($owner)
            ->deleteJson('/api/v1/bookings/'.$booking->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cancel_reason');
        $this->deleteJson('/api/v1/bookings/'.$booking->id, ['cancel_reason' => 'Fermeture exceptionnelle.'])
            ->assertOk()
            ->assertJsonPath('booking.cancelled_by', 'owner')
            ->assertJsonPath('booking.cancel_reason', 'Fermeture exceptionnelle.');

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $player->id,
            'type' => 'booking.cancelled',
        ]);
        $this->actingAs($player)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.cancelled_by', 'owner')
            ->assertJsonPath('data.0.cancel_reason', 'Fermeture exceptionnelle.');
    }

    public function test_player_cancellation_notifies_the_club_owner(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $this->actingAs($player)->deleteJson('/api/v1/bookings/'.$booking->id)->assertOk();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'cancelled_by' => 'player',
            'cancel_reason' => null,
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $court->club->owner_id,
            'type' => 'booking.cancelled',
        ]);
    }

    public function test_owner_dashboard_counts_a_reservation_in_the_future_window(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);

        $booking = app(BookingService::class)->book($court, $player, '2030-01-03', '08:00');

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-08')
            ->assertOk()
            ->assertJsonPath('bookings_count', 1)
            ->assertJsonPath('recent_bookings.0.id', $booking->id);
    }

    public function test_owner_planning_displays_a_reservation_once_at_its_start(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);

        app(BookingService::class)->book($court, $player, '2030-01-02', '11:00');

        $slots = $this->actingAs($owner)
            ->getJson('/api/v1/owner/planning?date=2030-01-02')
            ->assertOk()
            ->json('courts.0.slots');

        $eleven = collect($slots)->first(fn (array $slot) => $slot['start_time'] === '11:00');
        $twelve = collect($slots)->first(fn (array $slot) => $slot['start_time'] === '12:00');

        $this->assertSame('booked', $eleven['state']);
        $this->assertSame('11:00', $eleven['booking']['start_time']);
        $this->assertSame('12:00', $eleven['booking']['end_time']);
        $this->assertSame('free', $twelve['state']);
        $this->assertNull($twelve['booking']);
    }

    public function test_owner_dashboard_planning_booking_filters_and_cross_owner_access(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player', 'phone' => '23123456']);
        app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        $unpaid = app(BookingService::class)->book($court, $player, '2030-01-02', '09:00');
        $unpaid->update(['payment_status' => 'unpaid']);
        $cancelled = app(BookingService::class)->book($court, $player, '2030-01-02', '10:00');
        $cancelled->update(['status' => 'cancelled', 'payment_status' => 'paid']);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-02&to=2030-01-02')
            ->assertOk()
            ->assertJsonPath('bookings_count', 2)
            ->assertJsonPath('revenue', 50)
            ->assertJsonCount(1, 'daily_series')
            ->assertJsonPath('daily_series.0.revenue', 50);
        $this->getJson('/api/v1/owner/planning?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('courts.0.slots.0.state', 'booked')
            ->assertJsonPath('courts.0.slots.0.booking.start_time', '08:00')
            ->assertJsonPath('courts.0.slots.0.booking.end_time', '09:00')
            ->assertJsonPath('courts.0.slots.0.booking.phone', '23123456');
        $this->getJson('/api/v1/owner/bookings?q='.urlencode($player->name).'&status=confirmed')
            ->assertOk()
            ->assertJsonPath('data.0.user.phone', '23123456');
        $notification = $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 3)
            ->json('notifications.data.0.id');
        $this->postJson('/api/v1/notifications/read', ['ids' => [$notification]])
            ->assertOk()
            ->assertJsonPath('unread_count', 2);

        $otherOwner = User::factory()->create(['role' => 'owner']);
        $otherOwner->update(['onboarding_completed_at' => now()]);
        $this->actingAs($otherOwner)
            ->getJson('/api/v1/owner/clubs/'.$court->club_id.'/courts')
            ->assertForbidden();
    }

    public function test_owner_can_disable_open_matches_from_club_settings(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);

        $this->actingAs($owner)
            ->putJson('/api/v1/owner/clubs/'.$court->club_id, [
                'city_id' => $court->club->city_id,
                'name' => $court->club->name,
                'address' => $court->club->address,
                'allow_open_matches' => false,
            ])
            ->assertOk()
            ->assertJsonPath('club.allow_open_matches', false);

        $this->assertDatabaseHas('clubs', [
            'id' => $court->club_id,
            'allow_open_matches' => false,
        ]);
    }

    public function test_created_and_inactive_courts_match_owner_list_and_club_count(): void
    {
        $court = $this->makeCourt();
        $court->sport()->update(['name' => 'Tennis']);
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);

        $this->actingAs($owner)
            ->postJson('/api/v1/owner/clubs/'.$court->club_id.'/courts', [
                'sport_id' => $court->sport_id,
                'name' => 'Terrain ajouté',
                'surface' => 'terre battue',
                'price_per_hour' => 60,
                'is_indoor' => false,
                'has_lighting' => true,
                'has_parking' => false,
                'open_time' => '08:00',
                'close_time' => '22:00',
                'slot_duration' => 60,
            ])
            ->assertCreated()
            ->assertJsonPath('court.name', 'Terrain ajouté');

        $court->update(['is_active' => false]);
        for ($index = 1; $index <= 10; $index++) {
            $additionalCourt = $court->replicate();
            $additionalCourt->name = 'Terrain supplémentaire '.$index;
            $additionalCourt->is_active = true;
            $additionalCourt->save();
        }
        $courtList = $this->getJson('/api/v1/owner/clubs/'.$court->club_id.'/courts')
            ->assertOk()
            ->assertJsonCount(12, 'courts.data')
            ->json('courts.data');
        $clubSummary = $this->getJson('/api/v1/owner/clubs')
            ->assertOk()
            ->assertJsonPath('data.0.courts_count', count($courtList))
            ->assertJsonPath('data.0.address', $court->club->address)
            ->assertJsonPath('data.0.status', 'published')
            ->json('data.0');

        $this->assertSame(12, $clubSummary['courts_count']);
        $this->assertCount(12, $courtList);
        $this->assertContains('Terrain ajouté', array_column($courtList, 'name'));
        $this->assertContains(false, array_column($courtList, 'is_active'));
    }

    public function test_owner_club_address_rejects_an_email_address(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $owner->update(['onboarding_completed_at' => now()]);
        $city = City::create(['name' => 'Tunis address']);

        $this->actingAs($owner)
            ->postJson('/api/v1/owner/clubs', [
                'city_id' => $city->id,
                'name' => 'Club Adresse',
                'address' => 'owner@example.test',
                'phone' => '23123456',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.address.0', "Saisissez l'adresse postale du club, pas une adresse e-mail.");
    }

    public function test_owner_can_reply_to_player_review_and_player_receives_notification(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-01',
            'start_time' => '06:00',
            'end_time' => '07:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
            'paid_at' => now()->subDay(),
        ]);

        $this->actingAs($player)
            ->postJson('/api/v1/bookings/'.$booking->id.'/review', [
                'rating' => 5,
                'comment' => 'Très bon accueil.',
            ])
            ->assertCreated();
        $review = $booking->review()->firstOrFail();

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/reviews')
            ->assertOk()
            ->assertJsonPath('average_rating', 5)
            ->assertJsonPath('rating_distribution.5', 1);
        $otherOwner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($otherOwner)
            ->putJson('/api/v1/owner/reviews/'.$review->id.'/reply', ['owner_reply' => 'Réponse non autorisée.'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->putJson('/api/v1/owner/reviews/'.$review->id.'/reply', [
                'owner_reply' => 'Merci pour votre retour.',
            ])
            ->assertOk()
            ->assertJsonPath('review.owner_reply', 'Merci pour votre retour.');

        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $player->id,
            'type' => 'review.replied',
        ]);
        $this->actingAs($player)
            ->getJson('/api/v1/bookings')
            ->assertJsonPath('data.0.review.owner_reply', 'Merci pour votre retour.')
            ->assertJsonPath('data.0.review.owner_replied_at', $review->fresh()->owner_replied_at->toISOString());
        $this->getJson('/api/v1/courts/'.$court->id.'?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('reviews.0.owner_reply', 'Merci pour votre retour.');
    }

    public function test_owner_ratings_are_aggregated_separately_per_court_and_club(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $otherCourt = $court->club->courts()->create([
            'sport_id' => $court->sport_id,
            'name' => 'Deuxième terrain',
            'surface' => 'résine',
            'price_per_hour' => 60,
            'is_active' => false,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ]);
        $unreviewedCourt = $court->club->courts()->create([
            'sport_id' => $court->sport_id,
            'name' => 'Terrain sans avis',
            'surface' => 'résine',
            'price_per_hour' => 60,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ]);
        $deletedCourt = $court->club->courts()->create([
            'sport_id' => $court->sport_id,
            'name' => 'Terrain supprimé',
            'surface' => 'résine',
            'price_per_hour' => 60,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ]);
        $otherClub = $court->club->replicate();
        $otherClub->name = 'Second club';
        $otherClub->save();
        $otherClubCourt = $otherClub->courts()->create([
            'sport_id' => $court->sport_id,
            'name' => 'Terrain autre club',
            'surface' => 'résine',
            'price_per_hour' => 60,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ]);
        $createReview = function (Court $targetCourt, int $rating): void {
            $player = User::factory()->create(['role' => 'player']);
            $booking = $player->bookings()->create([
                'court_id' => $targetCourt->id,
                'date' => '2030-01-01',
                'start_time' => '06:00',
                'end_time' => '07:00',
                'price' => 50,
                'payment_ref' => Str::upper(Str::random(12)),
                'paid_at' => now()->subDay(),
            ]);
            $booking->review()->create(['rating' => $rating]);
        };
        $createReview($court, 5);
        $createReview($otherCourt, 1);
        $createReview($otherCourt, 3);
        $createReview($deletedCourt, 1);
        $createReview($otherClubCourt, 1);
        $deletedCourt->delete();

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard?club='.$court->club_id)
            ->assertOk()
            ->assertJsonPath('ratings.club.average', 2.5)
            ->assertJsonPath('ratings.club.count', 4)
            ->assertJsonPath('ratings.club.distribution.5', 1)
            ->assertJsonPath('ratings.club.distribution.1', 2)
            ->assertJsonFragment([
                'id' => $court->id,
                'average' => 5,
                'count' => 1,
            ])
            ->assertJsonFragment([
                'id' => $otherCourt->id,
                'average' => 2,
                'count' => 2,
            ])
            ->assertJsonFragment([
                'id' => $unreviewedCourt->id,
                'average' => null,
                'count' => 0,
            ])
            ->assertJsonMissing(['name' => 'Terrain supprimé']);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/clubs')
            ->assertOk()
            ->assertJsonPath('data.0.rating_average', 2.5)
            ->assertJsonPath('data.0.reviews_count', 4);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/clubs/'.$court->club_id.'/courts')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $court->id,
                'rating_average' => 5,
                'reviews_count' => 1,
            ])
            ->assertJsonFragment([
                'id' => $otherCourt->id,
                'rating_average' => 2,
                'reviews_count' => 2,
            ])
            ->assertJsonFragment([
                'id' => $unreviewedCourt->id,
                'rating_average' => null,
                'reviews_count' => 0,
                'is_active' => true,
            ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/reviews?court='.$court->id)
            ->assertOk()
            ->assertJsonPath('average_rating', 5)
            ->assertJsonPath('rating_distribution.5', 1);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard')
            ->assertOk()
            ->assertJsonPath('ratings.club', null)
            ->assertJsonCount(2, 'ratings.clubs')
            ->assertJsonPath('ratings.clubs.0.average', 2.5)
            ->assertJsonPath('ratings.clubs.1.average', 1);
    }

    public function test_player_court_details_return_court_and_club_ratings(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2030-01-01',
            'start_time' => '06:00',
            'end_time' => '07:00',
            'price' => 50,
            'payment_ref' => Str::upper(Str::random(12)),
            'paid_at' => now()->subDay(),
        ]);
        $booking->review()->create(['rating' => 4]);

        $this->getJson('/api/v1/courts/'.$court->id)
            ->assertOk()
            ->assertJsonPath('court.rating', 4)
            ->assertJsonPath('court.reviews_count', 1)
            ->assertJsonPath('court.club.rating_average', 4)
            ->assertJsonPath('court.club.reviews_count', 1);
    }

    public function test_player_can_write_a_review_from_the_court_detail_after_booking_ends(): void
    {
        $court = $this->makeCourt();
        $player = User::factory()->create(['role' => 'player']);
        $booking = $player->bookings()->create([
            'court_id' => $court->id,
            'date' => '2029-12-30',
            'start_time' => '08:00',
            'end_time' => '09:00',
            'price' => 50,
            'status' => 'confirmed',
            'payment_ref' => 'SIM-COURT-REVIEW',
            'payment_status' => 'paid',
            'paid_at' => Carbon::parse('2029-12-29 08:00:00'),
        ]);

        $this->actingAs($player)
            ->get(route('courts.show', $court))
            ->assertOk()
            ->assertSee(route('reviews.store', $booking), false)
            ->assertSee('Publier l’avis');

        $this->post(route('reviews.store', $booking), [
            'rating' => 5,
            'comment' => 'Terrain très agréable.',
        ])->assertRedirect();

        $this->assertDatabaseHas('reviews', [
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Terrain très agréable.',
        ]);
    }

    public function test_owner_profile_and_court_defaults_and_club_photo_limit(): void
    {
        $court = $this->makeCourt([], 'draft');
        $club = $court->club;
        $court->refresh();

        $this->assertNull($club->owner->onboarding_completed_at);
        $this->assertSame('draft', $club->status);
        $this->assertSame(24, $club->cancellation_hours);
        $this->assertSame(1, $club->onboarding_step);
        $this->assertSame('online', $court->payment_mode);
        $this->assertTrue($court->is_active);

        $club->photos()->create(['path' => 'clubs/example/photo-1.jpg', 'position' => 0]);
        $this->assertCount(1, $club->photos);
        $this->expectException(ValidationException::class);
        $club->photos()->create(['path' => 'clubs/example/photo-6.jpg', 'position' => 5]);
    }

    public function test_booking_is_confirmed_immediately_and_owner_request_endpoints_do_not_exist(): void
    {
        foreach ([
            ['bookings', 'reject_reason'],
            ['bookings', 'expires_at'],
            ['bookings', 'responded_at'],
            ['courts', 'booking_mode'],
            ['courts', 'request_hold_minutes'],
            ['clubs', 'default_booking_mode'],
            ['clubs', 'request_hold_minutes'],
        ] as [$table, $column]) {
            $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column} must not exist.");
        }

        $court = $this->makeCourt(['payment_mode' => 'on_site']);
        $owner = $court->club->owner;
        $player = User::factory()->create(['role' => 'player']);
        $response = $this->actingAs($player)->postJson('/api/v1/bookings', [
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '08:00',
        ])->assertCreated()
            ->assertJsonPath('booking.status', 'confirmed')
            ->assertJsonPath('booking.payment_status', 'unpaid')
            ->assertJsonPath('booking.court.payment_mode', 'on_site')
            ->assertJsonPath('message', 'Réservation confirmée. Paiement à effectuer sur place.');
        $bookingId = $response->json('booking.id');
        $this->assertNull(app(SlotService::class)->findAvailableSlot($court, '2030-01-02', '08:00'));
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $owner->id,
            'type' => 'booking.created',
        ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/requests')
            ->assertNotFound();
        $this->postJson('/api/v1/owner/bookings/'.$bookingId.'/accept')->assertNotFound();
        $this->postJson('/api/v1/owner/bookings/'.$bookingId.'/reject')->assertNotFound();
        $owner->update(['onboarding_completed_at' => now()]);
        $this->getJson('/api/v1/owner/bookings?status=pending')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_incomplete_owner_is_locked_out_of_owner_api(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard')
            ->assertForbidden()
            ->assertJsonPath('message', 'onboarding_required');
        $this->getJson('/api/v1/user')->assertOk();
    }

    public function test_public_court_search_and_open_matches_hide_unpublished_and_inactive_courts(): void
    {
        $publicCourt = $this->makeCourt();
        $inactiveCourt = $this->makeCourt();
        $inactiveCourt->update(['is_active' => false]);
        $draftCourt = $this->makeCourt([], 'draft');
        $player = User::factory()->create(['role' => 'player']);
        $viewer = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($publicCourt, $player, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $player, 1, 1, 'beginner');

        $this->getJson('/api/v1/courts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publicCourt->id);
        $this->getJson('/api/v1/courts/'.$inactiveCourt->id.'?date=2030-01-02')->assertNotFound();
        $this->getJson('/api/v1/courts/'.$draftCourt->id.'?date=2030-01-02')->assertNotFound();

        $this->actingAs($viewer)
            ->getJson('/api/v1/matches')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $booking->id);

        $publicCourt->update(['is_active' => false]);
        $this->getJson('/api/v1/courts')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/matches')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_confirmed_booking_blocks_courts_and_owner_payment_and_no_show_actions_work(): void
    {
        $court = $this->makeCourt(['payment_mode' => 'on_site']);
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');

        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('unpaid', $booking->payment_status);

        $this->actingAs($owner)->postJson('/api/v1/owner/courts/'.$court->id.'/blocks', [
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'end_time' => '09:00',
            ])
            ->assertUnprocessable();

        $this->postJson('/api/v1/owner/bookings/'.$booking->id.'/mark-paid')
            ->assertOk()
            ->assertJsonPath('booking.payment_status', 'paid');
        $this->postJson('/api/v1/owner/bookings/'.$booking->id.'/mark-no-show')
            ->assertUnprocessable();

        Carbon::setTestNow(Carbon::parse('2030-01-02 10:00:00'));
        $this->postJson('/api/v1/owner/bookings/'.$booking->id.'/mark-no-show')
            ->assertOk()
            ->assertJsonPath('booking.payment_status', 'paid');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'payment_status' => 'paid',
        ]);
        $this->assertNotNull($booking->fresh()->no_show_at);
    }

    public function test_disabled_court_has_no_available_slots(): void
    {
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);

        $this->actingAs($owner)
            ->patchJson('/api/v1/owner/clubs/'.$court->club_id.'/courts/'.$court->id.'/active', [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('court.is_active', false);
        $this->assertCount(0, app(SlotService::class)->slotsFor($court->refresh(), '2030-01-02'));
    }

    public function test_owner_onboarding_saves_steps_resumes_and_publishes_club(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Tunis onboarding']);
        $sport = Sport::create(['name' => 'Tennis', 'max_players' => 4]);

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/onboarding')
            ->assertOk()
            ->assertJsonPath('current_step', 1)
            ->assertJsonPath('missing_fields.0.field', 'name');

        $this->putJson('/api/v1/owner/onboarding/step/1', [
            'name' => 'Club Onboarding',
            'city_id' => $city->id,
            'address' => '10 avenue du Sport',
            'phone' => '23123456',
        ])->assertOk()->assertJsonPath('current_step', 2);

        $this->getJson('/api/v1/owner/onboarding')
            ->assertOk()
            ->assertJsonPath('current_step', 2)
            ->assertJsonPath('club.name', 'Club Onboarding');
        $this->putJson('/api/v1/owner/onboarding/step/2', [
            'amenities' => ['Parking', 'Vestiaires'],
            'opening_days' => [1, 2, 3, 4, 5],
            'opening_hours' => ['open' => '08:00', 'close' => '22:00'],
        ])->assertOk()->assertJsonPath('current_step', 3);
        $this->putJson('/api/v1/owner/onboarding/step/3', [
            'cancellation_hours' => 24,
            'default_payment_mode' => 'on_site',
            'allow_open_matches' => false,
        ])->assertOk()->assertJsonPath('current_step', 4);
        $this->getJson('/api/v1/owner/onboarding')
            ->assertOk()
            ->assertJsonPath('club.allow_open_matches', false);
        $this->putJson('/api/v1/owner/onboarding/step/4', [
            'sport_id' => $sport->id,
            'name' => 'Terrain principal',
            'surface' => 'terre battue',
            'price_per_hour' => 55,
            'is_indoor' => false,
            'has_lighting' => true,
            'has_parking' => true,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ])->assertOk()->assertJsonPath('current_step', 5)
            ->assertJsonPath('courts.0.is_active', true);

        $this->postJson('/api/v1/owner/onboarding/publish')
            ->assertOk()
            ->assertJsonPath('club.status', 'published')
            ->assertJsonPath('club.description', null)
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('profile_completion', 77);
        $this->assertNotNull($owner->fresh()->onboarding_completed_at);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $owner->id,
            'type' => 'club.published',
        ]);
    }

    public function test_owner_cannot_publish_incomplete_onboarding_and_gets_french_errors(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Sousse onboarding']);
        $owner->clubs()->create([
            'name' => 'Club incomplet',
            'city_id' => $city->id,
            'address' => 'Adresse',
            'phone' => '123',
        ]);

        $this->actingAs($owner)->postJson('/api/v1/owner/onboarding/publish')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone', 'courts'])
            ->assertJsonPath('errors.phone.0', 'Le téléphone du club doit contenir exactement 8 chiffres.');
        $this->assertDatabaseHas('clubs', ['owner_id' => $owner->id, 'status' => 'draft']);
        $this->assertNull($owner->fresh()->onboarding_completed_at);
    }

    public function test_onboarding_publish_reports_each_missing_field_and_accepts_an_optional_description(): void
    {
        $court = $this->makeCourt([], 'draft');
        $owner = $court->club->owner;
        $club = $court->club;
        $club->update(['description' => null, 'address' => '']);

        $this->actingAs($owner)
            ->postJson('/api/v1/owner/onboarding/publish')
            ->assertUnprocessable()
            ->assertJsonPath('errors.address.0', 'L’adresse du club est obligatoire.')
            ->assertJsonPath('missing.0.field', 'address')
            ->assertJsonPath('missing.0.step', 1)
            ->assertJsonPath('missing.0.label', 'Adresse');

        $club->update(['address' => '10 avenue Habib Bourguiba', 'phone' => '123']);
        $this->postJson('/api/v1/owner/onboarding/publish')
            ->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Le téléphone du club doit contenir exactement 8 chiffres.')
            ->assertJsonPath('missing.0.field', 'phone')
            ->assertJsonPath('missing.0.step', 1);

        $club->update(['address' => 'owner@example.test', 'phone' => '23123456']);
        $this->postJson('/api/v1/owner/onboarding/publish')
            ->assertUnprocessable()
            ->assertJsonPath('errors.address.0', "Saisissez l'adresse postale du club, pas une adresse e-mail.")
            ->assertJsonPath('missing.0.field', 'address');

        $club->update(['address' => '10 avenue Habib Bourguiba']);
        $this->postJson('/api/v1/owner/onboarding/publish')
            ->assertOk()
            ->assertJsonPath('club.status', 'published')
            ->assertJsonPath('club.description', null);
    }

    public function test_owner_onboarding_photo_upload_limits_and_deletes_owned_photos(): void
    {
        Storage::fake('public');
        $court = $this->makeCourt([], 'draft');
        $owner = $court->club->owner;
        $city = $court->club->city;

        $this->actingAs($owner)->putJson('/api/v1/owner/onboarding/step/1', [
            'name' => $court->club->name,
            'city_id' => $city->id,
            'address' => $court->club->address,
            'phone' => '23123456',
        ])->assertOk();

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/rN8AAAAASUVORK5CYII=');
        $uploaded = null;
        for ($position = 0; $position < 5; $position++) {
            $uploaded = $this->post('/api/v1/owner/onboarding/photos', [
                'kind' => 'photo',
                'file' => UploadedFile::fake()->createWithContent("club-{$position}.png", $png),
            ], ['Accept' => 'application/json'])->assertCreated();
        }
        $photoId = $uploaded->json('uploaded.photo_id');
        $this->assertCount(5, $uploaded->json('club.photos'));

        $otherOwner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($otherOwner)
            ->deleteJson('/api/v1/owner/onboarding/photos/'.$photoId)
            ->assertForbidden();
        $this->actingAs($owner);

        $this->post('/api/v1/owner/onboarding/photos', [
            'kind' => 'photo',
            'file' => UploadedFile::fake()->createWithContent('club-extra.png', $png),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->deleteJson('/api/v1/owner/onboarding/photos/'.$photoId)
            ->assertOk()
            ->assertJsonCount(4, 'club.photos');
        $logoUpload = $this->post('/api/v1/owner/onboarding/photos', [
            'kind' => 'logo',
            'file' => UploadedFile::fake()->createWithContent('logo.png', $png),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertStringContainsString('/storage/clubs/', $logoUpload->json('club.logo_url'));

        $this->post('/api/v1/owner/onboarding/photos', [
            'kind' => 'photo',
            'file' => UploadedFile::fake()->createWithContent('large.png', $png.str_repeat(' ', 2 * 1024 * 1024)),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('file');
        $this->post('/api/v1/owner/onboarding/photos', [
            'kind' => 'logo',
            'file' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_owner_can_upload_a_court_photo_and_other_owners_cannot(): void
    {
        Storage::fake('public');
        $court = $this->makeCourt();
        $owner = $court->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/rN8AAAAASUVORK5CYII=');

        $response = $this->actingAs($owner)
            ->post('/api/v1/owner/clubs/'.$court->club_id.'/courts/'.$court->id.'/photo', [
                'photo' => UploadedFile::fake()->createWithContent('court.png', $png),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'Photo du terrain mise à jour.');

        $this->assertStringContainsString('/storage/courts/', $response->json('court.photo_url'));
        $this->assertNotNull($court->fresh()->photo_path);
        Storage::disk('public')->assertExists($court->fresh()->photo_path);

        $otherOwner = User::factory()->create(['role' => 'owner']);
        $this->actingAs($otherOwner)
            ->post('/api/v1/owner/clubs/'.$court->club_id.'/courts/'.$court->id.'/photo', [
                'photo' => UploadedFile::fake()->createWithContent('unauthorized.png', $png),
            ], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_draft_clubs_are_hidden_and_completed_owners_are_not_locked_out(): void
    {
        $publishedCourt = $this->makeCourt();
        $draftCourt = $this->makeCourt([], 'draft');
        $owner = $publishedCourt->club->owner;
        $owner->update(['onboarding_completed_at' => now()]);
        $player = User::factory()->create(['role' => 'player']);
        $player->favoriteClubs()->attach($draftCourt->club_id);

        $this->getJson('/api/v1/courts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publishedCourt->id);
        $this->getJson('/api/v1/reference-data')
            ->assertOk()
            ->assertJsonCount(1, 'clubs')
            ->assertJsonPath('clubs.0.id', $publishedCourt->club_id);
        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonPath('popular_clubs.0.id', $publishedCourt->club_id)
            ->assertJsonCount(1, 'new_clubs');
        $this->getJson('/api/v1/courts/'.$draftCourt->id)
            ->assertNotFound();
        $this->actingAs($player)->getJson('/api/v1/favorites')
            ->assertOk()
            ->assertJsonCount(0, 'favorites');

        $this->actingAs($owner)
            ->getJson('/api/v1/owner/dashboard')
            ->assertOk();
        $this->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('user.onboarding_completed_at', $owner->fresh()->onboarding_completed_at->toISOString());
    }

    public function test_login_response_includes_owner_onboarding_state(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
            'onboarding_completed_at' => now(),
        ]);

        $this->postJson('/api/v1/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('user.onboarding_completed_at', $owner->fresh()->onboarding_completed_at->toISOString());
    }

    public function test_demo_seeder_covers_booking_lifecycle_and_is_idempotent(): void
    {
        $this->seed(TerrainTnSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'owner1@terrain.tn',
        ]);
        $this->assertNotNull(User::where('email', 'owner1@terrain.tn')->first()->onboarding_completed_at);
        $this->assertNull(User::where('email', 'owner4@terrain.tn')->first()->onboarding_completed_at);
        $this->assertGreaterThanOrEqual(15, \App\Models\Club::count());
        $this->assertGreaterThanOrEqual(32, Court::count());
        $this->assertDatabaseHas('clubs', ['status' => 'published']);
        $this->assertDatabaseMissing('bookings', ['status' => 'pending']);
        $this->assertDatabaseMissing('bookings', ['status' => 'rejected']);
        $this->assertDatabaseMissing('bookings', ['status' => 'expired']);
        $this->assertDatabaseHas('bookings', ['status' => 'confirmed']);
        $this->assertDatabaseMissing('bookings', ['payment_status' => 'no_show']);
        $this->assertDatabaseHas('bookings', ['cancelled_by' => 'player']);
        $this->assertDatabaseHas('bookings', ['cancelled_by' => 'owner']);
        $this->assertDatabaseHas('bookings', ['is_open' => true]);
        $this->assertDatabaseHas('court_blocks', ['reason' => 'Entretien du terrain']);
        $this->assertDatabaseHas('reviews', ['owner_reply' => 'Merci pour votre retour, au plaisir de vous revoir !']);
        $this->assertDatabaseHas('reviews', ['owner_reply' => null]);

        $bookingCount = Booking::count();
        $this->seed(TerrainTnSeeder::class);
        $this->assertSame(
            $bookingCount,
            Booking::count(),
            'Duplicate booking keys: '.Booking::query()
                ->selectRaw('court_id, date, start_time, COUNT(*) AS copies')
                ->groupBy('court_id', 'date', 'start_time')
                ->havingRaw('COUNT(*) > 1')
                ->get()
                ->toJson()
        );
    }

    public function test_demo_seeder_assigns_open_match_composition_from_sport_capacity(): void
    {
        $this->seed(TerrainTnSeeder::class);

        $openBookings = Booking::query()
            ->where('is_open', true)
            ->with('court.sport')
            ->get();

        $this->assertNotEmpty($openBookings);
        foreach ($openBookings as $booking) {
            $sport = $booking->court->sport;
            $total = (int) $booking->players_present + (int) $booking->players_needed;

            $this->assertSame((int) $sport->max_players, $total);
            $this->assertGreaterThanOrEqual((int) $sport->min_players, $total);
            $this->assertGreaterThan(0, (float) $booking->share_per_player);
        }
    }

    private function makeCourt(array $overrides = [], string $clubStatus = 'published'): Court
    {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'max_players' => 10]);
        $club = $owner->clubs()->create([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'status' => $clubStatus,
        ]);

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
        ], $overrides));
    }
}
