<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { getBookings, getPlayerInvitations } from '../api'
import AppTopbar from '../AppTopbar.vue'
import NotificationBell from '../NotificationBell.vue'
import { useNotifications } from '../useNotifications'
import PlayerBookings from './PlayerBookings.vue'
import PlayerFavorites from './PlayerFavorites.vue'
import PlayerInvitations from './PlayerInvitations.vue'
import PlayerMatchInvite from './PlayerMatchInvite.vue'
import PlayerMatches from './PlayerMatches.vue'
import PlayerProfile from './PlayerProfile.vue'
import PlayerReviews from './PlayerReviews.vue'
import PlayerTerrains from './PlayerTerrains.vue'
import { playerPathForNotification } from './notificationNavigation'
import {
  playerBadgeCount,
  playerInviteCodeFromPath,
  playerPageFromPath,
  playerPages,
  playerPathForPage,
} from './playerNavigation'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
  clubs: { type: Array, default: () => [] },
})
const emit = defineEmits(['update-user', 'logout', 'notify'])
const activePage = ref(playerPageFromPath(window.location.pathname))
const reviewsToWriteCount = ref(0)
const pendingInvitationsCount = ref(0)
const refreshVersion = ref(0)
const notice = ref('')
const error = ref('')
const legacyPageLabels = { favorites: 'Favoris', reviews: 'Avis' }
const navigationLinks = computed(() => playerPages.map((page) => ({
  ...page,
  path: page.key === 'courts' ? '/terrains' : page.path,
  badge: playerBadgeCount(page.key, reviewsToWriteCount.value, pendingInvitationsCount.value),
})))
const activePageTitle = computed(() => activePage.value === 'invite'
  ? 'Invitation à un match'
  : playerPages.find((page) => page.key === activePage.value)?.label
    || legacyPageLabels[activePage.value]
    || 'Terrains')
const inviteCode = ref(playerInviteCodeFromPath(window.location.pathname))
const todayLabel = new Intl.DateTimeFormat('fr-TN', {
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
}).format(new Date())

function navigateTo(key, { replace = false } = {}) {
  const page = playerPages.find((item) => item.key === key || item.label === key)
    || (legacyPageLabels[key] ? { key, path: playerPathForPage(key) } : null)
  const destination = page || playerPages[0]
  activePage.value = destination.key
  inviteCode.value = null
  if (window.location.pathname !== destination.path) {
    window.history[replace ? 'replaceState' : 'pushState']({}, '', destination.path)
  }
}

function handleTopbarNavigate(key) {
  if (key === 'courts') {
    window.location.assign('/terrains')
    return
  }
  navigateTo(key)
}

function openNotification(notification) {
  const destination = playerPathForNotification(notification)
  if (destination) {
    const url = new URL(destination, window.location.origin)
    activePage.value = playerPageFromPath(url.pathname)
    inviteCode.value = playerInviteCodeFromPath(url.pathname)
    window.history.pushState({}, '', `${url.pathname}${url.search}`)
    refreshVersion.value += 1
  }
  markRead([notification.id])
}

function handlePopState() {
  const path = window.location.pathname
  activePage.value = playerPageFromPath(path)
  inviteCode.value = playerInviteCodeFromPath(path)
  if (activePage.value !== 'invite' && path !== playerPathForPage(activePage.value)) {
    navigateTo(activePage.value, { replace: true })
  }
  refreshVersion.value += 1
}

async function loadReviewsToWriteCount() {
  try {
    const result = await getBookings({ reviewable: 1, page: 1, per_page: 1 })
    reviewsToWriteCount.value = result.total
  } catch (requestError) {
    if (requestError.status !== 401) error.value = requestError.message
  }
}

async function loadPendingInvitationsCount() {
  try {
    let page = 1
    let lastPage = 1
    let count = 0
    do {
      const result = await getPlayerInvitations(page)
      count += (result.data || []).filter((invitation) => invitation.status === 'pending').length
      lastPage = Math.max(1, Number(result.last_page) || 1)
      page += 1
    } while (page <= lastPage)
    pendingInvitationsCount.value = count
  } catch (requestError) {
    if (requestError.status !== 401) error.value = requestError.message
  }
}

