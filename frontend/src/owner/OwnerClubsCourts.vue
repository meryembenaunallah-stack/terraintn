<script setup>
import { computed, reactive, ref, watch } from 'vue'
import {
  deleteOwnerClub,
  deleteOwnerCourt,
  getOwnerCourts,
  getOwnerReviews,
  saveOwnerClub,
  saveOwnerCourt,
  setOwnerCourtActive,
  uploadOwnerCourtPhoto,
} from '../api'

const props = defineProps({
  clubs: { type: Array, default: () => [] },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
})
const emit = defineEmits(['notify', 'refresh-clubs'])
const selectedClubId = computed(() => props.clubs[0]?.id || '')
const courts = ref([])
const selectedReviewCourt = ref(null)
const courtReviews = ref(null)
const courtReviewsLoading = ref(false)
const courtReviewsError = ref('')
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const editingClubId = ref(null)
const editingCourtId = ref(null)
const showClubForm = ref(false)
const showCourtForm = ref(false)
const courtPhotoFile = ref(null)
const clubErrors = ref({})
const courtErrors = ref({})
let courtLoadRequest = 0
let courtReviewsRequest = 0
const backendWarnings = computed(() => Object.values(courtErrors.value).flat())
const clubForm = reactive({
  city_id: '', name: '', address: '', description: '', phone: '',
  amenities: [], opening_days: [], opening_hours: { open: '08:00', close: '22:00' },
  cancellation_hours: 24, default_payment_mode: 'online', allow_open_matches: true,
})
const courtForm = reactive({
  sport_id: '', name: '', surface: '', price_per_hour: 50, is_indoor: false,
  has_lighting: false, has_parking: false, open_time: '08:00', close_time: '22:00',
  slot_duration: 60, promo_percent: '', promo_from: '', promo_to: '',
  payment_mode: 'online',
})
const selectedClub = computed(() => props.clubs[0] || null)
const selectedClubAddress = computed(() => isEmailAddress(selectedClub.value?.address)
  ? ''
  : selectedClub.value?.address || '')
const clubProfileMissing = computed(() => {
  const club = selectedClub.value
  if (!club) return []
  return [
    ['name', 'Nom du club', Boolean(club.name)],
    ['city_id', 'Ville', Boolean(club.city_id)],
    ['address', 'Adresse postale', Boolean(selectedClubAddress.value)],
    ['phone', 'Téléphone valide à 8 chiffres', /^[0-9]{8}$/.test(String(club.phone || ''))],
    ['description', 'Description', Boolean(club.description)],
    ['logo', 'Logo', Boolean(club.logo_url)],
    ['photos', 'Photos', Boolean(club.photos?.length)],
    ['amenities', 'Équipements', Boolean(club.amenities?.length)],
    ['opening_days', 'Jours d’ouverture', Boolean(club.opening_days?.length)],
    ['opening_hours', 'Horaires', Boolean(club.opening_hours?.open && club.opening_hours?.close)],
    ['courts', 'Terrain actif', Number(club.active_courts_count) > 0],
  ].filter(([, , complete]) => !complete).map(([, label]) => label)
})
const openingDaysLabel = computed(() => {
  const labels = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']
  return (selectedClub.value?.opening_days || []).map((day) => labels[Number(day) - 1]).filter(Boolean).join(', ')
})
const availableSports = computed(() => props.sports.length ? props.sports : (courts.value.sports || []))
const selectedSport = computed(() => availableSports.value.find((sport) => String(sport.id) === String(courtForm.sport_id))?.name)
const surfaces = computed(() => ({
  Tennis: ['terre battue', 'résine'],
  Padel: ['gazon synthétique', 'moquette'],
  'Football à 5': ['gazon synthétique', 'gazon naturel'],
  'Football à 7': ['gazon synthétique', 'gazon naturel'],
}[selectedSport.value] || []))
const visibleCourts = computed(() => courts.value.data || [])

function isEmailAddress(value) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value || '').trim())
}

watch(selectedClubId, loadCourts, { immediate: true })

