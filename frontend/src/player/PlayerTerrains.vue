<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { bookCourt, getCourt, getCourts, inviteToMatch } from '../api'
import { calculateMatchShares } from './bookingShares'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
  clubs: { type: Array, default: () => [] },
})
const emit = defineEmits(['notify', 'navigate'])
const courts = ref([])
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const courtSlotCache = new Map()
const localFilters = reactive({ minPrice: '', maxPrice: '', timeSlot: '' })
const filters = reactive({
  q: '',
  city: props.user.default_city_id || '',
  sport: props.user.preferred_sport_id || '',
  club: '',
  date: '',
})
const selectedCourt = ref(null)
const selectedDate = ref(localDate())
const selectedSlot = ref(null)
const mode = ref('open')
const team = reactive({ players_present: 1, players_needed: 3, level: 'beginner', min_players: 4 })
const inviteEmails = ref(['', ''])
const createdBooking = ref(null)
const bookingForm = ref(null)
const court = computed(() => selectedCourt.value?.court || selectedCourt.value)
const selectedSport = computed(() => {
  const sport = court.value?.sport
  if (sport?.min_players != null && sport?.max_players != null) return sport
  return props.sports.find((item) => Number(item.id) === Number(sport?.id ?? court.value?.sport_id)) || sport
})
const minSportPlayers = computed(() => Number(selectedSport.value?.min_players) || 2)
const maxPlayers = computed(() => Number(selectedSport.value?.max_players) || 4)
const matchPlayerCount = computed(() => Number(team.players_present) + Number(team.players_needed))
const maxInvitees = computed(() => Math.max(1, matchPlayerCount.value - 1))
const allowOpen = computed(() => court.value?.club?.allow_open_matches !== false)
const shares = computed(() => calculateMatchShares(
  selectedSlot.value?.price || 0,
  team.players_present,
  team.players_needed,
))
const sportChipOptions = [
  { label: 'Padel', names: ['padel'] },
  { label: 'Tennis', names: ['tennis'] },
  { label: 'Foot à 5', names: ['foot à 5', 'football à 5'] },
  { label: 'Foot à 7', names: ['foot à 7', 'football à 7'] },
]
const sportChips = computed(() => sportChipOptions.map((chip) => ({
  ...chip,
  sport: props.sports.find((sport) => chip.names
    .map(normalizeSportName)
    .includes(normalizeSportName(sport.name))),
})))
const visibleCourts = computed(() => courts.value.filter((item) => {
  const slots = slotsForFilters(item)
  const prices = slots.length ? slots.map((slot) => Number(slot.price)) : [regularSlotPrice(item)]

  return prices.some(matchesPriceRange)
    && (!localFilters.timeSlot || slots.length > 0)
}))

function localDate(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}

function money(value) {
  return `${Number(value || 0).toFixed(3)} TND`
}

function normalizeSportName(value) {
  return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
}

function courtImage(item, index) {
  const sport = normalizeSportName(item.sport?.name)
  const images = sport.includes('tennis')
    ? ['/images/courts/tennis-clay.jpg', '/images/courts/tennis-green.jpg']
    : sport.includes('football') || sport.includes('foot')
      ? ['/images/courts/football-aerial.jpg', '/images/courts/football-goal.jpg']
      : ['/images/courts/padel-empty.jpg', '/images/hero/hero-4.jpg?v=20261209']
  return images[index % images.length]
}

function chooseSport(chip) {
  if (!chip.sport) return
  const id = String(chip.sport.id)
  filters.sport = String(filters.sport) === id ? '' : id
}

function matchesTimeSlot(slot) {
  if (!localFilters.timeSlot) return true
  const hour = Number(String(slot.start_time).slice(0, 2))
  if (localFilters.timeSlot === 'morning') return hour < 12
  if (localFilters.timeSlot === 'afternoon') return hour >= 12 && hour < 17
  return hour >= 17
}

