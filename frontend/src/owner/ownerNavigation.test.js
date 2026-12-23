import { describe, expect, it } from 'vitest'
import {
  ownerBadgeCount,
  ownerPageFromPath,
  ownerPathForNotification,
  ownerPathForPage,
  shouldRenderOwnerApp,
} from './ownerNavigation'

describe('owner workspace navigation', () => {
  it('only selects the full owner app for owner accounts', () => {
    expect(shouldRenderOwnerApp({ role: 'owner' })).toBe(true)
    expect(shouldRenderOwnerApp({ role: 'player' })).toBe(false)
    expect(shouldRenderOwnerApp(null)).toBe(false)
  })

  it('maps URL paths to pages so the current page survives refresh', () => {
    for (const [path, key] of [
      ['/owner', 'dashboard'],
      ['/owner/planning', 'planning'],
      ['/owner/reservations', 'bookings'],
      ['/owner/clubs', 'clubs'],
      ['/owner/avis', 'reviews'],
      ['/owner/profil', 'profile'],
    ]) {
      expect(ownerPageFromPath(path)).toBe(key)
      expect(ownerPathForPage(key)).toBe(path)
    }
  })

  it('shows only the unanswered review badge', () => {
    expect(ownerBadgeCount('reviews', 3)).toBe(3)
    expect(ownerBadgeCount('dashboard', 3)).toBe(0)
  })

  it('opens the related reservation for booking and match notifications', () => {
    for (const type of [
      'booking.confirmed',
      'booking.paid',
      'match.opened',
      'match.joined',
      'match.left',
      'match.expired',
      'match.reminder',
      'match.closed',
    ]) {
      expect(ownerPathForNotification({ type, data: { booking_id: 42 } }))
        .toBe('/owner/reservations?booking=42')
    }
    expect(ownerPathForNotification({ type: 'match.reminder', data: {} }))
      .toBe('/owner/reservations')
    expect(ownerPathForNotification({ type: 'review.created', data: { booking_id: 42 } })).toBeNull()
  })
})
