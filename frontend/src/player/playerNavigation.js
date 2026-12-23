export const playerPages = [
  { path: '/player/terrains', key: 'courts', label: 'Terrains' },
  { path: '/player/matchs', key: 'matches', label: 'Matchs' },
  { path: '/player/reservations', key: 'bookings', label: 'Réservations' },
  { path: '/player/invitations', key: 'invitations', label: 'Invitations' },
  { path: '/player/favoris', key: 'favorites', label: 'Favoris' },
  { path: '/player/avis', key: 'reviews', label: 'Avis' },
  { path: '/player/profil', key: 'profile', label: 'Profil' },
]

export function playerPageFromPath(path) {
  if (playerInviteCodeFromPath(path)) return 'invite'
  return playerPages.find((page) => page.path === path)?.key || 'courts'
}

export function playerInviteCodeFromPath(path) {
  const match = path.match(/^\/player\/match\/invite\/([^/]+)\/?$/)
  return match ? match[1] : null
}

export function playerPathForPage(key) {
  return playerPages.find((page) => page.key === key)?.path || playerPages[0].path
}

export function shouldRenderPlayerApp(user, path) {
  return user?.role === 'player' && path.startsWith('/player')
}

export function playerBadgeCount(key, reviewsToWriteCount, pendingInvitationsCount = 0) {
  if (key === 'invitations') return pendingInvitationsCount
  if (key === 'reviews') return reviewsToWriteCount
  return 0
}
