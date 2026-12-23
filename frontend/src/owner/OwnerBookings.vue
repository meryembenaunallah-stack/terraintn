<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  cancelBooking,
  getOwnerBookings,
  getOwnerCourts,
  markOwnerBookingNoShow,
  markOwnerBookingPaid,
  markOwnerMatchPlayerPaid,
} from '../api'

const props = defineProps({
  clubs: { type: Array, default: () => [] },
})
const emit = defineEmits(['updated', 'notify'])
const filters = reactive({ court: '', from: '', to: '', q: '', status: '', per_page: 12 })
const bookings = ref([])
const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const cancelReasons = reactive({})
const loading = ref(false)
const error = ref('')
const notice = ref('')
const requestedBookingId = ref((() => {
  const value = new URLSearchParams(window.location.search).get('booking')
  return value && /^\d+$/.test(value) ? Number(value) : null
})())
const selectedBookingId = ref(requestedBookingId.value)
const selectedBooking = computed(() => bookings.value.find((booking) => booking.id === selectedBookingId.value) || null)
const busyAction = ref(false)
const courtOptions = ref([])
async function loadCourtOptions() {
  try {
    const results = await Promise.all(props.clubs.map((club) => getOwnerCourts(club.id)))
    courtOptions.value = results.flatMap((result) => result.data)
  } catch (requestError) {
    error.value = requestError.message
  }
}

