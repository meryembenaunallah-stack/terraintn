<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import {
  addFavorite,
  bookCourt,
  getBookings,
  getCourt,
  getCourts,
  getFavorites,
  getHome,
  getReferenceData,
  initializeSession,
  inviteToMatch,
  createReview,
  removeFavorite,
  signIn,
  signOut,
  signUp,
} from './api'
import AppTopbar from './AppTopbar.vue'
import Workspace from './Workspace.vue'
import OwnerApp from './owner/OwnerApp.vue'
import { ownerPages, ownerPathForPage, shouldRenderOwnerApp } from './owner/ownerNavigation'
import { calculateMatchShares } from './player/bookingShares'
import { playerInviteCodeFromPath, playerPages, playerPathForPage, shouldRenderPlayerApp } from './player/playerNavigation'

const initialCourtFilters = new URLSearchParams(window.location.search)
const initialFilterId = (key) => {
  const value = initialCourtFilters.get(key)
  return value && /^\d+$/.test(value) ? Number(value) : ''
}
const filters = reactive({
  q: '',
  city: '',
  sport: initialFilterId('sport'),
  club: initialFilterId('club'),
  surface: '',
  min_price: 20,
  max_price: 180,
  indoor: false,
  promo: false,
  available: false,
  date: '',
  sort: 'popular',
  direction: 'desc',
})
const courts = ref([])
const popularClubs = ref([])
const newClubs = ref([])
const cities = ref([])
const sports = ref([])
const clubs = ref([])
const user = ref(null)
const sessionReady = ref(false)
const currentPath = ref(window.location.pathname)
const bookings = ref([])
const favorites = ref([])
const selectedCourt = ref(null)
function formatLocalDate(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}
const selectedDate = ref(formatLocalDate())
const today = formatLocalDate()
const lastBookableDate = formatLocalDate(new Date(Date.now() + 6 * 86400000))
const selectedSlot = ref(null)
const reviewableCourtBooking = ref(null)
const courtReviewLoading = ref(false)
const courtReviewBusy = ref(false)
const courtReviewOpen = ref(false)
const courtReviewError = ref('')
const courtReviewSuccess = ref('')
const courtReviewForm = reactive({ rating: 5, comment: '' })
const teamMode = ref('open')
const bookingTeam = reactive({ players_present: 1, players_needed: 3, level: 'beginner', min_players: 4 })
const bookingInviteEmails = ref([''])
const createdBooking = ref(null)
const maxInvitees = computed(() => Math.max(1, Number(bookingTeam.players_needed) || 1))
const minPlayersCustomized = ref(false)
const bookingErrors = ref({})
const authOpen = ref(false)
const authMode = ref('login')
const authReturnPath = ref('')
const authForBooking = ref(false)
const bookingOpen = ref(false)
const busy = ref(false)
const loading = ref(true)
const errorMessage = ref('')
const initializationError = ref('')
const successMessage = ref('')
const authError = ref('')
const bookingError = ref('')
const authForm = reactive({ name: '', email: '', phone: '', role: 'player', password: '', password_confirmation: '' })
const heroSlides = [
  { image: '/images/hero/hero-1.jpg?v=20261209', label: 'Le padel, près de chez vous' },
  { image: '/images/hero/hero-2.jpg?v=20261209', label: 'Le sport se vit ensemble' },
  { image: '/images/hero/hero-3.jpg?v=20261209', label: 'Des terrains pour tous les matchs' },
  { image: '/images/hero/hero-4.jpg?v=20261209', label: 'Trouvez votre prochain terrain' },
]
const heroSlideIndex = ref(0)
const landingNavigationLinks = computed(() => [
  ...(user.value?.role === 'owner'
    ? ownerPages.map((page) => ({ label: page.label, path: page.path, key: `owner:${page.key}` }))
    : user.value?.role === 'player'
      ? playerPages
        .filter((page) => page.key !== 'courts')
        .map((page) => ({ label: page.label, path: page.path, key: `player:${page.key}` }))
      : user.value
        ? [{ label: 'Tableau de bord', href: '#workspace', key: 'workspace', badge: bookings.value.length }]
        : []),
])

