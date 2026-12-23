<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { getOwnerClubs, getOwnerDashboard } from '../api'
import AppTopbar from '../AppTopbar.vue'
import NotificationBell from '../NotificationBell.vue'
import { useNotifications } from '../useNotifications'
import OwnerBookings from './OwnerBookings.vue'
import OwnerClubsCourts from './OwnerClubsCourts.vue'
import OwnerDashboard from './OwnerDashboard.vue'
import OwnerOnboarding from './OwnerOnboarding.vue'
import OwnerPlanning from './OwnerPlanning.vue'
import OwnerProfile from './OwnerProfile.vue'
import OwnerReviews from './OwnerReviews.vue'
import {
  ownerBadgeCount,
  ownerPageFromPath,
  ownerPathForNotification,
  ownerPages,
  ownerPathForPage,
} from './ownerNavigation'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
})
const emit = defineEmits(['update-user', 'logout', 'notify'])
const activePage = ref(ownerPageFromPath(window.location.pathname))
const clubs = ref([])
const unansweredCount = ref(0)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const refreshVersion = ref(0)
const dashboardPeriod = ref(7)
const walkInRequest = ref(0)
const onboardingRequired = computed(() => !props.user.onboarding_completed_at)
const activePageTitle = computed(() => ownerPages.find((page) => page.key === activePage.value)?.label || 'Tableau de bord')
const navigationLinks = computed(() => ownerPages.map((page) => ({
  ...page,
  badge: ownerBadgeCount(page.key, unansweredCount.value),
})))
const todayLabel = new Intl.DateTimeFormat('fr-TN', {
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
}).format(new Date())

function navigateTo(key, { replace = false } = {}) {
  const page = ownerPages.find((item) => item.key === key || item.label === key)
  if (!page) return
  activePage.value = page.key
  const path = page.path
  if (window.location.pathname !== path) {
    window.history[replace ? 'replaceState' : 'pushState']({}, '', path)
  }
}

function handlePopState() {
  activePage.value = ownerPageFromPath(window.location.pathname)
  refreshVersion.value += 1
}

function openNotification(notification) {
  const destination = ownerPathForNotification(notification)
  if (destination) {
    const url = new URL(destination, window.location.origin)
    activePage.value = ownerPageFromPath(url.pathname)
    window.history.pushState({}, '', `${url.pathname}${url.search}`)
    refreshVersion.value += 1
  }
  markRead([notification.id])
}

async function loadClubs() {
  busy.value = true
  error.value = ''
  try {
    const result = await getOwnerClubs()
    clubs.value = result.data
  } catch (requestError) {
    error.value = requestError.message
  } finally {
    busy.value = false
  }
}

async function loadBadges() {
  try {
    const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)
    const dashboard = await getOwnerDashboard({ from: today, to: today })
    unansweredCount.value = dashboard.unanswered_reviews_count
  } catch (requestError) {
    if (requestError.status !== 401) error.value = requestError.message
  }
}

function refreshActiveView() {
  refreshVersion.value += 1
  loadBadges()
}

function handleNotice(message, isError = false) {
  if (isError) error.value = message
  else {
    notice.value = message
    emit('notify', message)
  }
}

function onboardingCompleted(user) {
  emit('update-user', user)
  navigateTo('dashboard', { replace: true })
  loadClubs()
  handleNotice('Votre club est publié et visible par les joueurs.')
}

function createWalkIn() {
  navigateTo('planning')
  walkInRequest.value += 1
}

const {
  notifications,
  unreadCount,
  error: notificationError,
  markRead,
  page: notificationPage,
  lastPage: notificationLastPage,
  changePage: changeNotificationPage,
} = useNotifications(() => {
  refreshActiveView()
})

watch(onboardingRequired, (required) => {
  if (!required) {
    navigateTo('dashboard', { replace: true })
    loadClubs()
  }
})

