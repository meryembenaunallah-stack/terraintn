import { describe, expect, it } from 'vitest'
import { calculateMatchShares } from './bookingShares'

describe('match booking shares', () => {
  it('rounds each joining player share upward to the next tenth and assigns the remainder to the organizer', () => {
    expect(calculateMatchShares(100, 2, 4)).toEqual({
      playerShare: 16.7,
      organizerShare: 33.2,
    })
  })

  it('keeps the shares equal to the selected slot price', () => {
    const shares = calculateMatchShares(87.5, 1, 3)
    expect(Number((shares.playerShare * 3 + shares.organizerShare).toFixed(3))).toBe(87.5)
  })
})
