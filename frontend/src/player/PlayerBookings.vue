<script setup>
import { nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import {
  cancelBooking,
  closeMatch,
  createOrUpdateMatch,
  createReview,
  getBookings,
  getCourt,
  updateBooking,
  updateReview,
} from '../api'
import { bookingStatus } from './bookingStatus'
import { canReviewBooking } from './bookingReviewEligibility'

const emit = defineEmits(['notify', 'updated'])
const tabs = [
  { key: 'upcoming', label: 'À venir' },
  { key: 'past', label: 'Passées' },
  { key: 'cancelled', label: 'Annulées' },
]
const perPage = 10
const activeTab = ref('upcoming')
const filters = reactive({ club: '', sport: '', from: '', to: '' })
const bookings = ref([])
const allBookings = ref([])
const clubOptions = ref([])
const sportOptions = ref([])
const counts = reactive({ upcoming: 0, past: 0, cancelled: 0 })
const currentPage = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(false)
const busyBookingId = ref(null)
const errorMessage = ref('')
const editingBookingId = ref(null)
const matchBookingId = ref(null)
const selectedSlot = ref('')
const availableSlots = ref([])
const bookingDate = ref('')
const matchForm = reactive({ players_present: 1, players_needed: 1, level: 'beginner' })
const cardErrors = ref({})
const expandedBookingIds = ref(new Set())
const reviewBookingId = ref(null)
const reviewForm = reactive({ rating: 5, comment: '' })
const reviewError = ref('')
const reviewBusy = ref(false)
const highlightBookingId = ref(null)
const requestedBookingId = new URLSearchParams(window.location.search).get('booking')
let highlightTimeout
let focusPending = false

function localDate(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}

function bookingEnd(booking) {
  return new Date(`${booking.date}T${booking.end_time}:00`)
}

function isUpcoming(booking) {
  return new Date(`${booking.date}T${booking.start_time}:00`) > new Date()
}

function toggleBookingDetails(booking) {
  const next = new Set(expandedBookingIds.value)
  if (next.has(booking.id)) {
    next.delete(booking.id)
    if (reviewBookingId.value === booking.id) reviewBookingId.value = null
  } else {
    next.add(booking.id)
  }
  expandedBookingIds.value = next
}

function openBookingReview(booking) {
  if (!canReviewBooking(booking)) return

  reviewBookingId.value = booking.id
  reviewForm.rating = booking.review?.rating || 5
  reviewForm.comment = booking.review?.comment || ''
  reviewError.value = ''
}

async function saveBookingReview(booking) {
  if (!canReviewBooking(booking)) return

  reviewBusy.value = true
  reviewError.value = ''
  try {
    const result = await (booking.review
      ? updateReview(booking.review.id, { ...reviewForm })
      : createReview(booking.id, { ...reviewForm }))
    booking.review = result.review
    reviewBookingId.value = null
    emit('notify', result.message || 'Votre note et votre avis ont été enregistrés.')
    await refreshBookings()
  } catch (error) {
    reviewError.value = error.message
  } finally {
    reviewBusy.value = false
  }
}

function tabForBooking(booking) {
  if (booking.status === 'cancelled') return 'cancelled'
  if (isUpcoming(booking)) return 'upcoming'
  return 'past'
}

function formatPrice(price) {
  return `${Number(price).toFixed(3)} TND`
}

function formatDate(date) {
  return new Intl.DateTimeFormat('fr-TN', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(`${date}T12:00:00`))
}

function formatDateTime(value) {
  if (!value) return ''
  return new Intl.DateTimeFormat('fr-TN', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
  }).format(new Date(value))
}

function cancelDeadlineLabel(booking) {
  if (booking.can_cancel && booking.cancel_deadline) {
    return `Annulable jusqu'au ${formatDateTime(booking.cancel_deadline)}`
  }
  return 'Délai d’annulation dépassé'
}

function bookingError(bookingId) {
  return cardErrors.value[bookingId] || null
}

function clearBookingError(bookingId) {
  const next = { ...cardErrors.value }
  delete next[bookingId]
  cardErrors.value = next
}

