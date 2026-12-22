// Authentication state, backed by the Laravel API (Sanctum session cookies).
//
// The signed-in user lives in memory only. On page load it is restored with
// GET /auth/me, which succeeds while the HttpOnly session cookie is valid.
import { useSyncExternalStore } from 'react'
import { api, ensureCsrfCookie, onUnauthenticated } from './lib/api.js'

// status: 'loading' until the first /auth/me answer, then 'ready'.
let state = { status: 'loading', user: null }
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

const setUser = (u) => set({ status: 'ready', user: toUser(u) })

onUnauthenticated(() => {
  if (state.user) set({ user: null })
})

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

/** Restores the session on page load (once). */
export function restoreSession() {
  restoring ??= api
    .get('/auth/me', { skipAuthRedirect: true })
    .then(({ data }) => setUser(data.data.user))
    .catch(() => setUser(null))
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
  try {
    await api.post('/auth/logout', null, { skipAuthRedirect: true })
  } finally {
    setUser(null)
    // The session (and its CSRF token) was replaced: fetch a fresh token next time.
    ensureCsrfCookie(true).catch(() => {})
  }
}

export async function refreshUser() {
  const { data } = await api.get('/auth/me')
  setUser(data.data.user)
  return state.user
}

export async function updateProfile(values) {
  const { data } = await api.put('/auth/profile', values)
  setUser(data.data.user)
  return data
}

export async function changePassword(values) {
  const { data } = await api.put('/auth/change-password', values)
  return data
}

export async function resendVerification() {
  const { data } = await api.post('/auth/email/verification-notification')
  return data
}

/** Verifies the signed link from the email ({ id, hash, expires, signature }). */
export async function verifyEmail({ id, hash, expires, signature }) {
  const { data } = await api.get(`/auth/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, {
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
