import { describe, expect, it } from 'vitest'
import { playerPathForNotification } from './notificationNavigation'

describe('player notification destinations', () => {
  it('opens the linked booking card for booking notifications', () => {
    expect(playerPathForNotification({
      type: 'booking.paid',
      data: { booking_id: 42 },
    })).toBe('/player/reservations?booking=42')
  })

  it('opens reservations for match notifications', () => {
    for (const type of [
      'match.opened',
      'match.joined',
      'match.left',
      'match.expired',
      'match.reminder',
      'match.closed',
      'match.invitation_declined',
      'booking.paid',
    ]) {
      expect(playerPathForNotification({ type, data: { booking_id: 7 } }))
        .toBe('/player/reservations?booking=7')
    }
  })

  it('opens the invitation inbox for match invitations', () => {
    expect(playerPathForNotification({ type: 'match.invited', data: { booking_id: 7 } }))
      .toBe('/player/invitations')
  })

  it('keeps review notifications on the routable legacy reviews URL', () => {
    expect(playerPathForNotification({ type: 'review.replied', data: { booking_id: 12 } }))
      .toBe('/player/avis')
  })

  it('ignores notification types without a player destination', () => {
    expect(playerPathForNotification({ type: 'favorite.added', data: {} })).toBeNull()
  })
})
