import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  createCourtBlock,
  createOwnerBooking,
  createReview,
  acceptInvitation,
  acceptMatchInvitation,
  declineInvitation,
  declineMatchInvitation,
  deleteReview,
  deleteOwnerOnboardingPhoto,
  getFavorites,
  getOwnerBookings,
  getCourts,
  getBookings,
  getOwnerCourts,
  getNotifications,
  getOwnerDashboard,
  getOwnerOnboarding,
  getOwnerPlanning,
  getOwnerReviews,
  getMatches,
  getPlayerDashboard,
  getPlayerInvitations,
  getMatchInvite,
  initializeSession,
  joinMatchInvite,
  readNotifications,
  markOwnerBookingNoShow,
  markOwnerBookingPaid,
  markOwnerMatchPlayerPaid,
  makeMatchSolo,
  replyToOwnerReview,
  regenerateMatchInviteCode,
  reopenMatch,
  inviteToMatch,
  publishOwnerOnboarding,
  saveOwnerOnboardingStep,
  saveOwnerClub,
  signIn,
  signOut,
  sendMatchInvitation,
  setOwnerCourtActive,
  addFavorite,
  removeFavorite,
  uploadOwnerOnboardingPhoto,
  uploadOwnerCourtPhoto,
  updateProfile,
  updateReview,
} from './api'

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

afterEach(() => {
  vi.unstubAllGlobals()
})

it('calls match invitation and organizer match management endpoints', async () => {
  const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ message: 'OK' })))
  vi.stubGlobal('fetch', fetchMock)

  await getMatchInvite('ABC123')
  await joinMatchInvite('ABC123')
  await reopenMatch(14)
  await makeMatchSolo(15)
  await regenerateMatchInviteCode(16)
  await acceptMatchInvitation(17)
  await declineMatchInvitation(18)

  expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
    expect.stringContaining('/matches/invite/ABC123'),
    expect.stringContaining('/matches/invite/ABC123/players'),
    expect.stringContaining('/bookings/14/match/reopen'),
    expect.stringContaining('/bookings/15/match/solo'),
    expect.stringContaining('/bookings/16/match/invite-code'),
    expect.stringContaining('/invitations/17/accept'),
    expect.stringContaining('/invitations/18/decline'),
  ])
  expect(fetchMock.mock.calls.map(([, options]) => options.method || 'GET')).toEqual([
    'GET', 'POST', 'POST', 'POST', 'POST', 'POST', 'POST',
  ])
})

it('sends a match invitation by email and loads the player invitation inbox', async () => {
  const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ data: [] })))
  vi.stubGlobal('fetch', fetchMock)

  await sendMatchInvitation(42, 'joueur@example.test')
  await getPlayerInvitations()

  expect(fetchMock.mock.calls[0][0]).toContain('/bookings/42/match/invitations')
  expect(fetchMock.mock.calls[0][1].method).toBe('POST')
  expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({ emails: ['joueur@example.test'] })
  expect(fetchMock.mock.calls[1][0]).toContain('/player/invitations')
  expect(fetchMock.mock.calls[1][1].method || 'GET').toBe('GET')
})

it('invites multiple players with an optional message', async () => {
  const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ invitations: [] }))
  vi.stubGlobal('fetch', fetchMock)

  await inviteToMatch(42, ['one@example.test', 'two@example.test'], 'À bientôt')

  expect(fetchMock.mock.calls[0][0]).toContain('/bookings/42/match/invitations')
  expect(fetchMock.mock.calls[0][1].method).toBe('POST')
  expect(JSON.parse(fetchMock.mock.calls[0][1].body)).toEqual({
    emails: ['one@example.test', 'two@example.test'],
    message: 'À bientôt',
  })
})

it('loads the player invitation inbox', async () => {
  const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [] }))
  vi.stubGlobal('fetch', fetchMock)

  await getPlayerInvitations()

  expect(fetchMock.mock.calls[0][0]).toContain('/player/invitations')
  expect(fetchMock.mock.calls[0][1].method || 'GET').toBe('GET')
})

it('loads a requested page of player invitations', async () => {
  const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [], current_page: 2 }))
  vi.stubGlobal('fetch', fetchMock)

  await getPlayerInvitations(2)

  expect(fetchMock.mock.calls[0][0]).toContain('/player/invitations?page=2')
})

it('accepts a player invitation', async () => {
  const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ invitation: { status: 'accepted' } }))
  vi.stubGlobal('fetch', fetchMock)

  await acceptInvitation(17)

  expect(fetchMock.mock.calls[0][0]).toContain('/invitations/17/accept')
  expect(fetchMock.mock.calls[0][1].method).toBe('POST')
})

