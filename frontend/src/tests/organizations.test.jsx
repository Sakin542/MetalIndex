import { describe, expect, test } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ADMIN_PERMISSIONS, makeOrganization, makeUser, membership, page, renderApp, reply } from './app.jsx'
import { orgDate } from '../lib/organizations.js'

const user = makeUser('viewer')
const platformAdmin = makeUser('admin', [...ADMIN_PERMISSIONS, 'organizations.view', 'organizations.create', 'organizations.update', 'organizations.delete'])
const RIVER = makeOrganization(1, 'River Institute', 'owner')
const SOIL = makeOrganization(2, 'Soil Lab', 'member')
const mine = (...organizations) => reply.success({ current_organization_id: organizations[0]?.id ?? null, organizations: organizations.map(membership), support_visit: null })
const person = (id, name, extra = {}) => ({ id, name, email: `${id}@river.test`, is_me: false, role: 'member', role_label: 'Member', status: 'active', department: null, can_update: true, can_remove: true, ...extra })

/** The API of one organization: /organizations/{id}/... */
const api = (org, extra = {}) => ({
  [`GET /organizations/${org.id}`]: reply.success({ organization: org }),
  [`GET /organizations/${org.id}/overview`]: reply.success({ members: 4, departments: 2, teams: 3, pending_invitations: org.my_role === 'member' ? null : 1 }),
  [`GET /organizations/${org.id}/activity`]: page([]),
  [`GET /organizations/${org.id}/members`]: page([]),
  [`GET /organizations/${org.id}/departments`]: page([]),
  [`GET /organizations/${org.id}/teams`]: page([]),
  [`GET /organizations/${org.id}/invitations`]: page([]),
  ...extra,
})
const tabs = async () => within(await screen.findByRole('navigation', { name: 'Organization' })).getAllByRole('link').map((a) => a.textContent)
const dialog = () => within(screen.getByRole('dialog'))

describe('finding the organization', () => {
  test('a user without an organization gets a clear page', async () => {
    await renderApp('/dashboard/organization', user)
    expect(await screen.findByRole('heading', { name: 'You are not in an organization yet' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: /switch organization/i })).toBeNull()
  })

  test('opens the organization last worked in', async () => {
    await renderApp('/dashboard/organization', user, { 'GET /auth/organizations': mine(RIVER, SOIL), ...api(RIVER) })
    expect(await screen.findByRole('heading', { name: 'Overview' })).toBeTruthy()
    expect(window.location.pathname).toBe('/dashboard/organizations/1')
  })

  test('another organization looks like one that does not exist', async () => {
    await renderApp('/dashboard/organizations/9', user, { 'GET /organizations/9': reply.failure(404, 'Organization not found.') })
    expect(await screen.findByRole('heading', { name: 'Organization not found' })).toBeTruthy()
  })
})

test('switching clears the old data at once and remembers the choice', async () => {
  const app = await renderApp('/dashboard/organizations/1/members', user, {
    'GET /auth/organizations': mine(RIVER, SOIL),
    'PUT /auth/organizations/current': reply.success({ current_organization_id: 2 }),
    ...api(RIVER, { 'GET /organizations/1/members': page([person(5, 'Karim River')]) }),
    ...api(SOIL, { 'GET /organizations/2/members': page([person(6, 'Salma Soil', { email: undefined, can_update: false, can_remove: false })]) }),
  })
  await screen.findByText('Karim River')
  const release = app.hold('GET /organizations/2')
  await userEvent.click(screen.getByRole('button', { name: /switch organization/i }))
  await userEvent.click(screen.getByRole('menuitemradio', { name: /Soil Lab/ }))
  expect(screen.queryByText('Karim River')).toBeNull()
  expect(window.location.pathname).toBe('/dashboard/organizations/2/members')
  release()
  expect(await screen.findByText('Salma Soil')).toBeTruthy()
  await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /auth/organizations/current')?.data).toEqual({ organization_id: 2 }))
})