function slotsForFilters(item) {
  return (item.next_slots || []).filter(matchesTimeSlot)
}

function matchesPriceRange(price) {
  const minPrice = localFilters.minPrice === '' ? null : Number(localFilters.minPrice)
  const maxPrice = localFilters.maxPrice === '' ? null : Number(localFilters.maxPrice)

  return (minPrice === null || price >= minPrice)
    && (maxPrice === null || price <= maxPrice)
}

function regularSlotPrice(item) {
  return Number(item.price_per_hour || 0) * (Number(item.slot_duration || 60) / 60)
}

function startingSlotPrice(item) {
  const prices = slotsForFilters(item)
    .map((slot) => Number(slot.price))
    .filter(matchesPriceRange)
  return prices.length ? Math.min(...prices) : regularSlotPrice(item)
}

function startingPlayerPrice(item) {
  const capacity = Number(item.sport?.max_players) || 1
  return (Math.ceil((startingSlotPrice(item) / capacity) / 0.1) * 0.1).toFixed(3)
}

function displaySlots(item) {
  return slotsForFilters(item).slice(0, 3)
}

function formatSlotDate(date) {
  return new Intl.DateTimeFormat('fr-TN', { weekday: 'short', day: 'numeric', month: 'short' })
    .format(new Date(`${date}T12:00:00`))
}