onMounted(() => {
  if (window.location.pathname !== ownerPathForPage(activePage.value)) {
    navigateTo(activePage.value, { replace: true })
  }
  window.addEventListener('popstate', handlePopState)
  if (!onboardingRequired.value) {
    loadClubs()
    loadBadges()
  }
})

onBeforeUnmount(() => window.removeEventListener('popstate', handlePopState))
</script>

<template>
  <OwnerOnboarding
    v-if="onboardingRequired"
    class="owner-app-onboarding"
    :user="user"
    :cities="cities"
    :sports="sports"
    @completed="onboardingCompleted"
  />
  <div v-else class="owner-app">
    <AppTopbar
      :links="navigationLinks"
      :active-key="activePage"
      brand-label="ESPACE CLUB"
      brand-href="/owner"
      brand-key="dashboard"
      nav-label="Navigation propriétaire"
      @navigate="navigateTo"
    >
      <template #account>
        <span class="app-topbar-avatar" aria-hidden="true">{{ user.name.charAt(0).toUpperCase() }}</span>
        <span class="app-topbar-account-details"><strong>{{ user.name }}</strong><small>Propriétaire</small></span>
        <button class="app-topbar-action" type="button" @click="emit('logout')">Quitter</button>
      </template>
    </AppTopbar>

    <main class="owner-app-main">
      <header class="owner-app-header">
        <div class="page-heading">
          <p>{{ todayLabel }}</p>
          <h1>{{ activePageTitle }}</h1>
        </div>
        <div class="owner-header-actions">
          <div v-if="activePage === 'dashboard'" class="owner-period-picker" role="group" aria-label="Période du tableau de bord">
            <button v-for="period in [1, 7, 30]" :key="period" type="button" :aria-pressed="dashboardPeriod === period" @click="dashboardPeriod = period">
              {{ period === 1 ? 'Aujourd’hui' : `${period} jours` }}
            </button>
          </div>
          <NotificationBell
            :close-on-open="true"
            :notifications="notifications"
            :unread-count="unreadCount"
            :error="notificationError"
            :page="notificationPage"
            :last-page="notificationLastPage"
            @read="markRead([$event])"
            @read-all="markRead()"
            @page="changeNotificationPage"
            @open="openNotification"
          />
          <button class="owner-walkin-button" type="button" @click="createWalkIn">+ Réservation sur place</button>
        </div>
      </header>

      <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
      <p v-if="notice" class="notice notice-success" role="status">{{ notice }} <button class="text-button" @click="notice = ''">Fermer</button></p>
      <p v-if="busy && !clubs.length" class="loading-state" role="status">Chargement de votre espace…</p>

      <OwnerDashboard
        v-else-if="activePage === 'dashboard'"
        :key="`dashboard-${refreshVersion}`"
        :clubs="clubs"
        :period="dashboardPeriod"
        @update-period="dashboardPeriod = $event"
        @navigate="navigateTo"
        @updated="refreshActiveView"
      />
      <OwnerPlanning
        v-else-if="activePage === 'planning'"
        :key="`planning-${refreshVersion}`"
        :walk-in-request="walkInRequest"
      />
      <OwnerBookings
        v-else-if="activePage === 'bookings'"
        :key="`bookings-${refreshVersion}`"
        :clubs="clubs"
        @updated="refreshActiveView"
        @notify="handleNotice"
      />
      <OwnerClubsCourts
        v-else-if="activePage === 'clubs'"
        :key="`clubs-${refreshVersion}`"
        :clubs="clubs"
        :cities="cities"
        :sports="sports"
        @refresh-clubs="loadClubs"
        @notify="handleNotice"
      />
      <OwnerReviews
        v-else-if="activePage === 'reviews'"
        :key="`reviews-${refreshVersion}`"
        :clubs="clubs"
      />
      <OwnerProfile
        v-else
        :user="user"
        @update-user="emit('update-user', $event)"
        @notify="handleNotice"
      />
    </main>
  </div>
</template>
