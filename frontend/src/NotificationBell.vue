<script setup>
import { ref } from 'vue'

const props = defineProps({
  notifications: { type: Array, default: () => [] },
  unreadCount: { type: Number, default: 0 },
  error: { type: String, default: '' },
  page: { type: Number, default: 1 },
  lastPage: { type: Number, default: 1 },
  closeOnOpen: { type: Boolean, default: false },
})
const emit = defineEmits(['read', 'read-all', 'page', 'open'])
const panelOpen = ref(false)

function openNotification(notification) {
  if (props.closeOnOpen) panelOpen.value = false
  emit('open', notification)
}
</script>

<template>
  <div class="notification-bell">
    <button
      class="secondary-action notification-toggle"
      type="button"
      :aria-expanded="panelOpen"
      :aria-label="unreadCount ? `Notifications, ${unreadCount} non lues` : 'Notifications'"
      aria-controls="notification-list"
      @click="panelOpen = !panelOpen"
    >
      Notifications
      <span
        v-if="unreadCount"
        class="notification-count"
        aria-hidden="true"
      >{{ unreadCount }}</span>
    </button>
    <section v-if="panelOpen" id="notification-list" class="notification-list" aria-label="Vos notifications">
      <p v-if="error" class="notice notice-error" role="alert">{{ error }}</p>
      <button v-if="unreadCount" class="text-button" type="button" @click="emit('read-all')">Tout marquer comme lu</button>
      <p v-if="!notifications.length && !error" class="workspace-empty">Aucune notification.</p>
      <article v-for="notification in notifications" :key="notification.id" class="notification-item">
        <button
          class="notification-content"
          type="button"
          @click="openNotification(notification)"
        >
          <strong>{{ notification.title }}</strong>
          <p>{{ notification.body }}</p>
          <small>{{ new Date(notification.created_at).toLocaleString('fr-TN') }}</small>
        </button>
        <button
          v-if="!notification.read_at"
          class="text-button"
          type="button"
          :aria-label="`Marquer comme lue : ${notification.title}`"
          @click="emit('read', notification.id)"
        >
          Lu
        </button>
      </article>
      <nav v-if="lastPage > 1" class="notification-pagination" aria-label="Pagination des notifications">
        <button type="button" :disabled="page <= 1" @click="emit('page', page - 1)">Précédent</button>
        <span>Page {{ page }} sur {{ lastPage }}</span>
        <button type="button" :disabled="page >= lastPage" @click="emit('page', page + 1)">Suivant</button>
      </nav>
    </section>
  </div>
</template>