async function loadCourts() {
  const requestId = ++courtLoadRequest
  if (!selectedClubId.value) {
    courts.value = { data: [], sports: [] }
    loading.value = false
    return
  }
  loading.value = true
  error.value = ''
  courts.value = { data: [], sports: [] }
  try {
    const result = await getOwnerCourts(selectedClubId.value)
    if (requestId === courtLoadRequest) courts.value = result
  } catch (requestError) {
    if (requestId === courtLoadRequest) error.value = requestError.message
  } finally {
    if (requestId === courtLoadRequest) loading.value = false
  }
}

async function loadCourtReviews(page = 1) {
  const court = selectedReviewCourt.value
  if (!court) return

  const requestId = ++courtReviewsRequest
  courtReviews.value = null
  courtReviewsError.value = ''
  courtReviewsLoading.value = true
  try {
    const result = await getOwnerReviews({ court: court.id, page, per_page: 12 })
    if (requestId === courtReviewsRequest) courtReviews.value = result
  } catch (requestError) {
    if (requestId === courtReviewsRequest) courtReviewsError.value = requestError.message
  } finally {
    if (requestId === courtReviewsRequest) courtReviewsLoading.value = false
  }
}

function openCourtReviews(court) {
  selectedReviewCourt.value = court
  loadCourtReviews()
}

function closeCourtReviews() {
  courtReviewsRequest += 1
  selectedReviewCourt.value = null
  courtReviews.value = null
  courtReviewsError.value = ''
  courtReviewsLoading.value = false
}

