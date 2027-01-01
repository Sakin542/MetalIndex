// Browser tests of the metals against a running test copy. METALS.md says how to start them.
// node e2e/metals.mjs            all of them
// node e2e/metals.mjs offline    only these
import assert from 'node:assert/strict'
import { ANALYST, api, BASE, closeAll, desk, enterOrganization, manager, MANAGER, RESEARCHER, shots } from './kit.mjs'

const OWNER = process.env.E2E_OWNER ?? 'owner@example.test'
const VIEWER = process.env.E2E_VIEWER ?? 'viewer@example.test'
const OUTSIDER = process.env.E2E_OUTSIDER ?? 'outsider@example.test'
const at = async (page, path) => { await page.goto(`${BASE}/dashboard/${path}`); await page.getByText('Live', { exact: true }).first().waitFor({ timeout: 20000 }) }
const dialog = (page) => page.getByRole('dialog')

/** How long after the answer of the server the other person sees it. */
const times = []
async function measured(what, page, url, act, seen) {
  const answer = page.waitForResponse((r) => r.request().method() !== 'GET' && r.url().includes(url) && r.ok()).then(() => performance.now())
  const shown = seen().then(() => performance.now())
  await act()
  const ms = Math.round(await shown - await answer)
  times.push([what, ms])
  assert.ok(ms < 2000, `${what}: seen after ${ms} ms`)
}

/** Made up for the test, a form of lead: a real name would say something about the real metal. */
let count = 0
const invented = () => { const id = `${Date.now().toString(36).slice(-4)}${count++}`; return { symbol: `T${id}`, name: `Test form ${id}` } }
const body = (values) => ({
  type: 'metal', name_bn: null, chemical_group: null, parent_id: 1, default_units: { groundwater: { unit: 'mg/L', basis: null } }, values: [], reason: 'Browser test', confirm_similar: true, state: 'active', ...values,
})
const add = async (values) => api(await manager(), 'POST', '/organization-metals', body({ ...invented(), ...values }))
const project = async () => (await api(await manager(), 'GET', '/projects')).find((p) => p.status === 'active')?.id ?? assert.fail('The manager needs an active project with the researcher and the analyst in it.')

