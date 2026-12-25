import { describe, expect, test } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ADMIN_PERMISSIONS, makeUser, renderApp, reply } from './app.jsx'

const admin = makeUser('admin', ADMIN_PERMISSIONS)
const TARGET = {
  id: 7, name: 'Karim Ali', email: 'karim@example.test', email_verified: true, role: 'viewer', role_label: 'Viewer', status: 'active', created_at: '2026-12-01T10:00:00Z',
  abilities: { update: false, assignRole: true, activate: true, suspend: true, deactivate: true, forceLogout: true, sendPasswordReset: true },
}
const ROLES = {
  roles: [
    { slug: 'admin', name: 'Administrator', users_count: 1, permissions: ['users.view'], is_default: true, locked_on: ['users.view'], locked_off: [] },
    { slug: 'viewer', name: 'Viewer', users_count: 2, permissions: ['projects.view'], is_default: true, locked_on: [], locked_off: ['users.view'] },
  ],
  groups: [
    { key: 'users', label: 'Users', permissions: [{ slug: 'users.view', name: 'View users', description: 'See the list', is_available: true, available_in_step: 6 }] },
    { key: 'projects', label: 'Projects', permissions: [{ slug: 'projects.view', name: 'View projects', description: 'See projects', is_available: false, available_in_step: 9 }] },
  ],
}

describe('user details', () => {
  test('suspending needs a reason and sends it', async () => {
    const app = await renderApp('/dashboard/users/7', admin, { 'GET /users/7': reply.success(TARGET), 'POST /users/7/suspend': reply.success(TARGET) })
    await userEvent.click(await screen.findByRole('button', { name: 'Suspend' }))
    const dialog = screen.getByRole('dialog')
    expect(dialog.textContent).toMatch(/signed out of all devices/i)

    await userEvent.click(within(dialog).getByRole('button', { name: 'Suspend account' }))
    expect(dialog.textContent).toMatch(/give a reason/i)
    expect(app.calls.some((c) => c.key === 'POST /users/7/suspend')).toBe(false)

    await userEvent.type(within(dialog).getByLabelText(/^reason/i), 'Left the institute')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Suspend account' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(app.calls.find((c) => c.key === 'POST /users/7/suspend').data).toEqual({ reason: 'Left the institute', suspended_until: null })
  })

  test('making someone administrator asks for the current password', async () => {
    await renderApp('/dashboard/users/7', admin, { 'GET /users/7': reply.success(TARGET) })
    await userEvent.click(await screen.findByRole('button', { name: 'Change role' }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).queryByLabelText(/current password/i)).toBeNull()
    await userEvent.selectOptions(within(dialog).getByRole('combobox'), 'admin')
    expect(within(dialog).getByLabelText(/current password/i)).toBeTruthy()
  })

  test('hides actions the API does not allow', async () => {
    const none = Object.fromEntries(Object.keys(TARGET.abilities).map((k) => [k, false]))
    await renderApp('/dashboard/users/7', admin, { 'GET /users/7': reply.success({ ...TARGET, abilities: none }) })
    await screen.findByRole('heading', { name: 'Karim Ali' })
    expect(screen.queryByRole('button', { name: /suspend|deactivate|change role|sign out everywhere/i })).toBeNull()
  })
})

describe('permission matrix', () => {
  test('locks protected permissions and names what changes before saving', async () => {
    const app = await renderApp('/dashboard/roles', admin, { 'GET /roles': reply.success(ROLES), 'PUT /roles/viewer/permissions': reply.success(null) })
    const locked = await screen.findByRole('checkbox', { name: 'View users: Administrator' })
    expect(locked.disabled).toBe(true)
    expect(screen.getByText(/coming later/i)).toBeTruthy()

    await userEvent.click(screen.getByRole('checkbox', { name: 'View projects: Viewer' }))
    await userEvent.click(screen.getByRole('button', { name: 'Save changes for Viewer' }))
    const dialog = screen.getByRole('dialog')
    expect(dialog.textContent).toMatch(/no longer: View projects/)
    await userEvent.type(within(dialog).getByLabelText(/current password/i), 'secret')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save permissions' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(app.calls.find((c) => c.key === 'PUT /roles/viewer/permissions').data).toEqual({ permissions: [], loaded_permissions: ['projects.view'], current_password: 'secret' })
  })
})