function setBookingError(bookingId, error) {
  const messages = Object.values(error.errors || {})
    .flat()
    .filter((message) => typeof message === 'string')
  cardErrors.value = {
    ...cardErrors.value,
    [bookingId]: {
      message: messages.length ? '' : error.message,
      messages,
    },
  }
}

async function loadBookingOptions() {
  const firstPage = await getBookings({ page: 1, per_page: 50 })
  const pages = [firstPage]
  if (firstPage.last_page > 1) {
    const remainingPages = await Promise.all(
      Array.from({ length: firstPage.last_page - 1 }, (_, index) =>
        getBookings({ page: index + 2, per_page: 50 })),
    )
    pages.push(...remainingPages)
  }

  allBookings.value = pages.flatMap((page) => page.data)
  const clubs = new Map()
  const sports = new Map()
  allBookings.value.forEach((booking) => {
    const club = booking.court?.club
    const sport = booking.court?.sport
    if (club?.id) clubs.set(club.id, club)
    if (sport?.id) sports.set(sport.id, sport)
  })
  clubOptions.value = [...clubs.values()].sort((first, second) => first.name.localeCompare(second.name, 'fr-TN'))
  sportOptions.value = [...sports.values()].sort((first, second) => first.name.localeCompare(second.name, 'fr-TN'))

  if (requestedBookingId) {
    const target = allBookings.value.find((booking) => String(booking.id) === requestedBookingId)
    if (!target) return
    activeTab.value = tabForBooking(target)
    const tabBookings = allBookings.value.filter((booking) => tabForBooking(booking) === activeTab.value)
    const targetIndex = tabBookings.findIndex((booking) => String(booking.id) === requestedBookingId)
    if (targetIndex >= 0) currentPage.value = Math.floor(targetIndex / perPage) + 1
    focusPending = true
  }
}

function revealRequestedBooking() {
  if (!focusPending || !requestedBookingId) return
  focusPending = false
  highlightBookingId.value = requestedBookingId
  nextTick(() => {
    document.getElementById(`booking-card-${requestedBookingId}`)?.scrollIntoView({
      behavior: 'smooth',
      block: 'center',
    })
  })
  window.clearTimeout(highlightTimeout)
  highlightTimeout = window.setTimeout(() => {
    highlightBookingId.value = null
  }, 3000)
}

async function load(page = currentPage.value) {
  loading.value = true
  errorMessage.value = ''
  try {
    const results = await Promise.all(tabs.map(({ key }) =>
      getBookings({
        ...filters,
        tab: key,
        page: key === activeTab.value ? page : 1,
        per_page: key === activeTab.value ? perPage : 1,
      })))
    const selectedResult = results.find((_, index) => tabs[index].key === activeTab.value)
    bookings.value = selectedResult.data
    currentPage.value = selectedResult.current_page
    lastPage.value = selectedResult.last_page
    total.value = selectedResult.total
    results.forEach((result, index) => {
      counts[tabs[index].key] = result.total
    })
    revealRequestedBooking()
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    loading.value = false
  }
}

async function refreshBookings() {
  await load(currentPage.value)
  emit('updated')
}

async function changeTab(tab) {
  if (activeTab.value === tab) return
  activeTab.value = tab
  currentPage.value = 1
  await load(1)
}

async function applyFilters() {
  currentPage.value = 1
  await load(1)
}

async function changePage(page) {
  await load(page)
}

async function perform(booking, action, successMessage) {
  busyBookingId.value = booking.id
  clearBookingError(booking.id)
  try {
    const result = await action()
    emit('notify', result?.message || successMessage)
    return result
  } catch (error) {
    setBookingError(booking.id, error)
    return null
  } finally {
    busyBookingId.value = null
  }
}

async function startMoving(booking) {
  editingBookingId.value = booking.id
  bookingDate.value = localDate()
  selectedSlot.value = ''
  await loadSlots(booking)
}

async function loadSlots(booking) {
  availableSlots.value = []
  clearBookingError(booking.id)
  if (!bookingDate.value) return
  try {
    const data = await getCourt(booking.court.id, bookingDate.value, booking.id)
    availableSlots.value = data.slots.filter((slot) => slot.available)
  } catch (error) {
    setBookingError(booking.id, error)
  }
}

