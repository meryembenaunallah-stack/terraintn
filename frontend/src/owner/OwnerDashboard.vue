<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import {
  getOwnerDashboard,
  getOwnerPlanning,
} from '../api'

const props = defineProps({
  clubs: { type: Array, default: () => [] },
  period: { type: Number, default: 7 },
})
const emit = defineEmits(['navigate', 'update-period', 'updated'])

function localDate(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}

const range = computed(() => props.period)
const dashboard = ref(null)
const previousDashboard = ref(null)
const planning = ref([])
const loading = ref(false)
const error = ref('')
const chartWidth = 640
const chartHeight = 180
let refreshInterval = null
const kpis = computed(() => [
  { key: 'revenue', label: 'Chiffre d’affaires simulé', value: Number(dashboard.value?.revenue || 0), format: (value) => `${value.toFixed(3)} TND` },
  { key: 'bookings_count', label: 'Réservations', value: Number(dashboard.value?.bookings_count || 0), format: (value) => String(value) },
  { key: 'occupancy_rate', label: 'Occupation', value: Number(dashboard.value?.occupancy_rate || 0), format: (value) => `${value} %` },
])
const ratingClubs = computed(() => dashboard.value?.ratings?.clubs || [])
const reviewCount = computed(() => ratingClubs.value.reduce((total, club) => total + Number(club.count || 0), 0))
const averageRating = computed(() => {
  if (!reviewCount.value) return '—'
  const weightedTotal = ratingClubs.value.reduce(
    (total, club) => total + Number(club.average || 0) * Number(club.count || 0),
    0,
  )
  return (weightedTotal / reviewCount.value).toFixed(1)
})
const occupancyByCourt = computed(() => planning.value.map((court) => {
  const slots = court.slots.filter((slot) => slot.state !== 'past')
  const occupied = slots.filter((slot) => ['booked', 'match_open', 'match_closed', 'blocked'].includes(slot.state)).length
  return {
    id: court.id,
    name: court.name,
    rate: slots.length ? Math.round(occupied / slots.length * 100) : 0,
  }
}))
const chartPoints = computed(() => {
  const series = dashboard.value?.daily_series || []
  if (!series.length) return []
  const max = Math.max(1, ...series.map((item) => Number(item.revenue)))
  const barWidth = Math.max(4, Math.min(34, (chartWidth - 36) / series.length * 0.62))
  return series.map((item, index) => ({
    ...item,
    x: 18 + index * (chartWidth - 36) / series.length + ((chartWidth - 36) / series.length - barWidth) / 2,
    y: chartHeight - 22 - Number(item.revenue) / max * (chartHeight - 48),
    width: barWidth,
    height: Number(item.revenue) / max * (chartHeight - 48),
  }))
})
const maxProfileCompletion = computed(() => Math.max(0, ...props.clubs.map((club) => club.profile_completion || 0)))
const hasVisibleAlerts = computed(() => (
  Number(dashboard.value?.unanswered_reviews_count || 0) > 0
  || Number(dashboard.value?.matches_to_fill_count || 0) > 0
  || maxProfileCompletion.value < 100
))

async function load() {
  loading.value = true
  error.value = ''
  try {
    const periodLength = Math.max(1, Number(props.period) || 1)
    const todayDate = new Date(`${localDate()}T12:00:00`)
    const toDate = new Date(todayDate)
    toDate.setDate(toDate.getDate() + periodLength - 1)
    const to = localDate(toDate)
    const from = localDate(todayDate)
    const previousToDate = new Date(todayDate)
    previousToDate.setDate(previousToDate.getDate() - 1)
    const previousFromDate = new Date(previousToDate)
    previousFromDate.setDate(previousFromDate.getDate() - periodLength + 1)
    const formatDate = (date) => localDate(date)
    const [current, previous, todayPlanning] = await Promise.all([
      getOwnerDashboard({ from, to }),
      getOwnerDashboard({
        from: formatDate(previousFromDate),
        to: formatDate(previousToDate),
      }),
      getOwnerPlanning({ date: localDate() }),
    ])
    dashboard.value = current
    previousDashboard.value = previous
    planning.value = todayPlanning.courts
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    loading.value = false
  }
}

function comparison(item) {
  const previous = Number(previousDashboard.value?.[item.key] || 0)
  if (!previous) return item.value ? 'Nouveau' : '—'
  const delta = Math.round((item.value - previous) / Math.abs(previous) * 100)
  return `${delta > 0 ? '+' : ''}${delta} %`
}

onMounted(() => {
  load()
  refreshInterval = window.setInterval(load, 30000)
  window.addEventListener('focus', load)
})

onBeforeUnmount(() => {
  if (refreshInterval) window.clearInterval(refreshInterval)
  window.removeEventListener('focus', load)
})

watch(() => props.period, load)
</script>

