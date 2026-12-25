// The organization this browser tab works in. This is the only place that holds it: src/lib/api.js
// adds it to every request, and changing it cancels the requests of the organization before.
// It is kept in sessionStorage, which every tab has for itself, so two tabs can work in two organizations.
import { useSyncExternalStore } from 'react'

const PREFIX = 'metalindex.tab.'
const key = (userId) => `${PREFIX}${userId}.organization`

let current = null
let controller = new AbortController()
const listeners = new Set()

function change(next) {
  // Nothing to cancel while the first organization is being chosen.
  if (current !== null) {
    controller.abort()
    controller = new AbortController()
  }
  current = next
  listeners.forEach((fn) => fn(next))
}

export const currentOrganization = () => current
export const workspaceSignal = () => controller.signal

/** Called with the new ID (or null) after the organization changed. */
export function onOrganizationChange(fn) {
  listeners.add(fn)
  return () => listeners.delete(fn)
}

export const useCurrentOrganization = () => useSyncExternalStore(onOrganizationChange, currentOrganization)

export function rememberedOrganization(userId) {
  try {
    return Number(sessionStorage.getItem(key(userId))) || null
  } catch {
    return null
  }
}

export function chooseOrganization(userId, id) {
  try {
    sessionStorage.setItem(key(userId), String(id))
  } catch {
    // Storage is blocked: the choice lasts until the page is loaded again.
  }
  if (id !== current) change(id)
}

/** On logging out, or when the user has left the organization. */
export function clearWorkspace() {
  try {
    Object.keys(sessionStorage).filter((k) => k.startsWith(PREFIX)).forEach((k) => sessionStorage.removeItem(k))
  } catch {
    // Storage is blocked: nothing was saved.
  }
  if (current !== null) change(null)
}
