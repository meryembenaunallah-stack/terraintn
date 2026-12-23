const currentHost = typeof window !== 'undefined' ? window.location.hostname : 'localhost'
const currentProtocol = typeof window !== 'undefined' ? window.location.protocol : 'http:'
const apiBase = (import.meta.env.VITE_API_URL || `${currentProtocol}//${currentHost}:8000/api/v1`).replace(/\/$/, '')
let csrfToken = ''

async function request(path, options = {}) {
  const headers = new Headers(options.headers || {})
  const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData
  headers.set('Accept', 'application/json')
  if (options.body && !isFormData) headers.set('Content-Type', 'application/json')
  if (csrfToken && options.method && options.method !== 'GET') {
    headers.set('X-CSRF-TOKEN', csrfToken)
  }

  const url = `${apiBase}${path}`
  const requestOptions = {
    ...options,
    headers,
    credentials: 'include',
  }
  let response = await fetch(url, requestOptions)

  if (response.status === 419 && options.method && options.method !== 'GET') {
    const csrfResponse = await fetch(`${apiBase}/csrf-token`, {
      headers: { Accept: 'application/json' },
      credentials: 'include',
    })
    if (!csrfResponse.ok) {
      throw new Error('Impossible de renouveler la session. Rechargez la page et réessayez.')
    }
    const session = await csrfResponse.json()
    csrfToken = session.token
    headers.set('X-CSRF-TOKEN', csrfToken)
    response = await fetch(url, requestOptions)
  }

  const data = await response.json()

  if (!response.ok) {
    const error = new Error(data.message || 'Une erreur est survenue.')
    error.status = response.status
    error.errors = data.errors || {}
    throw error
  }

  return data
}

export async function initializeSession() {
  const { token } = await request('/csrf-token')
  csrfToken = token
  try {
    return (await request('/user')).user
  } catch (error) {
    if (error.status === 401) return null
    throw error
  }
}

export const getReferenceData = () => request('/reference-data')

export const getHome = () => request('/home')

export function getCourts(filters = {}) {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined && value !== false) {
      query.set(key, String(value))
    }
  })
  return request(`/courts${query.size ? `?${query}` : ''}`)
}

export function getCourt(id, date, bookingId = null) {
  const query = new URLSearchParams({ date })
  if (bookingId) query.set('booking_id', bookingId)
  return request(`/courts/${id}?${query}`)
}

async function authenticate(path, credentials) {
  const result = await request(path, {
    method: 'POST',
    body: JSON.stringify(credentials),
  })
  const session = await request('/csrf-token')
  csrfToken = session.token
  return result
}

export const signIn = (credentials) => authenticate('/login', credentials)

export const signUp = (details) => authenticate('/register', details)

export async function signOut() {
  const result = await request('/logout', { method: 'POST' })
  const session = await request('/csrf-token')
  csrfToken = session.token
  return result
}

export const getBookings = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/bookings${query.size ? `?${query}` : ''}`)
}

export const updateProfile = (profile) => request('/profile', {
  method: 'PATCH',
  body: JSON.stringify(profile),
})

export const updatePassword = (password) => request('/password', {
  method: 'PUT',
  body: JSON.stringify(password),
})

export const updateBooking = (id, details) => request(`/bookings/${id}`, {
  method: 'PUT',
  body: JSON.stringify(details),
})

export const cancelBooking = (id, details = null) => request(`/bookings/${id}`, {
  method: 'DELETE',
  ...(details ? { body: JSON.stringify(details) } : {}),
})

export const getMatches = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/matches${query.size ? `?${query}` : ''}`)
}

export const getPlayerDashboard = () => request('/player/dashboard')

export const createOrUpdateMatch = (bookingId, details) => request(`/bookings/${bookingId}/match`, {
  method: 'POST',
  body: JSON.stringify(details),
})

export const closeMatch = (bookingId) => request(`/bookings/${bookingId}/match`, { method: 'DELETE' })

export const reopenMatch = (bookingId) => request(`/bookings/${bookingId}/match/reopen`, { method: 'POST' })

export const makeMatchSolo = (bookingId) => request(`/bookings/${bookingId}/match/solo`, { method: 'POST' })

export const regenerateMatchInviteCode = (bookingId) => request(`/bookings/${bookingId}/match/invite-code`, {
  method: 'POST',
})

export const joinMatch = (bookingId) => request(`/matches/${bookingId}/players`, { method: 'POST' })

export const leaveMatch = (bookingId) => request(`/matches/${bookingId}/players`, { method: 'DELETE' })

export const getMatchInvite = (code) => request(`/matches/invite/${encodeURIComponent(code)}`)

export const joinMatchInvite = (code) => request(`/matches/invite/${encodeURIComponent(code)}/players`, {
  method: 'POST',
})

export const getPlayerInvitations = (page = 1) => request(
  `/player/invitations${page > 1 ? `?page=${encodeURIComponent(page)}` : ''}`
)

export const inviteToMatch = (bookingId, emails, message) => request(`/bookings/${bookingId}/match/invitations`, {
  method: 'POST',
  body: JSON.stringify({
    emails: Array.isArray(emails) ? emails : [emails],
    ...(message ? { message } : {}),
  }),
})

export const sendMatchInvitation = (bookingId, emails, message = null) => inviteToMatch(bookingId, emails, message)

