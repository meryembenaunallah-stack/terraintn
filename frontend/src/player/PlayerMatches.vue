<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import {
  closeMatch,
  createOrUpdateMatch,
  getMatches,
  joinMatch,
  makeMatchSolo,
  leaveMatch,
  regenerateMatchInviteCode,
  reopenMatch,
  sendMatchInvitation,
} from '../api'
import { fillLabel, getMatchDisplay, formatMatchPrice } from './matchDisplay'

const props = defineProps({
  user: { type: Object, required: true },
  cities: { type: Array, default: () => [] },
  sports: { type: Array, default: () => [] },
})
const emit = defineEmits(['notify', 'updated'])
const tabs = [
  { key: 'open', label: 'À rejoindre' },
  { key: 'mine', label: 'Mes matchs' },
]
const activeScope = ref('open')
const matches = ref([])
const matchPage = ref(1)
const matchLastPage = ref(1)
const total = ref(0)
const matchFilters = reactive({
  sport: props.user.preferred_sport_id || '',
  city: props.user.default_city_id || '',
  date: '',
  level: '',
})
const busy = ref(false)
const busyMatchId = ref(null)
const errorMessage = ref('')
const editingMatchId = ref(null)
const pendingAction = ref(null)
const invitationEmail = ref('')
const invitationMatchId = ref(null)
const matchForm = reactive({ players_present: 1, players_needed: 1, level: 'beginner', min_players: 2 })

function localDate(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000)
  return local.toISOString().slice(0, 10)
}

function formatMatchDate(date) {
  return new Intl.DateTimeFormat('fr-TN', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(`${date}T12:00:00`))
}

function levelLabel(level) {
  return {
    beginner: 'Débutant',
    intermediate: 'Intermédiaire',
    advanced: 'Avancé',
  }[level] || level
}

async function loadMatches() {
  busy.value = true
  errorMessage.value = ''
  try {
    const result = await getMatches({
      ...matchFilters,
      scope: activeScope.value,
      page: matchPage.value,
    })
    matches.value = result.data
    matchPage.value = result.current_page
    matchLastPage.value = result.last_page
    total.value = result.total
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busy.value = false
  }
}

async function refreshMatches() {
  await loadMatches()
  emit('updated')
}

async function perform(match, action) {
  busyMatchId.value = match.id
  errorMessage.value = ''
  try {
    const result = await action()
    emit('notify', result?.message || 'Le match a été mis à jour.')
    await refreshMatches()
    return result
  } catch (error) {
    errorMessage.value = error.message
    return null
  } finally {
    busyMatchId.value = null
  }
}

async function changeScope(scope) {
  if (activeScope.value === scope) return
  activeScope.value = scope
  matchPage.value = 1
  await loadMatches()
}

function changeMatchPage(page) {
  matchPage.value = page
  loadMatches()
}

function resetFilters() {
  matchFilters.sport = ''
  matchFilters.city = ''
  matchFilters.date = ''
  matchFilters.level = ''
}

function requestJoin(match) {
  pendingAction.value = { type: 'join', match }
}

function joinedPlayer(match) {
  return match.players?.find((player) => Number(player.id) === Number(props.user.id))
}

function canLeaveWithRefund(match) {
  const player = joinedPlayer(match)
  if (player?.payment_status !== 'paid') return false
  const cancellationHours = Number(match.cancellation_hours ?? 24)
  const start = new Date(`${match.date}T${match.start_time}:00`).getTime()
  return Date.now() < start - cancellationHours * 60 * 60 * 1000
}

function requestLeave(match) {
  pendingAction.value = { type: 'leave', match }
}

async function confirmPendingAction() {
  if (!pendingAction.value) return
  const { type, match } = pendingAction.value
  const result = await perform(match, () => (
    type === 'join' ? joinMatch(match.id) : leaveMatch(match.id)
  ))
  if (result) pendingAction.value = null
}

function joinUnavailableReason(match) {
  if (getMatchDisplay(match).remainingPlayers === 0) return 'Le match est complet.'
  return 'Les inscriptions sont closes.'
}

function paymentStatusLabel(status) {
  return {
    pending: 'À régler sur place',
    paid: 'Payé',
    refunded: 'Remboursé',
  }[status] || status
}

