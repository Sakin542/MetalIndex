// Roles, statuses and permission helpers. The API decides what is allowed on
// every request; the frontend only uses this to show or hide menus and buttons.

export const ROLES = [
  ['admin', 'Administrator'],
  ['project_manager', 'Project Manager'],
  ['researcher', 'Researcher'],
  ['lab_analyst', 'Laboratory Analyst'],
  ['viewer', 'Viewer'],
]
export const roleLabel = (slug) => ROLES.find(([value]) => value === slug)?.[1] ?? slug ?? 'No role'

/** value -> [label, badge tone] */
export const USER_STATUS = {
  active: ['Active', 'green'],
  pending: ['Pending', 'yellow'],
  suspended: ['Suspended', 'orange'],
  deactivated: ['Deactivated', 'red'],
}
export const INVITATION_STATUS = {
  pending: ['Open', 'blue'],
  accepted: ['Accepted', 'green'],
  expired: ['Expired', 'orange'],
  cancelled: ['Cancelled', 'gray'],
}
export const REQUEST_STATUS = {
  pending: ['Waiting', 'yellow'],
  approved: ['Approved', 'green'],
  rejected: ['Rejected', 'red'],
}
export const LOGIN_FAILURE = {
  invalid_credentials: 'Wrong email or password',
  locked_out: 'Too many attempts',
  unverified: 'Email not verified',
  suspended: 'Account suspended',
  deactivated: 'Account deactivated',
}

/** True if the user has any of the permissions (or none is needed). */
export function can(user, ...permissions) {
  return permissions.length === 0 || permissions.some((p) => user?.permissions?.includes(p))
}

export function formatDate(iso, withTime = true) {
  if (!iso) return '–'
  return new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', ...(withTime ? { timeStyle: 'short' } : {}) })
}

/** role_changed -> Role changed */
export function humanize(key) {
  const text = String(key ?? '').replace(/[._]/g, ' ')
  return text.charAt(0).toUpperCase() + text.slice(1)
}