const tests = {
  async 'added and confirmed: the other person sees it without a refresh'() {
    const metal = invented()
    const { page: r } = await desk(RESEARCHER)
    await at(r, 'metals')
    const { page: m } = await desk(MANAGER)
    await m.goto(`${BASE}/dashboard/metals/new`)
    await m.getByLabel('A form of a metal', { exact: false }).check()
    await m.getByLabel(/^Form of/).selectOption({ label: 'Lead (Pb)' })
    await m.getByLabel(/^Symbol/).fill(metal.symbol)
    await m.getByLabel(/^Name/).fill(metal.name)
    await m.getByLabel(/^Reason/).fill('Browser test')
    await measured('Metal added, seen in the list', m, '/organization-metals', () => m.getByRole('button', { name: 'Add metal' }).click(), () => r.getByRole('link', { name: metal.name, exact: true }).waitFor())
    await m.waitForURL(/metals\/\d+$/)
    const id = m.url().match(/\d+$/)[0]
    await r.getByRole('link', { name: metal.name, exact: true }).click()
    await r.getByText('Not verified', { exact: true }).first().waitFor()
    assert.equal(await m.getByRole('button', { name: /^Confirm:/ }).count(), 0, 'nobody confirms their own metal')
    const { page: o } = await desk(OWNER)
    await at(o, `metals/${id}`)
    await o.getByRole('button', { name: /^Confirm:/ }).click()
    await measured('Confirmed, seen on the profile', o, '/verify', () => dialog(o).getByRole('button', { name: 'Confirm', exact: true }).click(), () => r.getByText('Verified by organization').first().waitFor())
  },

  async 'target metals, favourites and display units reach the others'() {
    const id = await project()
    const ctx = await manager()
    const path = `/projects/${id}/target-metals`
    const before = await api(ctx, 'GET', path)
    const save = async (metal_ids) => api(ctx, 'PUT', path, { metal_ids, version: (await api(ctx, 'GET', path)).project.version, confirm_removal: true })
    await save([1, 2])
    const { page: r } = await desk(RESEARCHER)
    await at(r, `projects/${id}/target-metals`)
    const { page: m } = await desk(MANAGER)
    await at(m, `projects/${id}/target-metals`)
    await m.getByRole('button', { name: 'Change target metals' }).click()
    await m.getByLabel('Mercury (Hg)').check()
    await measured('Target metal added, seen in the project', m, '/target-metals', () => m.getByRole('button', { name: 'Save target metals' }).click(), () => r.getByRole('link', { name: 'Mercury (Hg)' }).waitFor())
    await save(before.metals.map((x) => x.id))

    const { page: o, ctx: owner } = await desk(OWNER)
    const lead = await api(owner, 'GET', '/organization-metals/1')
    await api(owner, 'PUT', '/organization-metals/1/settings', { is_favourite: false, display_units: {}, version: lead.settings.version })
    await at(r, 'metals')
    await at(o, 'metals/1')
    await measured('Favourite, seen in the list', o, '/settings', () => o.getByRole('button', { name: 'Favourite: Lead (Pb)' }).click(), () => r.getByRole('img', { name: 'Favourite of your organization' }).first().waitFor())
    await r.goto(`${BASE}/dashboard/measurements?search=Pb`)
    await r.getByText('mg/L').first().waitFor()
    await r.waitForTimeout(1500) // the list has no mark that says it is live
    await measured('Display unit, seen beside a result', o, '/settings', () => o.getByLabel('Unit to show for groundwater').selectOption({ label: 'µg/L' }), () => r.getByText(/^reported .* mg\/L$/).first().waitFor())
    const now = await api(owner, 'GET', '/organization-metals/1')
    await api(owner, 'PUT', '/organization-metals/1/settings', { is_favourite: false, display_units: {}, version: now.settings.version })
  },

  async 'archived while somebody has it in a form: they are told and keep what they typed'() {
    await project()
    const metal = await add()
    const { page: a } = await desk(ANALYST)
    await a.goto(`${BASE}/dashboard/measurements?new=1`)
    await dialog(a).getByLabel('Metal', { exact: true }).selectOption(String(metal.id))
    await dialog(a).getByLabel(/^Notes/).fill('Typed before')
    await a.waitForTimeout(1500)
    const { page: o } = await desk(OWNER)
    await at(o, `metals/${metal.id}`)
    await o.getByRole('button', { name: /^Archive:/ }).click()
    await dialog(o).getByLabel(/reason/i).fill('Browser test')
    await measured('Archived, seen in an open form', o, '/archive', () => dialog(o).getByRole('button', { name: 'Archive' }).click(), () => a.getByText(/was archived just now/).waitFor())
    assert.equal(await dialog(a).getByLabel(/^Notes/).inputValue(), 'Typed before')
    await dialog(a).getByLabel('Metal', { exact: true }).selectOption('1')
    assert.equal(await dialog(a).locator(`option[value="${metal.id}"]`).count(), 0, 'it cannot be chosen again')
  },

  async 'two people change the same metal: the second one decides'() {
    const metal = await add()
    const [{ page: m }, { page: o, ctx: owner }] = [await desk(MANAGER), await desk(OWNER)]
    for (const page of [m, o]) { await page.goto(`${BASE}/dashboard/metals/${metal.id}/edit`); await page.getByLabel(/^Name/).waitFor() }
    await m.waitForTimeout(1500)
    await m.getByLabel(/^Name/).fill(`${metal.name} M`)
    await m.getByLabel(/^Chemical group/).fill('Typed by M')
    await m.getByLabel(/^Reason/).fill('Mine')
    await o.getByLabel(/^Name/).fill(`${metal.name} O`)
    await o.getByLabel(/^Reason/).fill('Theirs')
    await measured('Changed, seen in an open form', o, '/organization-metals/', () => o.getByRole('button', { name: 'Save' }).click(), () => m.getByText('Somebody else changed this metal just now.', { exact: false }).waitFor())
    await m.getByRole('button', { name: 'Save' }).click()
    await dialog(m).getByText('both of you changed it', { exact: false }).waitFor()
    assert.ok(await dialog(m).getByRole('button', { name: 'Use these choices' }).isDisabled())
    await dialog(m).getByLabel(`Saved now${metal.name} O`).check()
    await dialog(m).getByRole('button', { name: 'Use these choices' }).click()
    await m.getByRole('button', { name: 'Save' }).click()
    await m.waitForURL(/metals\/\d+$/)
    const now = await api(owner, 'GET', `/organization-metals/${metal.id}`)
    assert.deepEqual([now.name, now.chemical_group, now.version], [`${metal.name} O`, 'Typed by M', 3])
  },

  async 'offline: says so, and loads what was missed'() {
    const { page: r, ctx } = await desk(RESEARCHER)
    await at(r, 'metals')
    await ctx.setOffline(true)
    await r.getByText('Offline', { exact: true }).first().waitFor({ timeout: 45000 })
    const metal = await add()
    await ctx.setOffline(false)
    const from = performance.now()
    await r.getByRole('link', { name: metal.name, exact: true }).waitFor({ timeout: 45000 })
    times.push(['Loaded after the connection came back', Math.round(performance.now() - from)])
    await r.getByText('Live', { exact: true }).first().waitFor({ timeout: 60000 })
  },

  async 'who may not change or see a metal'() {
    const metal = await add()
    const { page: v } = await desk(VIEWER)
    await at(v, `metals/${metal.id}`)
    assert.equal(await v.getByRole('link', { name: 'Edit' }).count() + await v.getByRole('button', { name: /^(Confirm|Archive|Delete|Favourite):/ }).count(), 0)
    await v.goto(`${BASE}/dashboard/metals/new`)
    await v.getByText(/do not have|access/i).first().waitFor()
    const { page: x } = await desk(OUTSIDER)
    await at(x, 'metals')
    assert.equal(await x.getByText(metal.name).count(), 0)
    await x.goto(`${BASE}/dashboard/metals/${metal.id}`)
    await x.getByRole('heading', { name: 'Metal not found' }).waitFor()
  },
}

const wanted = process.argv.slice(2)
let failed = 0
await enterOrganization()
for (const [name, run] of Object.entries(tests)) {
  if (wanted.length && !wanted.some((word) => name.includes(word))) continue
  const from = Date.now()
  try { await run(); console.log(`ok    ${name} (${((Date.now() - from) / 1000).toFixed(1)} s)`) } catch (err) {
    failed += 1
    console.log(`FAIL  ${name}\n      ${String(err.message).split('\n').slice(0, 6).join('\n      ')}\n      ${err.stack.split('\n').find((l) => l.includes('metals.mjs')) ?? ''}`)
    if (process.env.E2E_SHOTS) await shots(process.env.E2E_SHOTS, `metals-${name.slice(0, 12).replace(/\W/g, '-')}`)
  }
}
for (const [what, ms] of times) console.log(`time  ${what}: ${ms} ms`)
await closeAll()
process.exit(failed ? 1 : 0)
