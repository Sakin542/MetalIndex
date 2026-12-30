// Organizations: labels, choices and helpers. As with src/lib/access.js, the API
// decides on every request; this only shows or hides pages and buttons.
import { can } from './access.js'

export const ORG_ROLES = [
  ['owner', 'Owner'],
  ['admin', 'Organization Admin'],
  ['department_head', 'Department Head'],
  ['member', 'Member'],
]
/** Everybody is invited with one of these; an Owner is appointed among the members. */
export const INVITE_ROLES = ORG_ROLES.slice(1)

export const ORG_TYPES = [
  ['university', 'University'],
  ['research_institute', 'Research institute'],
  ['laboratory', 'Laboratory'],
  ['government_organization', 'Government'],
  ['ngo', 'NGO'],
  ['private_research_organization', 'Company'],
]

/** value -> [label, badge tone] */
export const ORG_STATUS = { active: ['Active', 'green'], suspended: ['Suspended', 'orange'], archived: ['Archived', 'gray'] }
export const GROUP_STATUS = { active: ['Active', 'green'], archived: ['Archived', 'gray'] }
export const MEMBER_STATUS = { active: ['Active', 'green'], suspended: ['Suspended', 'orange'], left: ['Left', 'gray'], removed: ['Removed', 'red'] }
export const ROLE_TONE = { owner: 'purple', admin: 'blue', department_head: 'yellow', member: 'gray' }

export const LANGUAGES = [['en', 'English'], ['bn', 'বাংলা (Bangla)']]
const ZONES = [...new Set(['UTC', ...(Intl.supportedValuesOf?.('timeZone') ?? ['Asia/Dhaka'])])]
export const TIMEZONES = ZONES.map((zone) => [zone, zone.replaceAll('_', ' ')])
export const DATE_FORMATS = [['DD/MM/YYYY', '25/12/2026'], ['YYYY-MM-DD', '2026-12-25'], ['MM/DD/YYYY', '12/25/2026'], ['DD MMM YYYY', '25 Dec 2026']]
export const NUMBER_FORMATS = [['comma_dot', '1,234,567.89'], ['dot_comma', '1.234.567,89'], ['space_dot', '1 234 567.89'], ['south_asian', '12,34,567.89']]
export const WATER_UNITS = [['mg/L', 'mg/L'], ['ug/L', 'µg/L']]
export const SOIL_UNITS = [['mg/kg', 'mg/kg'], ['ug/kg', 'µg/kg']]

/** Whether the signed-in user holds this permission in the organization. */
export const orgCan = (org, permission) => org.permissions.includes(permission)

export const isPlatformAdmin = (user) => can(user, 'organizations.view')

/** Owner and Organization Admin; it stays true while the organization is read-only. */
export const runsOrganization = (org) => ['owner', 'admin'].includes(org.my_role)

/** A Project Manager of the organization changes the settings of field work, and no others. */
export const managesField = (org, user) => Boolean(org.my_role) && can(user, 'field.manage')

/** Who sees invitations, activity and the contact details of members. */
export const supervises = (org, user) => runsOrganization(org) || isPlatformAdmin(user)

/** A date in the format and time zone the organization chose. */
export function orgDate(iso, { date_format: format = 'DD/MM/YYYY', timezone = 'UTC' } = {}, withTime = false) {
  if (!iso) return '–'
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat('en-GB', { timeZone: timezone, day: '2-digit', month: format.includes('MMM') ? 'short' : '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
      .formatToParts(new Date(iso))
      .map(({ type, value }) => [type, value]),
  )
  const date = format.replace(/DD|M+|YYYY/g, (key) => ({ DD: parts.day, YYYY: parts.year })[key] ?? parts.month)
  return withTime ? `${date}, ${parts.hour}:${parts.minute}` : date
}
