export function bookingStatus(booking, now = new Date()) {
  if (booking.status === 'cancelled') {
    return {
      label: booking.cancelled_by === 'owner' ? 'Annulée par le club' : 'Annulée par vous',
      color: 'cancelled',
    }
  }

  if (booking.payment_status === 'no_show') {
    return { label: 'Absent', color: 'no-show' }
  }

  if (booking.status === 'confirmed' && new Date(`${booking.date}T${booking.end_time}:00`) <= now) {
    return { label: 'Terminée', color: 'finished' }
  }

  if (booking.payment_status === 'unpaid') {
    return { label: 'À régler sur place', color: 'unpaid' }
  }

  if (booking.payment_status === 'paid') {
    return { label: 'Payée', color: 'paid' }
  }

  return { label: 'Confirmée', color: 'confirmed' }
}