async function submitMove(booking) {
  const result = await perform(
    booking,
    () => updateBooking(booking.id, { date: bookingDate.value, start_time: selectedSlot.value }),
    'Réservation déplacée.',
  )
  if (result) {
    editingBookingId.value = null
    await refreshBookings()
  }
}

async function cancelOwnBooking(booking) {
  if (!window.confirm('Annuler cette réservation ? Le remboursement est fictif.')) return
  const result = await perform(booking, () => cancelBooking(booking.id), 'Réservation annulée.')
  if (result) await refreshBookings()
}

function startMatch(booking) {
  matchForm.players_present = booking.players_present || 1
  matchForm.players_needed = booking.players_needed || 1
  matchForm.level = booking.level || 'beginner'
  matchBookingId.value = booking.id
  clearBookingError(booking.id)
}

async function saveMatch(booking) {
  const result = await perform(
    booking,
    () => createOrUpdateMatch(booking.id, { ...matchForm }),
    'Match ouvert.',
  )
  if (result) {
    matchBookingId.value = null
    await refreshBookings()
  }
}

async function removeMatch(booking) {
  const result = await perform(booking, () => closeMatch(booking.id), 'Match fermé.')
  if (result) await refreshBookings()
}

onMounted(async () => {
  try {
    await loadBookingOptions()
  } catch (error) {
    errorMessage.value = error.message
  }
  await load(currentPage.value)
})

onBeforeUnmount(() => window.clearTimeout(highlightTimeout))
</script>

