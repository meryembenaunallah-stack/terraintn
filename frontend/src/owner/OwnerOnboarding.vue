<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import {
  deleteOwnerOnboardingPhoto,
  getOwnerOnboarding,
  publishOwnerOnboarding,
  saveOwnerOnboardingStep,
  uploadOwnerOnboardingPhoto,
} from '../api'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
})
const emit = defineEmits(['close', 'completed'])

const step = ref(1)
const club = ref(null)
const courts = ref([])
const missingFields = ref([])
const profileCompletion = ref(0)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const errors = ref({})
const logoPreview = ref('')
const steps = ['Votre club', 'Présentation', 'Règles', 'Premier terrain', 'Aperçu']
const progress = computed(() => `${step.value * 20}%`)
const amenitiesOptions = [
  'Parking',
  'Éclairage',
  'Vestiaires',
  'Douches',
  'Cafétéria',
  'Wi-Fi',
]
const weekdays = [
  { value: 1, label: 'Lundi' },
  { value: 2, label: 'Mardi' },
  { value: 3, label: 'Mercredi' },
  { value: 4, label: 'Jeudi' },
  { value: 5, label: 'Vendredi' },
  { value: 6, label: 'Samedi' },
  { value: 7, label: 'Dimanche' },
]

const basics = reactive({ name: '', city_id: '', address: '', phone: '', description: '' })
const presentation = reactive({
  amenities: [],
  opening_days: [],
  opening_hours: { open: '08:00', close: '22:00' },
})
const rules = reactive({
  cancellation_hours: 24,
  default_payment_mode: 'online',
  allow_open_matches: true,
})
const court = reactive({
  sport_id: '',
  name: '',
  surface: '',
  price_per_hour: 50,
  is_indoor: false,
  has_lighting: false,
  has_parking: false,
  open_time: '08:00',
  close_time: '22:00',
  slot_duration: 60,
  promo_percent: '',
  promo_from: '',
  promo_to: '',
})

const selectedSport = computed(() => props.sports.find((item) => String(item.id) === String(court.sport_id))?.name)
const surfaces = computed(() => ({
  Tennis: ['terre battue', 'résine'],
  Padel: ['gazon synthétique', 'moquette'],
  'Football à 5': ['gazon synthétique', 'gazon naturel'],
  'Football à 7': ['gazon synthétique', 'gazon naturel'],
}[selectedSport.value] || ['gazon synthétique', 'gazon naturel', 'moquette', 'terre battue', 'résine']))
const previewLogo = computed(() => logoPreview.value || club.value?.logo_url)
const previewCourt = computed(() => courts.value[0] || court)
const previewAddress = computed(() => {
  const address = String(club.value?.address || basics.address || '').trim()
  return address && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(address) ? address : ''
})
const previewPhone = computed(() => club.value?.phone || basics.phone)

function applyState(data) {
  step.value = data.current_step || 1
  club.value = data.club
  courts.value = data.courts || []
  missingFields.value = data.missing_fields || []
  profileCompletion.value = data.profile_completion || 0

  if (data.club) {
    Object.assign(basics, {
      name: data.club.name || '',
      city_id: data.club.city_id || '',
      address: data.club.address || '',
      phone: data.club.phone || '',
      description: data.club.description || '',
    })
    Object.assign(presentation, {
      amenities: data.club.amenities || [],
      opening_days: data.club.opening_days || [],
      opening_hours: {
        open: data.club.opening_hours?.open || '08:00',
        close: data.club.opening_hours?.close || '22:00',
      },
    })
    Object.assign(rules, {
      cancellation_hours: data.club.cancellation_hours || 24,
      default_payment_mode: data.club.default_payment_mode || 'online',
      allow_open_matches: data.club.allow_open_matches ?? true,
    })
  }

  if (courts.value.length) {
    const savedCourt = courts.value[0]
    Object.assign(court, {
      sport_id: savedCourt.sport_id || '',
      name: savedCourt.name || '',
      surface: savedCourt.surface || '',
      price_per_hour: Number(savedCourt.price_per_hour || 50),
      open_time: savedCourt.open_time || '08:00',
      close_time: savedCourt.close_time || '22:00',
      slot_duration: Number(savedCourt.slot_duration || 60),
    })
  } else if (props.sports.length && !court.sport_id) {
    court.sport_id = props.sports[0].id
  }
}