async function load(page = currentPage.value) {
  loading.value = true
  error.value = ''
  try {
    const result = await getOwnerBookings({
      ...filters,
      ...(requestedBookingId.value ? { booking: requestedBookingId.value } : {}),
      page,
    })
    bookings.value = result.data
    currentPage.value = result.current_page
    lastPage.value = result.last_page
    total.value = result.total
    selectedBookingId.value = requestedBookingId.value && result.data.some((booking) => booking.id === requestedBookingId.value)
      ? requestedBookingId.value
      : (result.data.some((booking) => booking.id === selectedBookingId.value) ? selectedBookingId.value : null)
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

async function cancel(booking) {
  busyAction.value = true
  error.value = ''
  try {
    const result = await cancelBooking(booking.id, { cancel_reason: cancelReasons[booking.id] })
    notice.value = result.message
    cancelReasons[booking.id] = ''
    await load(currentPage.value)
    emit('updated')
    emit('notify', result.message)
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busyAction.value = false
  }
}

async function updatePayment(booking, action, message) {
  busyAction.value = true
  loading.value = true
  error.value = ''
  try {
    const result = await action(booking.id)
    notice.value = result.message || message
    await load(currentPage.value)
    emit('updated')
    emit('notify', result.message || message)
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
    busyAction.value = false
  }
}

function updatePlayerPayment(booking, player) {
  return updatePayment(
    booking,
    () => markOwnerMatchPlayerPaid(booking.id, player.id),
    'Paiement du joueur enregistré.',
  )
}

function paymentStatusLabel(status) {
  return {
    paid: 'Payé',
    partial: 'Partiel',
    no_show: 'Absence',
    refunded: 'Remboursé',
    unpaid: 'À payer',
  }[status] || status
}

function matchLabel(booking) {
  if (booking.match_mode === 'solo') return '—'
  return `Match ${booking.match_mode === 'closed' ? 'fermé' : 'ouvert'} ${booking.filled_players}/${booking.total_players}`
}

function clearBookingTarget() {
  selectedBookingId.value = null
  if (requestedBookingId.value) {
    requestedBookingId.value = null
    history.replaceState({}, '', window.location.pathname)
    load(1)
  }
}

function applyFilters() {
  if (requestedBookingId.value) history.replaceState({}, '', window.location.pathname)
  requestedBookingId.value = null
  selectedBookingId.value = null
  load(1)
}

function isUpcoming(booking) {
  return new Date(`${booking.date}T${booking.start_time}:00`) > new Date()
}

function hasEnded(booking) {
  return new Date(`${booking.date}T${booking.end_time}:00`) <= new Date()
}

function formatPrice(price) {
  return `${Number(price).toFixed(3)} TND`
}

onMounted(async () => {
  await loadCourtOptions()
  await load(1)
})
</script>

<template>
  <section class="workspace-section">
    <h3>Réservations reçues <small>({{ total }})</small></h3>
    <form class="workspace-filters owner-booking-filters" @submit.prevent="applyFilters">
      <label>Recherche nom/téléphone<input v-model="filters.q" type="search" /></label>
      <label>Terrain
        <select v-model="filters.court">
          <option value="">Tous les terrains</option>
          <option v-for="court in courtOptions" :key="court.id" :value="court.id">{{ court.name }}</option>
        </select>
      </label>
      <label>Du <input v-model="filters.from" type="date" /></label>
      <label>Au <input v-model="filters.to" type="date" /></label>
      <label>Statut
        <select v-model="filters.status">
        <option value="">Tous</option><option value="confirmed">Confirmées</option><option value="cancelled">Annulées</option>
        </select>
      </label>
      <label>Par page
        <select v-model.number="filters.per_page"><option :value="12">12</option><option :value="24">24</option><option :value="50">50</option></select>
      </label>
      <button class="secondary-action" :disabled="loading">Filtrer</button>
    </form>

    <p v-if="notice" class="notice notice-success" role="status">{{ notice }}</p>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <p v-if="loading && !bookings.length" class="loading-state" role="status">Chargement des réservations…</p>
    <p v-else-if="!bookings.length" class="workspace-empty">Aucune réservation pour ces critères.</p>
    <div v-else class="owner-booking-layout">
      <div class="owner-booking-table-wrap">
        <table class="owner-booking-table">
          <thead><tr><th scope="col">Date et heure</th><th scope="col">Client</th><th scope="col">Terrain</th><th scope="col">Match</th><th scope="col">Statut</th><th scope="col">Paiement</th><th scope="col">Prix</th></tr></thead>
          <tbody>
            <tr v-for="booking in bookings" :key="booking.id" :class="{ 'owner-booking-selected': booking.id === selectedBookingId }">
              <td><button class="owner-booking-row-button" @click="selectedBookingId = booking.id">{{ booking.date }}<small>{{ booking.start_time }}–{{ booking.end_time }}</small></button></td>
              <td>{{ booking.customer_name || booking.user?.name || 'Client' }}<small>{{ booking.customer_phone || booking.user?.phone || 'Téléphone non renseigné' }}</small></td>
              <td>{{ booking.court?.club.name }}<small>{{ booking.court?.name }}</small></td>
              <td>{{ matchLabel(booking) }}</td>
              <td><span class="status-pill" :class="{ 'status-cancelled': booking.status === 'cancelled' }">
                {{ booking.status === 'cancelled' ? 'Annulée' : 'Confirmée' }}
              </span></td>
              <td>{{ paymentStatusLabel(booking.payment_status) }}</td>
              <td>{{ formatPrice(booking.price) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <aside v-if="selectedBooking" class="owner-booking-detail" aria-label="Détail de la réservation">
        <header class="owner-panel-heading">
          <div><h4>{{ selectedBooking.court?.club.name }} · {{ selectedBooking.court?.name }}</h4><small>{{ selectedBooking.date }} · {{ selectedBooking.start_time }}–{{ selectedBooking.end_time }}</small></div>
          <button class="text-button" aria-label="Fermer le détail" @click="clearBookingTarget">Fermer ×</button>
        </header>
        <dl class="owner-booking-facts">
          <div><dt>Joueur</dt><dd>{{ selectedBooking.customer_name || selectedBooking.user?.name || 'Client' }}</dd></div>
          <div><dt>Téléphone</dt><dd>{{ selectedBooking.customer_phone || selectedBooking.user?.phone || 'Non renseigné' }}</dd></div>
          <div><dt>Référence</dt><dd>{{ selectedBooking.payment_ref || 'Non disponible' }}</dd></div>
          <div><dt>Prix figé</dt><dd>{{ formatPrice(selectedBooking.price) }}</dd></div>
          <div><dt>Match</dt><dd>{{ matchLabel(selectedBooking) }}</dd></div>
          <div><dt>Paiement</dt><dd>{{ paymentStatusLabel(selectedBooking.payment_status) }}</dd></div>
          <div><dt>Source</dt><dd>{{ selectedBooking.source === 'walk_in' ? 'Sur place' : 'En ligne' }}</dd></div>
        </dl>
        <ul v-if="selectedBooking.players?.length" class="owner-match-player-list">
          <li v-for="player in selectedBooking.players" :key="player.id">
            <span><strong>{{ player.name }}</strong><small>{{ paymentStatusLabel(player.payment_status) }} · {{ player.amount === null ? '—' : formatPrice(player.amount) }}</small></span>
            <button
              v-if="selectedBooking.status === 'confirmed' && selectedBooking.court?.payment_mode === 'on_site' && player.payment_status !== 'paid'"
              class="secondary-action"
              :disabled="busyAction"
              @click="updatePlayerPayment(selectedBooking, player)"
            >Marquer payé</button>
          </li>
        </ul>
        <p v-if="selectedBooking.cancel_reason" class="cost-share">Motif de l’annulation : {{ selectedBooking.cancel_reason }}</p>
        <div v-if="selectedBooking.status === 'confirmed'" class="workspace-actions">
          <button
            v-if="selectedBooking.payment_status === 'unpaid' && (selectedBooking.match_mode === 'solo' || (selectedBooking.court?.payment_mode === 'on_site' && !selectedBooking.organizer_paid))"
            class="secondary-action"
            :disabled="busyAction"
            @click="updatePayment(selectedBooking, markOwnerBookingPaid, 'Paiement enregistré.')"
          >{{ selectedBooking.match_mode === 'solo' ? 'Marquer payé' : 'Marquer payé (organisateur)' }}</button>
          <button v-if="hasEnded(selectedBooking) && selectedBooking.payment_status !== 'no_show'" class="secondary-action" :disabled="busyAction" @click="updatePayment(selectedBooking, markOwnerBookingNoShow, 'Absence enregistrée.')">No-show</button>
        </div>
        <form v-if="selectedBooking.status === 'confirmed' && isUpcoming(selectedBooking)" class="owner-cancel-form" @submit.prevent="cancel(selectedBooking)">
          <label :for="`cancel-reason-${selectedBooking.id}`">Motif de l’annulation
            <input :id="`cancel-reason-${selectedBooking.id}`" v-model="cancelReasons[selectedBooking.id]" maxlength="255" required />
          </label>
          <button class="danger-action" :disabled="busyAction">Annuler et rembourser</button>
        </form>
      </aside>
    </div>
    <nav v-if="lastPage > 1" class="pagination-controls" aria-label="Pagination des réservations reçues">
      <button :disabled="currentPage <= 1 || loading" @click="load(currentPage - 1)">Précédent</button>
      <span>Page {{ currentPage }} sur {{ lastPage }}</span>
      <button :disabled="currentPage >= lastPage || loading" @click="load(currentPage + 1)">Suivant</button>
    </nav>
  </section>
</template>
