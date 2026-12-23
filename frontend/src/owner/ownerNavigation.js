export const ownerPages = [
  { path: '/owner', key: 'dashboard', label: 'Tableau de bord' },
  { path: '/owner/planning', key: 'planning', label: 'Planning' },
  { path: '/owner/reservations', key: 'bookings', label: 'Réservations' },
  { path: '/owner/clubs', key: 'clubs', label: 'Clubs et terrains' },
  { path: '/owner/avis', key: 'reviews', label: 'Avis' },
  { path: '/owner/profil', key: 'profile', label: 'Mon profil' },
]

export function ownerPageFromPath(path) {
  return ownerPages.find((page) => page.path === path)?.key || 'dashboard'
}

export function ownerPathForPage(key) {
  return ownerPages.find((page) => page.key === key)?.path || '/owner'
}

export function ownerPathForNotification(notification) {
  const isMatchNotification = new Set([
    'match.opened',
    'match.joined',
    'match.left',
    'match.expired',
    'match.closed',
    'match.reminder',
    'match.player_paid',
  ]).has(notification?.type)
  if (!notification?.type?.startsWith('booking.') && !isMatchNotification) return null

  const bookingId = notification.data?.booking_id
  return bookingId === undefined || bookingId === null || bookingId === ''
    ? '/owner/reservations'
    : `/owner/reservations?booking=${encodeURIComponent(String(bookingId))}`
}

export function shouldRenderOwnerApp(user) {
  return user?.role === 'owner'
}

export function ownerBadgeCount(key, unansweredCount) {
  if (key === 'reviews') return unansweredCount
  return 0
}