async function loadOnboarding() {
  loading.value = true
  error.value = ''
  try {
    applyState(await getOwnerOnboarding())
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

async function saveStep(stepNumber, data) {
  busy.value = true
  error.value = ''
  errors.value = {}
  try {
    applyState(await saveOwnerOnboardingStep(stepNumber, data))
  } catch (requestError) {
    error.value = requestError.message
    errors.value = requestError.errors || {}
  } finally {
    busy.value = false
  }
}

function saveBasics() {
  return saveStep(1, { ...basics, city_id: Number(basics.city_id) })
}

function savePresentation() {
  return saveStep(2, { ...presentation })
}

function saveRules() {
  return saveStep(3, { ...rules })
}

function saveCourt() {
  return saveStep(4, {
    ...court,
    sport_id: Number(court.sport_id),
    price_per_hour: Number(court.price_per_hour),
    slot_duration: Number(court.slot_duration),
    promo_percent: court.promo_percent === '' ? null : Number(court.promo_percent),
    promo_from: court.promo_from || null,
    promo_to: court.promo_to || null,
  })
}

async function uploadImage(kind, event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return

  error.value = ''
  errors.value = {}
  if (kind === 'logo') logoPreview.value = URL.createObjectURL(file)
  busy.value = true
  try {
    const result = await uploadOwnerOnboardingPhoto(kind, file)
    applyState(result)
    if (kind === 'logo') {
      URL.revokeObjectURL(logoPreview.value)
      logoPreview.value = ''
    }
  } catch (requestError) {
    error.value = requestError.message
    errors.value = requestError.errors || {}
    if (kind === 'logo' && logoPreview.value) {
      URL.revokeObjectURL(logoPreview.value)
      logoPreview.value = ''
    }
  } finally {
    busy.value = false
  }
}

async function removePhoto(photoId) {
  busy.value = true
  error.value = ''
  try {
    applyState(await deleteOwnerOnboardingPhoto(photoId))
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

async function publishClub() {
  busy.value = true
  error.value = ''
  errors.value = {}
  try {
    const result = await publishOwnerOnboarding()
    emit('completed', result.user)
  } catch (requestError) {
    errors.value = requestError.errors || {}
    if (Array.isArray(requestError.missing)) {
      missingFields.value = requestError.missing
      error.value = requestError.missing.length ? '' : requestError.message
    } else {
      error.value = requestError.message
    }
  } finally {
    busy.value = false
  }
}

function goToMissing(item) {
  step.value = item.step
  nextTick(() => {
    document.querySelector(`[data-onboarding-field="${item.field}"]`)?.focus()
  })
}

onMounted(loadOnboarding)
</script>

<template>
  <div class="workspace-overlay onboarding-overlay">
    <section class="workspace-dialog onboarding-dialog" role="dialog" aria-modal="true" aria-labelledby="onboarding-title">
      <header class="workspace-head onboarding-head">
        <div>
          <p class="section-kicker">ESPACE PROPRIÉTAIRE</p>
          <h2 id="onboarding-title">Préparons votre club</h2>
        </div>
        <button class="close-button" aria-label="Fermer l’assistant" @click="emit('close')">×</button>
      </header>

      <main class="onboarding-content">
        <p class="onboarding-welcome">Bonjour {{ props.user.name.split(' ')[0] }}, complétez ces étapes pour présenter votre club aux joueurs.</p>
        <div class="onboarding-progress" role="progressbar" :aria-valuenow="step" aria-valuemin="1" aria-valuemax="5" :aria-valuetext="`Étape ${step} sur 5`">
          <div class="onboarding-progress-track"><span :style="{ width: progress }"></span></div>
          <span>Étape {{ step }} sur 5 · {{ steps[step - 1] }}</span>
        </div>
        <nav class="onboarding-steps" aria-label="Étapes de création du club">
          <span v-for="(label, index) in steps" :key="label" :class="{ 'onboarding-step-current': step === index + 1, 'onboarding-step-done': step > index + 1 }">
            <b>{{ index + 1 }}</b>{{ label }}
          </span>
        </nav>

        <p v-if="loading" class="loading-state" role="status">Chargement de votre assistant…</p>
        <template v-else>
          <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>

          <form v-if="step === 1" id="onboarding-step-1" class="onboarding-form" @submit.prevent="saveBasics">
            <div class="onboarding-intro"><span>01</span><div><h3>Les informations de votre club</h3><p>Ces informations seront visibles sur la fiche publique.</p></div></div>
            <label :class="{ 'onboarding-field-error': errors.name?.length }">Nom du club<input v-model.trim="basics.name" data-onboarding-field="name" :aria-invalid="Boolean(errors.name?.length)" required maxlength="120" autocomplete="organization" /><small>{{ errors.name?.[0] }}</small></label>
            <label :class="{ 'onboarding-field-error': errors.city_id?.length }">Ville<select v-model="basics.city_id" data-onboarding-field="city_id" :aria-invalid="Boolean(errors.city_id?.length)" required><option value="" disabled>Choisir une ville</option><option v-for="cityItem in cities" :key="cityItem.id" :value="cityItem.id">{{ cityItem.name }}</option></select><small>{{ errors.city_id?.[0] }}</small></label>
            <label :class="{ 'onboarding-field-error': errors.address?.length }">Adresse<input v-model.trim="basics.address" data-onboarding-field="address" :aria-invalid="Boolean(errors.address?.length)" required maxlength="255" autocomplete="street-address" /><small>{{ errors.address?.[0] }}</small></label>
            <label :class="{ 'onboarding-field-error': errors.phone?.length }">Téléphone du club (8 chiffres)<input v-model.trim="basics.phone" data-onboarding-field="phone" :aria-invalid="Boolean(errors.phone?.length)" required inputmode="numeric" pattern="[0-9]{8}" maxlength="8" autocomplete="tel" /><small>{{ errors.phone?.[0] }}</small></label>
            <label class="onboarding-wide">Description<textarea v-model.trim="basics.description" rows="3" maxlength="5000" placeholder="Présentez votre club et son ambiance…" /><small>{{ errors.description?.[0] }}</small></label>
            <div class="onboarding-actions onboarding-wide"><button class="confirm-booking" :disabled="busy">{{ busy ? 'Enregistrement…' : 'Continuer' }} <span>→</span></button></div>
          </form>

          <section v-else-if="step === 2" id="onboarding-step-2" class="onboarding-form">
            <div class="onboarding-intro"><span>02</span><div><h3>La présentation du club</h3><p>Ajoutez des visuels et des informations pratiques.</p></div></div>
            <div class="onboarding-image-field">
              <span class="onboarding-label">Logo du club</span>
              <img v-if="previewLogo" class="onboarding-logo-preview" :src="previewLogo" alt="Aperçu du logo du club" />
              <label class="secondary-action onboarding-upload">Choisir un logo
                <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="uploadImage('logo', $event)" />
              </label>
              <small>JPG, PNG ou WEBP · 2 Mo maximum</small>
              <small v-if="errors.file?.[0]" class="onboarding-error">{{ errors.file[0] }}</small>
            </div>
            <div class="onboarding-image-field onboarding-wide">
              <span class="onboarding-label">Photos du club ({{ club?.photos?.length || 0 }}/5)</span>
              <div v-if="club?.photos?.length" class="onboarding-photo-grid">
                <figure v-for="photo in club.photos" :key="photo.id">
                  <img :src="photo.url" alt="Photo du club" />
                  <button type="button" :aria-label="`Supprimer la photo ${photo.position + 1}`" :disabled="busy" @click="removePhoto(photo.id)">×</button>
                </figure>
              </div>
              <label class="secondary-action onboarding-upload">Ajouter une photo
                <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy || (club?.photos?.length || 0) >= 5" @change="uploadImage('photo', $event)" />
              </label>
              <small>Jusqu’à 5 photos · JPG, PNG ou WEBP · 2 Mo chacune</small>
            </div>
            <fieldset class="onboarding-wide">
              <legend>Équipements</legend>
              <label v-for="amenity in amenitiesOptions" :key="amenity" class="onboarding-check">
                <input v-model="presentation.amenities" type="checkbox" :value="amenity" /> {{ amenity }}
              </label>
            </fieldset>
            <fieldset class="onboarding-wide">
              <legend>Jours d’ouverture</legend>
              <label v-for="day in weekdays" :key="day.value" class="onboarding-check">
                <input v-model="presentation.opening_days" type="checkbox" :value="day.value" /> {{ day.label }}
              </label>
            </fieldset>
            <div class="onboarding-hours">
              <label>Ouverture<input v-model="presentation.opening_hours.open" type="time" /></label>
              <label>Fermeture<input v-model="presentation.opening_hours.close" type="time" /></label>
              <small>{{ errors.opening_hours?.[0] }}</small>
            </div>
            <div class="onboarding-actions onboarding-wide">
              <button class="confirm-booking" :disabled="busy" @click="savePresentation">{{ busy ? 'Enregistrement…' : 'Continuer' }} <span>→</span></button>
              <button class="text-button" type="button" :disabled="busy" @click="savePresentation">Passer cette étape</button>
            </div>
          </section>

          <form v-else-if="step === 3" id="onboarding-step-3" class="onboarding-form" @submit.prevent="saveRules">
            <div class="onboarding-intro"><span>03</span><div><h3>Vos règles de réservation</h3><p>Ces paramètres seront appliqués à votre premier terrain.</p></div></div>
            <label>Délai minimum d’annulation par un joueur
              <span class="onboarding-input-suffix"><input v-model.number="rules.cancellation_hours" type="number" min="1" max="720" required /><b>heures</b></span>
              <small>{{ errors.cancellation_hours?.[0] }}</small>
            </label>
            <p class="booking-mode-note" role="status">Confirmation automatique pour toutes les réservations.</p>
            <label>Mode de paiement<select v-model="rules.default_payment_mode"><option value="online">En ligne (simulation)</option><option value="on_site">Sur place</option></select><small>{{ errors.default_payment_mode?.[0] }}</small></label>
            <div class="onboarding-rule-toggle">
              <label class="onboarding-check"><input v-model="rules.allow_open_matches" type="checkbox" /> Autoriser les matchs ouverts</label>
              <small>Les joueurs pourront trouver et rejoindre les matchs ouverts sur les terrains de votre club.</small>
            </div>
            <div class="onboarding-actions onboarding-wide"><button class="confirm-booking" :disabled="busy">{{ busy ? 'Enregistrement…' : 'Continuer' }} <span>→</span></button><button class="text-button" type="button" :disabled="busy" @click="saveStep(3, {})">Passer cette étape</button></div>
          </form>

          <form v-else-if="step === 4" id="onboarding-step-4" class="onboarding-form" @submit.prevent="saveCourt">
            <div class="onboarding-intro" :class="{ 'onboarding-field-error': errors.courts?.length }" data-onboarding-field="courts" tabindex="-1"><span>04</span><div><h3>Votre premier terrain</h3><p>Ajoutez au moins un terrain actif pour publier votre club.</p><small>{{ errors.courts?.[0] }}</small></div></div>
            <label>Nom du terrain<input v-model.trim="court.name" required maxlength="80" placeholder="Terrain principal" /><small>{{ errors.name?.[0] }}</small></label>
            <label>Sport<select v-model="court.sport_id" required><option value="" disabled>Choisir un sport</option><option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select><small>{{ errors.sport_id?.[0] }}</small></label>
            <label>Surface<select v-model="court.surface" required><option value="" disabled>Choisir une surface</option><option v-for="surface in surfaces" :key="surface" :value="surface">{{ surface }}</option></select><small>{{ errors.surface?.[0] }}</small></label>
            <label>Prix par heure (TND)<input v-model.number="court.price_per_hour" type="number" min="20" max="120" step="0.001" required /><small>{{ errors.price_per_hour?.[0] }}</small></label>
            <label>Ouverture<input v-model="court.open_time" type="time" required /><small>{{ errors.open_time?.[0] }}</small></label>
            <label>Fermeture<input v-model="court.close_time" type="time" required /><small>{{ errors.close_time?.[0] }}</small></label>
            <label>Durée d’un créneau<select v-model.number="court.slot_duration"><option :value="60">60 minutes</option><option :value="90">90 minutes</option></select></label>
            <label>Réduction (%)<input v-model.number="court.promo_percent" type="number" min="5" max="50" /></label>
            <label>Début de promotion<input v-model="court.promo_from" type="time" /></label>
            <label>Fin de promotion<input v-model="court.promo_to" type="time" /><small>{{ errors.promo_percent?.[0] }}</small></label>
            <div class="onboarding-wide onboarding-checks">
              <label class="onboarding-check"><input v-model="court.is_indoor" type="checkbox" /> Terrain couvert</label>
              <label class="onboarding-check"><input v-model="court.has_lighting" type="checkbox" /> Éclairage</label>
              <label class="onboarding-check"><input v-model="court.has_parking" type="checkbox" /> Parking</label>
            </div>
            <div class="onboarding-actions onboarding-wide"><button class="confirm-booking" :disabled="busy || !sports.length">{{ busy ? 'Enregistrement…' : 'Continuer' }} <span>→</span></button></div>
          </form>

          <section v-else class="onboarding-form onboarding-preview">
            <div class="onboarding-intro"><span>05</span><div><h3>Aperçu de votre fiche</h3><p>Voici les informations que les joueurs découvriront.</p></div></div>
            <article class="onboarding-club-card">
              <img v-if="previewLogo" class="onboarding-card-logo" :src="previewLogo" alt="" />
              <div class="onboarding-card-cover"><img v-if="club?.photos?.[0]" :src="club.photos[0].url" alt="Photo du club" /><span v-else>Votre club sur Terrain TN</span></div>
              <div class="onboarding-card-body">
                <p class="section-kicker">{{ cities.find((item) => String(item.id) === String(basics.city_id))?.name }}</p>
                <h3>{{ basics.name }}</h3>
                <p><strong>Adresse :</strong> {{ previewAddress || 'Adresse postale à renseigner' }}</p>
                <p v-if="previewPhone"><strong>Téléphone :</strong> {{ previewPhone }}</p>
                <p>{{ basics.description || 'Ajoutez une description pour mieux présenter votre club.' }}</p>
                <div v-if="previewCourt?.name" class="onboarding-preview-court">
                  <strong>{{ previewCourt.name }}</strong><span>{{ sports.find((item) => String(item.id) === String(previewCourt.sport_id))?.name || previewCourt.sport }}</span>
                  <b>{{ Number(previewCourt.price_per_hour).toFixed(3) }} TND / heure</b>
                </div>
                <div v-if="club?.amenities?.length" class="onboarding-preview-tags"><span v-for="item in club.amenities" :key="item">{{ item }}</span></div>
              </div>
            </article>
            <ul v-if="missingFields.length" class="onboarding-missing" aria-label="Informations à compléter avant publication">
              <li v-for="item in missingFields" :key="item.field">
                <a :href="`#onboarding-step-${item.step}`" @click.prevent="goToMissing(item)">{{ item.label }}</a>
              </li>
            </ul>
            <p class="onboarding-publish-note">Après publication, votre fiche et vos terrains seront visibles par les joueurs.</p>
            <div class="onboarding-actions onboarding-wide"><button class="confirm-booking" :disabled="busy || missingFields.length > 0" @click="publishClub">{{ busy ? 'Publication…' : 'Publier mon club' }} <span>→</span></button></div>
          </section>
        </template>
      </main>
    </section>
  </div>
</template>
