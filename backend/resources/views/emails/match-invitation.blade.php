{{-- Courriel envoyé aux adresses qui ne sont pas encore associées à un compte joueur. --}}
<h1>Vous êtes invité à un match</h1>
<p>{{ $booking->user?->name }} vous invite à rejoindre un match sur Terrain TN.</p>
@if ($invitationMessage)
    <p>Message de l’organisateur : {{ $invitationMessage }}</p>
@endif
<p>
    {{ $booking->court?->name }} — {{ $booking->court?->club?->name }}<br>
    {{ $booking->date->format('d/m/Y') }} à {{ substr((string) $booking->start_time, 0, 5) }}
</p>
{{-- Le lien dépend du mode du match et est construit par MatchService. --}}
<p><a href="{{ $inviteUrl }}">Consulter l’invitation et rejoindre le match</a></p>
<p>Connectez-vous ou créez un compte joueur pour répondre à cette invitation.</p>