function inviteUrl(match) {
  return `${window.location.origin}/player/match/invite/${encodeURIComponent(match.invite_code)}`
}

async function copyInviteLink(match) {
  try {
    await navigator.clipboard.writeText(inviteUrl(match))
    emit('notify', 'Lien d’invitation copié.')
  } catch {
    errorMessage.value = 'Impossible de copier le lien. Vous pouvez le sélectionner pour le copier manuellement.'
  }
}

function shareInviteOnWhatsApp(match) {
  const text = `Rejoins mon match sur Terrain TN : ${inviteUrl(match)}`
  window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer')
}

function startEditing(match) {
  matchForm.players_present = match.players_present || 1
  matchForm.players_needed = match.players_needed || 1
  matchForm.level = match.level || 'beginner'
  matchForm.min_players = match.min_players || 2
  editingMatchId.value = match.id
}

async function saveMatch(match) {
  const result = await perform(
    match,
    () => createOrUpdateMatch(match.id, { ...matchForm, match_mode: match.match_mode }),
  )
  if (result) editingMatchId.value = null
}

function closeOpenMatch(match) {
  return perform(match, () => closeMatch(match.id))
}

function reopenClosedMatch(match) {
  return perform(match, () => reopenMatch(match.id))
}

function regenerateInviteCode(match) {
  return perform(match, () => regenerateMatchInviteCode(match.id))
}

function returnToSolo(match) {
  return perform(match, () => makeMatchSolo(match.id))
}

async function sendInvitation(match) {
  busyMatchId.value = match.id
  errorMessage.value = ''
  try {
    const result = await sendMatchInvitation(match.id, invitationEmail.value)
    invitationEmail.value = ''
    invitationMatchId.value = null
    emit('notify', result.message || 'Invitation envoyée par e-mail.')
  } catch (error) {
    errorMessage.value = error.message
  } finally {
    busyMatchId.value = null
  }
}

watch(matchFilters, () => {
  matchPage.value = 1
  loadMatches()
}, { deep: true })

onMounted(loadMatches)
</script>

