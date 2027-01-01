import { describe, expect, test, vi } from 'vitest'
import { act, cleanup, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ADMIN_PERMISSIONS, makeUser, renderApp, reply } from './app.jsx'

const menu = async () => {
  const nav = await screen.findByRole('navigation', { name: /dashboard/i })
  return within(nav).getAllByRole('link').map((a) => a.textContent.trim())
}
const OWN = ['Dashboard', 'My Organization', 'My Profile', 'Security']

describe('protected routes', () => {
  test('sends visitors to the login page', async () => {
    await renderApp('/dashboard/users', null)
    expect(await screen.findByRole('heading', { name: /welcome back/i })).toBeTruthy()
    expect(window.location.pathname).toBe('/login')
  })

  test('asks who is signed in only once for a visitor', async () => {
    const asked = (app) => app.calls.filter((c) => c.key === 'GET /auth/me').length
    const reload = async (user, routes) => {
      cleanup()
      vi.resetModules()
      return renderApp('/login', user, routes)
    }
    const first = await renderApp('/login', null)
    await waitFor(() => expect(localStorage.length).toBe(1))
    expect(asked(first)).toBe(1)

    const second = await reload(null, { 'POST /auth/login': reply.success({ user: makeUser('viewer') }) })
    await userEvent.type(await screen.findByLabelText(/email address/i), 'rahim@example.test')
    await userEvent.type(screen.getByLabelText(/^password/i), 'secret')
    expect(asked(second)).toBe(0)
    await userEvent.click(screen.getByRole('button', { name: 'Login' }))
    await screen.findByRole('navigation', { name: /dashboard/i })

    const third = await reload(makeUser('viewer'))
    await screen.findByRole('navigation', { name: /dashboard/i })
    expect(asked(third)).toBeGreaterThan(0)
  })

  test('asks again after a server problem', async () => {
    await renderApp('/login', null, { 'GET /auth/me': reply.failure(500, 'Server error') })
    await screen.findByRole('heading', { name: /welcome back/i })
    expect(localStorage.length).toBe(0)
  })

  test.each(['users', 'users/2', 'invitations', 'role-requests', 'roles', 'activity'])('shows Access denied to a viewer at /dashboard/%s and requests nothing', async (path) => {
    const app = await renderApp(`/dashboard/${path}`, makeUser('viewer', ['projects.view']))
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
    expect(app.calls.map((c) => c.key).filter((k) => /users|invitations|roles$|activity-logs/.test(k))).toEqual([])
  })

  test('opens the user list for someone with users.view', async () => {
    await renderApp('/dashboard/users', makeUser('admin', ADMIN_PERMISSIONS))
    expect(await screen.findByRole('heading', { name: 'Users' })).toBeTruthy()
    expect(await screen.findByText('No users found')).toBeTruthy()
  })

  test('keeps administration closed until the email address is verified', async () => {
    await renderApp('/dashboard/users', makeUser('admin', ADMIN_PERMISSIONS, { email_verified: false }))
    expect(await screen.findByText(/verify your email address first/i)).toBeTruthy()
    expect(await menu()).toEqual(OWN)
  })
})

describe('menu', () => {
  test('shows every administration page to an administrator', async () => {
    await renderApp('/dashboard', makeUser('admin', ADMIN_PERMISSIONS))
    expect(await menu()).toEqual(['Dashboard', 'My Organization', 'Users', 'Invitations', 'Role Requests', 'Roles & Permissions', 'Activity Log', 'My Profile', 'Security'])
  })

  test('shows only the own pages to someone without permissions', async () => {
    await renderApp('/dashboard', makeUser('viewer'))
    expect(await menu()).toEqual(OWN)
  })

  test.each(['project_manager', 'researcher', 'lab_analyst', 'viewer'])('adds the research pages a %s may open', async (role) => {
    await renderApp('/dashboard', makeUser(role, ['projects.view', 'samples.view', 'ai.predictions.run', 'role_requests.create']))
    expect(await menu()).toEqual(['Dashboard', 'My Organization', 'Projects', 'Tasks', 'Samples', 'Status board', 'Preservation rules', 'Scan', 'Batch scan', 'Check lists', 'Tracking board', 'Custody board', 'My custody', 'Transfers', 'Storage', 'Stock check', 'Disposal', 'Predictions', 'My Profile', 'Request a higher role', 'Security'])
  })

  test('follows permissions, not the role name', async () => {
    await renderApp('/dashboard', makeUser('viewer', ['activity_logs.view']))
    expect(await menu()).toContain('Activity Log')
    expect(await menu()).not.toContain('Users')
  })
})

describe('access removed during a session', () => {
  test('a suspended user lands on the login page with the reason', async () => {
    const app = await renderApp('/dashboard/profile', makeUser('viewer'))
    await screen.findByRole('heading', { name: 'My profile' })
    app.on('GET /auth/me', reply.failure(401, 'Your account is suspended. Contact an administrator.'))
    await act(async () => window.dispatchEvent(new Event('focus')))
    await waitFor(() => expect(window.location.pathname).toBe('/login'))
    expect(screen.getByRole('alert').textContent).toMatch(/your account is suspended/i)
  })

  test('an ended session says so on the login page', async () => {
    const app = await renderApp('/dashboard/profile', makeUser('viewer'))
    await screen.findByRole('heading', { name: 'My profile' })
    app.on('GET /auth/me', reply.failure(401, 'Please log in to continue.'))
    await act(async () => window.dispatchEvent(new Event('focus')))
    await waitFor(() => expect(window.location.pathname).toBe('/login'))
    expect(screen.getByRole('alert').textContent).toMatch(/session has ended/i)
  })

  test('a 403 reloads the permissions and shows Access denied', async () => {
    const forbidden = reply.failure(403, 'You do not have permission to do this.')
    const app = await renderApp('/dashboard', makeUser('admin', ADMIN_PERMISSIONS))
    await userEvent.click((await screen.findAllByRole('link', { name: 'Roles & Permissions' }))[0])
    app.on('GET /auth/me', reply.success({ user: makeUser('viewer') }))
    app.on('GET /users', forbidden)
    // The refresh is throttled; move past the last one.
    const now = Date.now()
    Date.now = () => now + 60000
    try {
      await userEvent.click(screen.getAllByRole('link', { name: 'Users' })[0])
      expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
      expect(await menu()).toEqual(OWN)
    } finally {
      Date.now = () => performance.timeOrigin + performance.now()
    }
  })

  test('an answer that arrives after logging out does not sign the user in again', async () => {
    const app = await renderApp('/dashboard/profile', makeUser('viewer'), { 'POST /auth/logout': reply.success(null) })
    await screen.findByRole('heading', { name: 'My profile' })
    const { refreshUser, logout } = await import('../auth.js')
    const release = app.hold('GET /auth/me')
    let late
    await act(async () => {
      late = refreshUser().catch(() => {})
      await logout()
    })
    await act(async () => {
      release()
      await late
    })
    expect(window.location.pathname).toBe('/login')
    expect(screen.queryByRole('heading', { name: 'My profile' })).toBeNull()
  })
})
