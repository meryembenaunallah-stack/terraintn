import { describe, expect, it } from 'vitest'
import { fillLabel, formatMatchPrice, getMatchDisplay } from './matchDisplay'

describe('match card values', () => {
  it('shows remaining places against the full team size', () => {
    expect(getMatchDisplay({
      players_present: 2,
      players_needed: 2,
      players_count: 1,
      remaining_players: 1,
    })).toEqual({ remainingPlayers: 1, filledPlayers: 3, totalPlayers: 4, fillPercentage: 75 })
  })

  it('calculates remaining places when the API omits the derived count', () => {
    expect(getMatchDisplay({
      players_present: 1,
      players_needed: 3,
      players_count: 2,
    })).toEqual({ remainingPlayers: 1, filledPlayers: 3, totalPlayers: 4, fillPercentage: 75 })
  })

  it('labels current team progress from the API totals', () => {
    expect(fillLabel({ filled_players: 2, total_players: 10 })).toBe('2/10 joueurs')
  })

  it('formats the per-player price with three decimal places', () => {
    expect(formatMatchPrice(16.5)).toBe('16.500 TND')
  })
})