describe('what a role sees', () => {
  test('an Owner has every page', async () => {
    await renderApp('/dashboard/organizations/1', user, { 'GET /auth/organizations': mine(RIVER), ...api(RIVER) })
    expect(await tabs()).toEqual(['Overview', 'Members', 'Invitations', 'Departments', 'Teams', 'Settings', 'Roles & Permissions'])
  })

  test('a Member has no management pages or buttons', async () => {
    const app = await renderApp('/dashboard/organizations/2/settings', user, { 'GET /auth/organizations': mine(SOIL), ...api(SOIL) })
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
    expect(await tabs()).toEqual(['Overview', 'Members', 'Departments', 'Teams', 'Roles & Permissions'])
    await userEvent.click(screen.getByRole('link', { name: 'Departments' }))
    await screen.findByText('No departments yet')
    expect(screen.queryByRole('button', { name: /new department/i })).toBeNull()
    expect(app.calls.some((c) => c.key.endsWith('/settings'))).toBe(false)
  })

  test('an archived organization says that it is read-only', async () => {
    const org = { ...RIVER, status: 'archived', permissions: ['organization.view', 'members.view'] }
    await renderApp('/dashboard/organizations/1/members', user, { 'GET /auth/organizations': mine(org), ...api(org) })
    expect((await screen.findByText(/is archived/i)).textContent).toMatch(/nothing can be changed/)
    expect(screen.queryByRole('button', { name: /invite/i })).toBeNull()
  })
})

describe('members', () => {
  const routes = (extra) => ({ 'GET /auth/organizations': mine(RIVER), ...api(RIVER, { 'GET /organizations/1/members': page([person(5, 'Karim Ali')]), ...extra }) })

  test('making someone an Owner asks for the password', async () => {
    const app = await renderApp('/dashboard/organizations/1/members', user, routes({ 'PUT /organizations/1/members/5/role': reply.success({}) }))
    await userEvent.click(await screen.findByRole('button', { name: 'Change role of Karim Ali' }))
    await userEvent.selectOptions(dialog().getByLabelText(/^Role/), 'owner')
    await userEvent.type(dialog().getByLabelText(/current password/i), 'secret')
    await userEvent.click(dialog().getByRole('button', { name: 'Change role' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /organizations/1/members/5/role')?.data).toEqual({ role: 'owner', current_password: 'secret' }))
  })

  test('removing asks first and shows why it is refused', async () => {
    await renderApp('/dashboard/organizations/1/members', user, routes({ 'DELETE /organizations/1/members/5': reply.failure(409, 'Karim Ali leads: Sediment. Choose a new leader first.') }))
    await userEvent.click(await screen.findByRole('button', { name: 'Remove Karim Ali' }))
    expect(dialog().getByText(/past work/i)).toBeTruthy()
    await userEvent.click(dialog().getByRole('button', { name: 'Remove member' }))
    expect((await dialog().findByRole('alert')).textContent).toMatch(/Sediment/)
  })
})

test('an invitation is sent with role and department', async () => {
  const app = await renderApp('/dashboard/organizations/1/invitations', user, {
    'GET /auth/organizations': mine(RIVER),
    ...api(RIVER, {
      'GET /organizations/1/departments': page([{ id: 3, name: 'Water', code: 'WAT', status: 'active', head: null, members_count: 0, teams_count: 0 }]),
      'GET /organizations/1/settings': reply.success({ settings: { default_member_role: 'member' } }),
      'POST /organizations/1/invitations': reply.success({ invitation: {}, email_sent: true }),
    }),
  })
  await userEvent.click(await screen.findByRole('button', { name: 'Invite member' }))
  await userEvent.type(dialog().getByLabelText(/email address/i), 'new@river.test')
  await userEvent.selectOptions(dialog().getByLabelText(/^Role/), 'admin')
  await dialog().findByRole('option', { name: 'Water' })
  await userEvent.selectOptions(dialog().getByLabelText(/department/i), '3')
  await userEvent.click(dialog().getByRole('button', { name: 'Send invitation' }))
  await waitFor(() => expect(app.calls.find((c) => c.key === 'POST /organizations/1/invitations')?.data).toEqual({ email: 'new@river.test', role: 'admin', department_id: 3 }))
})

test('a Team Leader can add people but not archive the team', async () => {
  const team = { id: 7, name: 'Sediment', description: null, research_focus: 'Lead', status: 'active', department: null, leader: { member_id: 1, name: 'Rahim Uddin' }, members_count: 1, can_edit: true, can_archive: false }
  await renderApp('/dashboard/organizations/2/teams/7', user, {
    'GET /auth/organizations': mine(SOIL),
    ...api(SOIL, {
      'GET /organizations/2/teams/7': reply.success({ team }),
      'GET /organizations/2/teams/7/members': page([person(1, 'Rahim Uddin', { is_me: true, team_role: 'leader' })]),
    }),
  })
  expect(await screen.findByRole('heading', { name: 'Sediment' })).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Add member' })).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Archive' })).toBeNull()
})

