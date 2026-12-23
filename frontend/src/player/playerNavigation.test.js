import { describe, expect, it } from 'vitest'
import {
  playerBadgeCount,
  playerInviteCodeFromPath,
  playerPageFromPath,
  playerPages,
  playerPathForPage,
  shouldRenderPlayerApp,
} from './playerNavigation'

describe('player dashboard navigation', () => {
  it('only renders for a player on a player dashboard route', () => {
    expect(shouldRenderPlayerApp({ role: 'player' }, '/player')).toBe(true)
    expect(shouldRenderPlayerApp({ role: 'player' }, '/terrains')).toBe(false)
    expect(shouldRenderPlayerApp({ role: 'owner' }, '/player')).toBe(false)
    expect(shouldRenderPlayerApp(null, '/player')).toBe(false)
  })

  it('maps every dashboard section to a refreshable URL', () => {
    expect(playerPages).toHaveLength(7)
    expect(playerPages.map(({ key, path, label }) => [key, path, label])).toEqual([
      ['courts', '/player/terrains', 'Terrains'],
      ['matches', '/player/matchs', 'Matchs'],
      ['bookings', '/player/reservations', 'Réservations'],
      ['invitations', '/player/invitations', 'Invitations'],
      ['favorites', '/player/favoris', 'Favoris'],
      ['reviews', '/player/avis', 'Avis'],
      ['profile', '/player/profil', 'Profil'],
    ])
    for (const page of playerPages) {
      expect(playerPageFromPath(page.path)).toBe(page.key)
      expect(playerPathForPage(page.key)).toBe(page.path)
    }
    expect(playerPageFromPath('/player')).toBe('courts')
    expect(playerPageFromPath('/player/unknown')).toBe('courts')
  })

  it('routes the favorites and reviews pages', () => {
    expect(playerPageFromPath('/player/favoris')).toBe('favorites')
    expect(playerPageFromPath('/player/avis')).toBe('reviews')
    expect(playerPathForPage('favorites')).toBe('/player/favoris')
    expect(playerPathForPage('reviews')).toBe('/player/avis')
  })

  it('recognizes invitation routes and extracts their code', () => {
    expect(playerPageFromPath('/player/match/invite/SIMCODE123')).toBe('invite')
    expect(playerInviteCodeFromPath('/player/match/invite/SIMCODE123')).toBe('SIMCODE123')
    expect(playerInviteCodeFromPath('/player/match/invite/')).toBeNull()
  })

  it('shows pending invitation counts on the invitations tab', () => {
    expect(playerBadgeCount('invitations', 4, 3)).toBe(3)
    expect(playerBadgeCount('invitations', 4, 0)).toBe(0)
    expect(playerBadgeCount('bookings', 4, 3)).toBe(0)
  })
})