<template>
  <section class="workspace-section">
    <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
    <p v-else-if="loading && !dashboard" class="loading-state" role="status">Chargement du tableau de bord…</p>
    <template v-else-if="dashboard">
      <section v-if="hasVisibleAlerts" class="owner-alerts" aria-label="Alertes du propriétaire">
        <button
          v-if="dashboard.unanswered_reviews_count"
          class="owner-alert"
          type="button"
          @click="emit('navigate', 'Avis')"
        >{{ dashboard.unanswered_reviews_count }} avis sans réponse <span>Répondre →</span></button>
        <button
          v-if="dashboard.matches_to_fill_count"
          class="owner-alert"
          type="button"
          @click="emit('navigate', 'Réservations')"
        >{{ dashboard.matches_to_fill_count }} match(s) à remplir dans moins de 24 h <span>Voir →</span></button>
        <button
          v-if="maxProfileCompletion < 100"
          class="owner-alert"
          type="button"
          @click="emit('navigate', 'Clubs et terrains')"
        >Profil du club complété à {{ maxProfileCompletion }} % <span>Compléter →</span></button>
      </section>

      <div class="owner-kpi-grid owner-dashboard-kpis" aria-label="Indicateurs de la période">
        <article v-for="item in kpis" :key="item.key" class="owner-kpi">
          <span>{{ item.label }}</span><strong>{{ item.format(item.value) }}</strong>
          <small class="owner-kpi-variation">Période précédente : {{ comparison(item) }}</small>
        </article>
        <button class="owner-kpi owner-kpi-review" type="button" @click="emit('navigate', 'Avis')">
          <span>Note moyenne</span><strong>{{ averageRating }}<small v-if="reviewCount"> / 5</small></strong>
          <small class="owner-kpi-variation">{{ reviewCount }} avis · Voir les avis →</small>
        </button>
      </div>

      <div class="owner-data-grid">
        <section class="owner-panel">
          <div class="owner-panel-heading">
            <h4>Agenda du jour</h4>
            <a class="text-button" href="/owner/planning" @click.prevent="emit('navigate', 'Planning')">Voir le planning →</a>
          </div>
          <p v-if="!dashboard.today_agenda.length" class="workspace-empty">Aucune réservation prévue aujourd’hui.</p>
          <article v-for="booking in dashboard.today_agenda" :key="booking.id" class="owner-agenda-item owner-dashboard-agenda-item">
            <strong>{{ booking.start_time }}</strong>
            <div>
              <span>{{ booking.court?.name }}</span>
              <small>{{ booking.customer_name || booking.user?.name || 'Client' }} · {{ booking.source === 'walk_in' ? 'Sur place' : 'En ligne' }}</small>
            </div>
            <span
              class="status-pill"
              :class="{
                'status-unpaid': booking.payment_status !== 'paid' && booking.payment_status !== 'no_show',
                'status-no-show': booking.payment_status === 'no_show',
              }"
            >{{ booking.payment_status === 'paid' ? 'Payée' : booking.payment_status === 'no_show' ? 'No-show' : 'À payer' }}</span>
          </article>
        </section>
        <div class="owner-dashboard-panels">
          <section class="owner-panel owner-chart-panel">
            <h4>Chiffre d’affaires quotidien</h4>
            <p v-if="!chartPoints.length" class="workspace-empty">Aucune donnée sur cette période.</p>
            <div v-else class="owner-chart-wrap">
              <svg class="owner-chart" viewBox="0 0 640 180" role="img" :aria-label="`Graphique du chiffre d’affaires sur ${range} jours`">
                <line x1="18" y1="158" x2="622" y2="158" class="owner-chart-axis" />
                <g v-for="(point, index) in chartPoints" :key="point.date">
                  <rect :x="point.x" :y="point.y" :width="point.width" :height="point.height" rx="3" class="owner-chart-bar">
                    <title>{{ point.date }} · {{ Number(point.revenue).toFixed(3) }} TND</title>
                  </rect>
                  <text v-if="index === 0 || index === chartPoints.length - 1 || (range === 7 && index % 2 === 0)" :x="point.x + point.width / 2" y="176" text-anchor="middle" class="owner-chart-label">{{ point.date.slice(5) }}</text>
                </g>
              </svg>
            </div>
            <div v-if="chartPoints.length" class="owner-chart-legend">
              <span>Recettes journalières</span><strong>{{ Number(dashboard.revenue).toFixed(3) }} TND sur la période</strong>
            </div>
          </section>
          <section class="owner-panel">
            <h4>Occupation par terrain</h4>
            <p v-if="!occupancyByCourt.length" class="workspace-empty">Aucun terrain disponible.</p>
            <div v-for="court in occupancyByCourt" :key="court.id" class="owner-court-occupancy">
              <span>{{ court.name }}</span><div role="progressbar" :aria-valuenow="court.rate" aria-valuemin="0" aria-valuemax="100"><i :style="{ width: `${court.rate}%` }"></i></div><strong>{{ court.rate }} %</strong>
            </div>
          </section>
        </div>
      </div>
    </template>
  </section>
</template>