const FIELD = { field_gps_accuracy_m: null, field_keep_days: 7, field_second_signature: 'optional', field_reading_limits: { ph: { pH: [4, 10] } }, field_limits_source: null }
test('the field settings: no accuracy is invented, and the limits of a reading can be changed', async () => {
  const settings = { timezone: 'UTC', allowed_email_domains: [], ...FIELD }
  const admin = makeOrganization(1, 'River Institute', 'admin')
  const app = await renderApp('/dashboard/organizations/1/settings', user, { 'GET /auth/organizations': mine(admin), ...api(admin, { 'GET /organizations/1/settings': reply.success({ settings }), 'PUT /organizations/1/settings/field': reply.success({ settings }) }) })
  const form = within(await screen.findByRole('form', { name: 'Field work' }))
  expect(form.getByLabelText(/Required GPS accuracy/).value).toBe('')
  await userEvent.clear(form.getByLabelText('pH, highest'))
  await userEvent.type(form.getByLabelText('pH, highest'), '9.5')
  await userEvent.click(form.getByRole('button', { name: 'Save' }))
  await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /organizations/1/settings/field')?.data).toEqual({ ...FIELD, field_reading_limits: { ph: { pH: [4, '9.5'] } } }))
})

test('a Project Manager finds only the settings of field work', async () => {
  const member = makeOrganization(1, 'River Institute', 'member')
  const manager = { ...user, permissions: [...user.permissions, 'field.manage'] }
  const app = await renderApp('/dashboard/organizations/1/settings', manager, { 'GET /auth/organizations': mine(member), ...api(member, { 'GET /organizations/1/settings/field': reply.success({ settings: FIELD }), 'PUT /organizations/1/settings/field': reply.success({ settings: FIELD }) }) })
  const form = within(await screen.findByRole('form', { name: 'Field work' }))
  expect(screen.queryByRole('form', { name: 'Regional' })).toBeNull()
  await userEvent.type(form.getByLabelText(/Required GPS accuracy/), '15')
  await userEvent.click(form.getByRole('button', { name: 'Save' }))
  await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /organizations/1/settings/field')?.data.field_gps_accuracy_m).toBe(15))
})

test('only an Owner sees transfer and archive in the settings', async () => {
  const settings = { timezone: 'UTC', language: 'en', date_format: 'DD/MM/YYYY', number_format: 'comma_dot', water_unit: 'mg/L', soil_sediment_unit: 'mg/kg', allowed_email_domains: [], invitation_expiry_days: 7, default_member_role: 'member', ...FIELD }
  const admin = makeOrganization(1, 'River Institute', 'admin')
  const app = await renderApp('/dashboard/organizations/1/settings', user, {
    'GET /auth/organizations': mine(admin),
    ...api(admin, { 'GET /organizations/1/settings': reply.success({ settings }), 'PUT /organizations/1/settings': reply.success({ settings }) }),
  })
  const regional = within(await screen.findByRole('form', { name: 'Regional' }))
  expect(screen.queryByRole('button', { name: 'Transfer ownership' })).toBeNull()
  await userEvent.selectOptions(regional.getByLabelText(/language/i), 'bn')
  await userEvent.click(regional.getByRole('button', { name: 'Save' }))
  await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /organizations/1/settings')?.data).toEqual({ timezone: 'UTC', language: 'bn', date_format: 'DD/MM/YYYY', number_format: 'comma_dot' }))
})