const greeting = computed(() => user.value ? `Bonjour, ${user.value.name.split(' ')[0]}` : 'Le sport, plus simple.')
const totalCourts = ref(0)
const currentPage = ref(1)
const lastPage = ref(1)
const hasActiveFilters = computed(() => Boolean(
  filters.q || filters.city || filters.sport || filters.club || filters.surface
  || filters.indoor || filters.promo || filters.available || filters.date
  || filters.min_price > 20 || filters.max_price < 180
  || filters.sort !== 'popular' || filters.direction !== 'desc',
))
const filteredSurfaces = computed(() => {
  const sport = sports.value.find((item) => String(item.id) === String(filters.sport))?.name
  if (sport === 'Tennis') return ['terre battue', 'résine']
  if (sport === 'Padel') return ['gazon synthétique', 'moquette']
  if (sport === 'Football à 5' || sport === 'Football à 7') return ['gazon synthétique', 'gazon naturel']
  return ['gazon synthétique', 'gazon naturel', 'moquette', 'terre battue', 'résine']
})
const formattedDate = computed(() => new Intl.DateTimeFormat('fr-TN', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${selectedDate.value}T12:00:00`)))
const selectedMaxPlayers = computed(() => selectedCourt.value?.court?.sport?.max_players || selectedCourt.value?.sport?.max_players || 4)
const selectedClubAllowsOpenMatches = computed(() => {
  const allowed = (selectedCourt.value?.court || selectedCourt.value)?.club?.allow_open_matches
  return allowed === undefined ? true : Boolean(allowed)
})
const matchShares = computed(() => calculateMatchShares(
  selectedSlot.value?.price || 0,
  bookingTeam.players_present,
  bookingTeam.players_needed,
))
const selectedPaymentMode = computed(() => selectedCourt.value?.court?.payment_mode || selectedCourt.value?.payment_mode || 'online')
const selectedCourtRating = computed(() => (selectedCourt.value?.court || selectedCourt.value)?.rating ?? null)
const selectedClubRating = computed(() => (selectedCourt.value?.court || selectedCourt.value)?.club?.rating_average ?? null)
const fieldError = (key) => authErrors.value?.[key]?.[0] || ''
const authErrors = ref({})
const isOwnerApp = computed(() => sessionReady.value && shouldRenderOwnerApp(user.value))
const isPlayerApp = computed(() => sessionReady.value && shouldRenderPlayerApp(user.value, currentPath.value))

async function loadHomeHighlights() {
  try {
    const home = await getHome()
    popularClubs.value = home.popular_clubs || []
    newClubs.value = home.new_clubs || []
  } catch {
    // Sections facultatives : la page d’accueil reste utilisable sans elles.
  }
}

onMounted(loadHomeHighlights)

let searchTimer
let latestSearch = 0
let heroTimer = null
let heroHovered = false
let homeRevealObserver = null

function changeHeroSlide(direction) {
  heroSlideIndex.value = (heroSlideIndex.value + direction + heroSlides.length) % heroSlides.length
  startHeroAutoplay()
}

function selectHeroSlide(index) {
  heroSlideIndex.value = index
  startHeroAutoplay()
}

function stopHeroAutoplay() {
  if (heroTimer !== null) {
    window.clearInterval(heroTimer)
    heroTimer = null
  }
}

function startHeroAutoplay() {
  stopHeroAutoplay()
  if (!sessionReady.value || user.value || heroHovered) return
  heroTimer = window.setInterval(() => {
    heroSlideIndex.value = (heroSlideIndex.value + 1) % heroSlides.length
  }, 5000)
}

function pauseHeroAutoplay() {
  heroHovered = true
  stopHeroAutoplay()
}

function resumeHeroAutoplay() {
  heroHovered = false
  startHeroAutoplay()
}

function initializeHomeReveal() {
  homeRevealObserver?.disconnect()
  homeRevealObserver = null
  document.querySelector('.landing-intro')?.classList.remove('landing-motion-enabled')
  if (
    !sessionReady.value
    || user.value
    || window.matchMedia('(prefers-reduced-motion: reduce)').matches
    || !('IntersectionObserver' in window)
  ) return

  const intro = document.querySelector('.landing-intro')
  const revealItems = intro?.querySelectorAll('[data-home-reveal]')
  if (!intro || !revealItems?.length) return

  intro.classList.add('landing-motion-enabled')
  homeRevealObserver = new IntersectionObserver((entries, observer) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible')
        observer.unobserve(entry.target)
      }
    })
  }, { threshold: 0.12 })
  revealItems.forEach((item) => homeRevealObserver.observe(item))
}

async function loadCourts() {
  const searchId = ++latestSearch
  loading.value = true
  errorMessage.value = ''
  try {
    const data = await getCourts({ ...filters, page: currentPage.value })
    if (searchId !== latestSearch) return
    courts.value = data.data
    totalCourts.value = data.total
    currentPage.value = data.current_page
    lastPage.value = data.last_page
  } catch (error) {
    if (searchId !== latestSearch) return
    errorMessage.value = error.message || 'Impossible de joindre le serveur. Vérifiez que l’API Laravel est démarrée.'
  } finally {
    if (searchId === latestSearch) loading.value = false
  }
}

function courtImage(court, index) {
  const sport = String(court.sport?.name || '').toLowerCase()
  const images = sport.includes('tennis')
    ? ['/images/courts/tennis-clay.jpg', '/images/courts/tennis-green.jpg']
    : sport.includes('football') || sport.includes('foot')
      ? ['/images/courts/football-aerial.jpg', '/images/courts/football-goal.jpg']
      : ['/images/courts/padel-empty.jpg', '/images/hero/hero-4.jpg?v=20261209']
  return images[index % images.length]
}

function navigatePath(path, replace = false) {
  if (window.location.pathname !== path) {
    window.history[replace ? 'replaceState' : 'pushState']({}, '', path)
  }
  currentPath.value = path
}

function closeAuth() {
  authOpen.value = false
  authForBooking.value = false
}

function syncCurrentPath() {
  currentPath.value = window.location.pathname
}

function showWorkspace() {
  if (!user.value) {
    authMode.value = 'login'
    authOpen.value = true
    return
  }
  navigatePath(user.value.role === 'owner' ? '/owner' : '/player')
}

function handleLandingNavigation(key) {
  if (key === 'workspace') showWorkspace()
  if (key.startsWith('owner:')) navigatePath(ownerPathForPage(key.slice('owner:'.length)))
  if (key.startsWith('player:')) navigatePath(playerPathForPage(key.slice('player:'.length)))
}

function scheduleSearch() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadCourts, 250)
}

function goToPage(page) {
  currentPage.value = Math.max(1, Math.min(lastPage.value, page))
}

function resetFilters() {
  Object.assign(filters, {
    q: '', city: '', sport: '', club: '', surface: '',
    min_price: 20, max_price: 180, indoor: false, promo: false,
    available: false, date: '', sort: 'popular', direction: 'desc',
  })
}

async function openCourt(court) {
  if (!user.value) {
    authForBooking.value = true
    authMode.value = 'login'
    authOpen.value = true
    return
  }
  authForBooking.value = false
  selectedCourt.value = court
  selectedDate.value = today
  selectedSlot.value = null
  bookingError.value = ''
  bookingErrors.value = {}
  teamMode.value = selectedClubAllowsOpenMatches.value ? 'open' : 'closed'
  bookingInviteEmails.value = ['']
  createdBooking.value = null
  reviewableCourtBooking.value = null
  courtReviewOpen.value = false
  courtReviewError.value = ''
  courtReviewSuccess.value = ''
  courtReviewForm.rating = 5
  courtReviewForm.comment = ''
  minPlayersCustomized.value = false
  const playersNeeded = Math.max(1, selectedMaxPlayers.value - 1)
  Object.assign(bookingTeam, {
    players_present: 1,
    players_needed: playersNeeded,
    level: 'beginner',
    min_players: Math.max(2, Math.ceil((playersNeeded + 1) * 0.8)),
  })
  bookingOpen.value = true
  await Promise.all([
    loadCourtDetails(),
    loadReviewableCourtBooking(court.court?.id || court.id),
  ])
}

async function loadReviewableCourtBooking(courtId) {
  if (user.value?.role !== 'player') return

  courtReviewLoading.value = true
  courtReviewError.value = ''
  try {
    let page = 1
    let lastPage = 1
    do {
      const response = await getBookings({ reviewable: 1, per_page: 50, page })
      const booking = response.data.find((item) => Number(item.court?.id) === Number(courtId))
      if (booking) {
        reviewableCourtBooking.value = booking
        return
      }
      lastPage = response.last_page || 1
      page += 1
    } while (page <= lastPage)
  } catch (error) {
    courtReviewError.value = error.message
  } finally {
    courtReviewLoading.value = false
  }
}

async function submitCourtReview() {
  if (!reviewableCourtBooking.value) return

  courtReviewBusy.value = true
  courtReviewError.value = ''
  try {
    const booking = reviewableCourtBooking.value
    const response = await createReview(booking.id, {
      rating: courtReviewForm.rating,
      comment: courtReviewForm.comment.trim(),
    })
    bookings.value = bookings.value.map((item) => (
      item.id === booking.id ? { ...item, review: response.review } : item
    ))
    reviewableCourtBooking.value = null
    courtReviewOpen.value = false
    courtReviewSuccess.value = 'Merci pour votre note et votre avis.'
    await Promise.all([loadCourtDetails(), loadCourts()])
  } catch (error) {
    courtReviewError.value = error.message
  } finally {
    courtReviewBusy.value = false
  }
}

async function loadCourtDetails() {
  if (!selectedCourt.value) return
  const courtId = selectedCourt.value.court?.id || selectedCourt.value.id
  const date = selectedDate.value
  try {
    const details = await getCourt(courtId, date)
    if (selectedDate.value === date && (selectedCourt.value.court?.id || selectedCourt.value.id) === courtId) {
      selectedCourt.value = details
    }
  } catch (error) {
    bookingError.value = error.message
  }
}

function isFavorite(courtId) {
  const court = courts.value.find((item) => item.id === courtId)
  return Boolean(court && favorites.value.some((favorite) => favorite.id === court.club.id))
}

async function toggleFavorite(court) {
  if (!user.value) {
    authOpen.value = true
    authMode.value = 'login'
    return
  }
  if (user.value.role !== 'player') {
    errorMessage.value = 'Les favoris sont réservés aux joueurs.'
    return
  }
  try {
    const response = isFavorite(court.id)
      ? await removeFavorite(court.club.id)
      : await addFavorite(court.club.id)
    favorites.value = response.favorites
  } catch (error) {
    errorMessage.value = error.message
  }
}

async function submitAuth() {
  busy.value = true
  authError.value = ''
  authErrors.value = {}
  try {
    const result = authMode.value === 'login'
      ? await signIn({ email: authForm.email, password: authForm.password })
      : await signUp({ ...authForm })
    user.value = result.user
    authOpen.value = false
    authForm.password = ''
    authForm.password_confirmation = ''
    const returnFromBooking = authForBooking.value
    authForBooking.value = false
    if (user.value.role === 'owner') {
      authReturnPath.value = ''
      navigatePath('/owner', true)
    } else if (user.value.role === 'player') {
      const returnPath = returnFromBooking ? '/terrains' : authReturnPath.value || '/terrains'
      authReturnPath.value = ''
      navigatePath(returnPath, true)
    }
  } catch (error) {
    authError.value = error.message
    authErrors.value = error.errors || {}
  } finally {
    busy.value = false
  }
}

async function loadUserBookings() {
  try {
    const response = await getBookings()
    bookings.value = response.data
  } catch (error) {
    if (error.status !== 401) errorMessage.value = error.message
  }
}

async function loadUserFavorites() {
  try {
    const response = await getFavorites()
    favorites.value = response.favorites
  } catch (error) {
    if (error.status !== 401) errorMessage.value = error.message
  }
}

async function removeFavoriteClub(clubId) {
  try {
    const response = await removeFavorite(clubId)
    favorites.value = response.favorites
  } catch (error) {
    errorMessage.value = error.message
  }
}

async function submitBooking() {
  if (!selectedCourt.value || !selectedSlot.value) return
  if (!user.value) {
    bookingOpen.value = false
    authForBooking.value = true
    authOpen.value = true
    authMode.value = 'login'
    return
  }
  if (user.value.role !== 'player') {
    bookingError.value = 'Seul un compte joueur peut réserver un terrain.'
    return
  }
  const emails = [...new Set(bookingInviteEmails.value
    .map((email) => email.trim().toLowerCase())
    .filter(Boolean))]
  if (teamMode.value === 'closed' && emails.length === 0) {
    bookingError.value = 'Ajoutez au moins un joueur à inviter pour ce match fermé.'
    return
  }
  if (emails.some((email) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email))) {
    bookingError.value = 'Saisissez une adresse e-mail valide pour chaque joueur invité.'
    return
  }
  if (emails.includes(String(user.value.email || '').trim().toLowerCase())) {
    bookingError.value = 'Vous ne pouvez pas vous inviter vous-même.'
    return
  }
  if (emails.length > maxInvitees.value) {
    bookingError.value = `Vous pouvez inviter au maximum ${maxInvitees.value} joueur(s) pour ce match.`
    return
  }

  busy.value = true
  bookingError.value = ''
  bookingErrors.value = {}
  try {
    if (!createdBooking.value) {
      createdBooking.value = await bookCourt({
        court_id: selectedCourt.value.court.id,
        date: selectedDate.value,
        start_time: selectedSlot.value.start_time,
        match_mode: teamMode.value,
        is_open: teamMode.value === 'open',
        ...bookingTeam,
      })
      bookings.value = [
        createdBooking.value.booking,
        ...bookings.value.filter((booking) => booking.id !== createdBooking.value.booking.id),
      ]
    }

    let invitationMessage = ''
    if (emails.length) {
      const invitationResult = await inviteToMatch(createdBooking.value.booking.id, emails)
      invitationMessage = ` ${invitationResult.message || 'Invitation(s) enregistrée(s).'}`;
    }
    successMessage.value = `${createdBooking.value.message}${invitationMessage}${createdBooking.value.payment_ref ? ` Référence : ${createdBooking.value.payment_ref}.` : ''}`
    bookingOpen.value = false
    selectedSlot.value = null
    bookingInviteEmails.value = ['']
    createdBooking.value = null
    await loadCourts()
  } catch (error) {
    bookingError.value = createdBooking.value
      ? `Réservation créée, mais les invitations n’ont pas pu être envoyées : ${error.message}`
      : error.message
    bookingErrors.value = error.errors || {}
    if (!createdBooking.value) await loadCourtDetails()
  } finally {
    busy.value = false
  }
}

async function logout() {
  try {
    await signOut()
    user.value = null
    bookings.value = []
    favorites.value = []
    navigatePath('/', true)
  } catch (error) {
    errorMessage.value = error.message
  }
}

watch([selectedDate], () => {
  if (createdBooking.value) return
  selectedSlot.value = null
  bookingError.value = ''
  loadCourtDetails()
})
watch(() => [bookingTeam.players_present, bookingTeam.players_needed], () => {
  if (!minPlayersCustomized.value) {
    bookingTeam.min_players = Math.max(2, Math.ceil(
      (Number(bookingTeam.players_present) + Number(bookingTeam.players_needed)) * 0.8,
    ))
  }
})
watch(selectedClubAllowsOpenMatches, (allowed) => {
  if (!allowed && teamMode.value === 'open') teamMode.value = 'closed'
})
watch(filters, () => {
  currentPage.value = 1
  scheduleSearch()
}, { deep: true })
watch(currentPage, scheduleSearch)
watch([sessionReady, user], async () => {
  stopHeroAutoplay()
  if (sessionReady.value && !user.value) startHeroAutoplay()
  await nextTick()
  initializeHomeReveal()
})

onMounted(async () => {
  window.addEventListener('popstate', syncCurrentPath)
  try {
    const [referenceData, activeUser] = await Promise.all([getReferenceData(), initializeSession()])
    cities.value = referenceData.cities
    sports.value = referenceData.sports
    clubs.value = referenceData.clubs
    user.value = activeUser
    sessionReady.value = true
    if (activeUser?.role === 'owner') {
      if (!window.location.pathname.startsWith('/owner')) navigatePath('/owner', true)
      return
    }
    if (activeUser?.role === 'player' && window.location.pathname !== '/terrains' && !window.location.pathname.startsWith('/player')) {
      navigatePath('/terrains', true)
    } else if (!activeUser && (window.location.pathname.startsWith('/owner') || window.location.pathname.startsWith('/player'))
      && !playerInviteCodeFromPath(window.location.pathname)) {
      navigatePath('/', true)
    }
    if (!activeUser && playerInviteCodeFromPath(window.location.pathname)) {
      authReturnPath.value = window.location.pathname
      authOpen.value = true
      authMode.value = 'login'
      return
    }
    if (activeUser?.role === 'player' && window.location.pathname.startsWith('/player')) return
    if (window.location.pathname.startsWith('/owner')) navigatePath('/', true)
  } catch {
    initializationError.value = 'Impossible de charger la session et les filtres. Lancez le backend Laravel puis actualisez la page.'
    sessionReady.value = true
  }
  await loadCourts()
  if (user.value?.role === 'player') await Promise.all([loadUserBookings(), loadUserFavorites()])
})

onBeforeUnmount(() => {
  window.removeEventListener('popstate', syncCurrentPath)
  stopHeroAutoplay()
  homeRevealObserver?.disconnect()
})
</script>

<template>
  <OwnerApp
    v-if="isOwnerApp"
    :user="user"
    :cities="cities"
    :sports="sports"
    @update-user="user = $event"
    @logout="logout"
    @notify="successMessage = $event"
  />
  <Workspace
    v-else-if="isPlayerApp"
    :user="user"
    :cities="cities"
    :sports="sports"
    :clubs="clubs"
    @update-user="user = $event"
    @logout="logout"
    @notify="successMessage = $event"
  />
  <div v-else-if="sessionReady" class="page-shell" :class="{ 'page-shell-landing': !user }">
    <AppTopbar
      :links="landingNavigationLinks"
      active-key="courts"
      :brand-href="currentPath === '/terrains' ? '/' : '#'"
      @navigate="handleLandingNavigation"
    >
      <template #account>
        <template v-if="user">
          <span class="app-topbar-greeting">{{ greeting }}</span>
          <button class="app-topbar-avatar" :aria-label="`Connecté en tant que ${user.name}`">{{ user.name.charAt(0).toUpperCase() }}</button>
          <button class="app-topbar-action" @click="showWorkspace">Tableau de bord</button>
          <button class="app-topbar-action" @click="logout">Quitter</button>
        </template>
        <template v-else>
          <button class="app-topbar-action app-topbar-login" @click="authOpen = true; authMode = 'login'">Connexion</button>
          <button class="app-topbar-action app-topbar-register" @click="authOpen = true; authMode = 'register'">Créer un compte</button>
        </template>
      </template>
    </AppTopbar>

    <main>
      <section
        v-if="!user && currentPath !== '/terrains'"
        class="landing-hero"
        aria-label="Diaporama Terrain TN"
        @mouseenter="pauseHeroAutoplay"
        @mouseleave="resumeHeroAutoplay"
      >
        <div
          v-for="(slide, index) in heroSlides"
          :key="slide.image"
          class="landing-hero-slide"
          :class="{ 'landing-hero-slide-active': heroSlideIndex === index }"
          :aria-hidden="heroSlideIndex !== index"
        >
          <img class="landing-hero-image" :src="slide.image" :loading="index === 0 ? 'eager' : 'lazy'" alt="" />
          <div class="landing-hero-overlay"></div>
        </div>
        <div class="landing-hero-bottom-fade"></div>
        <div class="landing-hero-copy">
          <p class="landing-eyebrow">SPORT · RÉSERVATION · PARTAGE</p>
          <h1>Terrain TN</h1>
          <p>Trouvez votre terrain, réunissez votre équipe et jouez partout en Tunisie.</p>
          <a class="landing-primary-button" href="/terrains" @click.prevent="navigatePath('/terrains')">Trouver un terrain <span aria-hidden="true">→</span></a>
        </div>
        <div class="landing-slide-controls" aria-label="Choisir une diapositive">
          <button class="landing-slide-arrow landing-slide-previous" aria-label="Diapositive précédente" @click="changeHeroSlide(-1)">←</button>
          <div class="landing-slide-dots" aria-label="Choisir une diapositive">
            <button
              v-for="(slide, index) in heroSlides"
              :key="slide.image"
              :aria-label="`Diapositive ${index + 1}`"
              :aria-current="heroSlideIndex === index ? 'true' : 'false'"
              :class="{ 'landing-slide-selected': heroSlideIndex === index }"
              @click="selectHeroSlide(index)"
            />
          </div>
          <button class="landing-slide-arrow landing-slide-next" aria-label="Diapositive suivante" @click="changeHeroSlide(1)">→</button>
        </div>
      </section>
      <section v-else-if="user" class="hero">
        <div class="hero-copy">
          <div class="eyebrow"><span class="live-dot"></span> LE SPORT, À PORTÉE DE MAIN</div>
          <h1>Trouvez votre terrain.<br /><span>Réunissez votre équipe.</span></h1>
          <p>Les meilleurs terrains de Tunisie, disponibles quand vous l’êtes.</p>
        </div>
        <div class="hero-decoration" aria-hidden="true"><div class="court-lines"><span></span><i></i><b></b></div><div class="hero-ball">✳</div></div>
        <div class="search-panel">
          <label class="search-field"><span class="search-icon">⌕</span><span><small>OÙ JOUER ?</small><input v-model="filters.q" placeholder="Ville, club, sport…" aria-label="Rechercher par ville, club ou sport" /></span></label>
          <label class="search-field"><span class="search-icon">⌖</span><span><small>VILLE</small><select v-model="filters.city" aria-label="Choisir une ville"><option value="">Toute la Tunisie</option><option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option></select></span></label>
          <label class="search-field"><span class="search-icon">◉</span><span><small>SPORT</small><select v-model="filters.sport" aria-label="Choisir un sport"><option value="">Tous les sports</option><option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select></span></label>
          <a class="search-button" href="/terrains" @click.prevent="navigatePath('/terrains')">Explorer <span>→</span></a>
        </div>
        <div class="hero-foot"><span>✦ &nbsp; Pensé pour les passionnés</span><span>24 gouvernorats · Une seule passion</span></div>
      </section>

      <div v-if="!user && currentPath !== '/terrains'" class="landing-intro-background">
      <section class="landing-intro" aria-labelledby="landing-intro-title">
        <div class="landing-intro-inner">
          <header class="landing-section-heading" data-home-reveal>
            <p class="landing-section-kicker">Le sport, simplement</p>
            <h2 id="landing-intro-title">Du terrain au match, en quelques étapes</h2>
            <p>Tout ce qu’il faut pour organiser votre prochaine partie, simplement.</p>
          </header>
          <div class="landing-steps">
            <article data-home-reveal>
              <span class="landing-step-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                  <circle cx="10.8" cy="10.8" r="6.8"></circle>
                  <path stroke-linecap="round" d="m16 16 5 5"></path>
                </svg>
              </span>
              <h3>Cherchez</h3>
              <p>Filtrez les terrains par sport, club, ville et prix.</p>
            </article>
            <article data-home-reveal>
              <span class="landing-step-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3.5" y="5" width="17" height="16" rx="2"></rect>
                  <path d="M7.5 3v4M16.5 3v4M3.5 9.5h17"></path>
                  <path d="m8.5 14 2 2 5-5"></path>
                </svg>
              </span>
              <h3>Réservez</h3>
              <p>Choisissez un créneau libre et réservez en quelques clics.</p>
            </article>
            <article data-home-reveal>
              <span class="landing-step-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                  <circle cx="12" cy="12" r="9"></circle>
                  <path d="m12 7 3 2-1 3h-4l-1-3 3-2ZM9 12l-2.5 2 1 3M15 12l2.5 2-1 3M9 9l-3.5-1M15 9l3.5-1M11 15l1 3"></path>
                </svg>
              </span>
              <h3>Jouez</h3>
              <p>Venez avec votre équipe ou trouvez des joueurs pour compléter le match.</p>
            </article>
          </div>
          <div v-if="popularClubs.length" class="landing-highlights">
            <h3>Les plus populaires</h3>
            <ul>
              <li v-for="club in popularClubs" :key="club.id">
                <a :href="`/terrains?club=${club.id}`"><strong>{{ club.name }}</strong><span>{{ club.city }} · {{ club.bookings_count }} réservation{{ club.bookings_count > 1 ? 's' : '' }}</span></a>
              </li>
            </ul>
          </div>
          <div v-if="newClubs.length" class="landing-highlights">
            <h3>Nouveaux clubs</h3>
            <ul>
              <li v-for="club in newClubs" :key="club.id">
                <a :href="`/terrains?club=${club.id}`"><strong>{{ club.name }}</strong><span>{{ club.city }}</span></a>
              </li>
            </ul>
          </div>
          <div class="landing-stats" aria-label="Terrain TN en quelques chiffres" data-home-reveal>
            <div><strong>{{ cities.length }} villes</strong></div>
            <div><strong>{{ sports.length }} sports</strong></div>
            <div><strong>Réservation en ligne</strong></div>
            <div><strong>Matchs ouverts</strong></div>
          </div>
          <section class="landing-cta" aria-labelledby="landing-cta-title" data-home-reveal>
            <p class="landing-section-kicker">Votre prochain match commence ici</p>
            <h2 id="landing-cta-title">Prêt à jouer&nbsp;?</h2>
            <div>
              <a class="landing-cta-primary" href="/terrains" @click.prevent="navigatePath('/terrains')">Trouver un terrain</a>
              <button class="landing-cta-secondary" @click="authOpen = true; authMode = 'register'">Créer un compte</button>
            </div>
          </section>
        </div>
      </section>
      </div>

      <section v-if="currentPath === '/terrains'" class="content" id="terrains">
        <p v-if="initializationError" class="notice notice-error" role="alert">{{ initializationError }}</p>
        <div class="section-head">
          <div><p class="section-kicker">VOTRE PROCHAIN MATCH</p><h2>Terrains à découvrir<span class="heading-dot">.</span></h2></div>
          <div class="results-meta"><span class="live-dot"></span> {{ totalCourts }} terrain{{ totalCourts > 1 ? 's' : '' }} disponible{{ totalCourts > 1 ? 's' : '' }}</div>
        </div>
        <div class="filters-row">
          <div class="quick-filters">
            <button :class="{ 'chip-active': !filters.indoor && !filters.promo }" class="filter-chip" @click="filters.indoor = false; filters.promo = false">Tout voir</button>
            <button :class="{ 'chip-active': filters.indoor }" class="filter-chip" @click="filters.indoor = !filters.indoor">⌂ &nbsp; Couvert</button>
            <button :class="{ 'chip-active': filters.promo }" class="filter-chip" @click="filters.promo = !filters.promo">✦ &nbsp; Promotions</button>
            <label class="price-filter"><span>Prix/créneau</span><input v-model.number="filters.min_price" type="range" min="20" :max="filters.max_price" aria-label="Prix minimum par créneau" /><b>{{ filters.min_price }}</b><input v-model.number="filters.max_price" type="range" :min="filters.min_price" max="180" aria-label="Prix maximum par créneau" /><b>{{ filters.max_price }} DT</b></label>
          </div>
          <label class="sort-select">Trier par <select v-model="filters.sort"><option value="popular">Populaires</option><option value="rating">Mieux notés</option><option value="price">Prix</option><option value="name">Nom</option><option value="city">Ville</option></select><button class="sort-direction" :aria-label="filters.direction === 'asc' ? 'Tri croissant' : 'Tri décroissant'" @click="filters.direction = filters.direction === 'asc' ? 'desc' : 'asc'">{{ filters.direction === 'asc' ? '↑' : '↓' }}</button></label>
        </div>
        <div class="advanced-filters">
          <label>Rechercher<input v-model="filters.q" type="search" placeholder="Ville, club ou sport" aria-label="Rechercher par ville, club ou sport" /></label>
          <label>Ville<select v-model="filters.city"><option value="">Toutes les villes</option><option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option></select></label>
          <label>Sport<select v-model="filters.sport"><option value="">Tous les sports</option><option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select></label>
          <label>Club<select v-model="filters.club"><option value="">Tous les clubs</option><option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option></select></label>
          <label>Surface<select v-model="filters.surface"><option value="">Toutes les surfaces</option><option v-for="surface in filteredSurfaces" :key="surface" :value="surface">{{ surface }}</option></select></label>
          <label class="availability-filter"><input v-model="filters.available" type="checkbox" @change="filters.available && !filters.date ? filters.date = today : null" /> Disponible le <input v-model="filters.date" type="date" :min="today" :disabled="!filters.available" /></label>
          <button v-if="hasActiveFilters" class="reset-filters" @click="resetFilters">Réinitialiser les filtres</button>
        </div>
        <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
        <p v-if="successMessage" class="notice notice-success" role="status">{{ successMessage }} <button class="text-button" @click="successMessage = ''">Fermer</button></p>
        <div v-if="loading" class="loading-state"><span class="spinner"></span> Recherche des terrains…</div>
        <div v-else-if="courts.length" class="court-grid">
          <article v-for="(court, index) in courts" :key="court.id" class="court-card" :style="{ '--card-index': index }">
            <div class="court-image" :class="`sport-${court.sport.name.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`">
              <img class="court-photo" :src="court.photo_url || courtImage(court, index)" :alt="`Photo du terrain ${court.name}`" loading="lazy" decoding="async" />
              <span class="sport-label"><span>{{ court.sport.name === 'Padel' ? '◈' : court.sport.name === 'Tennis' ? '◉' : '⚽' }}</span>{{ court.sport.name }}</span>
              <span v-if="court.promo_percent" class="promo-badge">−{{ court.promo_percent }}%</span>
              <button class="favorite-button" :class="{ 'is-favorite': isFavorite(court.id) }" :aria-label="isFavorite(court.id) ? 'Retirer des favoris' : 'Ajouter aux favoris'" @click="toggleFavorite(court)">{{ isFavorite(court.id) ? '♥' : '♡' }}</button>
              <div class="image-caption"><span class="court-initial">{{ court.club.name.slice(0, 1) }}</span><span>{{ court.club.name }}<small>{{ court.club.city }}</small></span></div>
            </div>
            <div class="court-info">
              <div class="court-title-line"><h3>{{ court.name }}</h3><span class="rating" v-if="court.rating !== null">★ {{ court.rating }}</span><span class="rating rating-new" v-else>Pas encore d’avis</span></div>
              <p class="court-location">⌖ &nbsp;{{ court.club.address }}, {{ court.club.city }}</p>
              <div class="court-amenities"><span>{{ court.surface }}</span><span v-if="court.is_indoor">Couvert</span><span v-if="court.has_lighting">Éclairé</span></div>
              <div class="court-footer"><div class="price"><strong>{{ (court.price_per_hour * court.slot_duration / 60).toFixed(0) }}</strong><span> DT / {{ court.slot_duration }} min</span></div><button class="book-button" @click="openCourt(court)">Réserver <span>→</span></button></div>
            </div>
          </article>
        </div>
        <div v-else-if="!errorMessage" class="empty-state"><span>⌕</span><h3>Aucun terrain trouvé</h3><p>Essayez d’élargir votre recherche ou de modifier vos filtres.</p><button class="book-button" @click="resetFilters">Effacer les filtres</button></div>
        <nav v-if="!loading && lastPage > 1" class="pagination-controls" aria-label="Pagination des terrains">
          <button :disabled="currentPage <= 1" @click="goToPage(currentPage - 1)">← Précédent</button><span>Page {{ currentPage }} sur {{ lastPage }}</span><button :disabled="currentPage >= lastPage" @click="goToPage(currentPage + 1)">Suivant →</button>
        </nav>
      </section>

      <section v-else class="content">
        <section class="booking-strip" id="reservations">
          <div><p class="section-kicker">VOTRE ESPACE</p><h2>Le jeu continue.</h2><p>Retrouvez vos prochaines réservations en un clin d’œil.</p></div>
          <div v-if="!user" class="strip-action"><span>Connectez-vous pour suivre vos matchs.</span><button class="strip-button" @click="authOpen = true; authMode = 'login'">Se connecter <span>→</span></button></div>
          <div v-else-if="user.role !== 'player'" class="strip-action"><span>Votre espace propriétaire est prêt.</span><button class="strip-button" @click="showWorkspace">Gérer mes clubs <span>→</span></button></div>
          <div v-else-if="bookings.length" class="booking-preview"><article v-for="booking in bookings.slice(0, 2)" :key="booking.id"><span class="booking-date">{{ new Intl.DateTimeFormat('fr-TN', { day: '2-digit', month: 'short' }).format(new Date(`${booking.date}T12:00:00`)) }}</span><span><strong>{{ booking.court?.name }}</strong><small>{{ booking.court?.club.city }} · {{ booking.start_time }}</small></span><span class="booking-status" :class="{ 'booking-cancelled': booking.status === 'cancelled' }">{{ booking.status === 'confirmed' ? 'Confirmé' : 'Annulé' }}</span><button class="text-button" @click="showWorkspace">Gérer</button></article></div>
          <div v-else class="strip-action"><span>Aucun match réservé pour l’instant.</span><button class="strip-button" @click="showWorkspace">Tableau de bord <span>→</span></button></div>
        </section>

      </section>
    </main>
    <footer class="footer"><a class="brand brand-footer" href="#"><img class="brand-logo" src="/terrain-tn-logo.png" alt="" /><span>terrain<span class="brand-accent">tn</span></span></a><span>Le terrain de tous les possibles.</span><span>© 2026 Terrain TN</span></footer>

    <div v-if="bookingOpen" class="overlay" @click.self="bookingOpen = false">
      <section class="dialog booking-dialog" role="dialog" aria-modal="true" aria-labelledby="booking-title">
        <button class="close-button" aria-label="Fermer" @click="bookingOpen = false">×</button>
        <template v-if="selectedCourt">
          <p class="section-kicker">{{ selectedCourt.court?.sport.name || selectedCourt.sport.name }} · {{ selectedCourt.court?.club.city || selectedCourt.club.city }}</p>
          <h2 id="booking-title">{{ selectedCourt.court?.name || selectedCourt.name }}</h2>
          <p class="dialog-subtitle">{{ selectedCourt.court?.club.name || selectedCourt.club.name }} · {{ selectedCourt.court?.club.address || selectedCourt.club.address }}</p>
          <p class="court-rating-summary">
            Terrain : {{ selectedCourtRating === null ? 'Pas encore d’avis' : `★ ${selectedCourtRating} / 5 · ${(selectedCourt.court || selectedCourt).reviews_count || 0} avis` }}
            <span> · Club : {{ selectedClubRating === null ? 'Pas encore d’avis' : `★ ${selectedClubRating} / 5 · ${(selectedCourt.court || selectedCourt).club.reviews_count || 0} avis` }}</span>
          </p>
          <p v-if="selectedPaymentMode === 'on_site'" class="booking-mode-note" role="status">Réservation confirmée immédiatement. Paiement sur place.</p>
          <label class="date-picker">Choisissez une date<input v-model="selectedDate" type="date" :min="today" :max="lastBookableDate" :disabled="!!createdBooking" /></label>
          <p class="booking-mode-note">Réservez au moins 24 heures à l’avance.</p>
          <div class="week-picker" aria-label="Créneaux de la semaine">
            <button v-for="day in selectedCourt.week || []" :key="day.date" :class="{ 'week-day-selected': selectedDate === day.date }" :disabled="!!createdBooking" @click="selectedDate = day.date">{{ day.label }}</button>
          </div>
          <p class="slot-date">{{ formattedDate }}</p>
          <div v-if="selectedCourt.slots?.length" class="slot-grid">
            <button v-for="slot in selectedCourt.slots" :key="slot.start_time" :class="{ 'slot-selected': selectedSlot?.start_time === slot.start_time }" :disabled="!!createdBooking" @click="selectedSlot = slot">
              <strong>{{ slot.start_time }}</strong><span>{{ slot.price.toFixed(0) }} DT</span>
            </button>
          </div>
          <p v-else class="no-slots">Aucun créneau disponible à cette date. Les réservations sont possibles au moins 24 heures à l’avance.</p>
          <section class="court-dialog-reviews" aria-label="Avis sur ce terrain">
            <h3>Avis sur ce terrain</h3>
            <template v-if="selectedCourt.reviews?.length">
              <article v-for="(review, index) in selectedCourt.reviews" :key="`${review.created_at}-${index}`">
                <strong>{{ review.author }} · {{ '★'.repeat(review.rating) }}</strong>
                <p>{{ review.comment || 'Aucun commentaire.' }}</p>
                <p v-if="review.owner_reply" class="court-review-reply"><strong>Réponse du club :</strong> {{ review.owner_reply }}</p>
              </article>
            </template>
            <p v-else>Aucun avis pour le moment.</p>
            <p v-if="courtReviewSuccess" class="court-review-success" role="status">{{ courtReviewSuccess }}</p>
            <p v-if="user?.role === 'player' && courtReviewLoading" role="status">Vérification de vos réservations terminées…</p>
            <p v-else-if="user?.role === 'player' && !reviewableCourtBooking && !courtReviewError">
              Vous pourrez noter ce terrain après une réservation terminée.
            </p>
            <button
              v-if="user?.role === 'player' && reviewableCourtBooking && !courtReviewOpen"
              type="button"
              class="court-review-trigger"
              @click="courtReviewOpen = true"
            >
              Ajouter une note et un avis
            </button>
            <form v-if="courtReviewOpen && reviewableCourtBooking" class="court-review-form" @submit.prevent="submitCourtReview">
              <label>
                Votre note
                <select v-model.number="courtReviewForm.rating" required>
                  <option v-for="rating in [5, 4, 3, 2, 1]" :key="rating" :value="rating">{{ '★'.repeat(rating) }} ({{ rating }}/5)</option>
                </select>
              </label>
              <label>
                Votre avis
                <textarea v-model="courtReviewForm.comment" maxlength="2000" rows="3" placeholder="Partagez votre expérience (facultatif)"></textarea>
              </label>
              <p v-if="courtReviewError" role="alert">{{ courtReviewError }}</p>
              <div class="court-review-actions">
                <button type="submit" :disabled="courtReviewBusy">
                  {{ courtReviewBusy ? 'Publication…' : 'Publier mon avis' }}
                </button>
                <button type="button" :disabled="courtReviewBusy" @click="courtReviewOpen = false">Annuler</button>
              </div>
            </form>
            <p v-if="courtReviewError && !courtReviewOpen" role="alert">{{ courtReviewError }}</p>
          </section>
          <div v-if="selectedSlot" class="price-summary"><span>Prix normal</span><strong>{{ selectedSlot.regular_price.toFixed(3) }} TND</strong><template v-if="selectedSlot.discount"><span>Remise heures creuses (−{{ selectedSlot.discount.toFixed(3) }} TND)</span><strong>−{{ selectedSlot.discount.toFixed(3) }} TND</strong></template><span class="summary-total">Total à payer (simulation)</span><strong class="summary-total">{{ selectedSlot.price.toFixed(3) }} TND</strong></div>
          <fieldset v-if="selectedSlot" class="team-choice">
            <legend>Type de réservation</legend>
            <label v-if="selectedClubAllowsOpenMatches" class="team-mode-card" :class="{ 'team-mode-selected': teamMode === 'open' }">
              <input v-model="teamMode" type="radio" value="open" :disabled="!!createdBooking" />
              <span><strong>Chercher des joueurs (match ouvert)</strong><small>Les joueurs pourront trouver ce match et le rejoindre.</small></span>
            </label>
            <label class="team-mode-card" :class="{ 'team-mode-selected': teamMode === 'closed' }">
              <input v-model="teamMode" type="radio" value="closed" :disabled="!!createdBooking" />
              <span><strong>Match entre amis (fermé)</strong><small>Seules les personnes avec le lien d’invitation pourront le rejoindre.</small></span>
            </label>
            <div class="team-fields">
              <label>Joueurs déjà présents (vous compris)<input v-model.number="bookingTeam.players_present" type="number" min="1" :max="Math.max(1, selectedMaxPlayers - bookingTeam.players_needed)" :disabled="!!createdBooking" required /><small>{{ bookingErrors.players_present?.[0] }}</small></label>
              <label>Joueurs recherchés<input v-model.number="bookingTeam.players_needed" type="number" min="1" :max="Math.max(1, selectedMaxPlayers - bookingTeam.players_present)" :disabled="!!createdBooking" required /><small>{{ bookingErrors.players_needed?.[0] }}</small></label>
              <label>Niveau<select v-model="bookingTeam.level" :disabled="!!createdBooking" required><option value="beginner">Débutant</option><option value="intermediate">Intermédiaire</option><option value="advanced">Avancé</option></select><small>{{ bookingErrors.level?.[0] }}</small></label>
              <label>Minimum de joueurs pour confirmer<input v-model.number="bookingTeam.min_players" @input="minPlayersCustomized = true" type="number" min="2" :max="bookingTeam.players_present + bookingTeam.players_needed" :disabled="!!createdBooking" required /><small>{{ bookingErrors.min_players?.[0] }}</small></label>
              <div class="invite-email-fields">
                <strong>{{ teamMode === 'closed' ? 'Inviter des joueurs (obligatoire pour un match fermé)' : 'Inviter des joueurs par e-mail (facultatif)' }}</strong>
                <label v-for="(email, index) in bookingInviteEmails" :key="index">
                  E-mail du joueur {{ index + 1 }}
                  <span class="invite-email-row">
                    <input v-model="bookingInviteEmails[index]" type="email" autocomplete="email" :required="teamMode === 'closed'" :disabled="busy" :aria-label="`E-mail du joueur ${index + 1}`" />
                    <button v-if="bookingInviteEmails.length > 1" class="invite-email-action" type="button" :disabled="busy" @click="bookingInviteEmails.splice(index, 1)">Retirer</button>
                  </span>
                </label>
                <button v-if="bookingInviteEmails.length < maxInvitees" class="invite-email-action" type="button" :disabled="busy" @click="bookingInviteEmails.push('')">Ajouter un joueur</button>
                <small class="invite-email-help">Les joueurs inscrits reçoivent l’invitation dans leur espace joueur.</small>
              </div>
              <p>Capacité maximale pour {{ selectedCourt.court?.sport.name || selectedCourt.sport.name }} : {{ selectedMaxPlayers }} joueurs.</p>
              <div class="match-share-summary">
                <strong>Votre part : {{ matchShares.organizerShare.toFixed(3) }} TND</strong>
                <span>Chaque joueur paie : {{ matchShares.playerShare.toFixed(3) }} TND</span>
                <small v-if="selectedPaymentMode === 'online'">En ligne, vous ne payez que votre part.</small>
                <small>Si le minimum n’est pas atteint 3 h avant, le match est annulé et tout le monde est remboursé.</small>
              </div>
            </div>
          </fieldset>
          <p v-if="bookingError" class="notice notice-error">{{ bookingError }}</p>
          <button class="confirm-booking" :disabled="!selectedSlot || busy" @click="submitBooking">{{ busy ? 'Confirmation…' : createdBooking ? 'Réessayer l’envoi des invitations' : user ? 'Confirmer la réservation' : 'Connexion pour réserver' }} <span>→</span></button>
          <p class="payment-note">{{ selectedPaymentMode === 'on_site' ? 'Le paiement sera effectué directement au club.' : 'Paiement simulé — aucune donnée bancaire demandée.' }}</p>
        </template>
      </section>
    </div>

    <div v-if="authOpen" class="overlay" @click.self="closeAuth">
      <section class="dialog auth-dialog" role="dialog" aria-modal="true" aria-labelledby="auth-title">
        <button class="close-button" aria-label="Fermer" @click="closeAuth">×</button>
        <div class="auth-mark">T</div><p class="section-kicker">BIENVENUE SUR TERRAIN TN</p>
        <h2 id="auth-title">{{ authForBooking ? 'Connectez-vous pour réserver.' : authReturnPath ? 'Connectez-vous pour rejoindre ce match.' : authMode === 'login' ? 'Content de vous revoir.' : 'Rejoignez le jeu.' }}</h2>
        <p class="dialog-subtitle">{{ authForBooking ? 'Connectez-vous ou créez un compte avant de réserver ce terrain.' : authReturnPath ? 'Après connexion ou inscription, vous reviendrez sur le lien d’invitation.' : authMode === 'login' ? 'Connectez-vous pour retrouver votre équipe.' : 'Créez un compte en quelques secondes.' }}</p>
        <form class="auth-form" @submit.prevent="submitAuth">
          <label v-if="authMode === 'register'">Nom complet<input v-model="authForm.name" autocomplete="name" required /><small>{{ fieldError('name') }}</small></label>
          <label>Email<input v-model="authForm.email" type="email" autocomplete="email" required /><small>{{ fieldError('email') }}</small></label>
          <label v-if="authMode === 'register'">Téléphone (optionnel)<input v-model="authForm.phone" inputmode="numeric" placeholder="8 chiffres" /><small>{{ fieldError('phone') }}</small></label>
          <label v-if="authMode === 'register'">Je suis
            <select v-model="authForm.role"><option value="player">Joueur / joueuse</option><option value="owner">Propriétaire de club</option></select>
            <small>{{ fieldError('role') }}</small>
          </label>
          <label>Mot de passe<input v-model="authForm.password" type="password" :autocomplete="authMode === 'login' ? 'current-password' : 'new-password'" minlength="8" required /><small>{{ fieldError('password') }}</small></label>
          <label v-if="authMode === 'register'">Confirmer le mot de passe<input v-model="authForm.password_confirmation" type="password" autocomplete="new-password" required /></label>
          <p v-if="authError" class="notice notice-error">{{ authError }}</p>
          <button class="confirm-booking" :disabled="busy">{{ busy ? 'Un instant…' : authMode === 'login' ? 'Se connecter' : 'Créer mon compte' }} <span>→</span></button>
        </form>
        <p class="auth-switch">{{ authMode === 'login' ? 'Pas encore de compte ?' : 'Déjà inscrit ?' }} <button class="text-button" @click="authMode = authMode === 'login' ? 'register' : 'login'; authError = ''; authErrors = {}">{{ authMode === 'login' ? 'Créer un compte' : 'Se connecter' }}</button></p>
      </section>
    </div>
  </div>
  <main v-else class="session-loading" role="status">Chargement de votre espace…</main>
</template>