it('declines a player invitation', async () => {
  const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ invitation: { status: 'declined' } }))
  vi.stubGlobal('fetch', fetchMock)

  await declineInvitation(18)

  expect(fetchMock.mock.calls[0][0]).toContain('/invitations/18/decline')
  expect(fetchMock.mock.calls[0][1].method).toBe('POST')
})

describe('Terrain TN API client', () => {
  it('sends active search filters with cookie credentials', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [], total: 0 }))
    vi.stubGlobal('fetch', fetchMock)

    await getCourts({ q: 'Tunis', city: 2, indoor: false, promo: true })

    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toContain('/courts?q=Tunis&city=2&promo=true')
    expect(options.credentials).toBe('include')
    expect(options.headers.get('Accept')).toBe('application/json')
  })

  it('uses the page hostname for the API so session cookies remain same-site', async () => {
    vi.stubGlobal('window', { location: { hostname: '127.0.0.1', protocol: 'http:' } })
    vi.resetModules()
    const { getCourts: getCourtsForHost } = await import('./api')
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [] }))
    vi.stubGlobal('fetch', fetchMock)

    await getCourtsForHost()

    expect(fetchMock.mock.calls[0][0]).toBe('http://127.0.0.1:8000/api/v1/courts')
  })

  it('loads CSRF state and reports validation errors from login', async () => {
    const fetchMock = vi.fn()
      .mockResolvedValueOnce(jsonResponse({ token: 'test-csrf-token' }))
      .mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401))
      .mockResolvedValueOnce(jsonResponse({
        message: 'The email field is required.',
        errors: { email: ['The email field is required.'] },
      }, 422))
    vi.stubGlobal('fetch', fetchMock)

    await expect(initializeSession()).resolves.toBeNull()
    await expect(signIn({ email: '', password: '' })).rejects.toMatchObject({
      status: 422,
      errors: { email: ['The email field is required.'] },
    })

    expect(fetchMock.mock.calls[2][1].headers.get('X-CSRF-TOKEN')).toBe('test-csrf-token')
  })

  it('refreshes the CSRF token after session regeneration and logout', async () => {
    const fetchMock = vi.fn()
      .mockResolvedValueOnce(jsonResponse({ token: 'old-token' }))
      .mockResolvedValueOnce(jsonResponse({ message: 'Unauthenticated.' }, 401))
      .mockResolvedValueOnce(jsonResponse({ message: 'Vous êtes déconnecté.' }))
      .mockResolvedValueOnce(jsonResponse({ token: 'logout-token' }))
      .mockResolvedValueOnce(jsonResponse({ user: { id: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ token: 'new-token' }))
      .mockResolvedValueOnce(jsonResponse({ user: { id: 1 } }))
    vi.stubGlobal('fetch', fetchMock)

    await initializeSession()
    await signOut()
    await signIn({ email: 'player@example.test', password: 'password' })
    await updateProfile({
      name: 'Updated Player',
      email: 'player@example.test',
      phone: '20123456',
      default_city_id: 2,
      preferred_sport_id: 3,
    })

    expect(fetchMock.mock.calls[4][1].headers.get('X-CSRF-TOKEN')).toBe('logout-token')
    expect(fetchMock.mock.calls[6][1].headers.get('X-CSRF-TOKEN')).toBe('new-token')
    expect(JSON.parse(fetchMock.mock.calls[6][1].body)).toEqual({
      name: 'Updated Player',
      email: 'player@example.test',
      phone: '20123456',
      default_city_id: 2,
      preferred_sport_id: 3,
    })
  })

  it('renews a stale CSRF token once after a 419 response', async () => {
    const requestTokens = []
    const responses = [
      jsonResponse({ token: 'stale-token' }),
      jsonResponse({ message: 'Unauthenticated.' }, 401),
      jsonResponse({ message: 'CSRF token mismatch.' }, 419),
      jsonResponse({ token: 'fresh-token' }),
      jsonResponse({
        message: 'Les identifiants saisis sont incorrects.',
        errors: { email: ['Les identifiants saisis sont incorrects.'] },
      }, 422),
    ]
    const fetchMock = vi.fn((url, options) => {
      if (url.endsWith('/login')) requestTokens.push(options.headers.get('X-CSRF-TOKEN'))
      return Promise.resolve(responses.shift())
    })
    vi.stubGlobal('fetch', fetchMock)

    await initializeSession()
    await expect(signIn({ email: 'player@example.test', password: 'wrong' })).rejects.toMatchObject({
      status: 422,
    })

    expect(requestTokens).toEqual(['stale-token', 'fresh-token'])
  })

  it('calls owner dashboard, planning, walk-in, block, review, and notification endpoints', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({})))
    vi.stubGlobal('fetch', fetchMock)

    await getOwnerDashboard({ club: 3, from: '2030-01-01', to: '2030-01-31' })
    await getOwnerPlanning({ club: 3, date: '2030-01-02' })
    await createOwnerBooking({
      court_id: 7,
      date: '2030-01-02',
      start_time: '10:00',
      customer_name: 'Client',
      customer_phone: '23123456',
    })
    await createCourtBlock(7, { date: '2030-01-02', start_time: '12:00', end_time: '13:00' })
    await getOwnerReviews({ court: 7, page: 2, per_page: 12 })
    await replyToOwnerReview(12, 'Merci pour votre retour.')
    await getNotifications()
    await readNotifications([4, 5])

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      expect.stringContaining('/owner/dashboard?club=3&from=2030-01-01&to=2030-01-31'),
      expect.stringContaining('/owner/planning?club=3&date=2030-01-02'),
      expect.stringContaining('/owner/bookings'),
      expect.stringContaining('/owner/courts/7/blocks'),
      expect.stringContaining('/owner/reviews?court=7&page=2&per_page=12'),
      expect.stringContaining('/owner/reviews/12/reply'),
      expect.stringContaining('/notifications'),
      expect.stringContaining('/notifications/read'),
    ])
    expect(JSON.parse(fetchMock.mock.calls[2][1].body).customer_phone).toBe('23123456')
    expect(JSON.parse(fetchMock.mock.calls[7][1].body)).toEqual({ ids: [4, 5] })
  })

  it('calls filtered owner booking lists and court activation endpoints', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({})))
    vi.stubGlobal('fetch', fetchMock)

    await markOwnerBookingPaid(43)
    await markOwnerBookingNoShow(44)
    await getOwnerBookings({ status: 'confirmed', q: '23123456', per_page: 24 })
    await getOwnerBookings({ booking: 45 })
    await setOwnerCourtActive(3, 7, false)

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      expect.stringContaining('/owner/bookings/43/mark-paid'),
      expect.stringContaining('/owner/bookings/44/mark-no-show'),
      expect.stringContaining('/owner/bookings?status=confirmed&q=23123456&per_page=24'),
      expect.stringContaining('/owner/bookings?booking=45'),
      expect.stringContaining('/owner/clubs/3/courts/7/active'),
    ])
    expect(JSON.parse(fetchMock.mock.calls[4][1].body)).toEqual({ is_active: false })
  })

  it('marks an individual match player paid', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ message: 'Paiement enregistré.' })))
    vi.stubGlobal('fetch', fetchMock)

    await markOwnerMatchPlayerPaid(43, 82)

    expect(fetchMock.mock.calls[0][0]).toContain('/owner/bookings/43/players/82/mark-paid')
    expect(fetchMock.mock.calls[0][1].method).toBe('POST')
  })

  it('sends allow-open-matches settings for clubs and onboarding rules', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ message: 'OK' })))
    vi.stubGlobal('fetch', fetchMock)

    await saveOwnerClub({ name: 'Club test', allow_open_matches: false }, 4)
    await saveOwnerOnboardingStep(3, {
      cancellation_hours: 24,
      default_payment_mode: 'on_site',
      allow_open_matches: true,
    })

    expect(JSON.parse(fetchMock.mock.calls[0][1].body).allow_open_matches).toBe(false)
    expect(JSON.parse(fetchMock.mock.calls[1][1].body).allow_open_matches).toBe(true)
    expect(fetchMock.mock.calls[0][0]).toContain('/owner/clubs/4')
    expect(fetchMock.mock.calls[1][0]).toContain('/owner/onboarding/step/3')
  })

  it('calls the player dashboard endpoint', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ next_booking: null }))
    vi.stubGlobal('fetch', fetchMock)

    await getPlayerDashboard()

    expect(fetchMock.mock.calls[0][0]).toContain('/player/dashboard')
    expect(fetchMock.mock.calls[0][1].credentials).toBe('include')
  })

  it('calls the favorites and review endpoints', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ favorites: [], review: {} })))
    vi.stubGlobal('fetch', fetchMock)

    await getFavorites()
    await addFavorite(7)
    await removeFavorite(7)
    await createReview(21, { rating: 5, comment: 'Très bien.' })
    await updateReview(13, { rating: 4, comment: 'Modifié.' })
    await deleteReview(13)

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      expect.stringContaining('/favorites'),
      expect.stringContaining('/clubs/7/favorite'),
      expect.stringContaining('/clubs/7/favorite'),
      expect.stringContaining('/bookings/21/review'),
      expect.stringContaining('/reviews/13'),
      expect.stringContaining('/reviews/13'),
    ])
    expect(fetchMock.mock.calls.map(([, options]) => options.method || 'GET')).toEqual([
      'GET', 'POST', 'DELETE', 'POST', 'PUT', 'DELETE',
    ])
    expect(JSON.parse(fetchMock.mock.calls[3][1].body)).toEqual({ rating: 5, comment: 'Très bien.' })
  })

  it('sends player match scope and filters to the matches endpoint', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [] }))
    vi.stubGlobal('fetch', fetchMock)

    await getMatches({
      scope: 'mine',
      sport: 3,
      city: 2,
      date: '2030-01-02',
      level: 'intermediate',
    })

    expect(fetchMock.mock.calls[0][0]).toContain(
      '/matches?scope=mine&sport=3&city=2&date=2030-01-02&level=intermediate',
    )
  })

  it('sends player booking tabs and filters to the bookings endpoint', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [] }))
    vi.stubGlobal('fetch', fetchMock)

    await getBookings({
      tab: 'cancelled',
      club: 3,
      sport: 2,
      from: '2030-01-01',
      to: '2030-01-31',
      page: 2,
      per_page: 10,
    })

    expect(fetchMock.mock.calls[0][0]).toContain(
      '/bookings?tab=cancelled&club=3&sport=2&from=2030-01-01&to=2030-01-31&page=2&per_page=10',
    )
  })

  it('filters owner bookings by the notification booking id', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: [] }))
    vi.stubGlobal('fetch', fetchMock)

    await getOwnerBookings({ booking: 42, page: 1 })

    expect(fetchMock.mock.calls[0][0]).toContain('/owner/bookings?booking=42&page=1')
  })

  it('unwraps the complete owner court list, including inactive courts', async () => {
    const courts = [
      { id: 7, club_id: 3, is_active: true },
      { id: 8, club_id: 3, is_active: false },
    ]
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({
      courts: { data: courts },
      sports: [{ id: 1, name: 'Tennis' }],
    }))
    vi.stubGlobal('fetch', fetchMock)

    await expect(getOwnerCourts(3)).resolves.toEqual({
      data: courts,
      sports: [{ id: 1, name: 'Tennis' }],
    })
    expect(fetchMock.mock.calls[0][0]).toContain('/owner/clubs/3/courts')
  })

  it('uploads a court photo as multipart form data', async () => {
    const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ message: 'Photo mise à jour.' }))
    vi.stubGlobal('fetch', fetchMock)
    const image = new File(['image'], 'court.webp', { type: 'image/webp' })

    await uploadOwnerCourtPhoto(3, 7, image)

    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toContain('/owner/clubs/3/courts/7/photo')
    expect(options.method).toBe('POST')
    expect(options.body).toBeInstanceOf(FormData)
    expect(options.body.get('photo')).toBe(image)
    expect(options.headers.get('Content-Type')).toBeNull()
  })

  it('calls the owner onboarding endpoints and sends photos as multipart form data', async () => {
    const fetchMock = vi.fn().mockImplementation(() => Promise.resolve(jsonResponse({ current_step: 2 })))
    vi.stubGlobal('fetch', fetchMock)
    const image = new File(['image'], 'club.png', { type: 'image/png' })

    await getOwnerOnboarding()
    await saveOwnerOnboardingStep(1, { name: 'Club TN' })
    await uploadOwnerOnboardingPhoto('logo', image)
    await deleteOwnerOnboardingPhoto(17)
    await publishOwnerOnboarding()

    expect(fetchMock.mock.calls.map(([url]) => url)).toEqual([
      expect.stringContaining('/owner/onboarding'),
      expect.stringContaining('/owner/onboarding/step/1'),
      expect.stringContaining('/owner/onboarding/photos'),
      expect.stringContaining('/owner/onboarding/photos/17'),
      expect.stringContaining('/owner/onboarding/publish'),
    ])
    expect(fetchMock.mock.calls[1][1].method).toBe('PUT')
    expect(JSON.parse(fetchMock.mock.calls[1][1].body)).toEqual({ name: 'Club TN' })
    expect(fetchMock.mock.calls[2][1].body).toBeInstanceOf(FormData)
    expect(fetchMock.mock.calls[2][1].body.get('kind')).toBe('logo')
    expect(fetchMock.mock.calls[2][1].headers.get('Content-Type')).toBeNull()
  })
})
