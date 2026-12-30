// Browser tests of Field Mode against a running test copy. FIELD.md says how to start them.
// node e2e/field.mjs            all of them
// node e2e/field.mjs photo gps  only these
import assert from 'node:assert/strict'
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { api, appStored, BASE, capture, closeAll, collect, desk, fillLogin, finish, HERE, makeVisit, manager, phone, phoneOnDisk, prepare, reasons, record, RESEARCHER, shots, step, synced, tab, takePhoto, waiting } from './kit.mjs'

const until = async (check, what, ms = 15000) => {
  const end = Date.now() + ms
  for (;;) {
    const found = await check()
    if (found) return found
    if (Date.now() > end) throw new Error(`Not in time: ${what}`)
    await new Promise((r) => { setTimeout(r, 40) })
  }
}
const collected = async (visit) => (await record(visit)).samples.filter((s) => s.status !== 'planned')
const openSite = (page) => page.getByRole('link', { name: /Next site|Go on at/ }).click()
const toVisit = (page, { visit }) => page.goto(`${BASE}/field/visits/${visit}`)
const skipRest = async (page) => {
  while (await page.getByRole('link', { name: /Next site|Go on at/ }).count()) {
    await openSite(page)
    await page.getByRole('button', { name: 'Skip this site' }).click()
    await page.getByRole('dialog').locator('textarea, input').first().fill('No access')
    await page.getByRole('dialog').getByRole('button', { name: 'Skip the site' }).click()
    await page.getByRole('dialog').waitFor({ state: 'detached' })
  }
}
const siteDone = async (page) => {
  const button = page.getByRole('button', { name: 'This site is done' })
  await button.waitFor() // the page before may still be open
  const at = page.url()
  await button.click()
  await page.waitForURL((url) => url.href !== at) // the button goes at once, the app goes on when it is written
}
/** One saved sample on the phone, seen from its site */
async function withSample(name, options = {}) {
  const v = await makeVisit(name, { sites: 1, ...options })
  const p = await phone()
  await prepare(p.page, v)
  await openSite(p.page)
  await collect(p.page)
  await synced(p.page)
  return { v, ...p }
}

