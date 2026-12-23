<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { getOwnerCourts, getOwnerReviews, replyToOwnerReview } from '../api'

const props = defineProps({
  clubs: { type: Array, default: () => [] },
})
const filters = reactive({ court: '', page: 1, per_page: 12 })
const ownedCourts = ref([])
const reviews = ref([])
const averageRating = ref(null)
const distribution = ref({})
const currentPage = ref(1)
const lastPage = ref(1)
const replies = reactive({})
const loading = ref(false)
const error = ref('')
const notice = ref('')
const ratingRows = computed(() => [5, 4, 3, 2, 1].map((rating) => ({
  rating,
  count: Number(distribution.value[rating] || 0),
  percent: reviewsCount.value ? Number(distribution.value[rating] || 0) / reviewsCount.value * 100 : 0,
})))
const reviewsCount = computed(() => Object.values(distribution.value).reduce((sum, count) => sum + Number(count), 0))

async function load(page = 1) {
  loading.value = true
  error.value = ''
  try {
    const result = await getOwnerReviews({ ...filters, page })
    reviews.value = result.reviews.data
    averageRating.value = result.average_rating
    distribution.value = result.rating_distribution
    currentPage.value = result.reviews.current_page
    lastPage.value = result.reviews.last_page
    for (const review of reviews.value) replies[review.id] ??= review.owner_reply || ''
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

async function submitReply(review) {
  error.value = ''
  try {
    const result = await replyToOwnerReview(review.id, replies[review.id])
    notice.value = result.message
    await load(currentPage.value)
  } catch (requestError) {
    error.value = requestError.message
  }
}

onMounted(async () => {
  try {
    const results = await Promise.all(props.clubs.map((club) => getOwnerCourts(club.id)))
    ownedCourts.value = results.flatMap((result) => result.courts.data)
  } catch (requestError) {
    error.value = requestError.message
  }
  await load()
})

</script>

<template>
  <section class="workspace-section">
    <h3>Avis des joueurs</h3>
    <form class="workspace-filters" @submit.prevent="load(1)">
      <label>Terrain
        <select v-model="filters.court">
          <option value="">Tous les terrains</option>
          <option v-for="court in ownedCourts" :key="court.id" :value="court.id">{{ court.name }}</option>
        </select>
      </label>
      <button class="secondary-action" :disabled="loading">Filtrer</button>
    </form>
    <p v-if="notice" class="notice notice-success" role="status">{{ notice }}</p>
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <section class="owner-rating-summary" aria-label="Résumé et répartition des avis">
      <strong>Note moyenne : {{ averageRating ?? '—' }}<small v-if="averageRating"> / 5</small></strong>
      <span v-for="row in ratingRows" :key="row.rating" class="owner-rating-row">
        <span>{{ row.rating }} ★</span><i class="owner-rating-track"><b :style="{ width: `${row.percent}%` }"></b></i><small>{{ row.count }}</small>
      </span>
    </section>
    <p v-if="loading && !reviews.length" class="loading-state" role="status">Chargement des avis…</p>
    <p v-else-if="!reviews.length" class="workspace-empty">Aucun avis pour ces critères.</p>
    <article v-for="review in reviews" :key="review.id" class="workspace-card">
      <div class="workspace-card-head">
        <div><strong>{{ review.court?.club.name }} · {{ review.court?.name }}</strong><small>{{ review.author }} · {{ review.created_at }}</small></div>
        <span class="rating" :aria-label="`Note ${review.rating} sur 5`">{{ '★'.repeat(review.rating) }} · {{ review.rating }}/5</span>
      </div>
      <p class="review-comment">{{ review.comment || 'Aucun commentaire.' }}</p>
      <form class="owner-reply-form" @submit.prevent="submitReply(review)">
        <label :for="`reply-${review.id}`">{{ review.owner_reply ? 'Votre réponse' : 'Répondre au joueur' }}</label>
        <textarea :id="`reply-${review.id}`" v-model="replies[review.id]" maxlength="2000" rows="3" required :placeholder="review.owner_reply || 'Écrivez votre réponse…'" />
        <button class="secondary-action" :disabled="loading">{{ review.owner_reply ? 'Modifier la réponse' : 'Publier la réponse' }}</button>
      </form>
      <p v-if="review.owner_replied_at" class="cost-share">Réponse publiée le {{ review.owner_replied_at.slice(0, 10) }}</p>
    </article>
    <nav v-if="lastPage > 1" class="pagination-controls" aria-label="Pagination des avis">
      <button :disabled="currentPage <= 1 || loading" @click="load(currentPage - 1)">Précédent</button>
      <span>Page {{ currentPage }} sur {{ lastPage }}</span>
      <button :disabled="currentPage >= lastPage || loading" @click="load(currentPage + 1)">Suivant</button>
    </nav>
  </section>
</template>
