<?php

namespace Tests\Feature;

use App\Mail\MatchInvitationMail;
use App\Models\City;
use App\Models\Court;
use App\Models\MatchInvitation;
use App\Models\Sport;
use App\Models\User;
use App\Services\BookingService;
use App\Services\MatchService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Vérifie le flux d'invitation par e-mail depuis Blade et l'API. */
class MatchInvitationEmailTest extends TestCase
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

    public function test_blade_booking_can_invite_friends_when_creating_a_match(): void
    {
        Mail::fake();
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);

        $this->actingAs($organizer)
            ->post(route('bookings.store'), [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'is_open' => 1,
                'match_mode' => 'closed',
                'players_present' => 1,
                'players_needed' => 3,
                'level' => 'beginner',
                'min_players' => 3,
                'match_emails' => 'friend1@example.test, friend2@example.test',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('match_invitations', 2);
        $this->assertDatabaseHas('match_invitations', [
            'invitee_email' => 'friend1@example.test',
            'status' => 'pending',
        ]);
        Mail::assertSent(MatchInvitationMail::class, 2);
    }

    public function test_invalid_invitation_rolls_back_booking_creation(): void
    {
        Mail::fake();
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $owner = $court->club->owner;

        $this->actingAs($organizer)
            ->post(route('bookings.store'), [
                'court_id' => $court->id,
                'date' => '2030-01-02',
                'start_time' => '08:00',
                'is_open' => 1,
                'match_mode' => 'closed',
                'players_present' => 1,
                'players_needed' => 3,
                'level' => 'beginner',
                'min_players' => 3,
                'match_emails' => $owner->email,
            ])
            ->assertSessionHasErrors('emails');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertDatabaseCount('match_invitations', 0);
        Mail::assertNothingSent();
    }

    public function test_invitation_success_message_explains_when_mail_is_only_logged(): void
    {
        Mail::fake();
        $loggedMessage = 'Invitation(s) enregistrée(s). Les joueurs ayant un compte à cette adresse la voient dans « Invitations »; configurez SMTP pour envoyer un e-mail aux autres adresses.';

        config(['mail.default' => 'log']);
        [$webBooking, $webOrganizer] = $this->makeClosedMatch();
        $this->actingAs($webOrganizer)
            ->post(route('matches.invitations.store', $webBooking), [
                'emails' => ['logged-web@example.test'],
            ])
            ->assertSessionHas('success', $loggedMessage);

        [$apiBooking, $apiOrganizer] = $this->makeClosedMatch();
        $this->actingAs($apiOrganizer)
            ->postJson('/api/v1/bookings/'.$apiBooking->id.'/match/invitations', [
                'emails' => ['logged-api@example.test'],
            ])
            ->assertCreated()
            ->assertJsonPath('message', $loggedMessage);

        config(['mail.default' => 'smtp']);
        [$smtpBooking, $smtpOrganizer] = $this->makeClosedMatch();
        $this->actingAs($smtpOrganizer)
            ->post(route('matches.invitations.store', $smtpBooking), [
                'emails' => ['smtp@example.test'],
            ])
            ->assertSessionHas('success', 'Invitation(s) enregistrée(s). Les joueurs déjà inscrits reçoivent une notification dans l’application; les autres reçoivent un e-mail.');
    }

    public function test_blade_invitation_page_accepts_declines_and_expires_after_24_hours(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'blade-invite@example.test']);
        $this->invite($booking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();

        $this->actingAs($recipient)
            ->get(route('matches.invitations'))
            ->assertOk()
            ->assertSee('En attente')
            ->assertSee(route('matches.invitations.accept', $invitation), false);

        $this->post(route('matches.invitations.decline', $invitation))
            ->assertRedirect(route('matches.invitations'));
        $this->assertSame('declined', $invitation->fresh()->status);

        [$secondBooking, $secondOrganizer] = $this->makeClosedMatch();
        $secondRecipient = User::factory()->create(['role' => 'player', 'email' => 'blade-expire@example.test']);
        $this->invite($secondBooking, $secondOrganizer, [$secondRecipient->email]);
        $secondInvitation = MatchInvitation::query()->latest('id')->firstOrFail();
        Carbon::setTestNow(Carbon::parse('2030-01-02 08:00:01'));

        $this->actingAs($secondRecipient)
            ->get(route('matches.invitations'))
            ->assertOk()
            ->assertSee('Expirée');
        $this->assertSame('expired', $secondInvitation->fresh()->status);
    }

    public function test_blade_invitation_to_an_existing_player_works_without_smtp(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create([
            'role' => 'player',
            'email' => 'registered-player@example.test',
        ]);

        $this->actingAs($organizer)
            ->post(route('matches.invitations.store', $booking), [
                'emails' => $recipient->email,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $invitation = MatchInvitation::query()->where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame($recipient->id, $invitation->invitee_id);
        $this->assertSame('pending', $invitation->status);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $recipient->id,
            'type' => 'match.invited',
        ]);
        Mail::assertNothingSent();

        $this->actingAs($recipient)
            ->get(route('matches.invitations'))
            ->assertOk()
            ->assertSee($booking->court->name)
            ->assertSee('En attente');
    }

    public function test_closed_match_rejects_code_only_and_pending_invitation_can_be_cancelled(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'cancel-ledger@example.test']);
        $this->invite($booking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();

        $codeOnlyPlayer = User::factory()->create(['role' => 'player']);
        $this->actingAs($codeOnlyPlayer)
            ->post(route('matches.join', $booking), ['invite_code' => $booking->invite_code])
            ->assertSessionHasErrors('match');
        $this->assertDatabaseMissing('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $codeOnlyPlayer->id,
        ]);

        $this->actingAs($organizer)
            ->delete(route('matches.invitations.cancel', $invitation))
            ->assertRedirect();
        $this->assertSame('cancelled', $invitation->fresh()->status);
    }

    public function test_organizer_can_invite_multiple_emails_and_only_recipients_see_the_invitations(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'invited@example.test']);
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $this->actingAs($organizer)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match/invitations', [
                'emails' => [$recipient->email, 'second@example.test'],
                'message' => 'À bientôt sur le terrain !',
            ])
            ->assertCreated()
            ->assertJsonCount(2, 'invitations')
            ->assertJsonPath('invitations.0.status', 'pending');

        Mail::assertSent(MatchInvitationMail::class, 1);
        $invitation = MatchInvitation::query()->where('invitee_email', $recipient->email)->firstOrFail();
        $this->assertSame($organizer->id, $invitation->inviter_id);
        $this->assertSame($recipient->id, $invitation->invitee_id);
        $this->assertSame('À bientôt sur le terrain !', $invitation->message);
        $this->assertSame('pending', $invitation->status);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $recipient->id,
            'type' => 'match.invited',
        ]);
        $this->assertSame($booking->id, $recipient->appNotifications()->firstOrFail()->data['booking_id']);

        $this->actingAs($recipient)
            ->getJson('/api/v1/player/invitations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.booking.id', $booking->id);

        $this->actingAs($otherPlayer)
            ->getJson('/api/v1/player/invitations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pending_invitation_reserves_a_place_and_can_be_accepted(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'accept@example.test']);
        $this->invite($booking, $organizer, [
            $recipient->email,
            'reserved-two@example.test',
            'reserved-three@example.test',
        ]);
        $invitation = MatchInvitation::query()->firstOrFail();

        $nonRecipient = User::factory()->create(['role' => 'player']);
        $this->actingAs($nonRecipient)
            ->postJson('/api/v1/matches/invite/'.$booking->fresh()->invite_code.'/players')
            ->assertUnprocessable();
        $this->assertDatabaseMissing('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $nonRecipient->id,
        ]);

        $this->actingAs($recipient)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/accept')
            ->assertOk()
            ->assertJsonPath('message', 'Vous avez rejoint le match.');

        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $booking->id,
            'user_id' => $recipient->id,
            'payment_status' => 'paid',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $organizer->id,
            'type' => 'match.joined',
        ]);
    }

    public function test_recipient_can_decline_and_organizer_is_notified(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'decline@example.test']);
        $this->invite($booking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();

        $this->actingAs($recipient)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/decline')
            ->assertOk()
            ->assertJsonPath('invitation.status', 'declined');

        $this->assertSame('declined', $invitation->fresh()->status);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $organizer->id,
            'type' => 'match.invitation_declined',
        ]);
        $this->assertSame($booking->id, $organizer->appNotifications()->firstOrFail()->data['booking_id']);
    }

    public function test_inviting_more_players_than_available_places_fails_atomically(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();

        $this->actingAs($organizer)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match/invitations', [
                'emails' => ['one@example.test', 'two@example.test', 'three@example.test', 'four@example.test'],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('match_invitations', 0);
        Mail::assertNothingSent();
    }

    public function test_invitation_expires_at_the_join_cutoff_and_cannot_be_accepted(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'late@example.test']);
        $this->invite($booking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();

        Carbon::setTestNow(Carbon::parse('2030-01-02 06:00:00'));
        $this->actingAs($recipient)
            ->getJson('/api/v1/player/invitations')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'expired');
        $this->actingAs($recipient)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/accept')
            ->assertUnprocessable();
        $this->assertSame('expired', $invitation->fresh()->status);
    }

    public function test_only_the_invitee_can_accept_or_decline_an_invitation(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'right@example.test']);
        $wrongPlayer = User::factory()->create(['role' => 'player']);
        $this->invite($booking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();

        $this->actingAs($wrongPlayer)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/accept')
            ->assertForbidden();
        $this->actingAs($wrongPlayer)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/decline')
            ->assertForbidden();
        $this->assertSame('pending', $invitation->fresh()->status);
    }

    public function test_pending_email_is_matched_to_a_user_when_they_later_log_in(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $this->invite($booking, $organizer, ['later@example.test']);
        $recipient = User::factory()->create(['role' => 'player', 'email' => 'later@example.test']);

        Auth::login($recipient);

        $this->assertSame($recipient->id, MatchInvitation::query()->firstOrFail()->invitee_id);
        $this->assertDatabaseHas('app_notifications', [
            'user_id' => $recipient->id,
            'type' => 'match.invited',
        ]);
    }

    public function test_non_organizer_cannot_invite_and_open_matches_can_be_emailed(): void
    {
        Mail::fake();
        [$booking, $organizer] = $this->makeClosedMatch();
        $otherPlayer = User::factory()->create(['role' => 'player']);

        $this->actingAs($otherPlayer)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match/invitations', [
                'emails' => ['recipient@example.test'],
            ])
            ->assertForbidden();

        $openBooking = app(BookingService::class)->book(
            $booking->court,
            $organizer,
            '2030-01-03',
            '08:00'
        );
        app(MatchService::class)->open($openBooking, $organizer, 1, 3, 'beginner', 'open');

        $this->actingAs($organizer)
            ->postJson('/api/v1/bookings/'.$openBooking->id.'/match/invitations', [
                'emails' => ['recipient@example.test'],
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'invitations');

        Mail::assertSent(
            MatchInvitationMail::class,
            fn (MatchInvitationMail $mail): bool => str_ends_with($mail->inviteUrl, '/player/invitations')
        );
        $this->assertDatabaseCount('match_invitations', 1);
    }

    public function test_open_match_email_invitations_reserve_places_and_can_be_accepted(): void
    {
        Mail::fake();
        [$closedBooking, $organizer] = $this->makeClosedMatch();
        $openBooking = app(BookingService::class)->book(
            $closedBooking->court,
            $organizer,
            '2030-01-03',
            '08:00'
        );
        app(MatchService::class)->open($openBooking, $organizer, 1, 3, 'beginner', 'open');

        $recipient = User::factory()->create(['role' => 'player', 'email' => 'open-accept@example.test']);
        $this->invite($openBooking, $organizer, [$recipient->email]);
        $invitation = MatchInvitation::query()->firstOrFail();
        $otherPlayers = User::factory()->count(2)->create(['role' => 'player']);

        foreach ($otherPlayers as $player) {
            $this->actingAs($player)
                ->postJson('/api/v1/matches/'.$openBooking->id.'/players')
                ->assertOk();
        }

        $overflowPlayer = User::factory()->create(['role' => 'player']);
        $this->actingAs($overflowPlayer)
            ->postJson('/api/v1/matches/'.$openBooking->id.'/players')
            ->assertUnprocessable();

        $this->actingAs($recipient)
            ->postJson('/api/v1/invitations/'.$invitation->id.'/accept')
            ->assertOk()
            ->assertJsonPath('message', 'Vous avez rejoint le match.');

        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertSame(3, $openBooking->fresh()->players()->count());
        $this->assertDatabaseHas('match_players', [
            'booking_id' => $openBooking->id,
            'user_id' => $recipient->id,
        ]);
    }

    private function invite($booking, User $organizer, array $emails): void
    {
        $this->actingAs($organizer)
            ->postJson('/api/v1/bookings/'.$booking->id.'/match/invitations', ['emails' => $emails])
            ->assertCreated();
    }

    private function makeClosedMatch(): array
    {
        $court = $this->makeCourt();
        $organizer = User::factory()->create(['role' => 'player']);
        $booking = app(BookingService::class)->book($court, $organizer, '2030-01-02', '08:00');
        app(MatchService::class)->open($booking, $organizer, 1, 3, 'beginner', 'closed');

        return [$booking->fresh(), $organizer, $court];
    }

    private function makeCourt(): Court
    {
        $suffix = Str::lower(Str::random(8));
        $owner = User::factory()->create(['role' => 'owner']);
        $city = City::create(['name' => 'Ville '.$suffix]);
        $sport = Sport::create(['name' => 'Sport '.$suffix, 'min_players' => 2, 'max_players' => 4]);
        $club = $owner->clubs()->create([
            'city_id' => $city->id,
            'name' => 'Club '.$suffix,
            'address' => 'Adresse '.$suffix,
            'status' => 'published',
        ]);

        return $club->courts()->create([
            'sport_id' => $sport->id,
            'name' => 'Terrain '.$suffix,
            'surface' => 'surface',
            'price_per_hour' => 50,
            'is_indoor' => false,
            'has_lighting' => true,
            'has_parking' => false,
            'open_time' => '08:00',
            'close_time' => '22:00',
            'slot_duration' => 60,
        ]);
    }
}