function updateReviewsToWriteCount(count) {
  reviewsToWriteCount.value = count
}

function refreshActiveView() {
  refreshVersion.value += 1
  loadReviewsToWriteCount()
  loadPendingInvitationsCount()
}

function handleNotice(message, isError = false) {
  if (isError) error.value = message
  else {
    notice.value = message
    emit('notify', message)
    if (activePage.value === 'invitations') loadPendingInvitationsCount()
  }
}

const {
  notifications,
  unreadCount,
  error: notificationError,
  markRead,
  page: notificationPage,
  lastPage: notificationLastPage,
  changePage: changeNotificationPage,
} = useNotifications(refreshActiveView, refreshActiveView)

onMounted(() => {
  if (activePage.value !== 'invite' && window.location.pathname !== playerPathForPage(activePage.value)) {
    navigateTo(activePage.value, { replace: true })
  }
  window.addEventListener('popstate', handlePopState)
  loadReviewsToWriteCount()
  loadPendingInvitationsCount()
})

onBeforeUnmount(() => window.removeEventListener('popstate', handlePopState))
</script>

<template>
  <div class="player-app">
    <AppTopbar
      :links="navigationLinks"
      :active-key="activePage"
      brand-label="ESPACE JOUEUR"
      brand-href="/terrains"
      nav-label="Navigation joueur"
      mobile-nav="bottom"
      @navigate="handleTopbarNavigate"
    >
      <template #account>
        <span class="app-topbar-avatar" aria-hidden="true">{{ user.name.charAt(0).toUpperCase() }}</span>
        <span class="app-topbar-account-details"><strong>{{ user.name }}</strong><small>Joueur</small></span>
        <a class="app-topbar-action" href="/terrains">Trouver un terrain</a>
        <button class="app-topbar-action" type="button" @click="emit('logout')">Quitter</button>
      </template>
    </AppTopbar>

    <main class="player-app-main">
      <header class="player-app-header">
        <div class="page-heading">
          <p>{{ todayLabel }}</p>
          <h1>{{ activePageTitle }}</h1>
        </div>
        <div class="player-header-actions">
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
        </div>
      </header>

      <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
      <p v-if="notice" class="notice notice-success" role="status">{{ notice }} <button class="text-button" @click="notice = ''">Fermer</button></p>

      <PlayerTerrains
        v-if="activePage === 'courts'"
        :key="`${activePage}-${refreshVersion}`"
        :user="user"
        :cities="cities"
        :sports="sports"
        :clubs="clubs"
        @notify="handleNotice"
        @navigate="navigateTo"
      />
      <PlayerBookings
        v-else-if="activePage === 'bookings'"
        :key="`${activePage}-${refreshVersion}`"
        @notify="handleNotice"
        @updated="loadReviewsToWriteCount"
      />
      <PlayerMatches
        v-else-if="activePage === 'matches'"
        :key="`${activePage}-${refreshVersion}`"
        :user="user"
        :cities="cities"
        :sports="sports"
        @notify="handleNotice"
        @updated="loadReviewsToWriteCount"
      />
      <PlayerInvitations
        v-else-if="activePage === 'invitations'"
        :key="`${activePage}-${refreshVersion}`"
        @notify="handleNotice"
      />
      <PlayerFavorites v-else-if="activePage === 'favorites'" :key="`${activePage}-${refreshVersion}`" />
      <PlayerReviews
        v-else-if="activePage === 'reviews'"
        :key="`${activePage}-${refreshVersion}`"
        @notify="handleNotice"
        @updated="loadReviewsToWriteCount"
      />
      <PlayerMatchInvite
        v-else-if="activePage === 'invite'"
        :key="`${activePage}-${inviteCode}-${refreshVersion}`"
        :code="inviteCode"
        @notify="handleNotice"
      />
      <PlayerProfile
        v-else
        :key="`${activePage}-${refreshVersion}`"
        :user="user"
        :cities="cities"
        :sports="sports"
        @update-user="emit('update-user', $event)"
        @notify="handleNotice"
        @navigate="navigateTo"
      />
    </main>
  </div>
</template>
