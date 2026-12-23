<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { createReview, deleteReview, getBookings, updateReview } from '../api'

const props = defineProps({
  reviewTarget: { type: Object, default: null },
})
const emit = defineEmits(['notify', 'updated', 'clear-review-target'])
const activeTab = ref('pending')
const pendingBookings = ref([])
const publishedBookings = ref([])
const targetBooking = ref(props.reviewTarget)
const reviewBookingId = ref(null)
const editingReviewId = ref(null)
const reviewForm = reactive({ rating: 5, comment: '' })
const busy = ref(false)
const errorMessage = ref('')
const pendingCount = computed(() => pendingBookings.value.length)

function formatDate(value) {
  if (!value) return ''
  return new Intl.DateTimeFormat('fr-TN', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Africa/Tunis',
  }).format(new Date(`${value.slice(0, 10)}T12:00:00`))
}

function formatDateTime(value) {
  if (!value) return ''
  return new Intl.DateTimeFormat('fr-TN', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
  }).format(new Date(value))
}

async function loadAllBookings(filters) {
  const firstPage = await getBookings({ ...filters, page: 1, per_page: 50 })
  const bookings = [...firstPage.data]
  for (let page = 2; page <= firstPage.last_page; page += 1) {
    const result = await getBookings({ ...filters, page, per_page: 50 })
    bookings.push(...result.data)
  }
  return bookings
}

async function loadReviews() {
  busy.value = true
  errorMessage.value = ''
  try {
    const [pending, notPending] = await Promise.all([
      loadAllBookings({ reviewable: 1 }),
      loadAllBookings({ reviewable: 0 }),
    ])
    pendingBookings.value = pending.filter((booking) => !booking.review)
    publishedBookings.value = notPending.filter((booking) => booking.review)

    if (targetBooking.value) {
      const targetExists = [...pendingBookings.value, ...publishedBookings.value]
        .some((booking) => booking.id === targetBooking.value.id)
      if (!targetExists) {
        if (targetBooking.value.review) publishedBookings.value.unshift(targetBooking.value)
        else pendingBookings.value.unshift(targetBooking.value)
      }
    }
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busy.value = false
  }
}

function openReview(booking) {
  targetBooking.value = booking
  activeTab.value = booking.review ? 'published' : 'pending'
  reviewBookingId.value = booking.id
  editingReviewId.value = booking.review?.id || null
  reviewForm.rating = booking.review?.rating || 5
  reviewForm.comment = booking.review?.comment || ''
  emit('clear-review-target')
}

function closeEditor() {
  reviewBookingId.value = null
  editingReviewId.value = null
  targetBooking.value = null
  emit('clear-review-target')
}

async function saveReview() {
  const booking = [...pendingBookings.value, ...publishedBookings.value]
    .find((item) => item.id === reviewBookingId.value) || targetBooking.value
  if (!booking) return
  busy.value = true
  errorMessage.value = ''
  try {
    const result = await (editingReviewId.value
      ? updateReview(editingReviewId.value, { ...reviewForm })
      : createReview(booking.id, { ...reviewForm }))
    emit('notify', result?.message || 'Avis enregistré.')
    if (result?.review) booking.review = result.review
    closeEditor()
    await loadReviews()
    emit('updated')
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busy.value = false
  }
}

async function removeReview(reviewId) {
  if (!window.confirm('Supprimer cet avis ?')) return
  busy.value = true
  errorMessage.value = ''
  try {
    const result = await deleteReview(reviewId)
    emit('notify', result?.message || 'Avis supprimé.')
    await loadReviews()
    emit('updated')
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  await loadReviews()
  if (targetBooking.value) openReview(targetBooking.value)
})
</script>

