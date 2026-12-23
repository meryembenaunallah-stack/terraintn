<script setup>
import { reactive, ref, watch } from 'vue'
import { updateProfile } from '../api'
import ProfilePanel from '../ProfilePanel.vue'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
})
const emit = defineEmits(['update-user', 'notify', 'navigate'])
const preferences = reactive({
  default_city_id: props.user.default_city_id || '',
  preferred_sport_id: props.user.preferred_sport_id || '',
})
const errors = ref({})
const busy = ref(false)

watch(() => props.user, (user) => {
  preferences.default_city_id = user.default_city_id || ''
  preferences.preferred_sport_id = user.preferred_sport_id || ''
}, { deep: true })

async function savePreferences() {
  busy.value = true
  errors.value = {}
  try {
    const result = await updateProfile({
      name: props.user.name,
      email: props.user.email,
      phone: props.user.phone || null,
      default_city_id: preferences.default_city_id || null,
      preferred_sport_id: preferences.preferred_sport_id || null,
    })
    emit('update-user', result.user)
    emit('notify', result.message || 'Préférences mises à jour.')
  } catch (error) {
    errors.value = error.errors || {}
    emit('notify', error.message, true)
  } finally {
    busy.value = false
  }
}

function handleNotice(message, isError = false) {
  emit('notify', message, isError)
}
</script>

<template>
  <section class="workspace-section player-profile-section">
    <ProfilePanel :user="user" @update-user="emit('update-user', $event)" @notify="handleNotice" />
    <nav class="player-profile-sections" aria-label="Autres sections du profil">
      <a class="secondary-action" href="/player/favoris" @click.prevent="emit('navigate', 'favorites')">Mes favoris</a>
      <a class="secondary-action" href="/player/avis" @click.prevent="emit('navigate', 'reviews')">Mes avis</a>
    </nav>
    <form class="inline-form profile-form player-preferences-form" @submit.prevent="savePreferences">
      <h3>Préférences de recherche</h3>
      <label>Ville par défaut
        <select v-model="preferences.default_city_id">
          <option value="">Toutes les villes</option>
          <option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option>
        </select>
        <small>{{ errors.default_city_id?.[0] }}</small>
      </label>
      <label>Sport préféré
        <select v-model="preferences.preferred_sport_id">
          <option value="">Tous les sports</option>
          <option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option>
        </select>
        <small>{{ errors.preferred_sport_id?.[0] }}</small>
      </label>
      <button class="confirm-booking" :disabled="busy">
        {{ busy ? 'Enregistrement…' : 'Enregistrer les préférences →' }}
      </button>
    </form>
  </section>
</template>
