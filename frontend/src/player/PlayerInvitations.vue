<script setup>
import { onMounted, ref } from 'vue'
import { acceptInvitation, declineInvitation, getPlayerInvitations } from '../api'
import { calculateMatchShares } from './bookingShares'
import { formatMatchPrice } from './matchDisplay'

const invitations = ref([])
const loading = ref(true)
const error = ref('')
const busyInvitationId = ref(null)
const joinedInvitationId = ref(null)
const emit = defineEmits(['notify'])

function formatDeadline(value) {
  return value
    ? new Intl.DateTimeFormat('fr-TN', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : ''
}

function formatMatchDate(value) {
  return value
    ? new Intl.DateTimeFormat('fr-TN', {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      year: 'numeric',
    }).format(new Date(`${value}T12:00:00`))
    : ''
}

function levelLabel(level) {
  return { beginner: 'Débutant', intermediate: 'Intermédiaire', advanced: 'Avancé' }[level] || level
}

function invitationShare(booking) {
  if (!booking) return 0
  return calculateMatchShares(
    booking.price,
    booking.players_present,
    booking.players_needed,
  ).playerShare
}

function playerProgress(invitation) {
  const booking = invitation.booking || {}
  const total = Math.max(0, Number(booking.total_players) || 0)
  let filled = Math.min(total, Math.max(0, Number(booking.filled_players) || 0))
  let you = 0

  if (invitation.status === 'accepted' && filled > 0) {
    filled -= 1
    you = 1
  } else if (invitation.status === 'pending' && filled < total) {
    you = 1
  }

  return {
    total,
    filled,
    you,
    empty: Math.max(0, total - filled - you),
    current: invitation.status === 'accepted' ? filled + you : filled,
    position: filled + 1,
  }
}

function segmentWidth(count, total) {
  return total ? `${(count / total) * 100}%` : '0%'
}

function isFull(invitation) {
  const booking = invitation.booking
  return Boolean(booking && Number(booking.total_players) > 0
    && Number(booking.filled_players) >= Number(booking.total_players))
}

function isUnavailable(invitation) {
  return invitation.status === 'expired'
    || isFull(invitation)
    || invitation.booking?.status === 'cancelled'
    || (invitation.status === 'pending' && invitation.booking?.join_open !== true)
}

function availabilityMessage(invitation) {
  if (invitation.status === 'expired') return 'Cette invitation a expiré.'
  if (isFull(invitation)) return 'Ce match est complet.'
  if (invitation.booking?.status === 'cancelled') return 'Ce match a été annulé.'
  if (invitation.status === 'pending' && invitation.booking?.join_open !== true) return 'Les inscriptions à ce match sont closes.'
  return ''
}

async function loadInvitations() {
  loading.value = true
  error.value = ''
  try {
    const result = await getPlayerInvitations()
    invitations.value = result.data || []
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

function statusLabel(status) {
  return {
    pending: 'En attente',
    accepted: 'Acceptée',
    declined: 'Refusée',
    expired: 'Expirée',
  }[status] || status
}

async function respondToInvitation(invitation, action) {
  busyInvitationId.value = invitation.id
  error.value = ''
  try {
    if (action === 'accept') {
      const result = await acceptInvitation(invitation.id)
      joinedInvitationId.value = invitation.id
      emit('notify', result.message || 'Vous avez rejoint le match.')
    } else {
      const result = await declineInvitation(invitation.id)
      emit('notify', result.message || 'Invitation refusée.')
    }
    await loadInvitations()
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busyInvitationId.value = null
  }
}

onMounted(loadInvitations)
</script>

<template>
  <section class="workspace-section">
    <h3>Invitations reçues</h3>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <p v-if="loading" class="loading-state" role="status">Chargement des invitations…</p>
    <p v-else-if="!invitations.length && !error" class="workspace-empty">
      Vous n’avez pas encore reçu d’invitation à un match.
    </p>
    <article
      v-for="invitation in invitations"
      :key="invitation.id"
      class="workspace-card invitation-card"
      :class="{ 'invitation-unavailable': isUnavailable(invitation) }"
    >
      <div class="workspace-card-head">
        <div>
          <strong>{{ invitation.booking?.court?.sport?.name }} · {{ invitation.booking?.court?.name }}</strong>
          <small>{{ invitation.booking?.court?.club?.name }} · {{ invitation.booking?.court?.club?.city }}</small>
        </div>
        <span class="status-pill">
          {{ isFull(invitation) && invitation.status === 'pending' ? 'Complet' : statusLabel(invitation.status) }}
          · {{ levelLabel(invitation.booking?.level) }}
        </span>
      </div>
      <p class="invitation-from">Invitation de {{ invitation.booking?.user?.name || 'un joueur' }}</p>
      <p v-if="invitation.booking">
        {{ formatMatchDate(invitation.booking.date) }} · {{ invitation.booking.start_time }}–{{ invitation.booking.end_time }}
      </p>
      <p v-if="invitation.message">{{ invitation.message }}</p>
      <template v-if="invitation.booking">
        <div
          class="invitation-progress"
          role="img"
          :aria-label="`${playerProgress(invitation).current}/${playerProgress(invitation).total} joueurs`"
        >
          <span
            v-if="playerProgress(invitation).filled"
            class="progress-filled"
            :style="{ width: segmentWidth(playerProgress(invitation).filled, playerProgress(invitation).total) }"
          ></span>
          <span
            v-if="playerProgress(invitation).you"
            class="progress-you"
            :style="{ width: segmentWidth(playerProgress(invitation).you, playerProgress(invitation).total) }"
          ></span>
          <span
            v-if="playerProgress(invitation).empty"
            class="progress-empty"
            :style="{ width: segmentWidth(playerProgress(invitation).empty, playerProgress(invitation).total) }"
          ></span>
        </div>
        <p class="invitation-progress-label">
          {{ playerProgress(invitation).current }}/{{ playerProgress(invitation).total }} joueurs
          <template v-if="invitation.status === 'pending' && !isFull(invitation)">
            · vous serez le {{ playerProgress(invitation).position }}{{ playerProgress(invitation).position === 1 ? 'er' : 'e' }}
          </template>
          <template v-else-if="invitation.status === 'accepted'">
            · vous êtes le {{ playerProgress(invitation).position }}{{ playerProgress(invitation).position === 1 ? 'er' : 'e' }}
          </template>
        </p>
        <div class="invitation-prices">
          <span>Prix total du terrain : <strong>{{ formatMatchPrice(invitation.booking.price) }}</strong></span>
          <span>Votre part : <strong>{{ formatMatchPrice(invitationShare(invitation.booking)) }}</strong></span>
        </div>
        <p v-if="invitation.booking.join_deadline" class="invitation-deadline">
          Inscription avant le {{ formatDeadline(invitation.booking.join_deadline) }}
        </p>
      </template>
      <p v-if="invitation.created_at" class="invitation-received">
        Invitation reçue le {{ formatDeadline(invitation.created_at) }}
      </p>
      <p v-if="availabilityMessage(invitation)" class="invitation-unavailable-message" role="status">
        {{ availabilityMessage(invitation) }}
      </p>
      <p v-if="joinedInvitationId === invitation.id" class="notice notice-success" role="status">
        Vous avez rejoint ce match. <a href="/player/matchs">Voir les Matchs</a>
      </p>
      <template v-if="invitation.status === 'pending' && !isUnavailable(invitation)">
        <div class="invitation-actions">
          <button
            class="confirm-booking"
            type="button"
            :disabled="busyInvitationId === invitation.id"
            @click="respondToInvitation(invitation, 'accept')"
          >{{ busyInvitationId === invitation.id ? 'Traitement…' : `Accepter · ${formatMatchPrice(invitationShare(invitation.booking))}` }}</button>
          <button
            class="secondary-action"
            type="button"
            :disabled="busyInvitationId === invitation.id"
            @click="respondToInvitation(invitation, 'decline')"
          >Refuser</button>
        </div>
      </template>
    </article>
  </section>
</template>

<style scoped>
.invitation-card { transition: opacity .15s ease, filter .15s ease; }
.invitation-unavailable { opacity: .58; filter: grayscale(1); }
.invitation-from,.invitation-received { color: #64736a; font-size: 13px; }
.invitation-progress { display: flex; width: 100%; height: 12px; overflow: hidden; gap: 2px; margin-top: 12px; border-radius: 999px; background: #e8ede8; }
.invitation-progress span { height: 100%; min-width: 0; }
.progress-filled { background: #168263; }
.progress-you { background: #e7a331; }
.progress-empty { background: #e3e9e4; }
.invitation-progress-label { margin: 5px 0 0; color: #405449; font-size: 13px; font-weight: 700; }
.invitation-prices { display: grid; gap: 5px; margin-top: 10px; color: #536258; font-size: 13px; }
.invitation-prices strong { color: #203b2e; }
.invitation-deadline { color: #6a5940; font-size: 13px; }
.invitation-unavailable-message { color: #657269; font-size: 13px; }
.invitation-actions { display: flex; flex-wrap: wrap; gap: 0.6rem; }
</style>
