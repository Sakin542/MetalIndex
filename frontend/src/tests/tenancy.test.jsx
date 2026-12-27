import { describe, expect, test } from 'vitest'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { ADMIN_PERMISSIONS, makeOrganization, makeProject, makeUser, membership, page, renderApp, reply } from './app.jsx'

const user = makeUser('researcher', ['projects.view', 'samples.view', 'samples.create'])
const RIVER = makeOrganization(1, 'River Institute', 'member')
const SOIL = makeOrganization(2, 'Soil Lab', 'member')
const list = (rows, current = rows[0]?.id ?? null, visit = null) => reply.success({ current_organization_id: current, organizations: rows.map(membership), support_visit: visit })
const org = (config) => config.headers['X-Organization-Id']
const both = {
  'GET /auth/organizations': list([RIVER, SOIL]),
  'GET /organizations/1': reply.success({ organization: RIVER }),
  'GET /organizations/2': reply.success({ organization: SOIL }),
  'GET /projects': (config) => page([org(config) === '1' ? makeProject(1, 'River project') : makeProject(2, 'Soil project')]),
}
const switchTo = async (name) => {
  await userEvent.click(screen.getByRole('button', { name: /switch organization/i }))
  await userEvent.click(screen.getByRole('menuitemradio', { name: new RegExp(name) }))
}
const tenantCalls = (app) => app.calls.filter((c) => !/auth\/|csrf/.test(c.key))

test('every request for data names the organization of this tab', async () => {
  const app = await renderApp('/dashboard/projects', user, both)
  await screen.findByText('River project')
  expect(tenantCalls(app).length).toBeGreaterThan(2)
  expect(tenantCalls(app).every((c) => c.org === '1')).toBe(true)
})

test('switching cancels running requests and shows only the new organization', async () => {
  const app = await renderApp('/dashboard/projects?search=river&page=2', user, both)
  await screen.findByText('River project')
  const release = app.hold('GET /projects')
  await userEvent.type(screen.getByRole('searchbox'), ' x')
  await waitFor(() => expect(app.calls.filter((c) => c.key === 'GET /projects' && c.params.search === 'river x')).toHaveLength(1))
  const running = app.calls.find((c) => c.params?.search === 'river x')
  await switchTo('Soil Lab')
  expect(running.signal.aborted).toBe(true)
  expect(screen.queryByText('River project')).toBeNull()
  release()
  expect(await screen.findByText('Soil project')).toBeTruthy()
  expect(window.location.search).toBe('')
  expect(app.calls.filter((c) => c.key === 'GET /projects').at(-1)).toMatchObject({ org: '2' })
})

test('this tab keeps its organization when another tab chose a different one', async () => {
  sessionStorage.setItem('metalindex.tab.1.organization', '2')
  const app = await renderApp('/dashboard/projects', user, both) // the server says 1, the choice of the other tab
  expect(await screen.findByText('Soil project')).toBeTruthy()
  expect(app.calls.filter((c) => c.key === 'GET /projects').every((c) => c.org === '2')).toBe(true)
})

test('logging out clears the choice but not old drafts in the browser', async () => {
  localStorage.setItem('metalindex.db', '{"projects":[1]}')
  await renderApp('/dashboard/projects', user, { ...both, 'POST /auth/logout': reply.success(null) })
  await screen.findByText('River project')
  expect(sessionStorage.length).toBe(1)
  await userEvent.click(screen.getByRole('button', { name: 'Account menu' }))
  await userEvent.click(screen.getByRole('menuitem', { name: 'Log out' }))
  await screen.findByRole('heading', { name: 'Welcome back' })
  expect(document.querySelector('form').textContent).not.toMatch(/logged out/i)
  await waitFor(() => expect(window.location.pathname).toBe('/login'))
  expect(sessionStorage.length).toBe(0)
  expect(localStorage.getItem('metalindex.db')).toBe('{"projects":[1]}')
})