<template>
  <section class="workspace-section player-matches-section">
    <h3>Matchs <small>({{ total }})</small></h3>
    <div class="workspace-tabs" role="tablist" aria-label="Matchs joueur">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        :aria-selected="activeScope === tab.key"
        :class="{ 'workspace-tab-active': activeScope === tab.key }"
        @click="changeScope(tab.key)"
      >
        {{ tab.label }} <span v-if="activeScope === tab.key">{{ total }}</span>
      </button>
    </div>

    <div class="workspace-filters">
      <select v-model="matchFilters.sport" aria-label="Filtrer par sport">
        <option value="">Tous les sports</option>
        <option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option>
      </select>
      <select v-model="matchFilters.city" aria-label="Filtrer par ville">
        <option value="">Toutes les villes</option>
        <option v-for="city in cities" :key="city.id" :value="city.id">{{ city.name }}</option>
      </select>
      <input v-model="matchFilters.date" type="date" :min="localDate()" aria-label="Filtrer par date" />
      <select v-model="matchFilters.level" aria-label="Filtrer par niveau">
        <option value="">Tous les niveaux</option>
        <option value="beginner">Débutant</option>
        <option value="intermediate">Intermédiaire</option>
        <option value="advanced">Avancé</option>
      </select>
    </div>

    <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
    <div v-if="busy && !matches.length" class="loading-state" role="status">
      <span class="spinner"></span> Chargement des matchs…
    </div>
    <p v-else-if="!matches.length && !errorMessage" class="workspace-empty">
      {{ activeScope === 'open' ? 'Aucun match à rejoindre pour ces filtres.' : 'Aucun match dans votre liste pour ces filtres.' }}
      <button v-if="activeScope === 'open'" type="button" class="text-button" @click="resetFilters">
        Réinitialiser les filtres
      </button>
    </p>

    <article v-for="match in matches" :key="match.id" class="workspace-card player-match-card">
      <div class="workspace-card-head">
        <div>
          <strong>{{ match.court?.sport.name }} · {{ match.court?.name }}</strong>
          <small>{{ match.court?.club.name }} · {{ match.court?.club.city }}</small>
        </div>
        <div class="match-card-chips">
          <span v-if="match.status === 'confirmed'" class="status-pill status-confirmed">Confirmée</span>
          <span v-if="match.payment_status === 'unpaid'" class="status-pill status-unpaid">À régler sur place</span>
          <span v-if="match.match_mode === 'closed'" class="status-pill status-closed">Fermé</span>
          <span class="status-pill status-level">{{ levelLabel(match.level) }}</span>
        </div>
      </div>
      <div class="workspace-card-meta">
        <span>{{ formatMatchDate(match.date) }} · {{ match.start_time }}–{{ match.end_time }}</span>
      </div>
      <div class="workspace-card-meta">
        <span>Organisateur : {{ match.user?.name || 'Joueur' }}</span>
        <span>Votre part : {{ formatMatchPrice(match.is_organizer ? match.organizer_share : match.share_per_player) }}</span>
      </div>
      <div class="match-progress">
        <div class="match-progress-heading">
          <strong>{{ fillLabel(match) }}</strong>
          <span>{{ getMatchDisplay(match).remainingPlayers }} place(s) restante(s)</span>
        </div>
        <div
          class="match-progress-track"
          role="progressbar"
          :aria-label="`Progression du match : ${fillLabel(match)}`"
          :aria-valuenow="getMatchDisplay(match).filledPlayers"
          :aria-valuemin="0"
          :aria-valuemax="getMatchDisplay(match).totalPlayers"
        >
          <span :style="{ width: `${getMatchDisplay(match).fillPercentage}%` }"></span>
        </div>
      </div>
      <div class="workspace-actions">
        <span v-if="activeScope === 'mine'" class="status-pill" :class="match.is_organizer ? 'status-organizer' : 'status-member'">
          {{ match.is_organizer ? 'Organisateur' : 'Inscrit' }}
        </span>
        <button
          v-if="activeScope === 'open'"
          class="confirm-booking"
          :disabled="!match.join_open || busyMatchId === match.id"
          :title="match.join_open ? '' : joinUnavailableReason(match)"
          @click="requestJoin(match)"
        >{{ match.join_open ? `Rejoindre pour ${formatMatchPrice(match.share_per_player)}` : joinUnavailableReason(match) }}</button>
        <button
          v-if="activeScope === 'mine' && match.has_joined"
          class="secondary-action"
          :disabled="busyMatchId === match.id"
          @click="requestLeave(match)"
        >Quitter</button>
        <template v-if="activeScope === 'mine' && match.is_organizer">
          <button class="secondary-action match-card-primary-action" :disabled="busyMatchId === match.id" @click="startEditing(match)">
            Modifier
          </button>
          <button
            v-if="match.match_mode === 'open'"
            class="danger-action"
            :disabled="busyMatchId === match.id"
            @click="closeOpenMatch(match)"
          >
            Retirer des matchs ouverts
          </button>
          <button v-else-if="match.match_mode === 'closed'" class="secondary-action" :disabled="busyMatchId === match.id" @click="reopenClosedMatch(match)">
            Rouvrir
          </button>
          <button
            v-if="match.match_mode === 'closed' && match.invite_code"
            class="secondary-action"
            :disabled="busyMatchId === match.id"
            @click="copyInviteLink(match)"
          >Copier le lien</button>
          <button
            v-if="match.match_mode === 'closed' && match.invite_code"
            class="secondary-action"
            :disabled="busyMatchId === match.id"
            @click="shareInviteOnWhatsApp(match)"
          >Partager sur WhatsApp</button>
          <button
            v-if="match.match_mode === 'closed'"
            class="secondary-action"
            :disabled="busyMatchId === match.id"
            @click="regenerateInviteCode(match)"
          >Régénérer le code</button>
          <button
            v-if="['open', 'closed'].includes(match.match_mode)"
            class="secondary-action"
            type="button"
            @click="invitationMatchId = invitationMatchId === match.id ? null : match.id"
          >Inviter par e-mail</button>
          <button
            class="danger-action"
            :disabled="busyMatchId === match.id || (match.players || []).length > 0"
            :title="(match.players || []).length ? 'Quittez ou retirez les joueurs avant de repasser en réservation simple.' : ''"
            @click="returnToSolo(match)"
          >Repasser en réservation simple</button>
        </template>
      </div>
      <ul v-if="activeScope === 'mine' && match.is_organizer && match.players?.length" class="match-player-list">
        <li v-for="player in match.players" :key="player.id">
          <span>{{ player.name }}</span>
          <span>{{ paymentStatusLabel(player.payment_status) }}</span>
          <strong>{{ player.amount === null ? '—' : formatMatchPrice(player.amount) }}</strong>
        </li>
      </ul>
      <form
        v-if="invitationMatchId === match.id"
        class="inline-form"
        @submit.prevent="sendInvitation(match)"
      >
        <label>Adresse e-mail du joueur
          <input v-model.trim="invitationEmail" type="email" autocomplete="email" required />
        </label>
        <button class="confirm-booking" type="submit" :disabled="busyMatchId === match.id">Envoyer l’invitation</button>
      </form>
      <form v-if="editingMatchId === match.id" class="inline-form" @submit.prevent="saveMatch(match)">
        <label>Joueurs déjà présents
          <input
            v-model.number="matchForm.players_present"
            type="number"
            min="1"
            :max="Math.max(1, (match.court?.sport?.max_players || 4) - matchForm.players_needed)"
            required
          />
        </label>
        <label>Joueurs recherchés
          <input
            v-model.number="matchForm.players_needed"
            type="number"
            min="1"
            :max="Math.max(1, (match.court?.sport?.max_players || 4) - matchForm.players_present)"
            required
          />
        </label>
        <label>Niveau
          <select v-model="matchForm.level">
            <option value="beginner">Débutant</option>
            <option value="intermediate">Intermédiaire</option>
            <option value="advanced">Avancé</option>
          </select>
        </label>
        <button class="confirm-booking" :disabled="busyMatchId === match.id">Enregistrer →</button>
        <button type="button" class="text-button" @click="editingMatchId = null">Annuler</button>
      </form>
    </article>

    <nav v-if="matchLastPage > 1" class="pagination-controls" aria-label="Pagination des matchs">
      <button :disabled="matchPage <= 1 || busy" @click="changeMatchPage(matchPage - 1)">Précédent</button>
      <span>Page {{ matchPage }} sur {{ matchLastPage }}</span>
      <button :disabled="matchPage >= matchLastPage || busy" @click="changeMatchPage(matchPage + 1)">Suivant</button>
    </nav>

    <div v-if="pendingAction" class="overlay" @click.self="pendingAction = null">
      <section class="dialog" role="dialog" aria-modal="true" aria-labelledby="match-confirm-title">
        <h2 id="match-confirm-title">{{ pendingAction.type === 'join' ? 'Rejoindre ce match ?' : 'Quitter ce match ?' }}</h2>
        <p v-if="pendingAction.type === 'join'" class="dialog-subtitle">
          Votre part sera de {{ formatMatchPrice(pendingAction.match.share_per_player) }}. Si le minimum de joueurs n’est pas atteint 3 h avant le match, celui-ci sera annulé et les joueurs payés seront remboursés.
        </p>
        <p v-else-if="canLeaveWithRefund(pendingAction.match)" class="dialog-subtitle">
          Votre paiement de {{ formatMatchPrice(joinedPlayer(pendingAction.match)?.amount) }} sera remboursé.
        </p>
        <p v-else class="dialog-subtitle">
          Si vous quittez maintenant, aucun remboursement ne sera effectué pour votre part payée.
        </p>
        <p v-if="errorMessage" class="notice notice-error" role="alert">{{ errorMessage }}</p>
        <div class="workspace-actions">
          <button type="button" class="secondary-action" @click="pendingAction = null">Garder ma place</button>
          <button type="button" class="danger-action" :disabled="busyMatchId === pendingAction.match.id" @click="confirmPendingAction">
            {{ pendingAction.type === 'join' ? 'Confirmer et rejoindre' : 'Confirmer et quitter' }}
          </button>
        </div>
      </section>
    </div>
  </section>
</template>