async function toggleCourt(court) {
  busy.value = true
  error.value = ''
  try {
    const result = await setOwnerCourtActive(court.club_id, court.id, !court.is_active)
    notice.value = result.message
    await loadCourts()
    showCourtForm.value = false
    emit('notify', result.message)
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

function createClub() {
  editingClubId.value = null
  Object.assign(clubForm, {
    city_id: '', name: '', address: '', description: '', phone: '', amenities: [], opening_days: [],
    opening_hours: { open: '08:00', close: '22:00' }, cancellation_hours: 24,
    default_payment_mode: 'online', allow_open_matches: true,
  })
  clubErrors.value = {}
  showClubForm.value = true
}

function editClub() {
  if (!selectedClub.value) return
  editingClubId.value = selectedClub.value.id
  Object.assign(clubForm, {
    city_id: selectedClub.value.city_id,
    name: selectedClub.value.name,
    address: isEmailAddress(selectedClub.value.address) ? '' : selectedClub.value.address,
    description: selectedClub.value.description || '',
    phone: selectedClub.value.phone || '',
    amenities: selectedClub.value.amenities || [],
    opening_days: selectedClub.value.opening_days || [],
    opening_hours: { ...(selectedClub.value.opening_hours || { open: '08:00', close: '22:00' }) },
    cancellation_hours: selectedClub.value.cancellation_hours ?? 24,
    default_payment_mode: selectedClub.value.default_payment_mode || 'online',
    allow_open_matches: selectedClub.value.allow_open_matches ?? true,
  })
  clubErrors.value = {}
  showClubForm.value = true
}

async function submitClub() {
  busy.value = true
  clubErrors.value = {}
  error.value = ''
  try {
    if (isEmailAddress(clubForm.address)) {
      clubErrors.value = { address: ["Saisissez l'adresse postale du club, pas une adresse e-mail."] }
      return
    }
    const result = await saveOwnerClub({ ...clubForm }, editingClubId.value)
    notice.value = result.message
    showClubForm.value = false
    emit('refresh-clubs')
  } catch (requestError) {
    error.value = requestError.message
    clubErrors.value = requestError.errors || {}
  } finally {
    busy.value = false
  }
}

async function removeClub() {
  if (!selectedClub.value || !window.confirm(`Supprimer le club « ${selectedClub.value.name} » ?`)) return
  busy.value = true
  error.value = ''
  try {
    const result = await deleteOwnerClub(selectedClub.value.id)
    notice.value = result.message
    emit('refresh-clubs')
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

function createCourt() {
  editingCourtId.value = null
  courtPhotoFile.value = null
  Object.assign(courtForm, {
    sport_id: '', name: '', surface: '', price_per_hour: 50, is_indoor: false,
    has_lighting: false, has_parking: false, open_time: '08:00', close_time: '22:00',
    slot_duration: 60, promo_percent: '', promo_from: '', promo_to: '',
    payment_mode: 'online',
  })
  courtErrors.value = {}
  showCourtForm.value = true
}

function editCourt(court) {
  editingCourtId.value = court.id
  courtPhotoFile.value = null
  Object.assign(courtForm, {
    ...court,
    price_per_hour: Number(court.price_per_hour),
    promo_percent: court.promo_percent ?? '',
    payment_mode: court.payment_mode || 'online',
  })
  courtErrors.value = {}
  showCourtForm.value = true
}

async function submitCourt() {
  if (!selectedClubId.value) return
  busy.value = true
  courtErrors.value = {}
  error.value = ''
  try {
    const result = await saveOwnerCourt(selectedClubId.value, {
      ...courtForm,
      price_per_hour: Number(courtForm.price_per_hour),
      slot_duration: Number(courtForm.slot_duration),
      promo_percent: courtForm.promo_percent === '' ? null : Number(courtForm.promo_percent),
      promo_from: courtForm.promo_from || null,
      promo_to: courtForm.promo_to || null,
    }, editingCourtId.value)
    const photoFile = courtPhotoFile.value
    notice.value = result.message
    showCourtForm.value = false
    courtPhotoFile.value = null
    await loadCourts()
    if (photoFile) {
      await uploadOwnerCourtPhoto(selectedClubId.value, result.court.id, photoFile)
      await loadCourts()
    }
    emit('notify', result.message)
  } catch (requestError) {
    error.value = requestError.message
    courtErrors.value = requestError.errors || {}
  } finally {
    busy.value = false
  }
}

async function removeCourt(court) {
  if (!window.confirm(`Supprimer le terrain « ${court.name} » ?`)) return
  busy.value = true
  error.value = ''
  try {
    const result = await deleteOwnerCourt(court.club_id, court.id)
    notice.value = result.message
    await loadCourts()
    showCourtForm.value = false
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

</script>

<template>
  <section class="workspace-section">
    <header class="owner-screen-heading">
      <h3>Clubs et terrains</h3>
      <button v-if="!selectedClub" class="secondary-action" type="button" @click="createClub">Créer mon club</button>
    </header>
    <div class="owner-club-layout">
      <div class="owner-club-detail">
        <p v-if="notice" class="notice notice-success" role="status">{{ notice }}</p>
        <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
        <ul v-if="backendWarnings.length" class="owner-backend-warnings" role="alert" aria-label="Modifications refusées">
          <li v-for="warning in backendWarnings" :key="warning">{{ warning }}</li>
        </ul>
        <template v-if="selectedClub">
          <header class="owner-panel-heading">
            <div class="owner-club-title">
              <img v-if="selectedClub.logo_url" :src="selectedClub.logo_url" :alt="`Logo de ${selectedClub.name}`" />
              <span v-else class="owner-club-placeholder" aria-hidden="true">{{ selectedClub.name.charAt(0) }}</span>
              <span><h4>{{ selectedClub.name }} <span class="status-pill">{{ selectedClub.status === 'published' ? 'Publié' : 'Brouillon' }}</span> <span class="owner-club-rating">{{ selectedClub.rating_average ?? 'Pas encore d’avis' }}<small v-if="selectedClub.rating_average !== null"> / 5 · {{ selectedClub.reviews_count }} avis</small></span></h4><small>{{ selectedClubAddress || 'Adresse postale à renseigner' }} · {{ selectedClub.city }}</small></span>
            </div>
            <div class="workspace-actions"><button class="text-button" type="button" @click="editClub">Modifier le club</button><button class="danger-action" type="button" :disabled="busy" @click="removeClub">Supprimer</button></div>
          </header>
          <section class="owner-club-profile">
            <div class="owner-club-profile-facts">
              <span><strong>Téléphone</strong>{{ selectedClub.phone || 'À renseigner' }}</span>
              <span><strong>Horaires</strong>{{ selectedClub.opening_hours?.open || '—' }}–{{ selectedClub.opening_hours?.close || '—' }}</span>
              <span><strong>Jours</strong>{{ openingDaysLabel || 'À renseigner' }}</span>
              <span><strong>Délai d’annulation</strong>{{ selectedClub.cancellation_hours }} h</span>
              <span><strong>Confirmation</strong>Automatique</span>
            </div>
            <div v-if="selectedClub.amenities?.length" class="onboarding-preview-tags"><span v-for="amenity in selectedClub.amenities" :key="amenity">{{ amenity }}</span></div>
            <div v-if="selectedClub.photos?.length" class="owner-club-photo-list">
              <img v-for="photo in selectedClub.photos" :key="photo.id" :src="photo.url" :alt="`Photo de ${selectedClub.name}`" />
            </div>
            <div v-if="clubProfileMissing.length" class="owner-club-missing">
              <strong>Profil à compléter ({{ selectedClub.profile_completion }} %)</strong>
              <span>{{ clubProfileMissing.join(' · ') }}</span>
            </div>
          </section>
          <div class="owner-panel-heading"><h4>Terrains ({{ courts.data?.length || 0 }})</h4><button class="secondary-action" type="button" @click="createCourt">Ajouter un terrain</button></div>
          <p v-if="loading && !courts.data?.length" class="loading-state" role="status">Chargement des terrains…</p>
          <p v-else-if="!courts.data?.length" class="workspace-empty">Ce club n’a pas encore de terrain.</p>
          <div v-if="visibleCourts.length" class="owner-court-rating-heading" aria-hidden="true"><span>Terrain</span><span>Note du terrain</span></div>
          <article v-for="court in visibleCourts" :key="court.id" class="owner-court-row">
            <div class="owner-court-row-info"><img v-if="court.photo_url" class="owner-court-thumbnail" :src="court.photo_url" :alt="`Photo de ${court.name}`" /><div><strong>{{ court.name }} · {{ court.sport.name }}</strong><small>{{ Number(court.price_per_hour).toFixed(3) }} TND/h · {{ court.open_time }}–{{ court.close_time }} · {{ court.slot_duration }} min</small></div></div>
            <span class="owner-court-rating">{{ court.rating_average ?? 'Pas encore d’avis' }}<small v-if="court.rating_average !== null"> / 5 · {{ court.reviews_count }} avis</small></span>
            <div class="workspace-actions"><span class="status-pill" :class="{ 'status-cancelled': !court.is_active }">{{ court.is_active ? 'Actif' : 'Désactivé' }}</span><button class="text-button" type="button" :disabled="courtReviewsLoading" @click="openCourtReviews(court)">Voir les avis ({{ court.reviews_count || 0 }})</button><button class="text-button" type="button" :disabled="busy" @click="toggleCourt(court)">{{ court.is_active ? 'Désactiver' : 'Activer' }}</button><button class="text-button" type="button" @click="editCourt(court)">Modifier</button><button class="text-button danger-text" type="button" @click="removeCourt(court)">Supprimer</button></div>
          </article>
        </template>
        <p v-else-if="!clubs.length" class="workspace-empty">Créez votre club pour commencer à gérer vos terrains.</p>
      </div>
    </div>

    <form v-if="showClubForm" class="inline-form" @submit.prevent="submitClub">
      <h4>{{ editingClubId ? 'Modifier le club' : 'Créer un club' }}</h4>
      <label>Nom<input v-model="clubForm.name" maxlength="120" required /><small>{{ clubErrors.name?.[0] }}</small></label>
      <label>Ville<select v-model="clubForm.city_id" required><option value="" disabled>Choisir une ville</option><option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option></select><small>{{ clubErrors.city_id?.[0] }}</small></label>
      <label>Adresse postale<input v-model.trim="clubForm.address" maxlength="255" required autocomplete="street-address" /><small>{{ clubErrors.address?.[0] }}</small></label>
      <label>Téléphone (8 chiffres)<input v-model="clubForm.phone" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" /><small>{{ clubErrors.phone?.[0] }}</small></label>
      <label>Description<textarea v-model="clubForm.description" rows="2" /></label>
      <fieldset class="owner-form-fieldset">
        <legend>Équipements</legend>
        <label v-for="amenity in ['Parking', 'Éclairage', 'Vestiaires', 'Douches', 'Cafétéria', 'Wi-Fi']" :key="amenity" class="checkbox-label">
          <input v-model="clubForm.amenities" type="checkbox" :value="amenity" /> {{ amenity }}
        </label>
      </fieldset>
      <fieldset class="owner-form-fieldset">
        <legend>Jours d’ouverture</legend>
        <label v-for="day in [{ id: 1, name: 'Lundi' }, { id: 2, name: 'Mardi' }, { id: 3, name: 'Mercredi' }, { id: 4, name: 'Jeudi' }, { id: 5, name: 'Vendredi' }, { id: 6, name: 'Samedi' }, { id: 7, name: 'Dimanche' }]" :key="day.id" class="checkbox-label">
          <input v-model="clubForm.opening_days" type="checkbox" :value="day.id" /> {{ day.name }}
        </label>
      </fieldset>
      <label>Ouverture du club<input v-model="clubForm.opening_hours.open" type="time" required /><small>{{ clubErrors['opening_hours.open']?.[0] }}</small></label>
      <label>Fermeture du club<input v-model="clubForm.opening_hours.close" type="time" required /><small>{{ clubErrors['opening_hours.close']?.[0] }}</small></label>
      <label>Délai d’annulation (heures)<input v-model.number="clubForm.cancellation_hours" type="number" min="0" max="168" required /><small>{{ clubErrors.cancellation_hours?.[0] }}</small></label>
      <label>Mode de paiement par défaut<select v-model="clubForm.default_payment_mode"><option value="online">En ligne (simulé)</option><option value="on_site">Sur place</option></select></label>
      <div class="owner-match-setting">
        <label class="checkbox-label"><input v-model="clubForm.allow_open_matches" type="checkbox" /> Autoriser les matchs ouverts</label>
        <small>Les joueurs pourront trouver et rejoindre les matchs ouverts créés sur les terrains de ce club.</small>
      </div>
      <button class="confirm-booking" :disabled="busy">Enregistrer le club</button>
      <button class="text-button" type="button" @click="showClubForm = false">Annuler</button>
    </form>

    <form v-if="showCourtForm" class="inline-form" @submit.prevent="submitCourt">
      <h4>{{ editingCourtId ? 'Modifier le terrain' : 'Ajouter un terrain' }} · {{ selectedClub?.name }}</h4>
      <label>Nom du terrain<input v-model="courtForm.name" maxlength="80" required /><small>{{ courtErrors.name?.[0] }}</small></label>
      <label>Sport<select v-model="courtForm.sport_id" required><option value="" disabled>Choisir un sport</option><option v-for="sport in availableSports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select><small>{{ courtErrors.sport_id?.[0] }}</small></label>
      <label>Surface<select v-model="courtForm.surface" required><option v-for="surface in surfaces" :key="surface" :value="surface">{{ surface }}</option></select><small>{{ courtErrors.surface?.[0] }}</small></label>
      <label>Prix par heure (TND)<input v-model.number="courtForm.price_per_hour" type="number" min="20" max="120" step="0.001" required /><small>{{ courtErrors.price_per_hour?.[0] }}</small></label>
      <label>Ouverture<input v-model="courtForm.open_time" type="time" required /></label>
      <label>Fermeture<input v-model="courtForm.close_time" type="time" required /></label>
      <label>Durée<select v-model.number="courtForm.slot_duration"><option :value="60">60 minutes</option><option :value="90">90 minutes</option></select></label>
      <label>Mode de paiement<select v-model="courtForm.payment_mode"><option value="online">En ligne (simulé)</option><option value="on_site">Sur place</option></select><small>{{ courtErrors.payment_mode?.[0] }}</small></label>
      <label>Réduction (%)<input v-model.number="courtForm.promo_percent" type="number" min="5" max="50" /></label>
      <label>Début promotion<input v-model="courtForm.promo_from" type="time" /></label>
      <label>Fin promotion<input v-model="courtForm.promo_to" type="time" /></label>
      <label>Photo du terrain (JPG, PNG ou WEBP, 2 Mo maximum)
        <input type="file" accept="image/jpeg,image/png,image/webp" @change="courtPhotoFile = $event.target.files?.[0] || null" />
        <small v-if="editingCourtId && courts.data?.find((item) => String(item.id) === String(editingCourtId))?.photo_url">La photo actuelle sera remplacée après l’enregistrement.</small>
        <small>{{ courtErrors.photo?.[0] }}</small>
      </label>
      <label class="checkbox-label"><input v-model="courtForm.is_indoor" type="checkbox" /> Couvert</label>
      <label class="checkbox-label"><input v-model="courtForm.has_lighting" type="checkbox" /> Éclairage</label>
      <label class="checkbox-label"><input v-model="courtForm.has_parking" type="checkbox" /> Parking</label>
      <button class="confirm-booking" :disabled="busy">Enregistrer le terrain</button>
      <button class="text-button" type="button" @click="showCourtForm = false">Annuler</button>
    </form>

    <div v-if="selectedReviewCourt" class="workspace-overlay" @click.self="closeCourtReviews">
      <section class="workspace-dialog" role="dialog" aria-modal="true" aria-labelledby="court-reviews-title">
        <button class="close-button" type="button" aria-label="Fermer" @click="closeCourtReviews">×</button>
        <p class="section-kicker">{{ selectedReviewCourt.sport.name }} · {{ selectedReviewCourt.club.city }}</p>
        <h2 id="court-reviews-title">{{ selectedReviewCourt.name }}</h2>
        <p class="dialog-subtitle">{{ selectedReviewCourt.club.name }}</p>
        <p class="owner-rating-summary">
          <strong>Note du terrain : {{ courtReviews?.average_rating ?? '—' }}<small v-if="courtReviews?.average_rating"> / 5</small></strong>
          <span>{{ courtReviews?.reviews.total ?? selectedReviewCourt.reviews_count ?? 0 }} avis</span>
        </p>
        <p v-if="courtReviewsError" class="notice notice-error" role="alert">{{ courtReviewsError }}</p>
        <p v-if="courtReviewsLoading" class="loading-state" role="status">Chargement des avis…</p>
        <template v-else-if="courtReviews">
          <section v-if="courtReviews.reviews.data.length" class="court-dialog-reviews" aria-label="Avis des joueurs sur ce terrain">
            <h3>Avis des joueurs</h3>
            <article v-for="review in courtReviews.reviews.data" :key="review.id">
              <strong>{{ review.author }} · {{ '★'.repeat(review.rating) }}</strong>
              <p>{{ review.comment || 'Aucun commentaire.' }}</p>
              <p v-if="review.owner_reply" class="court-review-reply"><strong>Réponse du club :</strong> {{ review.owner_reply }}</p>
            </article>
          </section>
          <p v-else class="workspace-empty">Aucun avis pour ce terrain.</p>
          <nav v-if="courtReviews.reviews.last_page > 1" class="pagination-controls" aria-label="Pagination des avis du terrain">
            <button :disabled="courtReviewsLoading || courtReviews.reviews.current_page <= 1" @click="loadCourtReviews(courtReviews.reviews.current_page - 1)">Précédent</button>
            <span>Page {{ courtReviews.reviews.current_page }} sur {{ courtReviews.reviews.last_page }}</span>
            <button :disabled="courtReviewsLoading || courtReviews.reviews.current_page >= courtReviews.reviews.last_page" @click="loadCourtReviews(courtReviews.reviews.current_page + 1)">Suivant</button>
          </nav>
        </template>
      </section>
    </div>
  </section>
</template>