describe('no data without a usable organization', () => {
  test('without any organization', async () => {
    const app = await renderApp('/dashboard/projects', user, { 'GET /auth/organizations': list([]) })
    expect(await screen.findByRole('heading', { name: 'You are not in an organization yet' })).toBeTruthy()
    expect(tenantCalls(app)).toEqual([])
  })

  test('in a suspended one, with a way to the other', async () => {
    const app = await renderApp('/dashboard/projects', user, { ...both, 'GET /auth/organizations': list([{ ...RIVER, status: 'suspended' }, SOIL]) })
    expect(await screen.findByRole('heading', { name: 'River Institute is suspended' })).toBeTruthy()
    expect(tenantCalls(app)).toEqual([])
    await userEvent.click(screen.getByRole('button', { name: 'Open Soil Lab' }))
    expect(await screen.findByText('Soil project')).toBeTruthy()
  })

  test('when the membership ends while working', async () => {
    const app = await renderApp('/dashboard/projects', user, both)
    await screen.findByText('River project')
    app.on('GET /auth/organizations', list([SOIL]))
    const gone = reply.failure(404, 'Organization not found.')
    gone.body.code = 'organization_not_found'
    app.on('GET /projects', gone)
    await userEvent.type(screen.getByRole('searchbox'), 'x')
    expect(await screen.findByRole('heading', { name: 'You no longer have access' })).toBeTruthy()
    expect(screen.queryByText('River project')).toBeNull()
    app.on('GET /projects', page([makeProject(2, 'Soil project')]))
    await userEvent.click(screen.getByRole('button', { name: 'Open Soil Lab' }))
    expect(await screen.findByText('Soil project')).toBeTruthy()
  })
})

describe('support visit', () => {
  const admin = makeUser('admin', [...ADMIN_PERMISSIONS, 'organizations.view', 'organizations.update', 'projects.view'])
  const visit = { organization: membership({ ...RIVER, my_role: undefined }), reason: 'Ticket 12: numbers look wrong', started_at: new Date().toISOString(), expires_at: new Date(Date.now() + 3600e3).toISOString() }

  test('needs a reason, then says clearly whose data is open', async () => {
    const app = await renderApp('/dashboard/organizations', admin, {
      ...both, 'GET /auth/organizations': list([]), 'GET /organizations': page([{ ...RIVER, my_role: null, members_count: 3 }]), 'POST /organizations/1/support-access': reply.success({}),
    })
    await userEvent.click(await screen.findByRole('button', { name: 'Visit River Institute' }))
    const dialog = within(screen.getByRole('dialog'))
    await userEvent.type(dialog.getByLabelText(/^Reason/), visit.reason)
    app.on('GET /auth/organizations', list([], null, visit))
    await userEvent.click(dialog.getByRole('button', { name: 'Start visit' }))
    expect(app.calls.find((c) => c.key === 'POST /organizations/1/support-access').data).toEqual({ reason: visit.reason })
    expect((await screen.findByText(/you are visiting/i)).textContent).toMatch(/River Institute.*read-only.*Ticket 12/)
  })

  test('a member of the organization needs none', async () => {
    await renderApp('/dashboard/organizations', admin, { ...both, 'GET /auth/organizations': list([RIVER]), 'GET /organizations': page([{ ...RIVER, members_count: 3 }, { ...SOIL, members_count: 1 }]) })
    await screen.findByRole('button', { name: 'Visit Soil Lab' })
    expect(screen.queryByRole('button', { name: 'Visit River Institute' })).toBeNull()
  })

  test('can be ended at any time', async () => {
    const app = await renderApp('/dashboard/projects', admin, { ...both, 'GET /auth/organizations': list([], null, visit), 'DELETE /support-access': reply.success(null), 'GET /organizations': page([]) })
    await screen.findByText('River project')
    app.on('GET /auth/organizations', list([]))
    await userEvent.click(screen.getByRole('button', { name: 'End visit' }))
    await waitFor(() => expect(screen.queryByText(/you are visiting/i)).toBeNull())
    expect(screen.queryByText('River project')).toBeNull()
    expect(app.calls.some((c) => c.key === 'DELETE /support-access')).toBe(true)
    await act(async () => {})
    expect(sessionStorage.length).toBe(0)
  })
})
