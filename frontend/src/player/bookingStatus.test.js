import { describe, expect, it } from 'vitest'
import { bookingStatus } from './bookingStatus'

describe('booking status labels and colors', () => {
  const now = new Date('2030-01-01T08:00:00')
  const futureBooking = {
    status: 'confirmed',
    date: '2030-01-02',
    end_time: '10:00',
  }

  it('labels a regular confirmed booking', () => {
    expect(bookingStatus({ ...futureBooking }, now)).toEqual({ label: 'Confirmée', color: 'confirmed' })
  })

  it('labels a booking to pay on site', () => {
    expect(bookingStatus({ ...futureBooking, payment_status: 'unpaid' }, now))
      .toEqual({ label: 'À régler sur place', color: 'unpaid' })
  })

  it('labels a paid upcoming booking', () => {
    expect(bookingStatus({ ...futureBooking, payment_status: 'paid' }, now))
      .toEqual({ label: 'Payée', color: 'paid' })
  })

  it('labels a no-show booking', () => {
    expect(bookingStatus({ ...futureBooking, payment_status: 'no_show' }, now))
      .toEqual({ label: 'Absent', color: 'no-show' })
  })

  it('labels a completed confirmed booking', () => {
    expect(bookingStatus({
      ...futureBooking,
      date: '2029-12-31',
      end_time: '10:00',
      payment_status: 'paid',
    }, now)).toEqual({ label: 'Terminée', color: 'finished' })
  })

  it('distinguishes a cancellation by the player', () => {
    expect(bookingStatus({ ...futureBooking, status: 'cancelled', cancelled_by: 'player' }, now))
      .toEqual({ label: 'Annulée par vous', color: 'cancelled' })
  })

  it('distinguishes a cancellation by the club', () => {
    expect(bookingStatus({ ...futureBooking, status: 'cancelled', cancelled_by: 'owner' }, now))
      .toEqual({ label: 'Annulée par le club', color: 'cancelled' })
  })
})
