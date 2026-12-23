<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Assemble les données du message et sélectionne son sujet et sa vue Blade.
 */
class MatchInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        // Réservation et détails du match affichés dans le courriel.
        public Booking $booking,
        // Lien où le destinataire peut consulter ou rejoindre le match.
        public string $inviteUrl,
        // Message facultatif saisi par l'organisateur.
        public ?string $invitationMessage = null
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitation à un match sur Terrain TN');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.match-invitation');
    }
}
