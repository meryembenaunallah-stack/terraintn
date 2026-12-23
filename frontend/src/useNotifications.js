import { onBeforeUnmount, onMounted, ref } from 'vue'
import { getNotifications, readNotifications } from './api'

export function useNotifications(onNewNotifications = () => {}, onBecameVisible = () => {}) {
  const notifications = ref([])
  const unreadCount = ref(0)
  const error = ref('')
  const page = ref(1)
  const lastPage = ref(1)
  const seenIds = new Set()
  let intervalId
  let hasLoaded = false

  async function refresh(requestedPage = page.value) {
    try {
      const result = await getNotifications(requestedPage)
      const nextNotifications = result.notifications.data
      nextNotifications.forEach((item) => seenIds.add(item.id))
      notifications.value = nextNotifications
      unreadCount.value = result.unread_count
      page.value = result.notifications.current_page
      lastPage.value = result.notifications.last_page
      error.value = ''
      hasLoaded = true
    } catch (requestError) {
      if (requestError.status !== 401) error.value = requestError.message
    }
  }

  async function pollLatest() {
    try {
      const result = await getNotifications(1)
      const latest = result.notifications.data
      const newItems = hasLoaded ? latest.filter((item) => !seenIds.has(item.id)) : []
      latest.forEach((item) => seenIds.add(item.id))
      unreadCount.value = result.unread_count
      lastPage.value = result.notifications.last_page
      if (page.value === 1) {
        notifications.value = latest
      }
      if (newItems.length) onNewNotifications(newItems)
      error.value = ''
      hasLoaded = true
      return newItems
    } catch (requestError) {
      if (requestError.status !== 401) error.value = requestError.message
      return []
    }
  }

  async function markRead(ids = null) {
    try {
      const result = await readNotifications(ids)
      unreadCount.value = result.unread_count
      notifications.value = notifications.value.map((item) => (
        !ids || ids.includes(item.id)
          ? { ...item, read_at: item.read_at || new Date().toISOString() }
          : item
      ))
      error.value = ''
    } catch (requestError) {
      error.value = requestError.message
    }
  }

  function changePage(nextPage) {
    if (nextPage < 1 || nextPage > lastPage.value || nextPage === page.value) return
    return refresh(nextPage)
  }

  function onVisibilityChange() {
    if (document.visibilityState === 'visible') {
      pollLatest().then((newItems) => {
        if (!newItems.length) onBecameVisible()
      })
    }
  }

  onMounted(() => {
    refresh()
    intervalId = window.setInterval(pollLatest, 30000)
    document.addEventListener('visibilitychange', onVisibilityChange)
  })

  onBeforeUnmount(() => {
    window.clearInterval(intervalId)
    document.removeEventListener('visibilitychange', onVisibilityChange)
  })

  return { notifications, unreadCount, error, page, lastPage, refresh, pollLatest, changePage, markRead }
}
