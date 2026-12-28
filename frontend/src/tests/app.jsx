import { StrictMode } from 'react'
import { render } from '@testing-library/react'

const success = (data, meta) => ({ status: 200, body: { success: true, message: 'OK', data, ...(meta ? { meta } : {}) } })
const failure = (status, message, errors = {}) => ({ status, body: { success: false, message, errors } })
export const reply = { success, failure }

export const page = (rows) => success(rows, { current_page: 1, last_page: 1, per_page: 15, total: rows.length, from: 1, to: rows.length })

export const ADMIN_PERMISSIONS = [
  'users.view', 'users.invite', 'users.update', 'users.export', 'roles.view', 'roles.update', 'role_requests.review', 'activity_logs.view', 'login_history.view',
]

export function makeUser(role, permissions = [], extra = {}) {
  return { id: 1, name: 'Rahim Uddin', email: 'rahim@example.test', role, role_label: role, permissions, status: 'active', email_verified: true, ...extra }
}

const ALL = ['organization.view', 'organization.update', 'organization.archive', 'organization.transfer', 'members.view', 'members.invite', 'members.update', 'members.remove', 'departments.manage', 'teams.manage', 'settings.manage']
const ORG_PERMISSIONS = {
  owner: ALL,
  admin: ALL.filter((p) => !['organization.archive', 'organization.transfer'].includes(p)),
  member: ['organization.view', 'members.view'],
}

/** An organization as GET /organizations/{id} returns it; role null = platform administrator. */
export function makeOrganization(id, name, role) {
  const manages = ['owner', 'admin'].includes(role)
  return {
    id, name, code: `ORG-${id}`, organization_type: 'university', organization_type_label: 'University', description: null, email: null, phone: null, website: null,
    address: null, city: null, country: 'BD', status: 'active', logo_url: null, has_owner: true, my_role: role, my_role_label: role, is_member: !!role,
    permissions: ORG_PERMISSIONS[role] ?? ['organization.view', 'organization.update', 'organization.archive', 'members.view'], can_create_teams: manages, head_of: [],
    preferences: { timezone: 'UTC', language: 'en', date_format: 'DD/MM/YYYY', number_format: 'comma_dot', water_unit: 'mg/L', soil_sediment_unit: 'mg/kg' },
  }
}
/** The same organization in GET /auth/organizations. */
export const membership = ({ id, name, code, status, logo_url, my_role, my_role_label = my_role, is_member = true }) => ({ id, name, code, status, logo_url, role: my_role, role_label: my_role_label, is_member })

/** A project as GET /projects/{id} returns it. can: what the person may do. */
export const makeProject = (id, name, extra = {}, can = {}) => ({
  id, name, project_code: `MI-2026-00${id}`, summary: null, description: null, research_type: 'monitoring', environments: ['surface_water'], target_metals: [1], keywords: [], start_date: '2026-01-01', end_date: '2026-12-31',
  funding_source: null, grant_number: null, status: 'active', status_before_archive: null, version: 1, manager: { id: 1, name: 'Rahim Uddin' }, managers: [{ id: 1, name: 'Rahim Uddin' }], members_count: 1,
  progress: { achieved: 0, counted: 0, dropped: 0, percent: null }, objectives: [], study_area: null, next_milestones: [], milestones_count: { total: 0, done: 0, overdue: 0 }, recent_activity: [],
  missing: [], has_active_manager: true, next_statuses: [], my_role: 'manager', today: '2026-06-15', ...extra,
  can: { update: false, delete: false, change_status: false, archive: false, restore: false, manage_members: false, name_manager: false, duplicate: false, ...can },
})