describe('platform administrator', () => {
  test('sees organizations without an Owner and can assign one', async () => {
    const org = { ...makeOrganization(3, 'New Agency', null), has_owner: false }
    const app = await renderApp('/dashboard/organizations?owner=missing', platformAdmin, {
      'GET /organizations': page([org]), ...api(org), 'POST /organizations/3/owner': reply.success(null),
    })
    await userEvent.click(await screen.findByRole('button', { name: 'Assign Owner of New Agency' }))
    expect(app.calls.find((c) => c.key === 'GET /organizations').params).toMatchObject({ owner: 'missing' })
    await userEvent.type(dialog().getByLabelText(/email address/i), 'boss@agency.test')
    await userEvent.click(dialog().getByRole('button', { name: 'Assign Owner' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'POST /organizations/3/owner')?.data).toEqual({ email: 'boss@agency.test' }))
  })

  test('opens and manages an organization without being a member', async () => {
    const org = { ...makeOrganization(3, 'New Agency', 'owner'), my_role_label: 'Administrator', is_member: false }
    await renderApp('/dashboard/organizations', platformAdmin, { 'GET /organizations': page([org]), 'GET /auth/organizations': mine(org), ...api(org) })
    expect(await screen.findByRole('button', { name: 'Visit New Agency' })).toBeTruthy()
    await userEvent.click(screen.getByRole('link', { name: 'New Agency' }))
    const tabs = await screen.findByRole('navigation', { name: 'Organization' })
    expect(within(tabs).getByRole('link', { name: 'Settings' })).toBeTruthy()
    expect(screen.getAllByText('Administrator').length).toBeGreaterThan(0)
    expect(screen.queryByRole('button', { name: /leave organization/i })).toBeNull()
  })

  test('also opens a suspended one', async () => {
    const org = { ...makeOrganization(3, 'New Agency', 'owner'), is_member: false, status: 'suspended' }
    await renderApp('/dashboard/organizations/3', platformAdmin, { 'GET /auth/organizations': mine(org), ...api(org) })
    expect(await screen.findByRole('navigation', { name: 'Organization' })).toBeTruthy()
  })

  test('is asked to create the first organization when there is none', async () => {
    await renderApp('/dashboard/organization', platformAdmin, { 'GET /auth/organizations': mine() })
    expect(await screen.findByRole('heading', { name: 'There is no organization yet' })).toBeTruthy()
    expect(screen.getByRole('link', { name: 'Create an organization' }).getAttribute('href')).toBe('/dashboard/organizations')
  })

  test('the list is closed for everybody else', async () => {
    const app = await renderApp('/dashboard/organizations', user)
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
    expect(app.calls.some((c) => c.key === 'GET /organizations')).toBe(false)
  })
})

describe('accepting an invitation to an organization', () => {
  const lookup = (extra) => reply.success({ email: 'rahim@example.test', role_label: 'Member', organization: 'River Institute', has_account: true, expires_at: '2027-01-01T00:00:00Z', ...extra })

  test('someone with an account logs in on the same page and joins', async () => {
    const app = await renderApp('/accept-invitation#token=abc', null, {
      'POST /auth/invitations/lookup': lookup(),
      'POST /auth/login': reply.success({ user }),
      'POST /auth/invitations/join': reply.success({ organization_id: 1 }),
      'GET /auth/organizations': mine(RIVER),
      ...api(RIVER),
    })
    await userEvent.type(await screen.findByLabelText(/^password/i), 'secret')
    expect(screen.getByLabelText(/email address/i).value).toBe('rahim@example.test')
    await userEvent.click(screen.getByRole('button', { name: 'Login' }))
    await userEvent.click(await screen.findByRole('button', { name: 'Join River Institute' }))
    expect(await screen.findByRole('navigation', { name: 'Organization' })).toBeTruthy()
    expect(app.calls.find((c) => c.key === 'POST /auth/invitations/join').data).toEqual({ token: 'abc' })
  })

  test('another account is told to change the account', async () => {
    await renderApp('/accept-invitation#token=abc', user, { 'POST /auth/invitations/lookup': lookup({ email: 'other@example.test' }) })
    expect(await screen.findByText(/sent to another email address/i)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /^join/i })).toBeNull()
    expect(screen.getByRole('button', { name: /log out/i })).toBeTruthy()
  })

  test('a new person creates an account', async () => {
    await renderApp('/accept-invitation#token=abc', null, { 'POST /auth/invitations/lookup': lookup({ email: 'new@river.test', has_account: false }) })
    expect(await screen.findByText('River Institute')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Create Account' })).toBeTruthy()
  })
})

test('dates follow the format and time zone of the organization', () => {
  const late = '2026-12-25T20:30:00Z'
  expect(orgDate(late, { date_format: 'YYYY-MM-DD', timezone: 'Asia/Dhaka' }, true)).toBe('2026-12-26, 02:30')
  expect(orgDate(late, { date_format: 'DD MMM YYYY', timezone: 'UTC' })).toBe('25 Dec 2026')
  expect(orgDate(late, { date_format: 'MM/DD/YYYY', timezone: 'UTC' })).toBe('12/25/2026')
  expect(orgDate(null)).toBe('–')
})
