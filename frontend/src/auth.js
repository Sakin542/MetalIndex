// Front-end-only session until Laravel Sanctum is connected.
// The profile (from registration) survives logout; the session does not. Passwords are never stored.
import { useSyncExternalStore } from 'react'

const SESSION = 'metalindex.session'
const PROFILE = 'metalindex.profile'

const ROLE_LABEL = {
  researcher: 'Researcher',
  lab_analyst: 'Laboratory Analyst',
  project_manager: 'Project Manager',
  reviewer: 'Reviewer',
  viewer: 'Viewer',
}

const read = (k) => {
  try {
    return JSON.parse(localStorage.getItem(k))
  } catch {
    return null
  }
}

let session = read(SESSION)
const listeners = new Set()
const emit = () => listeners.forEach((l) => l())

export function getUser() {
  return session
}

export function useUser() {
  return useSyncExternalStore(
    (cb) => {
      listeners.add(cb)
      return () => listeners.delete(cb)
    },
    () => session,
  )
}

function save(user) {
  localStorage.setItem(PROFILE, JSON.stringify(user))
  localStorage.setItem(SESSION, JSON.stringify(user))
  session = user
  emit()
  return user
}

/** Sign in after register (full details) or login (email only). */
export function signIn({ name, email, role, organization }) {
  const profile = read(PROFILE)
  const same = profile?.email?.toLowerCase() === email.toLowerCase()
  return save({
    name: name || (same && profile.name) || email.split('@')[0],
    email,
    role: ROLE_LABEL[role] || (same && profile.role) || 'Researcher',
    organization: organization || (same && profile.organization) || '',
  })
}

export function updateUser(patch) {
  if (session) save({ ...session, ...patch })
}

export function signOut() {
  localStorage.removeItem(SESSION)
  session = null
  emit()
}
