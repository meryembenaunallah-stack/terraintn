<script setup>
import { onMounted, ref, watch } from 'vue'
import { getMatchInvite, joinMatchInvite } from '../api'
import { formatMatchPrice } from './matchDisplay'

const props = defineProps({
  code: { type: String, required: true },
})
const emit = defineEmits(['notify'])
const booking = ref(null)
const loading = ref(false)
const busy = ref(false)
const errorMessage = ref('')

function formatDate(date) {
  return new Intl.DateTimeFormat('fr-TN', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(`${date}T12:00:00`))
}

async function loadInvite() {
  loading.value = true
  errorMessage.value = ''
  booking.value = null
  try {
    const result = await getMatchInvite(props.code)
    booking.value = result.booking
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    loading.value = false
  }
}

async function join() {
  if (!booking.value?.join_open) return
  busy.value = true
  errorMessage.value = ''
  try {
    const result = await joinMatchInvite(props.code)
    booking.value = result.booking
    emit('notify', result.message || 'Vous avez rejoint le match.')
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busy.value = false
  }
}

watch(() => props.code, loadInvite)
onMounted(loadInvite)
</script>

<template>
  <section class="workspace-section match-invite-page">
    <h3>Invitation à un match</h3>
    <div v-if="loading" class="loading-state" role="status">
      <span class="spinner"></span> Chargement de l’invitation…
    </div>
    <p v-else-if="errorMessage && !booking" class="notice notice-error" role="alert">{{ errorMessage }}</p>
    <article v-else-if="booking" class="workspace-card">
      <div class="workspace-card-head">
        <div>
          <strong>{{ booking.court?.sport?.name }} · {{ booking.court?.name }}</strong>
          <small>{{ booking.court?.club?.name }} · {{ booking.court?.club?.city }}</small>
        </div>
        <span class="status-pill">{{ booking.level === 'beginner' ? 'Débutant' : booking.level === 'advanced' ? 'Avancé' : 'Intermédiaire' }}</span>
      </div>
      <div class="workspace-card-meta">
        <span>{{ formatDate(booking.date) }} · {{ booking.start_time }}–{{ booking.end_time }}</span>
        <span>Organisateur : {{ booking.user?.name || 'Joueur' }}</span>
      </div>
      <div class="match-progress">
        <strong>{{ booking.filled_players }}/{{ booking.total_players }} joueurs</strong>
        <span>Votre part : {{ formatMatchPrice(booking.share_per_player) }}</span>
      </div>
      <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
      <p v-if="booking.has_joined" class="notice notice-success" role="status">Vous êtes déjà inscrit à ce match.</p>
      <p v-if="!booking.join_open" class="notice notice-error" role="status">
        {{ booking.remaining_players === 0 ? 'Ce match est complet.' : 'Les inscriptions sont closes.' }}
      </p>
      <button class="confirm-booking" :disabled="busy || !booking.join_open || booking.has_joined" @click="join">
        {{ busy ? 'Inscription…' : booking.has_joined ? 'Déjà inscrit' : `Rejoindre pour ${formatMatchPrice(booking.share_per_player)}` }}
      </button>
      <p class="payment-note">Si le minimum n’est pas atteint 3 h avant le match, celui-ci sera annulé et les joueurs payés seront remboursés.</p>
    </article>
  </section>
</template>
