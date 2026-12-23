import { describe, expect, it, vi } from 'vitest'
import { navigateTopbarLink, topbarLinkHref } from './topbarNavigation'

describe('topbar navigation', () => {
  it('uses page paths as hrefs for workspace navigation links', () => {
    expect(topbarLinkHref({ path: '/player/matchs' })).toBe('/player/matchs')
    expect(topbarLinkHref({ href: '#terrains', path: '/player/terrains' })).toBe('#terrains')
  })

  it('prevents a full page load and emits navigation for path links', () => {
    const event = { preventDefault: vi.fn() }
    const emit = vi.fn()

    navigateTopbarLink(event, { key: 'matches', path: '/player/matchs' }, emit)

    expect(event.preventDefault).toHaveBeenCalledOnce()
    expect(emit).toHaveBeenCalledWith('matches')
  })
})
