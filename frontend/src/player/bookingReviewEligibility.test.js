import { describe, expect, it } from 'vitest'
import { canReviewBooking } from './bookingReviewEligibility'

describe('booking review eligibility', () => {
  const now = new Date('2026-12-22T18:00:00')

  it('allows a review only after a confirmed booking has ended', () => {
    expect(canReviewBooking({
      status: 'confirmed',
      date: '2026-12-22',
      end_time: '17:59',
    }, now)).toBe(true)
    expect(canReviewBooking({
      status: 'confirmed',
      date: '2026-12-22',
      end_time: '18:00',
    }, now)).toBe(true)
    expect(canReviewBooking({
      status: 'confirmed',
      date: '2026-12-22',
      end_time: '18:01',
    }, now)).toBe(false)
  })

  it('does not allow reviews for cancelled or incomplete bookings', () => {
    expect(canReviewBooking({
      status: 'cancelled',
      date: '2026-12-21',
      end_time: '17:00',
    }, now)).toBe(false)
    expect(canReviewBooking({ status: 'confirmed' }, now)).toBe(false)
  })
})