<template>
  <section class="workspace-section">
    <h3>Vos avis</h3>
    <div class="workspace-tabs" role="tablist" aria-label="Filtrer vos avis">
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === 'pending'"
        :class="{ 'workspace-tab-active': activeTab === 'pending' }"
        @click="activeTab = 'pending'"
      >À écrire <span>{{ pendingCount }}</span></button>
      <button
        type="button"
        role="tab"
        :aria-selected="activeTab === 'published'"
        :class="{ 'workspace-tab-active': activeTab === 'published' }"
        @click="activeTab = 'published'"
      >Publiés <span>{{ publishedBookings.length }}</span></button>
    </div>
    <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
    <p v-if="busy && !pendingBookings.length && !publishedBookings.length" class="loading-state" role="status">
      <span class="spinner"></span> Chargement de vos avis…
    </p>
    <template v-else-if="activeTab === 'pending'">
      <p v-if="!pendingBookings.length && !errorMessage" class="workspace-empty">
        Aucune réservation terminée n’attend votre avis.
      </p>
      <article v-for="booking in pendingBookings" :key="`pending-${booking.id}`" class="workspace-card">
        <div class="workspace-card-head">
          <div>
            <strong>{{ booking.court?.name }}</strong>
            <small>{{ booking.court?.club?.name }} · {{ formatDate(booking.date) }}</small>
          </div>
          <span class="status-pill">À noter</span>
        </div>
        <div class="workspace-actions">
          <button class="secondary-action" :disabled="busy" @click="openReview(booking)">Laisser un avis</button>
        </div>
      </article>
    </template>
    <template v-else>
      <p v-if="!publishedBookings.length && !errorMessage" class="workspace-empty">
        Vous n’avez pas encore publié d’avis.
      </p>
      <article v-for="booking in publishedBookings" :key="booking.review.id" class="workspace-card">
        <div class="workspace-card-head">
          <div>
            <strong>{{ booking.court?.name }}</strong>
            <small>{{ booking.court?.club?.name }} · {{ formatDate(booking.date) }}</small>
          </div>
          <span class="rating" :aria-label="`Note ${booking.review.rating} sur 5`">
            {{ '★'.repeat(booking.review.rating) }}{{ '☆'.repeat(5 - booking.review.rating) }}
          </span>
        </div>
        <p class="review-comment">{{ booking.review.comment || 'Aucun commentaire.' }}</p>
        <small class="player-review-date">Publié le {{ formatDate(booking.review.created_at) }}</small>
        <div v-if="booking.review.owner_reply" class="player-review-reply">
          <strong>Réponse du club</strong>
          <p>{{ booking.review.owner_reply }}</p>
          <small v-if="booking.review.owner_replied_at">Le {{ formatDateTime(booking.review.owner_replied_at) }}</small>
        </div>
        <div class="workspace-actions">
          <button class="secondary-action" :disabled="busy" @click="openReview(booking)">Modifier</button>
          <button class="danger-action" :disabled="busy" @click="removeReview(booking.review.id)">Supprimer</button>
        </div>
      </article>
    </template>

    <form v-if="reviewBookingId" class="inline-form" @submit.prevent="saveReview">
      <h4>{{ editingReviewId ? 'Modifier votre avis' : 'Votre avis' }}</h4>
      <label>Votre note
        <select v-model.number="reviewForm.rating" required>
          <option v-for="rating in [5, 4, 3, 2, 1]" :key="rating" :value="rating">
            {{ '★'.repeat(rating) }} · {{ rating }}/5
          </option>
        </select>
      </label>
      <label>Commentaire
        <textarea
          v-model="reviewForm.comment"
          maxlength="2000"
          rows="3"
          placeholder="Partagez votre expérience (facultatif)"
        />
        <small>{{ reviewForm.comment.length }}/2000</small>
      </label>
      <button class="confirm-booking" :disabled="busy">
        {{ editingReviewId ? 'Enregistrer mon avis' : 'Publier mon avis' }} →
      </button>
      <button type="button" class="text-button" :disabled="busy" @click="closeEditor">Annuler</button>
    </form>
  </section>
</template>
