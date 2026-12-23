export function canReviewBooking(booking, now = new Date()) {
  if (!booking || booking.status !== 'confirmed' || !booking.date || !booking.end_time) return false

  const end = new Date(`${booking.date}T${booking.end_time}:00`)
  return Number.isFinite(end.getTime()) && end <= now
}