const tests = {
  async 'a whole visit without a connection'() {
    const dir = await mkdtemp(join(tmpdir(), 'field-'))
    const v = await makeVisit('Offline', { photos: ['label'] })
    let { ctx, page } = await phoneOnDisk(dir)
    await fillLogin(page, RESEARCHER)
    await prepare(page, v, { start: false })
    await appStored(page)
    await ctx.setOffline(true)
    await page.reload()
    await page.getByRole('button', { name: 'Start the visit' }).click()
    await openSite(page)
    const change = { Photos: (p) => takePhoto(p, 'The label'), Notes: async (p) => { await p.getByRole('button', { name: 'Write a note' }).click(); await p.getByLabel(/^Note/).fill('নদীর পানি ঘোলা, bad smell'); await p.getByRole('button', { name: 'Done', exact: true }).click() } }
    await collect(page, { change })
    await siteDone(page)
    // The second sample is not finished when the browser is closed.
    await collect(page, { fieldId: 'F-2', save: false })
    const before = await waiting(page)
    await ctx.close()
    ;({ ctx, page } = await phoneOnDisk(dir, { offline: true }))
    await page.goto(`${BASE}/field?start=1`)
    await page.getByRole('heading', { name: 'Check and save' }).waitFor() // where it was left
    assert.equal(await waiting(page), before)
    await reasons(page)
    await page.getByRole('button', { name: 'Save sample' }).click()
    await siteDone(page)
    await toVisit(page, v)
    await page.getByRole('link', { name: 'Review and sign' }).first().click()
    await finish(page)
    const from = Date.now()
    await ctx.setOffline(false)
    await synced(page)
    const took = Date.now() - from
    const r = await record(v.visit)
    const samples = r.samples.filter((s) => s.status !== 'planned')
    assert.deepEqual(samples.map((s) => s.field_code).sort(), ['F-1', 'F-2'])
    assert.equal(new Set(samples.map((s) => s.sample_code)).size, 2)
    assert.equal(r.samples.length, 2)
    assert.equal(r.photos.length, 1)
    assert.equal(r.notes.filter((n) => n.body === 'নদীর পানি ঘোলা, bad smell').length, 1)
    assert.equal(r.signatures.length, 1)
    assert.ok(r.visit.locked_at)
    assert.ok(samples.every((s) => s.latitude && s.gps_source === 'gps' && Date.parse(s.received_at) > Date.parse(s.collected_at) - 60000))
    await ctx.close()
    await rm(dir, { recursive: true, force: true }).catch(() => {})
    return `${before} records and more, synced in ${took} ms`
  },

  async 'the connection is lost in the middle of a sync'() {
    const v = await makeVisit('Lost sync', { sites: 1 })
    const { ctx, page } = await phone()
    await prepare(page, v)
    await openSite(page)
    await synced(page)
    await ctx.setOffline(true)
    await collect(page)
    // The server saves the batch, and its answer never arrives.
    let lost = 0
    await page.route('**/api/v1/sync/batch', async (route) => {
      if (lost++ || !route.request().postDataJSON().items.length) return route.continue()
      await route.fetch()
      return route.abort('connectionreset')
    })
    await ctx.setOffline(false)
    await until(() => lost > 1, 'a second try', 30000)
    await synced(page)
    assert.equal((await collected(v.visit)).length, 1)
    assert.equal((await record(v.visit)).samples[0].containers.length, 1)
    await ctx.close()
  },

  async 'the same batch sent twice'() {
    const v = await makeVisit('Twice', { sites: 1 })
    const { ctx, page } = await phone()
    await prepare(page, v)
    await openSite(page)
    const batches = []
    page.on('request', (r) => { if (r.url().endsWith('/sync/batch') && r.postDataJSON().items.length) batches.push(r.postDataJSON()) })
    await collect(page)
    await synced(page)
    const before = await record(v.visit)
    // At the same time too: two answers to one request.
    for (const batch of batches) {
      const answers = await Promise.all([1, 2].map(() => api(ctx, 'POST', '/sync/batch', batch)))
      assert.ok(answers.every((a) => a.results.every((x) => x.status === 'saved')), JSON.stringify(answers[0].results))
    }
    const after = await record(v.visit)
    assert.equal(after.samples.length, before.samples.length)
    assert.equal(after.visit.revision, before.visit.revision)
    await ctx.close()
  },

  async 'the connection is lost in the middle of a photo'() {
    const { v, ctx, page } = await withSample('Lost photo')
    const pieces = []
    await page.route('**/api/v1/sync/photos/**', async (route) => {
      const at = Number(new URL(route.request().url()).searchParams.get('offset'))
      pieces.push(at)
      if (pieces.length === 2) { await route.fetch(); return route.abort('connectionreset') }
      return route.continue()
    })
    await takePhoto(page, 'Large')
    await until(() => pieces.length > 2, 'the upload goes on', 30000)
    await synced(page)
    const { photos } = await record(v.visit)
    assert.equal(photos.length, 1)
    assert.ok(pieces.length >= 3, 'the photo is sent in pieces')
    assert.equal(new Set(pieces).size, pieces.length, `no piece twice: ${pieces}`)
    await ctx.close()
    return `pieces from byte ${pieces.join(', ')}`
  },

  async 'two phones change the same sample'() {
    const { v, ctx, page } = await withSample('Two phones')
    const other = await phone()
    await prepare(other.page, v, { start: false })
    const edit = async (p, field, value) => {
      await toVisit(p, v)
      await p.getByRole('link', { name: /Go on at|Next site/ }).click()
      await p.getByRole('link', { name: /TST|-/ }).filter({ hasText: 'Surface water' }).first().click()
      await step(p, field === 'Field ID' ? 'What it is' : 'Who and how')
      await p.getByLabel(field).fill(value)
      await step(p, 'Check and save')
      await reasons(p)
      const why = p.getByLabel(/Why the sample is corrected/)
      if (await why.count()) await why.fill('Typing mistake')
      await p.getByRole('button', { name: 'Save sample' }).click()
    }
    // Different fields: both stay.
    await other.ctx.setOffline(true)
    await edit2(other.page, v, 'Weather', 'Rain')
    await edit(page, 'Field ID', 'A-1')
    await synced(page)
    await other.ctx.setOffline(false)
    await synced(other.page)
    let [s] = await collected(v.visit)
    assert.equal(s.field_code, 'A-1')
    const full = () => manager().then((c) => api(c, 'GET', `/samples/${s.id}`))
    assert.equal((await full()).weather, 'Rain')
    // The same field: the person chooses.
    await page.waitForTimeout(1500) // the first phone hears of the change
    await other.ctx.setOffline(true)
    await edit2(other.page, v, 'Field ID', 'C-1')
    await edit(page, 'Field ID', 'B-1')
    await synced(page)
    await other.ctx.setOffline(false)
    await tab(other.page, 'Sync')
    await other.page.getByText('Somebody else changed the same field').first().waitFor()
    ;[s] = await collected(v.visit)
    assert.equal(s.field_code, 'B-1', 'nothing is overwritten')
    await other.page.getByRole('button', { name: /On this phone\. Use this: ?C-1/ }).click()
    await synced(other.page)
    ;[s] = await collected(v.visit)
    assert.equal(s.field_code, 'C-1')
    await other.ctx.close()
    await ctx.close()

    // Without a connection a page cannot be loaded from the server, so this phone uses the links.
    async function edit2(p, visit, field, value) {
      await tab(p, 'Visits')
      await p.getByRole('button', { name: new RegExp(visit.name) }).click()
      await p.getByRole('link', { name: /1\. / }).click()
      await p.getByRole('link', { name: /Surface water/i }).click()
      await step(p, field === 'Field ID' ? 'What it is' : 'Who and how')
      await p.getByLabel(field).fill(value)
      await step(p, 'Check and save')
      await reasons(p)
      const why = p.getByLabel(/Why the sample is corrected/)
      if (await why.count()) await why.fill('Typing mistake')
      await p.getByRole('button', { name: 'Save sample' }).click()
    }
  },

  async 'two phones link the same label'() {
    const v = await makeVisit('Same label', { sites: 2 })
    const boss = await manager()
    await api(boss, 'POST', `/projects/${v.project}/label-batches`, { size: 'small', symbols: 'qr', fields: [], count: 2, request_key: crypto.randomUUID() })
    const [a, b] = [await phone(), await phone()]
    await prepare(a.page, v)
    await synced(a.page)
    await prepare(b.page, v, { start: false })
    const { free_codes: [code] } = await api(a.ctx, 'GET', `/visits/${v.visit}/offline-package?device=${crypto.randomUUID()}`)
    const link = async (p, site) => {
      await p.ctx.setOffline(true)
      await p.page.getByRole('link', { name: new RegExp(`^${site}\\. `) }).click()
      await collect(p.page, {
        fieldId: `P-${site}`,
        change: { 'Labels and custody': async (page) => {
          await page.getByRole('button', { name: 'Link a pre-printed code' }).click()
          await page.getByLabel('Code on the label').fill(code)
          await page.getByRole('button', { name: 'Link', exact: true }).click()
          await page.getByText('The code is linked.').waitFor()
        } },
      })
    }
    await link(a, 1)
    await link(b, 2)
    await a.ctx.setOffline(false)
    await synced(a.page)
    await b.ctx.setOffline(false)
    await tab(b.page, 'Sync')
    await b.page.getByRole('heading', { name: 'Needs attention (1)' }).waitFor()
    const problem = await b.page.getByRole('alert').first().innerText()
    const samples = await collected(v.visit)
    assert.equal(samples.length, 2, 'both samples are saved')
    assert.equal(samples.flatMap((s) => s.containers).filter((c) => c.code === code).length, 1, 'the code is used once')
    await a.ctx.close()
    await b.ctx.close()
    return problem
  },

  async 'the login has expired'() {
    const { v, ctx, page } = await withSample('Expired login')
    await ctx.setOffline(true)
    await page.getByRole('button', { name: /Add an unplanned sample/ }).click()
    await page.goBack()
    await collect(page, { fieldId: 'F-9', change: { 'What it is': (p) => p.getByLabel(/Why it is not in the plan/).fill('Smell') } })
    await ctx.clearCookies()
    await ctx.setOffline(false)
    await page.getByRole('link', { name: 'Log in to send' }).last().waitFor()
    assert.ok(await waiting(page) > 0)
    await page.getByRole('link', { name: 'Log in to send' }).last().click()
    await fillLogin(page, RESEARCHER, false)
    await page.goto(`${BASE}/field`)
    await synced(page)
    assert.deepEqual((await collected(v.visit)).map((s) => s.field_code).sort(), ['F-1', 'F-9'])
    await ctx.close()
  },

  async 'the project was closed, and the Project Manager decides'() {
    const { v, ctx, page } = await withSample('Closed project')
    const boss = await manager()
    await ctx.setOffline(true)
    await collect(page, { fieldId: 'F-2', change: { 'What it is': (p) => p.getByLabel(/Why it is not in the plan/).fill('Smell') } })
    await api(boss, 'POST', `/projects/${v.project}/status`, { status: 'on_hold', reason: 'Flood' })
    await ctx.setOffline(false)
    await tab(page, 'Sync')
    await page.getByText('Waits for a Project Manager').first().waitFor()
    assert.equal((await collected(v.visit)).length, 1, 'not added to the project')
    await api(boss, 'POST', `/projects/${v.project}/status`, { status: 'active', reason: 'Water is gone' })
    const { ctx: c, page: d } = await desk()
    await d.goto(`${BASE}/dashboard/field/visits/${v.visit}`)
    await d.getByRole('button', { name: /^Choose all/ }).click()
    await d.getByRole('button', { name: /^Add \d* ?to the project/ }).click()
    await d.getByRole('dialog').getByRole('button').last().click()
    await until(async () => (await collected(v.visit)).length === 2, 'the sample is added')
    await page.getByRole('button', { name: 'Sync now' }).click()
    await synced(page)
    await c.close()
    await ctx.close()
  },

  async 'a removed member'() {
    const { v, ctx, page } = await withSample('Removed member')
    const boss = await manager()
    await ctx.setOffline(true)
    await collect(page, { fieldId: 'F-2', change: { 'What it is': (p) => p.getByLabel(/Why it is not in the plan/).fill('Smell') } })
    await api(boss, 'DELETE', `/projects/${v.project}/members/${v.researcher}`)
    let news = 0
    page.on('websocket', () => {})
    await ctx.setOffline(false)
    await tab(page, 'Sync')
    await page.getByText('Waits for a Project Manager').first().waitFor()
    assert.equal((await collected(v.visit)).length, 1)
    // Nothing of the project any more.
    page.on('response', (r) => { if (r.url().includes(`/visits/${v.visit}/`) && r.ok()) news++ })
    await api(boss, 'POST', `/visits/${v.visit}/notes`, { uuid: crypto.randomUUID(), kind: 'note', body: 'For the team only', mark: null, choices: {} })
    await page.waitForTimeout(3000)
    assert.equal(news, 0)
    const held = (await record(v.visit)).held
    assert.ok(held.length > 0)
    await ctx.close()
    return `${held.length} records are held`
  },

  async 'the storage is full'() {
    const { v, ctx, page } = await withSample('Full storage')
    await page.evaluate(() => {
      const put = IDBObjectStore.prototype.put
      window.full = true
      IDBObjectStore.prototype.put = function (...args) { if (window.full) throw new DOMException('full', 'QuotaExceededError'); return put.apply(this, args) }
    })
    await page.getByRole('button', { name: 'Write a note' }).click()
    await page.getByLabel(/^Note/).fill('Lost?')
    await page.getByText(/The storage of this phone is full/).first().waitFor()
    await page.evaluate(() => { window.full = false })
    await page.getByLabel(/^Note/).fill('Kept')
    await page.getByRole('button', { name: 'Done', exact: true }).click()
    await synced(page)
    await until(async () => (await record(v.visit)).notes.some((n) => n.body === 'Kept'), 'the note')
    await ctx.close()
  },

  async 'the clock of the phone is wrong'() {
    const v = await makeVisit('Wrong clock', { sites: 1 })
    const { ctx, page } = await phone()
    await page.clock.install({ time: Date.now() + 3 * 3600000 })
    await prepare(page, v)
    const text = await page.getByText(/The clock of this phone was \d+ minutes ahead/).innerText()
    await openSite(page)
    await collect(page)
    // The server refuses the future and says so; the person corrects it.
    await page.getByText('Needs attention').waitFor()
    assert.equal((await collected(v.visit)).length, 0)
    await page.getByRole('link', { name: /Surface water/i }).click()
    await page.getByText('The sampling time is in the future.').first().waitFor()
    await step(page, 'Time')
    const [day, time] = [page.locator('input[type=date]'), page.locator('input[type=time]')]
    const real = new Date(Date.parse(`${await day.inputValue()}T${await time.inputValue()}Z`) - 3 * 3600000).toISOString()
    await day.fill(real.slice(0, 10))
    await time.fill(real.slice(11, 16))
    await step(page, 'Check and save')
    await reasons(page)
    await page.getByRole('button', { name: 'Save sample' }).click()
    await until(async () => (await collected(v.visit)).length === 1, 'the sample')
    await ctx.close()
    return text
  },

  async 'a new version of the app while records wait'() {
    // The test copy has to be served from this folder.
    const file = process.env.E2E_DIST && join(process.env.E2E_DIST, 'sw.js')
    if (!file) return 'SKIPPED: set E2E_DIST to the folder that is served'
    const { v, ctx, page } = await withSample('New version')
    await appStored(page)
    const old = await readFile(file, 'utf8')
    try {
      await page.route('**/api/v1/sync/**', (route) => route.abort())
      await page.getByRole('button', { name: 'Write a note' }).click()
      await page.getByLabel(/^Note/).fill('Written before the update')
      await page.getByRole('button', { name: 'Done', exact: true }).click()
      await writeFile(file, `${old}\n// ${Date.now()}\n`)
      await page.evaluate(() => navigator.serviceWorker.getRegistration('/field').then((r) => r.update()))
      await page.getByText(/A new version of the app is ready/).waitFor()
      assert.equal(await page.getByRole('button', { name: 'Update now' }).count(), 0, 'not while records wait')
      await page.unroute('**/api/v1/sync/**')
      await page.getByRole('button', { name: 'Sync now' }).first().click()
      await synced(page)
      await Promise.all([page.waitForEvent('load'), page.getByRole('button', { name: 'Update now' }).click()])
      await page.getByText('Written before the update').waitFor()
      assert.equal((await record(v.visit)).notes.filter((n) => n.body === 'Written before the update').length, 1)
    } finally {
      await writeFile(file, old)
      await ctx.close()
    }
  },

  async 'positions'() {
    const { ctx, page } = await withSample('GPS')
    await page.getByRole('link', { name: /Surface water/i }).click()
    await step(page, 'Position')
    await ctx.setGeolocation({ ...HERE, latitude: 24.5, accuracy: 6 })
    await page.getByRole('button', { name: 'Capture GPS again' }).click()
    await page.getByRole('button', { name: 'Use this position' }).click()
    const farAway = await page.getByText(/m from the site/).first().innerText()
    // By hand: 0, 0 is refused, and a typed position is never called GPS.
    await page.getByRole('button', { name: 'Type the position' }).click()
    const type = async (lat, lng) => { await page.getByLabel('Latitude', { exact: true }).fill(lat); await page.getByLabel('Longitude', { exact: true }).fill(lng); await page.getByRole('button', { name: 'Use what I typed' }).click() }
    await type('0', '0')
    await page.getByText('0, 0 is a place in the Atlantic Ocean').waitFor()
    await type('95', '90')
    await page.getByText('These coordinates cannot be read').waitFor()
    await type('23.72', '90.32')
    await page.getByText('Typed by hand, not measured', { exact: true }).waitFor()
    await page.locator('input[name^="reason."]').first().waitFor()
    // The phone answers 0, 0: it is not taken.
    await ctx.setGeolocation({ latitude: 0, longitude: 0, accuracy: 5 })
    await page.getByRole('button', { name: 'Capture GPS again' }).click()
    await page.waitForTimeout(800)
    assert.equal(await page.getByRole('button', { name: 'Use this position' }).count(), 0)
    await page.getByRole('button', { name: 'Stop' }).click()
    // Not allowed
    await ctx.clearPermissions()
    await page.getByRole('button', { name: 'Capture GPS again' }).click()
    await page.getByText('This app may not use the position').waitFor()
    // Nothing found
    await page.clock.install()
    await page.evaluate(() => { navigator.geolocation.watchPosition = () => 1 })
    await page.getByRole('button', { name: 'Capture GPS again' }).click()
    await page.clock.fastForward(61000)
    await page.getByText('No position was found in 60 seconds').waitFor()
    await ctx.close()
    return farAway
  },

  async 'a position that is not exact enough'() {
    const v = await makeVisit('Accuracy', { sites: 1 })
    const { ctx, page } = await phone({ geolocation: { ...HERE, accuracy: 80 } })
    // As if the organization had set 10 m: this test does not change its settings.
    await page.route('**/offline-package?*', async (route) => {
      const answer = await route.fetch()
      const body = await answer.json()
      body.data.settings.gps_accuracy_m = 10
      await route.fulfill({ response: answer, json: body })
    })
    await prepare(page, v)
    await openSite(page)
    await collect(page, { save: false, change: { Position: async (p) => { await capture(p); await p.getByText('80 m, 10 m asked').waitFor(); await p.locator('input[name="reason.poor_accuracy"]').waitFor() } } })
    await page.unrouteAll({ behavior: 'ignoreErrors' })
    await ctx.close()
  },

  async 'a proposed site'() {
    const v = await makeVisit('New site', { sites: 1 })
    const { ctx, page } = await phone()
    await prepare(page, v)
    const propose = async (name) => {
      await toVisit(page, v)
      await page.getByRole('link', { name: 'Propose a new site' }).click()
      await page.getByLabel(/^Name/).fill(name)
      await page.getByLabel(/^Type/).selectOption({ label: 'River' })
      await page.getByLabel(/^Why it is needed/).fill('A drain was seen')
      await capture(page)
      await page.getByRole('button', { name: 'Propose this site' }).click()
      await page.getByRole('heading', { name, level: 1 }).waitFor()
    }
    await propose('Drain one')
    await collect(page, { fieldId: 'D-1', change: { 'What it is': (p) => p.getByLabel(/Why it is not in the plan/).fill('New drain') } })
    await propose('Drain two')
    await synced(page)
    const { ctx: c, page: d } = await desk()
    await d.goto(`${BASE}/dashboard/field/visits/${v.visit}`)
    const row = (name) => d.locator('tr, li', { hasText: name }).filter({ has: d.getByRole('button', { name: 'Approve' }) }).last()
    await row('Drain one').getByRole('button', { name: 'Approve' }).click()
    await d.getByRole('dialog').getByRole('button').last().click()
    await d.getByRole('dialog').waitFor({ state: 'detached' })
    await row('Drain two').getByRole('button', { name: 'Refuse' }).click()
    await d.getByRole('dialog').getByLabel(/Reason/).fill('It is a rain pipe')
    await d.getByRole('dialog').getByRole('button', { name: 'Refuse the site' }).click()
    await d.getByRole('dialog').waitFor({ state: 'detached' })
    const { sites } = await record(v.visit)
    assert.equal(sites.find((s) => s.site_name === 'Drain one').site_status, 'active')
    assert.notEqual(sites.find((s) => s.site_name === 'Drain two')?.site_status, 'active')
    await c.close()
    await ctx.close()
  },

  async 'a signed record is locked, and a correction needs a new signature'() {
    const { v, ctx, page } = await withSample('Correction')
    await siteDone(page)
    await toVisit(page, v)
    await page.getByRole('link', { name: 'Review and sign' }).first().click()
    await finish(page)
    await synced(page)
    await toVisit(page, v)
    await page.getByRole('link', { name: 'Open the review' }).waitFor()
    assert.equal(await page.getByRole('link', { name: 'Propose a new site' }).count(), 0)
    const { ctx: c, page: d } = await desk()
    await d.goto(`${BASE}/dashboard/field/visits/${v.visit}`)
    await d.getByRole('button', { name: 'Reopen' }).click()
    await d.getByRole('dialog').locator('textarea').fill('The field ID is wrong')
    await d.getByRole('dialog').getByRole('button').last().click()
    await page.getByText('Reopened: The field ID is wrong').waitFor()
    await page.getByRole('link', { name: 'Review and sign' }).first().click()
    await finish(page)
    await synced(page)
    const { signatures } = await record(v.visit)
    assert.deepEqual(signatures.map((s) => s.status).sort(), ['replaced', 'valid'], JSON.stringify(signatures.map((s) => s.status)))
    // The PDF of the finished visit
    await d.getByRole('button', { name: 'Make PDF' }).click()
    const link = d.getByRole('button', { name: 'Download PDF' })
    await link.waitFor({ timeout: 40000 })
    const [file] = await Promise.all([d.waitForEvent('download'), link.click()])
    const bytes = await readFile(await file.path())
    assert.equal(bytes.subarray(0, 5).toString(), '%PDF-')
    await c.close()
    await ctx.close()
    return `PDF of ${Math.round(bytes.length / 1024)} KB`
  },

  async 'another person sees a sample without a refresh'() {
    const v = await makeVisit('Live', { sites: 5 })
    const { ctx, page } = await phone()
    await prepare(page, v)
    const { ctx: c, page: d } = await desk()
    await d.goto(`${BASE}/dashboard/field/visits/${v.visit}`)
    await d.getByText('Live', { exact: true }).waitFor()
    await synced(page)
    const times = []
    for (let i = 1; i <= 5; i++) {
      await openSite(page)
      let saved
      const answer = page.waitForResponse((r) => r.url().endsWith('/sync/batch') && (r.request().postData() ?? '').includes(`"L-${i}"`)).then(() => { saved = Date.now() })
      const seen = d.getByText(`Field ID L-${i}`).waitFor({ timeout: 30000 }).then(() => Date.now())
      await collect(page, { fieldId: `L-${i}` })
      await answer
      times.push((await seen) - saved)
      await siteDone(page)
      await toVisit(page, v)
    }
    assert.ok(times.every((ms) => ms < 2000), `slower than 2 s: ${times}`)
    await c.close()
    await ctx.close()
    return `seen ${times.map((ms) => Math.max(0, ms)).join(', ')} ms after the answer of the server`
  },
}

const wanted = process.argv.slice(2)
let failed = 0
for (const [name, test] of Object.entries(tests)) {
  if (wanted.length && !wanted.some((w) => name.includes(w))) continue
  const from = Date.now()
  try {
    const note = await test()
    console.log(`ok    ${name} (${((Date.now() - from) / 1000).toFixed(1)} s)${note ? `: ${note}` : ''}`)
  } catch (error) {
    failed++
    if (process.env.E2E_SHOTS) await shots(process.env.E2E_SHOTS, name.replace(/\W+/g, '-'))
    console.log(`FAIL  ${name} (${((Date.now() - from) / 1000).toFixed(1)} s)\n      ${error.stack.split('\n').slice(0, 12).join('\n      ')}`)
  }
}
await closeAll()
console.log(failed ? `${failed} failed` : 'all passed')
process.exit(failed ? 1 : 0)