const DEFAULTS = {
  'GET /auth/organizations': success({ current_organization_id: null, organizations: [], support_visit: null }),
  'GET /research/summary': success({ projects: 0, sampling_sites: 0, samples: 0, measurements: 0, analyses: 0, reports: 0, datasets: 0, tasks: 0, unread_notifications: 0 }),
  'GET /research/overview': success({
    months: Array.from({ length: 12 }, (_, i) => ({ month: `2026-${String(i + 1).padStart(2, '0')}`, samples: i, results: i * 2 })),
    results: { sign_off: 0, review: 0, approved: 0, flagged: 0, rejected: 0 }, samples: { collected: 0, in_transit: 0, received: 0, in_analysis: 0, analyzed: 0, rejected: 0, archived: 0 }, metals: null, projects: [],
  }),
  'GET /tasks': page([]),
  'GET /projects': page([]),
  'GET /sites/points': page([]),
  'GET /spatial-analyses': page([]),
  'GET /broadcasting/config': success({ live: null }),
  'GET /reviews': success({ measurements: [], reports: [] }),
  'GET /notifications': page([]),
  'PUT /auth/organizations/current': success({}),
  'GET /users': page([]),
  'GET /users/summary': success({ users: { total: 3, by_role: {}, by_status: { active: 2 } }, pending_role_requests: 0, open_invitations: 0, failed_logins_24h: 0 }),
  'GET /activity-logs': page([]),
  'GET /auth/login-history': page([]),
  'GET /auth/role-requests': success({ requests: [], requestable_roles: [] }),
}

/**
 * Renders the real app at a path. Only the network is replaced: `api.on` sets the
 * answer of "METHOD /path", `api.calls` lists what the app requested.
 * user = null: nobody is signed in.
 */
export async function renderApp(path, user, routes = {}) {
  const answers = { ...DEFAULTS, 'GET /auth/me': user ? success({ user }) : failure(401, 'Please log in to continue.'), ...routes }
  const calls = []
  const held = {}
  document.cookie = 'XSRF-TOKEN=test'

  const { api } = await import('../lib/api.js')
  const axios = (await import('axios')).default
  const adapter = async (config) => {
    const key = `${config.method.toUpperCase()} ${config.url.replace(/\?.*/, '')}`
    calls.push({ key, org: config.headers['X-Organization-Id'] ?? null, signal: config.signal, params: config.params, data: typeof config.data === 'string' ? JSON.parse(config.data) : config.data })
    if (config.url.includes('csrf-cookie')) return { status: 204, data: null, headers: {}, config }
    await held[key]
    // A successful login changes who /auth/me returns, as on the real server.
    if (key === 'POST /auth/login' && answers[key]?.status === 200) answers['GET /auth/me'] = answers[key]
    const answer = answers[key] ?? failure(404, `No test answer for ${key}`)
    const { status, body } = typeof answer === 'function' ? answer(config) : answer
    if (config.signal?.aborted) throw new axios.CanceledError(null, config)
    const response = { status, data: body, headers: {}, config }
    if (status >= 400) throw new axios.AxiosError(body.message, 'ERR', config, null, response)
    return response
  }
  api.defaults.adapter = adapter
  axios.defaults.adapter = adapter

  window.history.replaceState(null, '', path)
  const [{ createBrowserRouter, RouterProvider }, { default: App }] = await Promise.all([import('react-router-dom'), import('../App.jsx')])
  const { restoreSession } = await import('../auth.js')
  restoreSession() // like main.jsx
  render(<StrictMode><RouterProvider router={createBrowserRouter([{ path: '*', element: <App /> }])} /></StrictMode>)
  /** Keeps answers of a request back until the returned function is called. */
  const hold = (key) => {
    let release
    held[key] = new Promise((resolve) => { release = resolve })
    return release
  }
  return { calls, hold, on: (key, answer) => { answers[key] = answer } }
}

/** Adds everything that a page inside one organization needs. */
export const inOrganization = (org, routes = {}) => ({
  'GET /auth/organizations': success({ current_organization_id: org.id, organizations: [membership(org)], support_visit: null }),
  [`GET /organizations/${org.id}`]: success({ organization: org }),
  ...routes,
})
