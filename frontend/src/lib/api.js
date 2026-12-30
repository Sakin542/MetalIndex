// Reusable client for the MetalIndex Laravel API (Sanctum cookie authentication).
//
// - withCredentials: the browser sends the HttpOnly session cookie. Nothing about
//   the session is ever stored in localStorage.
// - XSRF: Laravel sets the XSRF-TOKEN cookie (GET /sanctum/csrf-cookie); axios copies
//   it into the X-XSRF-TOKEN header of every request.
// - X-Organization-Id: the organization of this tab (src/lib/workspace.js).
import axios from 'axios'
import { currentOrganization, workspaceSignal } from './workspace.js'

const API_URL = import.meta.env.VITE_API_URL || '/api/v1'

// /sanctum/csrf-cookie lives on the API's origin, outside /api/v1.
const ORIGIN = /^https?:\/\//.test(API_URL) ? new URL(API_URL).origin : ''

export const api = axios.create({
  baseURL: API_URL,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  timeout: 20000,
})

let csrfReady = null

/** Fetches the XSRF-TOKEN cookie once (again after logout or a 419). */
export function ensureCsrfCookie(force = false) {
  if (force || !csrfReady) {
    csrfReady = axios
      .get(`${ORIGIN}/sanctum/csrf-cookie`, { withCredentials: true })
      .catch((e) => {
        csrfReady = null
        throw e
      })
  }
  return csrfReady
}

const listeners = new Set()

/** Called with the API's message whenever it answers 401 (session gone or account blocked). */
export function onUnauthenticated(fn) {
  listeners.add(fn)
  return () => listeners.delete(fn)
}

const forbiddenListeners = new Set()

/** Called whenever the API answers 403 to a signed-in user. */
export function onForbidden(fn) {
  forbiddenListeners.add(fn)
  return () => forbiddenListeners.delete(fn)
}

const problemListeners = new Set()

/** Called when the API says that the organization of this tab cannot be used any more. */
export function onOrganizationProblem(fn) {
  problemListeners.add(fn)
  return () => problemListeners.delete(fn)
}

api.interceptors.request.use(async (config) => {
  // The pages of one organization name it in the address; the API wants the same one in the header.
  // Field work belongs to the organization in which it was collected, whatever this tab shows.
  const organization = config.organizationId ?? /^\/organizations\/(\d+)/.exec(config.url ?? '')?.[1] ?? currentOrganization()
  if (organization) config.headers['X-Organization-Id'] = String(organization)
  // Requests about the own account go on when the organization changes, all others are cancelled.
  if (!config.url?.startsWith('/auth/') && !config.organizationId) config.signal = config.signal ? AbortSignal.any([config.signal, workspaceSignal()]) : workspaceSignal()

  const method = (config.method || 'get').toLowerCase()
  if (!['get', 'head', 'options'].includes(method)) await ensureCsrfCookie()
  return config
})

api.interceptors.response.use(
  (response) => response,
  async (error) => {
    const { response, config } = error
    // 419: CSRF token expired (e.g. the session timed out). Refresh it and retry once.
    if (response?.status === 419 && config && !config._retried) {
      config._retried = true
      await ensureCsrfCookie(true)
      return api(config)
    }
    if (response?.status === 401 && !config?.skipAuthRedirect) listeners.forEach((fn) => fn(response.data?.message))
    const code = response?.data?.code
    if (['organization_not_found', 'organization_suspended'].includes(code) && config?.headers?.['X-Organization-Id'] === String(currentOrganization())) {
      problemListeners.forEach((fn) => fn(code))
    }
    if (response?.status === 403) forbiddenListeners.forEach((fn) => fn())
    return Promise.reject(error)
  },
)

/**
 * Normalises any failed request into { status, message, errors } for forms.
 * `errors` maps field names to their first message.
 */
export function apiError(error) {
  const status = error?.response?.status ?? 0
  const body = error?.response?.data
  const errors = Object.fromEntries(Object.entries(body?.errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)]))

  let message = body?.message
  if (!message) {
    message = status === 0 ? 'Cannot reach the MetalIndex server. Check your connection and that the API is running.' : 'Something went wrong. Please try again.'
  }
  if (status === 422 && Object.keys(errors).length) message = Object.values(errors)[0] || message

  return { status, message, errors }
}