describe('invitation link', () => {
  test('shows the invited address and removes the token from the address bar', async () => {
    const app = await renderApp('/accept-invitation#token=abc123', null, {
      'POST /auth/invitations/lookup': reply.success({ email: 'new@example.test', role_label: 'Researcher', expires_at: '2027-01-01T00:00:00Z' }),
    })
    expect(await screen.findByText('new@example.test')).toBeTruthy()
    expect(app.calls.find((c) => c.key === 'POST /auth/invitations/lookup').data).toEqual({ token: 'abc123' })
    expect(window.location.hash).toBe('')
  })

  test('explains an invalid link', async () => {
    await renderApp('/accept-invitation#token=old', null, { 'POST /auth/invitations/lookup': reply.failure(410, 'This invitation has expired.') })
    expect((await screen.findByRole('alert')).textContent).toMatch(/expired/)
  })
})

test('a dialog closes with Escape and gives focus back', async () => {
  await renderApp('/dashboard/users/7', admin, { 'GET /users/7': reply.success(TARGET) })
  const opener = await screen.findByRole('button', { name: 'Suspend' })
  await userEvent.click(opener)
  expect(screen.getByRole('dialog').contains(document.activeElement)).toBe(true)
  await userEvent.keyboard('{Escape}')
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(document.activeElement).toBe(opener)
})

test('all other devices can be signed out even when none is listed', async () => {
  const app = await renderApp('/dashboard/security', makeUser('viewer'), {
    'GET /auth/devices': reply.success([{ id: 'a', device: 'Edge on Windows', ip_address: '127.0.0.1', last_active_at: '2026-12-25T10:00:00Z', is_current: true }]),
    'DELETE /auth/devices': reply.success(null),
  })
  await userEvent.click(await screen.findByRole('button', { name: /sign out all others/i }))
  await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Sign out' }))
  await waitFor(() => expect(app.calls.some((c) => c.key === 'DELETE /auth/devices')).toBe(true))
})

test('a photo is loaded once, however often it is shown', async () => {
  const user = { ...TARGET, photo_url: '/users/7/photo?v=1' }
  const app = await renderApp('/dashboard/users/7', admin, { 'GET /users/7': reply.success(user), 'GET /users': reply.success([user], { current_page: 1, last_page: 1, total: 1, from: 1, to: 1 }), 'GET /users/7/photo': { status: 200, body: new Blob(['x']) } })
  await screen.findByRole('heading', { name: 'Karim Ali' })
  await userEvent.click(screen.getByRole('link', { name: 'All users' }))
  await screen.findByRole('link', { name: /Karim Ali/ })
  expect(app.calls.filter((c) => c.key === 'GET /users/7/photo')).toHaveLength(1)
})

describe('role choice at registration', () => {
  test('offers every role but administrator and sends the choice', async () => {
    const app = await renderApp('/register', null, {
      'GET /meta/countries': reply.success([{ code: 'BD', name: 'Bangladesh' }]),
      'POST /auth/register': reply.success({ user: makeUser('viewer'), authenticated: true }),
    })
    const role = await screen.findByLabelText(/^role/i)
    expect(within(role).getAllByRole('option').slice(1).map((o) => o.textContent)).toEqual(['Viewer', 'Laboratory Analyst', 'Researcher', 'Project Manager'])
    expect(screen.queryByText(/new accounts start with/i)).toBeNull()

    await userEvent.click(screen.getByRole('button', { name: 'Create Account' }))
    expect(screen.getByText('Select your role.')).toBeTruthy()

    await userEvent.type(screen.getByLabelText(/full name/i), 'Karim Ali')
    await userEvent.type(screen.getByLabelText(/email address/i), 'karim@example.test')
    await userEvent.type(screen.getByLabelText(/^password/i), 'StrongPassword123!')
    await userEvent.type(screen.getByLabelText(/confirm password/i), 'StrongPassword123!')
    await userEvent.type(screen.getByLabelText(/organization/i), 'River Lab')
    const country = screen.getByLabelText(/country/i)
    await userEvent.selectOptions(country, 'BD')
    await userEvent.selectOptions(role, 'researcher')
    expect(screen.getByText(/administrator approves/i)).toBeTruthy()
    await userEvent.click(screen.getByRole('button', { name: 'Create Account' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'POST /auth/register')?.data.requested_role).toBe('researcher'))
  })

  test('a request of an unverified user cannot be approved yet', async () => {
    const row = { id: 3, user: { id: 7, name: 'Karim Ali', email: 'karim@example.test', email_verified: false }, current_role_label: 'Viewer', requested_role_label: 'Researcher', reason: 'Chosen at registration.', status: 'pending', created_at: '2026-12-01T10:00:00Z' }
    await renderApp('/dashboard/role-requests', admin, { 'GET /role-requests': reply.success([row]) })
    expect((await screen.findByRole('button', { name: 'Approve' })).disabled).toBe(true)
    expect(screen.getByRole('button', { name: 'Reject' }).disabled).toBe(false)
    expect(screen.getByText(/email not verified/i)).toBeTruthy()
  })
})