<template>
  <section class="workspace-section player-bookings-section">
    <h3>Vos réservations <small>({{ total }})</small></h3>
    <div class="workspace-tabs" role="tablist" aria-label="Filtrer les réservations">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        :aria-selected="activeTab === tab.key"
        :class="{ 'workspace-tab-active': activeTab === tab.key }"
        @click="changeTab(tab.key)"
      >
        {{ tab.label }} <span>{{ counts[tab.key] }}</span>
      </button>
    </div>

    <form class="workspace-filters" @submit.prevent="applyFilters">
      <label>Club
        <select v-model="filters.club">
          <option value="">Tous les clubs</option>
          <option v-for="club in clubOptions" :key="club.id" :value="club.id">{{ club.name }}</option>
        </select>
      </label>
      <label>Sport
        <select v-model="filters.sport">
          <option value="">Tous les sports</option>
          <option v-for="sport in sportOptions" :key="sport.id" :value="sport.id">{{ sport.name }}</option>
        </select>
      </label>
      <label>Du <input v-model="filters.from" type="date" /></label>
      <label>Au <input v-model="filters.to" type="date" /></label>
      <button class="secondary-action" :disabled="loading">Filtrer</button>
    </form>

    <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
    <div v-if="loading && !bookings.length" class="loading-state" role="status">
      <span class="spinner"></span> Chargement de vos réservations…
    </div>
    <p v-else-if="!bookings.length && !errorMessage" class="workspace-empty">
      Aucune réservation pour ces critères.
    </p>

    <article
      v-for="booking in bookings"
      :id="`booking-card-${booking.id}`"
      :key="booking.id"
      class="workspace-card player-booking-card"
      :class="{ 'booking-highlight': String(highlightBookingId) === String(booking.id) }"
    >
      <div class="workspace-card-head">
        <div>
          <strong>{{ booking.court?.name }}</strong>
          <small>{{ booking.court?.club?.name }} · {{ booking.court?.club?.city }}</small>
        </div>
        <div class="booking-card-chips">
          <span v-if="booking.match_mode === 'closed'" class="status-pill status-closed">Fermé</span>
          <span v-if="booking.is_organizer && booking.match_mode !== 'solo'" class="status-pill status-organizer">Organisateur</span>
          <span class="status-pill" :class="`status-${bookingStatus(booking).color}`">
            {{ bookingStatus(booking).label }}
          </span>
        </div>
      </div>
      <div class="workspace-card-meta">
        <span>{{ formatDate(booking.date) }} · {{ booking.start_time }}–{{ booking.end_time }}</span>
        <strong>{{ formatPrice(booking.price) }}</strong>
        <small>Réf. {{ booking.payment_ref || 'Non disponible' }}</small>
      </div>
      <p v-if="booking.status === 'confirmed' && isUpcoming(booking)" class="booking-deadline">
        {{ cancelDeadlineLabel(booking) }}
      </p>
      <p v-if="booking.is_open" class="cost-share">
        Match ouvert · {{ booking.remaining_players }} place(s) restante(s) ·
        Joueurs inscrits : {{ booking.players?.length ? booking.players.map((player) => player.name).join(', ') : 'aucun' }}
      </p>
      <template v-if="booking.status === 'cancelled' && booking.cancelled_by === 'owner'">
        <p class="cost-share">Motif : {{ booking.cancel_reason || 'non précisé' }}</p>
        <p class="cost-share">
          Remboursement simulé :
          {{ booking.refunded_at ? `effectué le ${formatDateTime(booking.refunded_at)}` : 'non requis (paiement non encaissé)' }}
        </p>
      </template>

      <div class="workspace-actions">
        <button
          v-if="booking.can_move"
          class="confirm-booking booking-primary-action"
          :disabled="busyBookingId === booking.id"
          @click="startMoving(booking)"
        >Déplacer</button>
        <button
          v-if="booking.can_cancel"
          class="danger-action"
          :disabled="busyBookingId === booking.id"
          @click="cancelOwnBooking(booking)"
        >Annuler</button>
        <button
          v-if="booking.status === 'confirmed' && isUpcoming(booking) && !booking.is_open"
          class="secondary-action"
          :class="{ 'booking-primary-action': !booking.can_move }"
          :disabled="busyBookingId === booking.id"
          @click="startMatch(booking)"
        >Ouvrir un match</button>
        <button
          v-if="booking.status === 'confirmed' && isUpcoming(booking) && booking.is_open"
          class="secondary-action"
          :class="{ 'booking-primary-action': !booking.can_move }"
          :disabled="busyBookingId === booking.id"
          @click="startMatch(booking)"
        >Modifier le match</button>
        <button
          v-if="booking.status === 'confirmed' && isUpcoming(booking) && booking.is_open"
          class="danger-action"
          :disabled="busyBookingId === booking.id"
          @click="removeMatch(booking)"
        >Fermer le match</button>
        <button
          type="button"
          class="secondary-action"
          @click="toggleBookingDetails(booking)"
        >{{ expandedBookingIds.has(booking.id) ? 'Masquer les détails' : 'Voir la réservation' }}</button>
      </div>

      <section v-if="expandedBookingIds.has(booking.id)" class="booking-details-panel" :aria-label="`Détails de la réservation ${booking.id}`">
        <h4>Détails de la réservation</h4>
        <dl>
          <div><dt>Terrain</dt><dd>{{ booking.court?.name }}</dd></div>
          <div><dt>Club</dt><dd>{{ booking.court?.club?.name }} · {{ booking.court?.club?.city }}</dd></div>
          <div><dt>Sport</dt><dd>{{ booking.court?.sport?.name || 'Non précisé' }}</dd></div>
          <div><dt>Date et horaire</dt><dd>{{ formatDate(booking.date) }} · {{ booking.start_time }}–{{ booking.end_time }}</dd></div>
          <div><dt>Montant</dt><dd>{{ formatPrice(booking.price) }}</dd></div>
          <div v-if="booking.match_mode !== 'solo'"><dt>Joueurs</dt><dd>{{ booking.players?.map((player) => player.name).join(', ') || 'Aucun autre joueur inscrit' }}</dd></div>
        </dl>

        <div v-if="booking.status === 'confirmed' && canReviewBooking(booking)" class="booking-review-panel">
          <h4>{{ booking.review ? 'Votre avis sur ce match' : 'Le match est terminé : donnez votre avis' }}</h4>
          <template v-if="booking.review && reviewBookingId !== booking.id">
            <p class="booking-review-rating" :aria-label="`Note ${booking.review.rating} sur 5`">
              {{ '★'.repeat(booking.review.rating) }}{{ '☆'.repeat(5 - booking.review.rating) }}
            </p>
            <p>{{ booking.review.comment || 'Aucun commentaire.' }}</p>
            <button type="button" class="secondary-action" :disabled="reviewBusy" @click="openBookingReview(booking)">Modifier mon avis</button>
          </template>
          <button
            v-else-if="!booking.review"
            type="button"
            class="confirm-booking"
            @click="openBookingReview(booking)"
          >Noter le match et laisser un avis</button>
          <form v-if="reviewBookingId === booking.id" class="booking-review-form" @submit.prevent="saveBookingReview(booking)">
            <label>Votre note
              <select v-model.number="reviewForm.rating" required>
                <option v-for="rating in [5, 4, 3, 2, 1]" :key="rating" :value="rating">
                  {{ '★'.repeat(rating) }} · {{ rating }}/5
                </option>
              </select>
            </label>
            <label>Votre avis
              <textarea v-model="reviewForm.comment" maxlength="2000" rows="3" placeholder="Partagez votre expérience (facultatif)" />
            </label>
            <p v-if="reviewError" class="notice notice-error" role="alert">{{ reviewError }}</p>
            <button class="confirm-booking" :disabled="reviewBusy">
              {{ reviewBusy ? 'Publication…' : booking.review ? 'Enregistrer mon avis' : 'Publier mon avis' }}
            </button>
            <button type="button" class="text-button" :disabled="reviewBusy" @click="reviewBookingId = null">Annuler</button>
          </form>
        </div>
        <p v-else-if="booking.status === 'confirmed' && !canReviewBooking(booking)" class="booking-review-unavailable">
          Vous pourrez ajouter votre note et votre avis après la fin du match.
        </p>
      </section>

      <p v-if="bookingError(booking.id)?.message" class="notice notice-error booking-error" role="alert">
        {{ bookingError(booking.id).message }}
      </p>
      <ul v-if="bookingError(booking.id)?.messages.length" class="notice notice-error booking-error" role="alert">
        <li v-for="(message, index) in bookingError(booking.id).messages" :key="index">{{ message }}</li>
      </ul>

      <form v-if="editingBookingId === booking.id" class="inline-form" @submit.prevent="submitMove(booking)">
        <label>Nouvelle date
          <input v-model="bookingDate" type="date" :min="localDate()" required @change="loadSlots(booking)" />
        </label>
        <label>Créneau
          <select v-model="selectedSlot" required>
            <option value="" disabled>Choisir une heure</option>
            <option v-for="slot in availableSlots" :key="slot.start_time" :value="slot.start_time">
              {{ slot.start_time }} — {{ formatPrice(slot.price) }}
            </option>
          </select>
        </label>
        <button class="confirm-booking" :disabled="busyBookingId === booking.id || !selectedSlot">
          Confirmer le déplacement →
        </button>
        <button type="button" class="text-button" @click="editingBookingId = null">Fermer</button>
      </form>

      <form v-if="matchBookingId === booking.id" class="inline-form" @submit.prevent="saveMatch(booking)">
        <label>Joueurs déjà présents (vous compris)
          <input
            v-model.number="matchForm.players_present"
            type="number"
            min="1"
            :max="Math.max(1, (booking.court?.sport?.max_players || 4) - matchForm.players_needed)"
            required
          />
        </label>
        <label>Joueurs recherchés
          <input
            v-model.number="matchForm.players_needed"
            type="number"
            min="1"
            :max="Math.max(1, (booking.court?.sport?.max_players || 4) - matchForm.players_present)"
            required
          />
        </label>
        <label>Niveau
          <select v-model="matchForm.level">
            <option value="beginner">Débutant</option>
            <option value="intermediate">Intermédiaire</option>
            <option value="advanced">Avancé</option>
          </select>
        </label>
        <button class="confirm-booking" :disabled="busyBookingId === booking.id">
          {{ booking.is_open ? 'Enregistrer les modifications' : 'Ouvrir le match' }} →
        </button>
        <button type="button" class="text-button" @click="matchBookingId = null">Fermer</button>
      </form>
    </article>

    <nav v-if="lastPage > 1" class="pagination-controls" aria-label="Pagination des réservations">
      <button :disabled="currentPage <= 1 || loading" @click="changePage(currentPage - 1)">Précédent</button>
      <span>Page {{ currentPage }} sur {{ lastPage }}</span>
      <button :disabled="currentPage >= lastPage || loading" @click="changePage(currentPage + 1)">Suivant</button>
    </nav>
  </section>
</template>
