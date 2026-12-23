<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import {
  cancelBooking as cancelOwnerBooking,
  createCourtBlock,
  createOwnerBooking,
  deleteCourtBlock,
  getOwnerPlanning,
} from '../api'

const props = defineProps({
  walkInRequest: { type: Number, default: 0 },
})
const local = new Date(Date.now() - new Date().getTimezoneOffset() * 60000)
const filters = reactive({
  date: local.toISOString().slice(0, 10),
})
const courts = ref([])
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const selectedSlot = ref(null)
const walkIn = reactive({ customer_name: '', customer_phone: '' })
const blockReason = ref('')
const cancelReason = ref('')
const slotRows = computed(() => [...new Set(courts.value.flatMap(
  (court) => court.slots.map((slot) => slot.start_time),
))].sort())
const selectedCell = computed(() => {
  if (!selectedSlot.value) return null
  const { court, slot } = selectedSlot.value
  return { court, slot }
})

async function load() {
  loading.value = true
  error.value = ''
  try {
    const result = await getOwnerPlanning({ ...filters })
    courts.value = result.courts
    if (selectedSlot.value) {
      const currentCourt = courts.value.find((court) => court.id === selectedSlot.value.court.id)
      selectedSlot.value = currentCourt
        ? { court: currentCourt, slot: currentCourt.slots.find((slot) => slot.start_time === selectedSlot.value.slot.start_time) || selectedSlot.value.slot }
        : null
    }
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

function slotFor(court, startTime) {
  return court.slots.find((slot) => slot.start_time === startTime)
}

function matchSlotLabel(booking) {
  const mode = booking.match_mode === 'closed' ? 'fermé' : 'ouvert'
  return `Match ${mode} ${booking.filled_players}/${booking.total_players}`
}

function bookingStatusLabel(slot) {
  if (slot.state === 'match_open') return 'Match ouvert'
  if (slot.state === 'match_closed') return 'Match fermé'
  return 'Réservé'
}

function paymentStatusLabel(status) {
  return {
    paid: 'Payé',
    pending: 'À régler sur place',
    partial: 'Partiel',
    refunded: 'Remboursé',
    no_show: 'Absent',
    unpaid: 'À payer',
  }[status] || status
}

function moveDate(days) {
  const date = new Date(`${filters.date}T12:00:00`)
  date.setDate(date.getDate() + days)
  filters.date = new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
  load()
}

function openCell(court, slot) {
  selectedSlot.value = { court, slot }
  cancelReason.value = ''
  blockReason.value = ''
  Object.assign(walkIn, { customer_name: '', customer_phone: '' })
}

async function perform(action) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const result = await action()
    notice.value = result.message
    selectedSlot.value = null
    await load()
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

function submitWalkIn() {
  const { court, slot } = selectedSlot.value
  return perform(() => createOwnerBooking({
    court_id: court.id,
    date: filters.date,
    start_time: slot.start_time,
    ...walkIn,
  }))
}

function submitBlock() {
  const { court, slot } = selectedSlot.value
  return perform(() => createCourtBlock(court.id, {
    date: filters.date,
    start_time: slot.start_time,
    end_time: slot.end_time,
    reason: blockReason.value,
  }))
}

function removeBlock() {
  const { court, slot } = selectedSlot.value
  return perform(() => deleteCourtBlock(court.id, slot.block.id))
}

function submitCancellation() {
  const { slot } = selectedSlot.value
  return perform(() => cancelOwnerBooking(slot.booking.id, { cancel_reason: cancelReason.value }))
}

function requestWalkInSlot() {
  const firstFreeSlot = courts.value
    .map((court) => ({ court, slot: court.slots.find((item) => item.state === 'free') }))
    .find((entry) => entry.slot)
  if (firstFreeSlot) openCell(firstFreeSlot.court, firstFreeSlot.slot)
  else error.value = 'Aucun créneau libre aujourd’hui pour saisir une réservation sur place.'
}

onMounted(async () => {
  await load()
  if (props.walkInRequest) requestWalkInSlot()
})
watch(() => props.walkInRequest, (request, previous) => {
  if (request > previous) requestWalkInSlot()
})
</script>

<template>
  <section class="workspace-section">
    <header class="owner-screen-heading">
      <div><h3>Planning des terrains</h3><p class="owner-muted">{{ new Date(`${filters.date}T12:00:00`).toLocaleDateString('fr-TN', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) }}</p></div>
      <div class="owner-day-navigation" role="group" aria-label="Navigation du planning">
        <button class="secondary-action" type="button" aria-label="Jour précédent" :disabled="loading" @click="moveDate(-1)">← Jour précédent</button>
        <button class="secondary-action" type="button" :disabled="loading" @click="moveDate(1)">Jour suivant →</button>
      </div>
    </header>
    <form class="workspace-filters" @submit.prevent="load">
      <label>Date <input v-model="filters.date" type="date" required /></label>
      <button class="secondary-action" :disabled="loading">Afficher</button>
    </form>
    <p v-if="notice" class="notice notice-success" role="status">{{ notice }}</p>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <p v-if="loading && !courts.length" class="loading-state" role="status">Chargement du planning…</p>
    <p v-else-if="!courts.length" class="workspace-empty">Aucun terrain pour cette date et ce club.</p>
    <template v-else>
      <div class="owner-planning-legend" aria-label="Légende des créneaux">
        <span><i class="owner-legend-free"></i>Libre</span><span><i class="owner-legend-booked"></i>Réservé</span><span><i class="owner-legend-match"></i>Match ouvert</span><span><i class="owner-legend-match-closed"></i>Match fermé</span><span><i class="owner-legend-blocked"></i>Bloqué</span><span><i class="owner-legend-past"></i>Passé</span>
      </div>
      <div class="owner-planning-table-wrap">
        <table class="owner-planning-table">
          <thead>
            <tr><th scope="col">Créneau de début</th><th v-for="court in courts" :key="court.id" scope="col">{{ court.name }}<small>{{ court.club.name }}</small></th></tr>
          </thead>
          <tbody>
            <tr v-for="time in slotRows" :key="time">
              <th scope="row">{{ time }}</th>
              <td v-for="court in courts" :key="court.id">
                <button
                  v-if="slotFor(court, time)"
                  class="owner-planning-cell"
                  :class="`owner-slot-${slotFor(court, time).state}`"
                  type="button"
                  :aria-label="`${court.name}, ${time}, ${slotFor(court, time).state === 'free' ? 'libre' : slotFor(court, time).state === 'match_open' ? 'match ouvert' : slotFor(court, time).state === 'match_closed' ? 'match fermé' : slotFor(court, time).state === 'booked' ? 'réservé' : slotFor(court, time).state === 'blocked' ? 'bloqué' : 'passé'}`"
                  @click="openCell(court, slotFor(court, time))"
                >
                  <template v-if="slotFor(court, time).booking">
                    <span class="owner-planning-status">{{ bookingStatusLabel(slotFor(court, time)) }}</span>
                    <small v-if="['match_open', 'match_closed'].includes(slotFor(court, time).state)">{{ matchSlotLabel(slotFor(court, time).booking) }}</small>
                    <small v-else>{{ slotFor(court, time).booking.player }}</small>
                  </template>
                  <template v-else-if="slotFor(court, time).block">
                    <span class="owner-planning-status">Bloqué</span>
                    <small>{{ slotFor(court, time).block.reason || 'Blocage' }}</small>
                  </template>
                  <template v-else>
                    <small>{{ slotFor(court, time).state === 'free' ? 'Libre' : slotFor(court, time).state === 'past' ? 'Passé' : '' }}</small>
                  </template>
                </button>
                <span v-else class="owner-planning-cell-empty" aria-label="Hors des heures du terrain">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <aside v-if="selectedCell" class="owner-slot-drawer" aria-label="Actions sur le créneau">
      <header class="owner-panel-heading">
        <div><h4>{{ selectedCell.court.name }} · {{ selectedCell.slot.start_time }}–{{ selectedCell.slot.end_time }}</h4><small>{{ selectedCell.court.club.name }} · {{ filters.date }}</small></div>
        <button class="text-button" type="button" aria-label="Fermer le détail du créneau" @click="selectedSlot = null">Fermer ×</button>
      </header>
      <template v-if="selectedCell.slot.booking">
        <p><strong>Client :</strong> {{ selectedCell.slot.booking.player }}</p>
        <p><strong>Téléphone :</strong> {{ selectedCell.slot.booking.phone || 'Non renseigné' }}</p>
        <a v-if="selectedCell.slot.booking.phone" class="secondary-action owner-contact-link" :href="`tel:${selectedCell.slot.booking.phone}`">Contacter</a>
        <p><strong>Prix :</strong> {{ Number(selectedCell.slot.booking.price).toFixed(3) }} TND · {{ selectedCell.slot.booking.source === 'walk_in' ? 'Sur place' : 'En ligne' }}</p>
        <p><strong>Paiement :</strong> {{ paymentStatusLabel(selectedCell.slot.booking.payment_status) }}</p>
        <p v-if="['open', 'closed'].includes(selectedCell.slot.booking.match_mode)"><strong>{{ matchSlotLabel(selectedCell.slot.booking) }}</strong></p>
        <ul v-if="selectedCell.slot.booking.players?.length" class="owner-match-player-list">
          <li v-for="player in selectedCell.slot.booking.players" :key="player.id">
            <span><strong>{{ player.name }}</strong><small>{{ paymentStatusLabel(player.payment_status) }}</small></span>
            <strong>{{ player.amount === null ? '—' : `${Number(player.amount).toFixed(3)} TND` }}</strong>
          </li>
        </ul>
        <p v-else-if="['open', 'closed'].includes(selectedCell.slot.booking.match_mode)" class="owner-muted">Aucun joueur inscrit pour le moment.</p>
        <form v-if="['booked', 'match_open', 'match_closed'].includes(selectedCell.slot.state)" class="owner-cancel-form" @submit.prevent="submitCancellation">
          <label :for="`planning-cancel-${selectedCell.slot.booking.id}`">Motif de l’annulation
            <input :id="`planning-cancel-${selectedCell.slot.booking.id}`" v-model="cancelReason" maxlength="255" required />
          </label>
          <button class="danger-action" :disabled="busy">Annuler et rembourser…</button>
        </form>
      </template>
      <template v-else-if="selectedCell.slot.state === 'blocked' && selectedCell.slot.block">
        <p><strong>Motif :</strong> {{ selectedCell.slot.block.reason || 'Non précisé' }}</p>
        <button class="secondary-action" :disabled="busy" @click="removeBlock">Débloquer ce créneau</button>
      </template>
      <template v-else-if="selectedCell.slot.state === 'free'">
        <form class="owner-planning-action-form" @submit.prevent="submitWalkIn">
          <h5>Réservation sur place</h5>
          <label>Nom du client<input v-model="walkIn.customer_name" maxlength="120" required /></label>
          <label>Téléphone (8 chiffres)<input v-model="walkIn.customer_phone" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required /></label>
          <button class="confirm-booking" :disabled="busy">Enregistrer la réservation</button>
        </form>
        <form class="owner-planning-action-form" @submit.prevent="submitBlock">
          <h5>Bloquer le créneau</h5>
          <label>Motif (facultatif)<input v-model="blockReason" maxlength="255" /></label>
          <button class="secondary-action" :disabled="busy">Bloquer</button>
        </form>
      </template>
      <p v-else class="owner-muted">Ce créneau est passé et ne peut pas être modifié.</p>
    </aside>
  </section>
</template>
