const bookingMatchTypes = new Set([
  'match.joined',
  'match.left',
  'match.closed',
  'match.opened',
  'match.expired',
  'match.reminder',
  'match.player_paid',
  'match.invitation_declined',
])

export function playerPathForNotification(notification) {
  if (notification.type === 'match.invited') return '/player/invitations'
  if (notification.type.startsWith('booking.') || bookingMatchTypes.has(notification.type)) {
    const bookingId = notification.data?.booking_id
    return bookingId === undefined || bookingId === null || bookingId === ''
      ? '/player/reservations'
      : `/player/reservations?booking=${encodeURIComponent(String(bookingId))}`
  }

  if (notification.type.startsWith('review.')) return '/player/avis'
  return null
}
