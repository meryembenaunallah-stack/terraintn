import { describe, expect, it } from 'vitest'
import { formatTnd } from './playerDashboard'

describe('player dashboard formatting', () => {
  it('formats TND amounts with three decimal places', () => {
    expect(formatTnd(60)).toBe('60.000 TND')
    expect(formatTnd(29.75)).toBe('29.750 TND')
  })
})