async function loadCourts() {
  loading.value = true
  error.value = ''
  try {
    const result = await getCourts({
      q: filters.q,
      city: filters.city,
      sport: filters.sport,
      club: filters.club,
      available: filters.date ? true : undefined,
      date: filters.date,
    })
    const items = result.data || []
    const loadedItems = await Promise.all(items.map(async (item) => {
      const cacheKey = `${item.id}:${filters.date || 'week'}`
      if (courtSlotCache.has(cacheKey)) {
        return { ...item, next_slots: courtSlotCache.get(cacheKey) }
      }
      try {
        const detail = await getCourt(item.id, filters.date || localDate())
        const nextSlots = filters.date
          ? (detail.slots || []).map((slot) => ({ ...slot, date: filters.date }))
          : (detail.week || []).flatMap((day) => (day.slots || []).map((slot) => ({ ...slot, date: day.date })))
        const availableSlots = nextSlots.filter((slot) => slot.available !== false)
        courtSlotCache.set(cacheKey, availableSlots)

        return { ...item, next_slots: availableSlots }
      } catch (requestError) {
        return { ...item, next_slots: [], slots_error: requestError.message }
      }
    }))
    courts.value = loadedItems
    const failedSlots = loadedItems.find((item) => item.slots_error)
    if (failedSlots) {
      error.value = `Les créneaux de ${failedSlots.name} n’ont pas pu être chargés : ${failedSlots.slots_error}`
    }
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

async function loadTerrainPage() {
  await loadCourts()
}

async function selectCourt(item) {
  selectedCourt.value = item
  selectedDate.value = filters.date || localDate()
  selectedSlot.value = null
  mode.value = item.club?.allow_open_matches === false ? 'closed' : 'open'
  createdBooking.value = null
  inviteEmails.value = ['', '']
  error.value = ''
  try {
    selectedCourt.value = await getCourt(item.id, selectedDate.value)
    mode.value = allowOpen.value ? 'open' : 'closed'
    team.players_present = 1
    team.players_needed = Math.max(1, maxPlayers.value - 1)
    team.min_players = Math.max(2, Math.ceil(maxPlayers.value * 0.8))
  } catch (requestError) {
    error.value = requestError.message
  }
}

function adjustMatchPlayerCount(change) {
  const nextCount = Math.min(maxPlayers.value, Math.max(minSportPlayers.value, matchPlayerCount.value + change))
  team.players_needed = nextCount - Number(team.players_present)
  team.min_players = Math.min(team.min_players, nextCount)
  inviteEmails.value = inviteEmails.value.slice(0, Math.max(1, nextCount - 1))
}

function addInviteEmail() {
  if (inviteEmails.value.length < maxInvitees.value) inviteEmails.value.push('')
}

function removeInviteEmail(index) {
  if (inviteEmails.value.length > 1 || mode.value === 'open') inviteEmails.value.splice(index, 1)
}

async function loadSlots() {
  if (!court.value) return
  selectedSlot.value = null
  try {
    selectedCourt.value = await getCourt(court.value.id, selectedDate.value)
  } catch (requestError) {
    error.value = requestError.message
  }
}

async function reserve() {
  if (!court.value || !selectedSlot.value) return
  const emails = inviteEmails.value.map((email) => email.trim()).filter(Boolean)
  if (mode.value === 'closed' && !emails.length) {
    error.value = 'Ajoutez au moins un joueur à inviter pour ce match fermé.'
    return
  }
  if (!bookingForm.value?.reportValidity()) return
  busy.value = true
  error.value = ''
  try {
    if (!createdBooking.value) {
      createdBooking.value = await bookCourt({
        court_id: court.value.id,
        date: selectedDate.value,
        start_time: selectedSlot.value.start_time,
        match_mode: mode.value,
        is_open: mode.value === 'open',
        ...team,
      })
    }

    if (emails.length) {
      const inviteResult = await inviteToMatch(
        createdBooking.value.booking.id,
        emails,
      )
      emit('notify', inviteResult.message || createdBooking.value.message || 'Réservation confirmée et invitations envoyées.')
    } else {
      emit('notify', createdBooking.value.message || 'Réservation confirmée.')
    }
    selectedCourt.value = null
    createdBooking.value = null
    courtSlotCache.clear()
    await loadTerrainPage()
  } catch (requestError) {
    error.value = createdBooking.value && emails.length
      ? `Réservation créée, mais les invitations n’ont pas pu être envoyées : ${requestError.message}`
      : requestError.message
  } finally {
    busy.value = false
  }
}

watch(() => [team.players_present, team.players_needed], () => {
  const total = Number(team.players_present) + Number(team.players_needed)
  if (total >= 2 && team.min_players > total) team.min_players = total
})
watch(mode, (nextMode) => {
  if (nextMode === 'closed' && inviteEmails.value.length === 0) {
    inviteEmails.value = ['', '']
  }
})
watch(() => [filters.q, filters.city, filters.sport, filters.club, filters.date], loadCourts)
onMounted(loadTerrainPage)
</script>

<template>
  <section class="workspace-section player-courts">
    <header class="terrain-list-heading">
      <div>
        <p class="terrain-eyebrow">ESPACE JOUEUR</p>
        <h2>Terrains à réserver</h2>
      </div>
      <span class="terrain-result-count">{{ visibleCourts.length }} terrain{{ visibleCourts.length === 1 ? '' : 's' }}</span>
    </header>
    <label class="terrain-search">
      <span aria-hidden="true">⌕</span>
      <input v-model="filters.q" type="search" placeholder="Rechercher un terrain, un club ou une ville" aria-label="Rechercher un terrain, un club ou une ville" />
    </label>
    <div class="terrain-sport-chips" aria-label="Filtrer par sport">
      <button
        v-for="chip in sportChips"
        :key="chip.label"
        type="button"
        class="terrain-sport-chip"
        :class="{ 'is-active': chip.sport && String(filters.sport) === String(chip.sport.id) }"
        :aria-pressed="chip.sport && String(filters.sport) === String(chip.sport.id)"
        :disabled="!chip.sport"
        @click="chooseSport(chip)"
      >{{ chip.label }}</button>
    </div>
    <div class="terrain-filter-grid">
      <label>Ville
        <select v-model="filters.city" aria-label="Filtrer par ville">
          <option value="">Toutes les villes</option>
          <option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option>
        </select>
      </label>
      <label>Date
        <input v-model="filters.date" type="date" :min="localDate()" aria-label="Filtrer par date" />
      </label>
      <label>Créneau
        <select v-model="localFilters.timeSlot" aria-label="Filtrer par horaire">
          <option value="">Tous les horaires</option>
          <option value="morning">Matin · avant 12 h</option>
          <option value="afternoon">Après-midi · 12–17 h</option>
          <option value="evening">Soir · après 17 h</option>
        </select>
      </label>
      <label>Club
        <select v-model="filters.club" aria-label="Filtrer par club">
          <option value="">Tous les clubs</option>
          <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
        </select>
      </label>
      <fieldset class="terrain-price-filter">
        <legend>Prix par créneau (TND)</legend>
        <label><span>Min.</span><input v-model.number="localFilters.minPrice" type="number" min="0" step="0.100" placeholder="—" aria-label="Prix minimum par créneau" /></label>
        <label><span>Max.</span><input v-model.number="localFilters.maxPrice" type="number" min="0" step="0.100" placeholder="—" aria-label="Prix maximum par créneau" /></label>
      </fieldset>
    </div>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <p v-if="loading && !courts.length" class="loading-state" role="status">Recherche des terrains…</p>
    <div v-else-if="visibleCourts.length" class="player-court-grid">
      <article v-for="(item, index) in visibleCourts" :key="item.id" class="terrain-card">
        <img :src="item.photo_url || courtImage(item, index)" :alt="`Photo du terrain ${item.name}`" class="terrain-card-image" loading="lazy" decoding="async" />
        <div class="terrain-card-content">
          <span class="terrain-card-sport">{{ item.sport?.name }}</span>
          <div class="terrain-card-title">
            <h3>{{ item.name }}</h3>
            <span v-if="item.rating !== null && item.rating !== undefined" class="terrain-card-rating">★ {{ Number(item.rating).toFixed(1) }}</span>
            <span v-else class="terrain-card-rating terrain-rating-empty">Pas encore d’avis</span>
          </div>
          <p class="terrain-card-location">{{ item.club?.name }} · {{ item.club?.city }}</p>
          <section class="terrain-next-slots" :aria-label="`Prochains créneaux libres pour ${item.name}`">
            <h4>Prochains créneaux libres</h4>
            <div v-if="displaySlots(item).length" class="terrain-slot-list">
              <span v-for="slot in displaySlots(item)" :key="`${slot.date}-${slot.start_time}`" class="terrain-slot">
                {{ formatSlotDate(slot.date) }} · {{ slot.start_time }}
                <small>{{ money(slot.price) }}</small>
              </span>
            </div>
            <p v-else class="terrain-no-slots">Aucun créneau libre pour ces critères.</p>
          </section>
          <div class="terrain-card-pricing">
            <p>Prix par créneau <strong>{{ money(startingSlotPrice(item)) }}</strong></p>
            <p class="terrain-player-price">dès <strong>{{ startingPlayerPrice(item) }} TND</strong> / joueur</p>
          </div>
          <button class="confirm-booking terrain-book-button" type="button" @click="selectCourt(item)">Réserver</button>
        </div>
      </article>
    </div>
    <p v-else-if="!loading" class="workspace-empty">Aucun terrain trouvé pour ces critères.</p>

    <div v-if="selectedCourt" class="overlay" @click.self="selectedCourt = null">
      <section class="dialog player-terrain-dialog" role="dialog" aria-modal="true" aria-labelledby="player-terrain-title">
        <button class="close-button" type="button" aria-label="Fermer" @click="selectedCourt = null">×</button>
        <form ref="bookingForm" @submit.prevent="reserve">
          <h2 id="player-terrain-title">{{ court?.name }}</h2>
          <p class="dialog-subtitle">{{ court?.club?.name }} · {{ court?.club?.city }}</p>
          <label>Date du match<input v-model="selectedDate" type="date" :min="localDate()" :disabled="!!createdBooking" @change="loadSlots" /></label>
          <p class="dialog-info">Réservez au moins 24 heures à l’avance.</p>
          <div v-if="selectedCourt.slots?.length" class="player-slot-grid">
            <button
              v-for="slot in selectedCourt.slots"
              :key="slot.start_time"
              type="button"
              :disabled="!!createdBooking"
              :aria-pressed="selectedSlot?.start_time === slot.start_time"
              :class="{ 'slot-selected': selectedSlot?.start_time === slot.start_time }"
              @click="selectedSlot = slot"
            >{{ slot.start_time }} · {{ money(slot.price) }}</button>
          </div>
          <p v-else class="workspace-empty">Aucun créneau disponible à cette date. Les réservations sont possibles au moins 24 heures à l’avance.</p>
          <fieldset v-if="selectedSlot" class="team-choice">
            <legend>Type de réservation</legend>
            <label v-if="allowOpen"><input v-model="mode" type="radio" name="match-mode" value="open" required :disabled="!!createdBooking" /> Match ouvert</label>
            <label><input v-model="mode" type="radio" name="match-mode" value="closed" required :disabled="!!createdBooking" /> Match fermé</label>
            <p v-if="mode === 'open'" class="dialog-info">Ce match sera publié dans « Matchs à rejoindre »; vous pouvez aussi inviter vos amis par e-mail.</p>
            <p v-else class="dialog-info">Seuls les joueurs invités pourront rejoindre ce match.</p>
            <div class="team-fields">
              <div class="player-count-control">
                <span>Nombre de joueurs</span>
                <div>
                  <button type="button" :disabled="!!createdBooking || matchPlayerCount <= minSportPlayers" aria-label="Diminuer le nombre de joueurs" @click="adjustMatchPlayerCount(-1)">−</button>
                  <output>{{ matchPlayerCount }}</output>
                  <button type="button" :disabled="!!createdBooking || matchPlayerCount >= maxPlayers" aria-label="Augmenter le nombre de joueurs" @click="adjustMatchPlayerCount(1)">+</button>
                  <small>{{ minSportPlayers }} à {{ maxPlayers }} joueurs</small>
                </div>
              </div>
              <label>Niveau<select v-model="team.level" :disabled="!!createdBooking"><option value="beginner">Débutant</option><option value="intermediate">Intermédiaire</option><option value="advanced">Avancé</option></select></label>
              <label>Minimum pour confirmer<input v-model.number="team.min_players" type="number" min="2" :max="matchPlayerCount" :disabled="!!createdBooking" /></label>
              <div class="invite-email-fields">
                <strong>{{ mode === 'closed' ? 'Inviter des amis' : 'Ajouter des amis par e-mail (facultatif)' }}</strong>
                <label v-for="(email, index) in inviteEmails" :key="index">
                  E-mail du joueur {{ index + 1 }}
                  <span class="invite-email-row">
                    <input v-model="inviteEmails[index]" type="email" :required="mode === 'closed'" autocomplete="email" :disabled="busy" :aria-label="`E-mail du joueur ${index + 1}`" />
                    <button v-if="inviteEmails.length > (mode === 'closed' ? 1 : 0)" type="button" class="remove-invite" :disabled="busy" @click="removeInviteEmail(index)">Retirer</button>
                  </span>
                </label>
                <button v-if="inviteEmails.length < maxInvitees" type="button" class="add-invite" :disabled="busy" @click="addInviteEmail">Ajouter un joueur</button>
              </div>
            </div>
          </fieldset>
          <section v-if="selectedSlot" class="booking-summary" aria-label="Résumé du prix">
            <strong>Résumé</strong>
            <span>Prix total du terrain : {{ money(selectedSlot.price) }}</span>
            <span>Nombre de joueurs : {{ matchPlayerCount }}</span>
            <span>Part par joueur : {{ money(shares.playerShare) }}</span>
            <span>Part de l’organisateur : {{ money(shares.organizerShare) }}</span>
            <p>Si le minimum de joueurs n’est pas atteint 3 h avant le match, celui-ci sera annulé et les joueurs payés seront remboursés.</p>
          </section>
          <p v-if="createdBooking" class="notice notice-success" role="status">La réservation est confirmée. Vous pouvez réessayer l’envoi des invitations.</p>
          <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
          <button class="confirm-booking" type="submit" :disabled="!selectedSlot || busy">
            {{ busy ? 'Confirmation…' : createdBooking ? 'Réessayer l’envoi des invitations' : 'Confirmer la réservation' }}
          </button>
        </form>
      </section>
    </div>
  </section>
</template>

<style scoped>
.player-courts { --terrain-green: #0b6b4f; --terrain-border: #e0e8e1; }
.terrain-list-heading { display: flex; align-items: end; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.terrain-list-heading h2 { margin: 0; color: #163a2c; font: 800 24px/1.2 Manrope, sans-serif; }
.terrain-eyebrow { margin: 0 0 5px; color: #718078; font-size: 10px; font-weight: 800; letter-spacing: 1px; }
.terrain-result-count { color: #69786f; font-size: 12px; white-space: nowrap; }
.terrain-search { display: flex; align-items: center; gap: 10px; min-height: 48px; margin-bottom: 12px; padding: 0 13px; border: 1px solid var(--terrain-border); border-radius: 9px; background: #fff; }
.terrain-search span { color: var(--terrain-green); font-size: 23px; }
.terrain-search input { width: 100%; min-height: 44px; border: 0; outline: 0; color: #263d31; font-size: 14px; }
.terrain-sport-chips { display: flex; gap: 8px; overflow-x: auto; margin: 0 -2px 14px; padding: 2px; }
.terrain-sport-chip { min-width: max-content; min-height: 44px; padding: 0 16px; border: 1px solid var(--terrain-border); border-radius: 24px; background: #fff; color: #42584a; font-size: 12px; font-weight: 700; }
.terrain-sport-chip.is-active { border-color: var(--terrain-green); background: #e7f2e9; color: var(--terrain-green); }
.terrain-sport-chip:disabled { opacity: .45; }
.terrain-filter-grid { display: grid; grid-template-columns: 1fr; gap: 10px; margin-bottom: 18px; }
.terrain-filter-grid > label { display: grid; gap: 5px; color: #526158; font-size: 11px; font-weight: 700; }
.terrain-filter-grid select,.terrain-filter-grid input:not([type=checkbox]) { width: 100%; min-height: 44px; padding: 0 10px; border: 1px solid var(--terrain-border); border-radius: 7px; background: #fff; color: #34443b; font-size: 12px; }
.terrain-price-filter { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 0; padding: 8px; border: 1px solid var(--terrain-border); border-radius: 7px; }
.terrain-price-filter legend { padding: 0 4px; color: #526158; font-size: 11px; font-weight: 700; }
.terrain-price-filter label { display: flex; align-items: center; gap: 6px; color: #526158; font-size: 10px; }
.terrain-price-filter input { min-width: 0; }
.player-court-grid { display: grid; grid-template-columns: 1fr; gap: 12px; }
.terrain-card { overflow: hidden; border: 1px solid var(--terrain-border); border-radius: 12px; background: #fff; box-shadow: 0 4px 14px #14352908; }
.terrain-card-image { display: block; width: 100%; max-height: 190px; object-fit: cover; }
.terrain-card-content { display: grid; gap: 8px; padding: 15px; }
.terrain-card-sport { width: fit-content; padding: 5px 9px; border-radius: 20px; background: #edf5ed; color: #316447; font-size: 10px; font-weight: 800; }
.terrain-card-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.terrain-card-title h3 { margin: 0; color: #203b2e; font: 800 17px/1.25 Manrope, sans-serif; }
.terrain-card-rating { color: #9a741d; font-size: 11px; font-weight: 700; white-space: nowrap; }
.terrain-rating-empty { color: #7a8780; font-size: 10px; font-weight: 500; }
.terrain-card-location { margin: 0; color: #6f7d73; font-size: 12px; }
.terrain-next-slots { margin-top: 3px; }
.terrain-next-slots h4 { margin: 0 0 7px; color: #34483a; font-size: 11px; }
.terrain-slot-list { display: flex; flex-wrap: wrap; gap: 6px; }
.terrain-slot { display: flex; flex-direction: column; gap: 3px; padding: 7px 9px; border: 1px solid #e6ede7; border-radius: 7px; background: #f8faf7; color: #3c5745; font-size: 10px; font-weight: 700; }
.terrain-slot small { color: #77837a; font-size: 9px; font-weight: 500; }
.terrain-no-slots { margin: 0; color: #7b8780; font-size: 11px; }
.terrain-card-pricing { display: grid; gap: 4px; margin-top: 3px; padding-top: 10px; border-top: 1px solid #edf1ed; }
.terrain-card-pricing p { margin: 0; color: #68766d; font-size: 11px; }
.terrain-card-pricing p strong { color: #203b2e; }
.terrain-player-price { color: #38644a !important; }
.terrain-player-price strong { font-size: 14px; }
.terrain-book-button { min-height: 44px; justify-content: center; margin: 2px 0 0; }
.player-terrain-dialog { max-height: 90vh; overflow-y: auto; }
.player-terrain-dialog .close-button { width: 44px; height: 44px; }
.player-terrain-dialog > label { display: grid; gap: .35rem; margin: 1rem 0; }
.player-terrain-dialog > label input,.team-fields input,.team-fields select { min-height: 44px; }
.player-slot-grid { display: flex; flex-wrap: wrap; gap: .5rem; margin: 1rem 0; }
.player-slot-grid button { min-height: 44px; padding: .65rem; border: 1px solid #d6dbe2; border-radius: .5rem; background: white; }
.player-slot-grid .slot-selected { border-color: #14876c; background: #e9f8f2; }
.team-choice { display: grid; gap: .75rem; margin: 1rem 0; }
.team-choice > label { display: flex; align-items: center; gap: .5rem; min-height: 44px; }
.team-fields { display: grid; gap: .75rem; }
.team-fields label { display: grid; gap: .3rem; }
.team-fields input,.team-fields select { width: 100%; padding: 0 .65rem; border: 1px solid #d6dbe2; border-radius: .5rem; }
.dialog-info { margin: 0; color: #365b48; font-size: 13px; }
.player-count-control { display: grid; gap: .35rem; color: #34443b; font-size: 13px; }
.player-count-control > div { display: flex; align-items: center; gap: 12px; }
.player-count-control button,.add-invite,.remove-invite { min-height: 44px; padding: 0 12px; border: 1px solid #d6dbe2; border-radius: .5rem; background: white; color: #254c39; }
.player-count-control output { min-width: 24px; text-align: center; font-weight: 700; }
.player-count-control small { color: #718078; }
.invite-email-fields { display: grid; gap: .65rem; }
.invite-email-fields label { display: grid; gap: .3rem; }
.invite-email-row { display: flex; gap: .5rem; }
.invite-email-row input { min-width: 0; flex: 1; }
.add-invite { width: fit-content; }
.booking-summary { display: grid; gap: .4rem; margin: 1rem 0; padding: 12px; border: 1px solid #e0e8e1; border-radius: 8px; background: #f8faf7; color: #42584a; font-size: 13px; }
.booking-summary strong { color: #203b2e; }
.booking-summary p { margin: .25rem 0 0; color: #526158; }
.player-terrain-dialog .confirm-booking { min-height: 44px; }
@media (min-width: 640px) {
  .terrain-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .player-court-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
}
@media (min-width: 1000px) {
  .terrain-filter-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .player-court-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
}
</style>
