// Authentication state, backed by the Laravel API (Sanctum session cookies).
//
// The signed-in user lives in memory only. On page load it is restored with
// GET /auth/me, which succeeds while the HttpOnly session cookie is valid.
import { useSyncExternalStore } from 'react'
import { api, ensureCsrfCookie, onForbidden, onUnauthenticated } from './lib/api.js'
import { clearDrafts } from './lib/drafts.js'
import { clearPhotos } from './lib/photos.js'
import { clearWorkspace, onOrganizationChange } from './lib/workspace.js'

// Photos and logos in memory belong to the organization before.
onOrganizationChange(clearPhotos)

// status: 'loading' until the first /auth/me answer, then 'ready'.
// ended: why the API ended a running session, shown on the login page.
let state = { status: 'loading', user: null, ended: null }
const listeners = new Set()

function set(patch) {
  state = { ...state, ...patch }
  listeners.forEach((l) => l())
}

/** API user -> the shape the dashboard uses (role is the display label). */
function toUser(u) {
  if (!u) return null
  return {
    ...u,
    roleKey: u.role,
    role: u.role_label,
    emailVerified: u.email_verified,
  }
}

// Counts sign-ins, sign-outs and profile changes, so that a slower, older answer
// of /auth/me cannot bring back a user who has logged out.
let changes = 0

// Remembers across page loads that the API said nobody is signed in. Only a hint:
// it holds no user data, and the API checks the session on every request anyway.
const VISITOR = 'metalindex.visitor'

function rememberVisitor(yes) {
  try {
    if (yes) localStorage.setItem(VISITOR, '1')
    else localStorage.removeItem(VISITOR)
  } catch {
    // Storage is blocked: the next page load asks the API.
  }
}

function isKnownVisitor() {
  try {
    return localStorage.getItem(VISITOR) === '1'
  } catch {
    return false
  }
}

/** What this tab kept for the user. Drafts of the old dashboard (src/data/store.js) stay in the browser. */
function forget() {
  clearPhotos()
  clearWorkspace()
}

function setUser(u) {
  changes += 1
  if (u) {
    rememberVisitor(false)
    clearDrafts(u.id) // of anybody else who used this browser
  } else forget()
  set({ status: 'ready', user: toUser(u), ended: null })
}

onUnauthenticated((message) => {
  // The generic message says "log in to continue"; a blocked account gets its own.
  if (!state.user) return
  changes += 1
  forget()
  set({ user: null, ended: /account/.test(message ?? '') ? message : 'Your session has ended. Please log in again.' })
})

// 403: an administrator may have changed the role or its permissions.
onForbidden(() => refreshAccess())

export function useAuth() {
  return useSyncExternalStore(
    (cb) => {
      listeners.add(cb)
      return () => listeners.delete(cb)
    },
    () => state,
  )
}

export const useUser = () => useAuth().user

let restoring = null

/** Restores the session on page load (once). A known visitor is not asked for: that would only log a 401. */
export function restoreSession() {
  if (!restoring && isKnownVisitor()) {
    setUser(null)
    restoring = Promise.resolve()
  }
  restoring ??= api
    .get('/auth/me', { skipAuthRedirect: true })
    .then(({ data }) => setUser(data.data.user))
    .catch((err) => {
      setUser(null)
      if (err.response?.status === 401) rememberVisitor(true)
    })
  return restoring
}

export async function register(values) {
  await ensureCsrfCookie()
  const { data } = await api.post('/auth/register', values)
  if (data.data.authenticated) setUser(data.data.user)
  return data
}

export async function login({ email, password, remember = false }) {
  await ensureCsrfCookie()
  const { data } = await api.post('/auth/login', { email, password, remember })
  setUser(data.data.user)
  return data
}

export async function logout() {
  changes += 1
  try {
    await api.post('/auth/logout', null, { skipAuthRedirect: true })
    rememberVisitor(true)
  } finally {
    clearDrafts() // an expired session keeps them for the same person
    setUser(null)
    // The session (and its CSRF token) was replaced: fetch a fresh token next time.
    ensureCsrfCookie(true).catch(() => {})
  }
}

export async function refreshUser() {
  const started = changes
  const { data } = await api.get('/auth/me')
  if (changes === started) setUser(data.data.user)
  return state.user
}

let lastRefresh = 0

/** Picks up role and permission changes, at most every few seconds. */
export function refreshAccess(minInterval = 5000) {
  if (!state.user || Date.now() - lastRefresh < minInterval) return
  lastRefresh = Date.now()
  refreshUser().catch(() => {}) // a 401 is handled by onUnauthenticated
}

export async function updateProfile(values) {
  const { data } = await api.put('/auth/profile', values)
  setUser(data.data.user)
  return data
}

const updatesUser = (request) => request.then(({ data }) => {
  setUser(data.data.user)
  return data
})

export function uploadPhoto(file) {
  const form = new FormData()
  form.append('photo', file)
  return updatesUser(api.post('/auth/profile/photo', form))
}
export const removePhoto = () => updatesUser(api.delete('/auth/profile/photo'))
export const changeEmail = (values) => updatesUser(api.post('/auth/email', values))
export const cancelEmailChange = () => updatesUser(api.delete('/auth/email'))

export async function lookupInvitation(token) {
  const { data } = await api.post('/auth/invitations/lookup', { token }, { skipAuthRedirect: true })
  return data.data
}

export async function acceptInvitation(values) {
  await ensureCsrfCookie()
  return updatesUser(api.post('/auth/invitations/accept', values, { skipAuthRedirect: true }))
}

/** The signed-in user joins the organization of an invitation. Returns its ID. */
export async function joinOrganization(token) {
  const { data } = await api.post('/auth/invitations/join', { token })
  return data.data.organization_id
}

export async function changePassword(values) {
  const { data } = await api.put('/auth/change-password', values)
  return data
}

export async function resendVerification() {
  const { data } = await api.post('/auth/email/verification-notification')
  return data
}

/** Opens the signed link from the email ({ id, hash, expires, signature }); change: it confirms a new address. */
export async function verifyEmail({ id, hash, expires, signature }, change = false) {
  const { data } = await api.get(`/auth/email/${change ? 'change' : 'verify'}/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, {
    params: { expires, signature },
    skipAuthRedirect: true,
  })
  if (state.user) refreshUser().catch(() => {})
  return data
}

export async function forgotPassword(email) {
  const { data } = await api.post('/auth/forgot-password', { email })
  return data
}

export async function resetPassword(values) {
  const { data } = await api.post('/auth/reset-password', values)
  // The API signs out every session of the account after a reset.
  setUser(null)
  ensureCsrfCookie(true).catch(() => {})
  return data
}
