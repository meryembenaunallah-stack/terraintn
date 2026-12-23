<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\City;
use App\Models\Court;
use App\Models\MatchInvitation;
use App\Models\Sport;
use App\Models\User;
use App\Services\BookingService;
use App\Services\MatchService;
use App\Services\Payments\PaymentGateway;
use App\Support\BookingSummary;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class MatchModesTest extends TestCase
{
    use RefreshDatabase;

    private FakeMatchPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
        $this->gateway = new FakeMatchPaymentGateway();
        $this->app->instance(PaymentGateway::class, $this->gateway);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_share_rounding_keeps_the_organizer_and_player_shares_equal_to_price(): void
    {
        $court = $this->makeCourt(price: 100);
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 2, 4);

        $this->assertSame('16.700', $booking->fresh()->share_per_player);
        $this->assertSame('33.200', $booking->fresh()->organizer_share);
        $this->assertEquals(
            (float) $booking->price,
            (float) $booking->organizer_share + ((float) $booking->share_per_player * $booking->players_needed)
        );
        $this->assertSame(5, $booking->min_players);
    }

    public function test_padel_requires_exactly_four_and_tennis_requires_two_or_four_players(): void
    {
        $matches = app(MatchService::class);

        $padel = $this->makeCourt();
        $padel->sport()->update(['name' => 'Padel', 'min_players' => 2, 'max_players' => 4]);
        $padelConfiguration = $matches->prepareConfiguration($padel, 2, 2, 'beginner', 'open', null, 100);
        $this->assertSame(4, $padelConfiguration['players_present'] + $padelConfiguration['players_needed']);
        $this->assertValidationException(
            fn () => $matches->prepareConfiguration($padel, 1, 2, 'beginner', 'open', null, 100)
        );

        $tennis = $this->makeCourt();
        $tennis->sport()->update(['name' => 'Tennis', 'min_players' => 2, 'max_players' => 4]);
        $this->assertSame(2, $matches->prepareConfiguration($tennis, 1, 1, 'beginner', 'open', null, 100)['players_present'] + 1);
        $this->assertSame(4, $matches->prepareConfiguration($tennis, 2, 2, 'beginner', 'open', null, 100)['players_present'] + 2);
        $this->assertValidationException(
            fn () => $matches->prepareConfiguration($tennis, 1, 2, 'beginner', 'open', null, 100)
        );
    }

    public function test_sport_specific_player_total_limits_accept_valid_and_reject_invalid_totals(): void
    {
        $sportLimits = [
            ['Tennis', 2, 4],
            ['Padel', 4, 4],
            ['Football à 5', 6, 10],
            ['Football à 7', 8, 14],
        ];
        $matches = app(MatchService::class);

        foreach ($sportLimits as [$name, $minimum, $maximum]) {
            $court = $this->makeCourt();
            $court->sport()->update([
                'name' => $name.' '.Str::random(6),
                'min_players' => $minimum,
                'max_players' => $maximum,
            ]);

            foreach (array_unique([$minimum, $maximum]) as $validTotal) {
                $configuration = $matches->prepareConfiguration(
                    $court,
                    1,
                    $validTotal - 1,
                    'intermediate',
                    'open',
                    null,
                    100
                );

                $this->assertSame($validTotal, $configuration['players_present'] + $configuration['players_needed']);
            }

            $invalidTotals = [$maximum + 1];
            if ($minimum > 2) {
                $invalidTotals[] = $minimum - 1;
            }
            foreach ($invalidTotals as $invalidTotal) {
                $this->assertMatchTotalRejected($matches, $court, $invalidTotal, $minimum, $maximum);
            }
        }
    }

    public function test_player_can_create_an_open_match_without_joiners_and_pays_only_their_share(): void
    {
        $court = $this->makeCourt(price: 50);
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3);

        $this->assertSame('open', $booking->match_mode);
        $this->assertTrue($booking->is_open);
        $this->assertSame('partial', $booking->payment_status);
        $this->assertSame(12.5, $this->gateway->charges[0]['amount']);
        $this->assertSame(12.5, (float) $booking->organizer_share);
    }

    public function test_club_can_disable_open_matches_and_organizers_receive_one_h6_reminder(): void
    {
        $disabledCourt = $this->makeCourt();
        $disabledCourt->club->update(['allow_open_matches' => false]);
        $player = User::factory()->create(['role' => 'player']);
        $this->assertValidationException(
            fn () => $this->createMatch($disabledCourt, $player, '2030-01-02', '09:00', 1, 3)
        );

        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        Carbon::setTestNow(Carbon::parse('2029-12-31 08:00:00'));
        $booking = $this->createMatch($court, $organizer, '2030-01-01', '14:00', 1, 3, 'open', 3);
        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
        $matches = app(MatchService::class);
        $this->assertSame(1, $matches->sendUnderfilledMatchReminders());
        $this->assertSame(0, $matches->sendUnderfilledMatchReminders());

        $reminder = AppNotification::query()
            ->where('user_id', $organizer->id)
            ->where('type', 'match.reminder')
            ->firstOrFail();
        $this->assertSame($booking->id, $reminder->data['booking_id']);
        $this->assertStringContainsString('Il manque 2 joueurs', $reminder->body);
        $this->assertNotNull($booking->fresh()->reminded_at);
    }

    public function test_closed_match_is_only_listed_when_the_invitation_code_is_supplied(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $viewer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3, 'closed');
        MatchInvitation::query()->create([
            'booking_id' => $booking->id,
            'inviter_id' => $organizer->id,
            'invitee_id' => $viewer->id,
            'invitee_email' => mb_strtolower($viewer->email),
            'status' => 'pending',
        ]);

        $this->actingAs($viewer)
            ->getJson('/api/v1/matches')
            ->assertOk()
            ->assertJsonMissing(['id' => $booking->id]);

        $this->getJson('/api/v1/matches/invite/'.$booking->invite_code)
            ->assertOk()
            ->assertJsonPath('booking.id', $booking->id)
            ->assertJsonPath('booking.match_mode', 'closed')
            ->assertJsonPath('booking.join_open', true)
            ->assertJsonMissingPath('booking.invite_code')
            ->assertJsonPath('booking.share_per_player', 25)
            ->assertJsonPath('booking.organizer_share', 25)
            ->assertJsonPath('booking.min_players', 4)
            ->assertJsonPath('booking.filled_players', 1)
            ->assertJsonPath('booking.total_players', 4)
            ->assertJsonPath('booking.remaining_players', 3)
            ->assertJsonPath('booking.players', []);
        $this->getJson('/api/v1/matches/invite/invalid-code')
            ->assertNotFound();

        $this->actingAs($organizer)
            ->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.invite_code', $booking->invite_code);

        $this->actingAs($viewer)
            ->postJson('/api/v1/matches/invite/'.$booking->invite_code.'/players')
            ->assertOk()
            ->assertJsonPath('booking.has_joined', true);
        $this->assertDatabaseHas('match_players', ['booking_id' => $booking->id, 'user_id' => $viewer->id]);
    }

    public function test_owner_planning_shows_open_and_closed_match_fill_and_player_payments(): void
    {
        $court = $this->makeCourt(paymentMode: 'on_site');
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $open = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3, 'open');
        $open->players()->attach($player->id, [
            'amount' => 25,
            'payment_status' => 'pending',
        ]);
        $this->createMatch($court, $organizer, '2030-01-02', '10:00', 2, 4, 'closed');

        $this->actingAs($court->club->owner)
            ->getJson('/api/v1/owner/planning?date=2030-01-02')
            ->assertOk()
            ->assertJsonPath('courts.0.slots.1.state', 'match_open')
            ->assertJsonPath('courts.0.slots.1.booking.match_mode', 'open')
            ->assertJsonPath('courts.0.slots.1.booking.filled_players', 2)
            ->assertJsonPath('courts.0.slots.1.booking.total_players', 4)
            ->assertJsonPath('courts.0.slots.1.booking.players.0.name', $player->name)
            ->assertJsonPath('courts.0.slots.1.booking.players.0.payment_status', 'pending')
            ->assertJsonPath('courts.0.slots.2.state', 'match_closed')
            ->assertJsonPath('courts.0.slots.2.booking.match_mode', 'closed')
            ->assertJsonPath('courts.0.slots.2.booking.filled_players', 2)
            ->assertJsonPath('courts.0.slots.2.booking.total_players', 6);
    }

    public function test_owner_dashboard_counts_only_incomplete_matches_starting_within_24_hours(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        Carbon::setTestNow(Carbon::parse('2029-12-31 08:00:00'));
        $inWindow = $this->createMatch($court, $organizer, '2030-01-01', '15:00', 1, 3, 'open');
        $full = $this->createMatch($court, $organizer, '2030-01-01', '16:00', 1, 3, 'closed');
        $full->players()->attach([
            User::factory()->create(['role' => 'player'])->id,
            User::factory()->create(['role' => 'player'])->id,
            User::factory()->create(['role' => 'player'])->id,
        ], ['amount' => 25, 'payment_status' => 'pending']);
        $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3, 'open');

        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
        $this->actingAs($court->club->owner)
            ->getJson('/api/v1/owner/dashboard?from=2030-01-01&to=2030-01-01')
            ->assertOk()
            ->assertJsonPath('matches_to_fill_count', 1);
    }

    public function test_invitation_routes_are_throttled_and_restricted_to_players(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3, 'closed');
        $viewer = User::factory()->create(['role' => 'player']);
        $owner = $court->club->owner;

        $this->actingAs($owner)
            ->getJson('/api/v1/matches/invite/'.$booking->invite_code)
            ->assertForbidden();

        $this->actingAs($viewer);
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->getJson('/api/v1/matches/invite/invalid-00')->assertNotFound();
        }
        $this->getJson('/api/v1/matches/invite/invalid-00')->assertTooManyRequests();
    }

    public function test_invitation_lookup_hides_expired_or_cancelled_matches_and_api_permissions_are_role_checked(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3, 'closed');
        $guest = User::factory()->create(['role' => 'player']);

        $this->actingAs($guest)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match', [
                'match_mode' => 'open',
                'players_present' => 1,
                'players_needed' => 3,
                'level' => 'intermediate',
            ])
            ->assertForbidden();
        $this->actingAs($court->club->owner)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match', [
                'match_mode' => 'open',
                'players_present' => 1,
                'players_needed' => 3,
                'level' => 'intermediate',
            ])
            ->assertForbidden();
        $this->actingAs($guest);
        $this->postJson('/api/v1/matches/'.$booking->id.'/players')
            ->assertNotFound();

        $this->actingAs($court->club->owner)
            ->postJson('/api/v1/matches/invite/'.$booking->invite_code.'/players')
            ->assertForbidden();
        $this->actingAs($guest)
            ->postJson('/api/v1/owner/bookings/'.$booking->id.'/players/'.$guest->id.'/mark-paid')
            ->assertForbidden();

        Carbon::setTestNow(Carbon::parse('2030-01-02 09:00:00'));
        $this->actingAs($guest)
            ->getJson('/api/v1/matches/invite/'.$booking->invite_code)
            ->assertNotFound();
    }

    public function test_booking_and_match_endpoints_accept_modes_and_legacy_is_open(): void
    {
        $court = $this->makeCourt(paymentMode: 'on_site');
        $player = User::factory()->create(['role' => 'player']);
        $this->actingAs($player);

        $closedResponse = $this->postJson('/api/v1/bookings', [
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '09:00',
            'match_mode' => 'closed',
            'players_present' => 1,
            'players_needed' => 3,
            'level' => 'intermediate',
            'min_players' => 3,
        ])->assertCreated()
            ->assertJsonPath('booking.match_mode', 'closed')
            ->assertJsonPath('booking.is_open', false)
            ->assertJsonPath('booking.min_players', 3)
            ->assertJsonPath('booking.total_players', 4)
            ->assertJsonPath('booking.filled_players', 1)
            ->assertJsonPath('booking.remaining_players', 3)
            ->assertJsonPath('booking.share_per_player', 25)
            ->assertJsonPath('booking.organizer_share', 25);
        $closedId = $closedResponse->json('booking.id');
        $inviteCodeResponse = $this->postJson("/api/v1/bookings/{$closedId}/match/invite-code")
            ->assertOk();
        $this->assertNotSame($closedResponse->json('booking.invite_code'), $inviteCodeResponse->json('invite_code'));

        $this->postJson("/api/v1/bookings/{$closedId}/match", [
            'match_mode' => 'open',
            'players_present' => 1,
            'players_needed' => 3,
            'level' => 'intermediate',
        ])->assertOk()
            ->assertJsonPath('booking.match_mode', 'open')
            ->assertJsonPath('booking.is_open', true);
        $this->deleteJson("/api/v1/bookings/{$closedId}/match")
            ->assertOk()
            ->assertJsonPath('booking.match_mode', 'closed')
            ->assertJsonPath('booking.is_open', false);
        $this->postJson("/api/v1/bookings/{$closedId}/match/reopen")
            ->assertOk()
            ->assertJsonPath('booking.match_mode', 'open');
        $this->postJson("/api/v1/bookings/{$closedId}/match/solo")
            ->assertOk()
            ->assertJsonPath('booking.match_mode', 'solo');

        $legacyResponse = $this->postJson('/api/v1/bookings', [
            'court_id' => $court->id,
            'date' => '2030-01-02',
            'start_time' => '11:00',
            'is_open' => true,
            'players_present' => 2,
            'players_needed' => 2,
            'level' => 'beginner',
        ])->assertCreated()
            ->assertJsonPath('booking.match_mode', 'open')
            ->assertJsonPath('booking.is_open', true);
        $this->assertArrayNotHasKey('current_cost_per_player', $legacyResponse->json('booking'));
        $this->assertArrayNotHasKey('full_cost_per_player', $legacyResponse->json('booking'));
    }

    public function test_open_scope_excludes_matches_after_the_join_cutoff(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        Carbon::setTestNow(Carbon::parse('2029-12-31 08:00:00'));
        $booking = $this->createMatch($court, $organizer, '2030-01-01', '10:00', 1, 3);

        Carbon::setTestNow(Carbon::parse('2030-01-01 08:00:00'));
        $this->actingAs($player)
            ->getJson('/api/v1/matches?scope=open')
            ->assertOk()
            ->assertJsonMissing(['id' => $booking->id]);
    }

    public function test_join_rejects_full_matches_cutoff_and_overlapping_confirmed_bookings(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $firstPlayer = User::factory()->create(['role' => 'player']);
        $latePlayer = User::factory()->create(['role' => 'player']);
        $full = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 1);
        app(MatchService::class)->join($full, $firstPlayer);
        $this->assertValidationException(fn () => app(MatchService::class)->join($full, $latePlayer));

        $overlapCourt = $this->makeCourt();
        $overlapPlayer = User::factory()->create(['role' => 'player']);
        app(BookingService::class)->book($overlapCourt, $overlapPlayer, '2030-01-02', '09:00');
        $overlapMatch = $this->createMatch($this->makeCourt(), User::factory()->create(['role' => 'player']), '2030-01-02', '09:00', 1, 3);
        $this->assertValidationException(fn () => app(MatchService::class)->join($overlapMatch, $overlapPlayer));

        $cutoffCourt = $this->makeCourt();
        $cutoffMatch = $this->createMatch($cutoffCourt, User::factory()->create(['role' => 'player']), '2030-01-02', '09:00', 1, 3);
        Carbon::setTestNow(Carbon::parse('2030-01-02 07:00:00'));
        $this->assertValidationException(fn () => app(MatchService::class)->join($cutoffMatch, User::factory()->create(['role' => 'player'])));
    }

    public function test_failed_online_charge_does_not_attach_a_player(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3);
        $this->gateway->failCharges = true;

        try {
            app(MatchService::class)->join($booking, $player);
            $this->fail('A failed charge must abort the match join.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated charge failure.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('match_players', ['booking_id' => $booking->id, 'user_id' => $player->id]);
    }

    public function test_leaving_refunds_before_the_club_deadline_but_not_after_it(): void
    {
        $court = $this->makeCourt(cancellationHours: 24);
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $refundMatch = $this->createMatch($court, $organizer, '2030-01-03', '09:00', 1, 3);
        app(MatchService::class)->join($refundMatch, $player);
        $paidReference = DB::table('match_players')
            ->where('booking_id', $refundMatch->id)
            ->where('user_id', $player->id)
            ->value('payment_ref');
        app(MatchService::class)->leave($refundMatch, $player);
        $this->assertContains($paidReference, array_column($this->gateway->refunds, 'reference'));

        $latePlayer = User::factory()->create(['role' => 'player']);
        $noRefundMatch = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3);
        Carbon::setTestNow(Carbon::parse('2030-01-01 10:00:00'));
        app(MatchService::class)->join($noRefundMatch, $latePlayer);
        $noRefundReference = DB::table('match_players')
            ->where('booking_id', $noRefundMatch->id)
            ->where('user_id', $latePlayer->id)
            ->value('payment_ref');
        $refundCount = count($this->gateway->refunds);
        app(MatchService::class)->leave($noRefundMatch, $latePlayer);
        $this->assertSame($refundCount, count($this->gateway->refunds));
        $this->assertNotContains($noRefundReference, array_column($this->gateway->refunds, 'reference'));
    }

    public function test_close_preserves_registered_players_and_changes_match_to_closed(): void
    {
        $court = $this->makeCourt(paymentMode: 'on_site');
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '09:00', 1, 3);
        app(MatchService::class)->join($booking, $player);

        $closed = app(MatchService::class)->close($booking, $organizer);

        $this->assertSame('closed', $closed->match_mode);
        $this->assertFalse($closed->is_open);
        $this->assertNotEmpty($closed->invite_code);
        $this->assertDatabaseHas('match_players', ['booking_id' => $booking->id, 'user_id' => $player->id]);
    }

    public function test_underfilled_match_expiration_refunds_all_online_payments_and_notifies_every_party(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        Carbon::setTestNow(Carbon::parse('2029-12-31 07:30:00'));
        $booking = $this->createMatch($court, $organizer, '2030-01-01', '10:00', 1, 2, 'open', 3);
        Carbon::setTestNow(Carbon::parse('2030-01-01 07:30:00'));
        app(MatchService::class)->join($booking, $player);

        $expiredCount = app(MatchService::class)->expireUnderfilledMatches();

        $this->assertSame(1, $expiredCount);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'cancelled',
            'cancelled_by' => 'system',
            'cancel_reason' => 'Nombre minimum de joueurs non atteint',
        ]);
        $playerReference = DB::table('match_players')
            ->where('booking_id', $booking->id)
            ->where('user_id', $player->id)
            ->value('payment_ref');
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $player->id,
            'payment_status' => 'refunded',
        ]);
        $this->assertNotNull(DB::table('match_players')
            ->where('booking_id', $booking->id)
            ->where('user_id', $player->id)
            ->value('refunded_at'));
        $this->assertSame(2, count($this->gateway->refunds));
        $this->assertContains($playerReference, array_column($this->gateway->refunds, 'reference'));
        foreach ([$organizer, $player, $court->club->owner] as $recipient) {
            $this->assertDatabaseHas('app_notifications', [
                'user_id' => $recipient->id,
                'type' => 'match.expired',
            ]);
        }
        $this->assertSame(0, app(MatchService::class)->expireUnderfilledMatches());
    }

    public function test_rescheduling_paid_solo_booking_refunds_old_payment_and_charges_new_slot(): void
    {
        $court = $this->makeCourt(price: 50);
        $court->update([
            'open_time' => '08:00',
            'close_time' => '12:00',
            'slot_duration' => 60,
            'promo_percent' => 20,
            'promo_from' => '09:00',
            'promo_to' => '12:00',
        ]);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        $oldReference = $booking->payment_ref;

        $moved = app(BookingService::class)->reschedule($booking, '2030-01-03', '10:00');

        $this->assertSame('40.000', $moved->price);
        $this->assertContains($oldReference, array_column($this->gateway->refunds, 'reference'));
        $this->assertCount(1, $this->gateway->charges);
        $this->assertSame('paid', $moved->payment_status);
    }

    public function test_rescheduling_match_without_players_updates_price_and_simulated_payment(): void
    {
        $court = $this->makeCourt(price: 100);
        $court->update([
            'promo_percent' => 20,
            'promo_from' => '09:00',
            'promo_to' => '12:00',
        ]);
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '08:00', 1, 3);
        $oldReference = $booking->payment_ref;
        $oldOrganizerShare = (float) $booking->organizer_share;

        $moved = app(BookingService::class)->reschedule($booking, '2030-01-03', '10:00');

        $this->assertSame('80.000', $moved->price);
        $this->assertSame('solo', $moved->match_mode);
        $this->assertSame('paid', $moved->payment_status);
        $this->assertContains(
            ['reference' => $oldReference, 'amount' => $oldOrganizerShare],
            $this->gateway->refunds
        );
        $this->assertSame(2, count($this->gateway->charges));
        $this->assertSame(80.0, $this->gateway->charges[1]['amount']);
        $this->assertSame($this->gateway->charges[1]['reference'], $moved->payment_ref);
    }

    public function test_cancelling_paid_solo_booking_refunds_the_payment(): void
    {
        $court = $this->makeCourt(price: 50);
        $player = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $player, '2030-01-02', '08:00');
        $paymentReference = $booking->payment_ref;

        $cancelled = app(BookingService::class)->cancel($booking, $player);

        $this->assertContains($paymentReference, array_column($this->gateway->refunds, 'reference'));
        $this->assertSame('refunded', $cancelled->payment_status);
        $this->assertNotNull($cancelled->refunded_at);
    }

    public function test_cancelled_match_keeps_players_and_refund_history_but_players_are_not_active(): void
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($court, $organizer, '2030-01-02', '12:00', 1, 3);
        app(MatchService::class)->join($booking, $player);

        app(BookingService::class)->cancel($booking, $organizer);
        $cancelled = $booking->fresh();

        $this->assertDatabaseHas('match_players', [
            'booking_id' => $cancelled->id,
            'user_id' => $player->id,
        ]);
        $summary = BookingSummary::make($cancelled->load(['court.club.city', 'court.sport', 'user', 'players'])->loadCount('players'));
        $this->assertSame(0, $summary['filled_players']);
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $cancelled->id,
            'user_id' => $player->id,
            'payment_status' => 'refunded',
        ]);
    }

    public function test_organizer_cancellation_refunds_registered_players_and_mark_player_paid_is_on_site_only(): void
    {
        $onlineCourt = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $player = User::factory()->create(['role' => 'player']);
        $booking = $this->createMatch($onlineCourt, $organizer, '2030-01-02', '12:00', 1, 3);
        app(MatchService::class)->join($booking, $player);
        $playerReference = DB::table('match_players')
            ->where('booking_id', $booking->id)
            ->where('user_id', $player->id)
            ->value('payment_ref');
        app(BookingService::class)->cancel($booking, $organizer);
        $this->assertContains($playerReference, array_column($this->gateway->refunds, 'reference'));
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $player->id,
            'type' => 'booking.cancelled',
        ]);

        $onsiteCourt = $this->makeCourt(paymentMode: 'on_site');
        $organizer2 = User::factory()->create(['role' => 'player']);
        $player2 = User::factory()->create(['role' => 'player']);
        $onsiteMatch = $this->createMatch($onsiteCourt, $organizer2, '2030-01-02', '14:00', 1, 1);
        app(MatchService::class)->join($onsiteMatch, $player2);
        $this->actingAs($onsiteCourt->club->owner)
            ->postJson("/api/v1/owner/bookings/{$onsiteMatch->id}/mark-paid")
            ->assertOk();
        $paymentResponse = $this->postJson("/api/v1/owner/bookings/{$onsiteMatch->id}/players/{$player2->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('booking.payment_status', 'paid');
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $onsiteMatch->id,
            'user_id' => $player2->id,
            'payment_status' => 'paid',
        ]);
        $this->assertSame('paid', $paymentResponse->json('booking.payment_status'));
        $notification = AppNotification::query()->where('user_id', $player2->id)->where('type', 'match.player_paid')->firstOrFail();
        $this->assertSame($onsiteMatch->id, $notification->data['booking_id']);
    }

    private function createMatch(
        Court $court,
        User $organizer,
        string $date,
        string $time,
        int $present,
        int $needed,
        string $mode = 'open',
        ?int $minPlayers = null
    ): Booking {
        return app(BookingService::class)->book(
            $court,
            $organizer,
            $date,
            $time,
            false,
            $present,
            $needed,
            'intermediate',
            $mode,
            $minPlayers
        );
    }

    private function makeCourt(
        string $paymentMode = 'online',
        float $price = 100,
        int $cancellationHours = 24
    ): Court {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create([
            'role' => 'owner',
            'onboarding_completed_at' => now(),
        ]);
        $city = City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'max_players' => 10]);
        $club = $owner->clubs()->create([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'cancellation_hours' => $cancellationHours,
            'status' => 'published',
        ]);

        return $club->courts()->create([
            'sport_id' => $sport->id,
            'name' => 'Terrain '.$suffix,
            'surface' => 'gazon synthétique',
            'price_per_hour' => $price,
            'is_indoor' => false,
            'has_lighting' => true,
            'has_parking' => false,
            'open_time' => '08:00',
            'close_time' => '23:00',
            'slot_duration' => 60,
            'payment_mode' => $paymentMode,
            'is_active' => true,
        ]);
    }

    private function assertValidationException(callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected a match validation exception.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    private function assertMatchTotalRejected(
        MatchService $matches,
        Court $court,
        int $total,
        int $minimum,
        int $maximum
    ): void {
        try {
            $matches->prepareConfiguration($court, 1, $total - 1, 'intermediate', 'open', null, 100);
            $this->fail("Expected {$total} players to be rejected for a {$minimum}-{$maximum} player sport.");
        } catch (ValidationException $exception) {
            $this->assertSame(
                ["Le nombre total de joueurs doit être compris entre {$minimum} et {$maximum} pour ce sport."],
                $exception->errors()['players_needed']
            );
        }
    }
}

final class FakeMatchPaymentGateway implements PaymentGateway
{
    public array $charges = [];

    public array $refunds = [];

    public bool $failCharges = false;

    public function charge(User $user, float $amount, string $reference): string
    {
        if ($this->failCharges) {
            throw new RuntimeException('Simulated charge failure.');
        }
        $paymentRef = 'SIM-'.Str::upper(Str::random(12));
        $this->charges[] = ['user_id' => $user->id, 'amount' => $amount, 'reference' => $paymentRef];

        return $paymentRef;
    }

    public function refund(string $paymentRef, float $amount): void
    {
        $this->refunds[] = ['reference' => $paymentRef, 'amount' => $amount];
    }
}
