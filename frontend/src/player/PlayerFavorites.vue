<script setup>
import { onMounted, ref } from 'vue'
import { getFavorites, removeFavorite } from '../api'
import { formatTnd } from './playerDashboard'

const favorites = ref([])
const loading = ref(false)
const busyClubId = ref(null)
const errorMessage = ref('')

function formatDate(date) {
  return new Intl.DateTimeFormat('fr-TN', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(new Date(`${date}T12:00:00`))
}

async function loadFavorites() {
  loading.value = true
  errorMessage.value = ''
  try {
    const result = await getFavorites()
    favorites.value = result.favorites
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    loading.value = false
  }
}

async function removeClub(club) {
  const previousFavorites = favorites.value
  favorites.value = previousFavorites.filter((favorite) => favorite.id !== club.id)
  busyClubId.value = club.id
  errorMessage.value = ''
  try {
    await removeFavorite(club.id)
  } catch (error) {
    favorites.value = previousFavorites
    errorMessage.value = error.message
  } finally {
    busyClubId.value = null
  }
}

onMounted(loadFavorites)
</script>

<template>
  <section class="workspace-section player-favorites-page">
    <p class="section-kicker">VOS COUPS DE CŒUR</p>
    <h2>Mes favoris</h2>
    <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
    <p v-if="loading && !favorites.length" class="loading-state" role="status">
      <span class="spinner"></span> Chargement de vos clubs favoris…
    </p>
    <div v-else-if="favorites.length" class="player-favorites-grid">
      <article v-for="club in favorites" :key="club.id" class="player-favorite-card">
        <img
          v-if="club.cover_url || club.logo_url"
          class="player-favorite-image"
          :src="club.cover_url || club.logo_url"
          :alt="`Photo de ${club.name}`"
        />
        <div v-else class="player-favorite-image player-favorite-image-placeholder" aria-hidden="true">
          {{ club.name.charAt(0).toUpperCase() }}
        </div>
        <div class="player-favorite-content">
          <div class="player-favorite-heading">
            <div><h3>{{ club.name }}</h3><p>{{ club.city }}</p></div>
            <span class="player-favorite-rating">
              <strong>{{ club.rating_average ?? '—' }}</strong>
              <small>★ · {{ club.reviews_count }} avis</small>
            </span>
          </div>
          <p class="player-favorite-sports">
            {{ club.sports?.length ? club.sports.join(' · ') : 'Sports non renseignés' }}
          </p>
          <p v-if="club.next_free_slot" class="player-favorite-slot">
            Prochain créneau : {{ formatDate(club.next_free_slot.date) }} à {{ club.next_free_slot.start_time }}
            · {{ formatTnd(club.next_free_slot.price) }}
          </p>
          <p v-else class="player-favorite-slot player-favorite-slot-empty">
            Aucun créneau libre aujourd’hui ou demain.
          </p>
          <div class="workspace-actions">
            <a class="confirm-booking" :href="`/terrains?club=${club.id}`">Réserver →</a>
            <button
              type="button"
              class="danger-action"
              :disabled="busyClubId === club.id"
              @click="removeClub(club)"
            >
              {{ busyClubId === club.id ? 'Retrait…' : 'Retirer des favoris' }}
            </button>
          </div>
        </div>
      </article>
    </div>
    <p v-else-if="!errorMessage" class="workspace-empty">
      Vous n’avez pas encore de club favori.
      <a href="/terrains">Découvrir les clubs et terrains →</a>
    </p>
  </section>
</template>