export const acceptInvitation = (id) => request(`/invitations/${id}/accept`, {
  method: 'POST',
})

export const acceptMatchInvitation = (invitationId) => acceptInvitation(invitationId)

export const declineInvitation = (id) => request(`/invitations/${id}/decline`, {
  method: 'POST',
})

export const declineMatchInvitation = (invitationId) => declineInvitation(invitationId)

export const createReview = (bookingId, details) => request(`/bookings/${bookingId}/review`, {
  method: 'POST',
  body: JSON.stringify(details),
})

export const updateReview = (reviewId, details) => request(`/reviews/${reviewId}`, {
  method: 'PUT',
  body: JSON.stringify(details),
})

export const deleteReview = (reviewId) => request(`/reviews/${reviewId}`, { method: 'DELETE' })

export const getFavorites = () => request('/favorites')

export const addFavorite = (clubId) => request(`/clubs/${clubId}/favorite`, { method: 'POST' })

export const removeFavorite = (clubId) => request(`/clubs/${clubId}/favorite`, { method: 'DELETE' })

export const getOwnerClubs = () => request('/owner/clubs')

export const getOwnerOnboarding = () => request('/owner/onboarding')

export const saveOwnerOnboardingStep = (step, details = {}) => request(`/owner/onboarding/step/${step}`, {
  method: 'PUT',
  body: JSON.stringify(details),
})

export const uploadOwnerOnboardingPhoto = (kind, file) => {
  const body = new FormData()
  body.set('kind', kind)
  body.set('file', file)
  return request('/owner/onboarding/photos', { method: 'POST', body })
}

export const deleteOwnerOnboardingPhoto = (photoId) => request(`/owner/onboarding/photos/${photoId}`, {
  method: 'DELETE',
})

export const publishOwnerOnboarding = () => request('/owner/onboarding/publish', {
  method: 'POST',
})

export const saveOwnerClub = (club, id) => request(`/owner/clubs${id ? `/${id}` : ''}`, {
  method: id ? 'PUT' : 'POST',
  body: JSON.stringify(club),
})

export const deleteOwnerClub = (id) => request(`/owner/clubs/${id}`, { method: 'DELETE' })

export async function getOwnerCourts(clubId) {
  const result = await request(`/owner/clubs/${clubId}/courts`)
  return { ...result.courts, sports: result.sports }
}

export const saveOwnerCourt = (clubId, court, id) => request(`/owner/clubs/${clubId}/courts${id ? `/${id}` : ''}`, {
  method: id ? 'PUT' : 'POST',
  body: JSON.stringify(court),
})

export const uploadOwnerCourtPhoto = (clubId, courtId, file) => {
  const body = new FormData()
  body.set('photo', file)
  return request(`/owner/clubs/${clubId}/courts/${courtId}/photo`, { method: 'POST', body })
}

export const deleteOwnerCourt = (clubId, courtId) => request(`/owner/clubs/${clubId}/courts/${courtId}`, { method: 'DELETE' })

export const getOwnerBookings = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/owner/bookings${query.size ? `?${query}` : ''}`)
}

export const markOwnerBookingPaid = (bookingId) => request(`/owner/bookings/${bookingId}/mark-paid`, {
  method: 'POST',
})

export const markOwnerMatchPlayerPaid = (bookingId, playerId) => request(
  `/owner/bookings/${bookingId}/players/${playerId}/mark-paid`,
  { method: 'POST' },
)

export const markOwnerBookingNoShow = (bookingId) => request(`/owner/bookings/${bookingId}/mark-no-show`, {
  method: 'POST',
})

export const getOwnerDashboard = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/owner/dashboard${query.size ? `?${query}` : ''}`)
}

export const getOwnerPlanning = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/owner/planning${query.size ? `?${query}` : ''}`)
}

export const createOwnerBooking = (details) => request('/owner/bookings', {
  method: 'POST',
  body: JSON.stringify(details),
})

export const createCourtBlock = (courtId, details) => request(`/owner/courts/${courtId}/blocks`, {
  method: 'POST',
  body: JSON.stringify(details),
})

export const deleteCourtBlock = (courtId, blockId) => request(`/owner/courts/${courtId}/blocks/${blockId}`, {
  method: 'DELETE',
})

export const setOwnerCourtActive = (clubId, courtId, is_active) => request(`/owner/clubs/${clubId}/courts/${courtId}/active`, {
  method: 'PATCH',
  body: JSON.stringify({ is_active }),
})

export const getOwnerReviews = (filters = {}) => {
  const query = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value !== '' && value !== null && value !== undefined) query.set(key, String(value))
  })
  return request(`/owner/reviews${query.size ? `?${query}` : ''}`)
}

export const replyToOwnerReview = (reviewId, owner_reply) => request(`/owner/reviews/${reviewId}/reply`, {
  method: 'PUT',
  body: JSON.stringify({ owner_reply }),
})

export const getNotifications = (page = 1) => request(`/notifications?page=${page}`)

export const readNotifications = (ids = null) => request('/notifications/read', {
  method: 'POST',
  body: JSON.stringify(ids ? { ids } : { all: true }),
})

export const bookCourt = (details) => request('/bookings', {
  method: 'POST',
  body: JSON.stringify(details),
})
