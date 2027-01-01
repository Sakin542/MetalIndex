// Browser tests of the laboratories against a running test copy. LABORATORY.md says how to start them.
// node e2e/laboratory.mjs            all of them
// node e2e/laboratory.mjs offline    only these
import assert from 'node:assert/strict'
import { randomUUID } from 'node:crypto'
import * as kit from './kit.mjs'

const { ANALYST, api, BASE, closeAll, enterOrganization, RESEARCHER, shots } = kit
/** Pages of a finished test are closed: each open page loads the news too, and would slow the next test down. */
const open = []
const keep = async (made) => { const x = await made; open.push(x.ctx); return x }
const desk = (mail) => keep(kit.desk(mail))
const phone = (options, mail) => keep(kit.phone(options, mail))

const OWNER = process.env.E2E_OWNER ?? 'owner@example.test'
const HEAD = process.env.E2E_HEAD ?? 'head@example.test'
const QUALITY = process.env.E2E_QUALITY ?? 'quality@example.test'
const OUTSIDER = process.env.E2E_OUTSIDER ?? 'outsider@example.test'
const at = async (page, path) => { await page.goto(`${BASE}/dashboard/laboratories${path}`); await page.getByText('Live', { exact: true }).first().waitFor({ timeout: 20000 }) }
const dialog = (page) => page.getByRole('dialog')
const press = (page, name) => dialog(page).getByRole('button', { name, exact: true }).click()
const day = (by = 0) => new Date(Date.now() + by * 86400000).toISOString().slice(0, 10)
const unique = () => `${Date.now().toString(36).slice(-5)}${Math.floor(Math.random() * 900) + 100}`

/** How long after the answer of the server the other person sees it. */
const times = []
async function measured(what, page, url, act, seen) {
  const answer = page.waitForResponse((r) => r.request().method() !== 'GET' && r.url().includes(url) && r.ok()).then(() => performance.now())
  const shown = seen().then(() => performance.now())
  for (const waiting of [answer, shown]) waiting.catch(() => {}) // the first failure is reported below
  await act()
  const ms = Math.round(await shown - await answer)
  times.push([what, ms])
  assert.ok(ms < 2000, `${what}: seen after ${ms} ms`)
}

let lab
const people = {}
/** The API as one of the people. */
const as = async (mail) => (people[mail] ??= (await kit.desk(mail)).ctx)
const say = async (mail, method, path, data) => api(await as(mail), method, path, method === 'GET' ? undefined : { request_key: randomUUID(), ...data })
const instrument = async (values = {}) => say(HEAD, 'POST', `/laboratories/${lab.id}/instruments`, { name: `Spectrometer ${unique()}`, instrument_type: 'ICP-MS', manufacturer: 'Test maker', serial_number: unique(), ...values })
const metalId = async (symbol) => (await say(HEAD, 'GET', '/laboratory-options')).metals.find((m) => m.symbol === symbol).id
/** Written by the analyst, approved by the quality person. The numbers are made up for the test. */
async function approvedMethod(machine) {
  const code = `T-${unique()}`
  const Pb = await metalId('Pb')
  const m = await say(ANALYST, 'POST', `/laboratories/${lab.id}/methods`, { code, kind: 'measurement', name: 'Lead for the browser test', technique: 'ICP-MS', metal_ids: [Pb], sample_types: ['groundwater'], fractions: ['total'], instrument_ids: [machine.id] })
  let v = m.versions[0]
  v = (await say(ANALYST, 'PUT', `/method-versions/${v.id}/performances`, { version: v.version, rows: [{ heavy_metal_id: Pb, sample_type: 'groundwater', instrument_id: machine.id, unit: 'ug/L', detection_limit: '0.1', quantification_limit: '0.5', range_min: '0.5', range_max: '100', determined_on: day(-5), determined_how: 'Test' }] })).versions[0]
  v = (await say(ANALYST, 'POST', `/method-versions/${v.id}/submit`, { version: v.version })).versions[0]
  await say(QUALITY, 'POST', `/method-versions/${v.id}/approve`, { version: v.version })
  return { id: m.id, version: v.id, code, Pb }
}
function pdf(text) {
  const parts = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>']
  const stream = `BT /F1 24 Tf 60 760 Td (${text}) Tj ET`
  parts.push(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>')
  let body = '%PDF-1.4\n'
  const offsets = parts.map((part, i) => { const from = body.length; body += `${i + 1} 0 obj\n${part}\nendobj\n`; return from })
  const xref = body.length
  body += `xref\n0 ${parts.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size ${parts.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`
  return { name: 'report.pdf', mimeType: 'application/pdf', buffer: Buffer.from(body, 'latin1') }
}

const tests = {
  async 'instrument out of service: the other person sees it without a refresh, a failed save sends nothing'() {
    const i = await instrument()
    const { page: a } = await desk(ANALYST)
    await at(a, `/${lab.id}?tab=instruments`)
    const row = a.getByRole('row', { name: new RegExp(i.name) })
    await row.getByText('Available').waitFor()
    const { page: q } = await desk(QUALITY)
    await at(q, `/instruments/${i.id}`)
    const { page: h } = await desk(HEAD)
    await at(h, `/instruments/${i.id}`)

    // Not saved: nobody hears anything.
    const asked = []
    a.on('request', (r) => r.url().includes(`/laboratories/${lab.id}/instruments`) && asked.push(r.url()))
    await h.route('**/state', (route) => route.fulfill({ status: 500, contentType: 'application/json', body: '{"success":false,"message":"Test failure","errors":{}}' }))
    await h.getByRole('button', { name: 'Take out of service' }).click()
    await dialog(h).getByLabel(/^Reason/).fill('Lamp is broken')
    await press(h, 'Take out of service')
    await dialog(h).getByText(/Test failure|went wrong|problem/i).first().waitFor()
    await a.waitForTimeout(2500)
    assert.equal(asked.length, 0, 'a failed save sends no message')
    await h.unroute('**/state')

    await measured('Out of service, seen in the list', h, `/instruments/${i.id}/state`, () => press(h, 'Take out of service'), () => row.getByText('Out of service').waitFor())
    await q.getByRole('status').getByText('Out of service').waitFor()
    await q.getByText('Lamp is broken').first().waitFor()
  },

  async 'offline: says so, and loads what was missed'() {
    const i = await instrument()
    const { page: a, ctx } = await desk(ANALYST)
    await at(a, `/instruments/${i.id}`)
    await ctx.setOffline(true)
    await a.getByText(/Offline/).first().waitFor({ timeout: 45000 })
    await say(HEAD, 'PUT', `/instruments/${i.id}/state`, { state: 'maintenance', reason: 'New pump', version: i.version })
    await ctx.setOffline(false)
    const from = performance.now()
    await a.getByRole('status').getByText('Maintenance').waitFor({ timeout: 45000 })
    times.push(['Loaded after the connection came back', Math.round(performance.now() - from)])
  },

  async 'logbook on a phone, and a correction'() {
    const i = await instrument()
    const { page: q } = await desk(QUALITY)
    await at(q, `/instruments/${i.id}`)
    const { page: a } = await phone({}, ANALYST)
    await at(a, `/instruments/${i.id}`)
    assert.ok(await a.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), 'the page is not wider than the phone')
    await a.getByRole('button', { name: 'Write an entry' }).click()
    await dialog(a).getByLabel(/^What happened/).fill('Measured twenty blanks')
    await measured('Logbook entry, seen by another person', a, '/logs', () => press(a, 'Write'), () => q.getByText('Measured twenty blanks').waitFor())
    await a.getByRole('button', { name: /^Correct entry/ }).first().click()
    await dialog(a).getByLabel(/^What happened/).fill('It were ten blanks')
    await press(a, 'Write')
    await q.getByText('It were ten blanks').waitFor()
    assert.equal(await q.getByText('Measured twenty blanks').count(), 1, 'the first entry stays')
  },

  async 'method: written, reviewed, approved, found by the capability search'() {
    const i = await instrument()
    const { page: a } = await desk(ANALYST)
    await at(a, `/${lab.id}?tab=methods`)
    await a.getByRole('button', { name: 'New method' }).click()
    const code = `LAB-${unique()}`
    await dialog(a).getByLabel('What is it?').selectOption('own')
    await dialog(a).getByLabel(/^Code/).fill(code)
    await dialog(a).getByLabel(/^Name/).fill('Lead in groundwater')
    await dialog(a).getByLabel(/^Technique/).fill('ICP-MS')
    await dialog(a).getByLabel('Lead (Pb)', { exact: true }).check()
    await dialog(a).getByLabel('Groundwater', { exact: true }).check()
    await dialog(a).getByLabel('Total', { exact: true }).check()
    await dialog(a).getByLabel(new RegExp(i.instrument_code)).check()
    await press(a, 'Add as a draft')
    await a.waitForURL(/laboratories\/methods\/\d+$/)
    await a.getByText('Live', { exact: true }).first().waitFor()
    await a.getByRole('button', { name: 'Edit performance' }).click()
    await dialog(a).getByLabel('Detection limit').fill('5')
    await dialog(a).getByLabel('Quantification limit').fill('15')
    await dialog(a).locator('select').filter({ hasText: 'µg/L' }).selectOption('ug/L')
    await press(a, 'Save')
    await a.getByText('Cannot measure low enough').first().waitFor()

    const { page: q } = await desk(QUALITY)
    await at(q, new URL(a.url()).pathname.replace('/dashboard/laboratories', ''))
    await a.getByRole('button', { name: 'Send for a review' }).click()
    await measured('Sent for a review, seen by the reviewer', a, '/submit', () => press(a, 'Send'), () => q.getByRole('button', { name: 'Approve' }).waitFor())
    await q.getByRole('button', { name: 'Approve' }).click()
    await measured('Approved, seen by the writer', q, '/approve', () => press(q, 'Approve'), () => a.getByText('Approved', { exact: true }).first().waitFor())
    assert.equal(await a.getByRole('button', { name: 'Edit', exact: true }).count(), 0, 'an approved version is locked')

    const { page: r } = await desk(RESEARCHER)
    await at(r, `?tab=capabilities&metal=${await metalId('Pb')}&sample_type=groundwater`)
    await r.getByRole('link', { name: code }).waitFor()
    await r.getByText('15 µg/L').first().waitFor()
  },

  async 'accreditation: certificate, scope line and a check by a person'() {
    const m = await approvedMethod(await instrument())
    const body = `Test body ${unique()}`
    await say(QUALITY, 'POST', '/accreditation-bodies', { name: body, country: 'BD', source_name: 'Made up for the test', source_url: 'https://example.test/body', checked: false })
    const { page: r } = await desk(RESEARCHER)
    await at(r, `/${lab.id}?tab=accreditation`)
    const { page: q } = await desk(QUALITY)
    await at(q, `/${lab.id}?tab=accreditation`)
    const number = `C-${unique()}`
    await q.getByRole('button', { name: 'New certificate' }).click()
    await dialog(q).getByLabel(/^Accreditation body/).selectOption({ label: body })
    await dialog(q).getByLabel(/^Standard/).fill('Test standard 1')
    await dialog(q).getByLabel(/^Certificate number/).fill(number)
    await dialog(q).getByLabel(/^Issued on/).fill(day(-100))
    await dialog(q).getByLabel(/^Expires on/).fill(day(400))
    await measured('Certificate, seen by a researcher', q, '/accreditations', () => press(q, 'Add'), () => r.getByRole('heading', { name: new RegExp(number) }).waitFor())
    const card = (page) => page.locator('section', { has: page.getByRole('heading', { name: new RegExp(number) }) }).last()
    await card(q).getByRole('button', { name: 'Add a scope line' }).click()
    await dialog(q).getByLabel(/^Metal or form/).selectOption({ label: 'Lead (Pb)' })
    await dialog(q).getByLabel(/^Sample type/).selectOption('groundwater')
    await dialog(q).getByLabel(/^Method/).selectOption(`l${m.id}`)
    await press(q, 'Add')
    await card(q).getByRole('cell', { name: 'Lead (Pb)' }).waitFor()
    await card(q).getByText('Not checked').first().waitFor()
    await card(q).getByRole('button', { name: 'Record a check' }).click()
    await dialog(q).getByLabel(/^What the page says/).selectOption('valid')
    await dialog(q).getByLabel(/^Link that you opened/).fill('https://example.test/certificate')
    await dialog(q).getByLabel(/^Screenshot/).setInputFiles({ ...pdf('The official page'), name: 'page.pdf' })
    await press(q, 'Save check')
    await card(q).getByText(/Checked by Quality Test on/).waitFor()
    await card(q).getByText('page.pdf').waitFor()
    await at(r, `?tab=capabilities&metal=${m.Pb}&sample_type=groundwater`)
    await r.getByRole('row', { name: new RegExp(m.code) }).getByText('Accredited for this test').waitFor()
  },

  async 'report: uploaded, read, questioned, answered, accepted and corrected'() {
    const { page: a } = await desk(ANALYST)
    await at(a, `/${lab.id}?tab=reports`)
    const number = `R-${unique()}`
    await a.getByRole('button', { name: 'New report' }).click()
    await dialog(a).getByLabel(/^Report number/).fill(number)
    await dialog(a).getByLabel(/^Customer/).fill('River office')
    await press(a, 'Save draft')
    await a.waitForURL(/laboratories\/reports\/\d+$/)
    const path = new URL(a.url()).pathname.replace('/dashboard/laboratories', '')
    await a.locator('input[type=file]').setInputFiles(pdf(`Report ${number}`))
    await a.getByText('Fingerprint (SHA-256)').waitFor()
    await a.getByRole('button', { name: 'Show the PDF' }).click()
    await a.locator('iframe').waitFor()
    if (process.env.E2E_SHOTS) { await a.waitForTimeout(1500); await a.locator('iframe').screenshot({ path: `${process.env.E2E_SHOTS}/pdf.png` }) }
    await a.getByRole('button', { name: 'Give in' }).click()
    await press(a, 'Give in')
    await a.getByText('Another person', { exact: false }).or(a.getByText('another person has to accept it')).first().waitFor()
    assert.equal(await a.getByRole('button', { name: 'Accept' }).count(), 0, 'nobody accepts their own report')

    const { page: q } = await desk(QUALITY)
    await at(q, path)
    await q.getByRole('button', { name: 'Start the review' }).click()
    await press(q, 'Start')
    const list = q.locator('section', { has: q.getByRole('heading', { name: 'Completeness check' }) }).last()
    await list.getByRole('combobox').first().waitFor()
    const count = await list.getByRole('combobox').count()
    assert.ok(count > 10)
    for (let n = 0; n < count; n++) {
      const saved = q.waitForResponse((r) => r.url().endsWith('/checks') && r.ok())
      await list.getByRole('combobox').nth(n).selectOption('present')
      await saved
    }
    await q.getByRole('button', { name: 'Ask a question' }).click()
    await dialog(q).getByLabel(/^Question/).fill('On which days was it analysed?')
    await measured('Question, seen by the uploader', q, '/question', () => press(q, 'Ask'), () => a.getByText('On which days was it analysed?').first().waitFor())
    await a.getByRole('button', { name: 'Answer' }).click()
    await dialog(a).getByLabel(/^Answer/).fill('It is in the annex.')
    await measured('Answer, seen by the reviewer', a, '/answer', () => press(a, 'Answer'), () => q.getByText('It is in the annex.').waitFor())
    await q.getByRole('button', { name: 'Start the review' }).click()
    await press(q, 'Start')
    await q.getByRole('button', { name: 'Accept' }).click()
    await press(q, 'Accept')
    await dialog(q).getByText(/open questions/).first().waitFor() // nothing is linked to it, and that is asked
    await dialog(q).getByRole('checkbox').check()
    await measured('Accepted, seen by the uploader', q, '/accept', () => press(q, 'Try again'), () => a.getByText('Accepted', { exact: true }).first().waitFor())

    await a.getByRole('button', { name: 'Add a correction' }).click()
    await dialog(a).getByLabel(/^Number of the new/).fill(`${number}-A`)
    await dialog(a).getByLabel(/^What is corrected/).fill('Wrong customer')
    await press(a, 'Make the draft')
    await a.getByRole('heading', { name: `Report ${number}-A` }).waitFor()
    await a.locator('input[type=file]').setInputFiles(pdf(`Report ${number}-A`))
    await a.getByText('Fingerprint (SHA-256)').waitFor()
    await a.getByRole('button', { name: 'Give in' }).click()
    await press(a, 'Give in')
    await q.getByRole('alert').getByText('Replaced.').waitFor()
    await q.getByRole('button', { name: 'Show the PDF' }).waitFor() // the old one stays available
  },

  async 'two people edit the profile: the second one decides'() {
    const { page: h } = await desk(HEAD)
    const { page: o } = await desk(OWNER)
    for (const page of [h, o]) { await at(page, `/${lab.id}`); await page.getByRole('button', { name: 'Edit', exact: true }).first().click() }
    const city = `City ${unique()}`
    await dialog(h).getByLabel(/^City/).fill(city)
    await dialog(o).getByLabel(/^City/).fill('Another city')
    await press(h, 'Save')
    await dialog(h).waitFor({ state: 'detached' })
    assert.equal(await dialog(o).getByLabel(/^City/).inputValue(), 'Another city', 'typing is not overwritten')
    await press(o, 'Save')
    await dialog(o).getByText(city).first().waitFor()
    await dialog(o).getByText('Another city').first().waitFor()
  },

  async 'who leaves loses access at once, and others never had it'() {
    const mail = ANALYST
    const extra = await say(OWNER, 'POST', '/laboratories', { name: `Second laboratory ${unique()}`, type: 'internal', country: 'BD', confirmed: true })
    const me = (await say(mail, 'GET', '/auth/me')).user.id
    const member = await say(OWNER, 'POST', `/laboratories/${extra.id}/people`, { user_id: me, role: 'analyst' })
    const machine = await say(OWNER, 'POST', `/laboratories/${extra.id}/instruments`, { name: 'Balance', instrument_type: 'Balance', manufacturer: 'Maker', serial_number: unique() })
    const { page: a } = await desk(mail)
    await at(a, `/instruments/${machine.id}`)
    await a.getByRole('button', { name: 'Write an entry' }).waitFor()
    const from = performance.now()
    await say(OWNER, 'POST', `/laboratory-people/${member.id}/end`, { reason: 'Test' })
    await a.getByRole('button', { name: 'Write an entry' }).waitFor({ state: 'detached' })
    times.push(['Membership ended, access gone', Math.round(performance.now() - from)])
    const { page: x } = await desk(OUTSIDER)
    await x.goto(`${BASE}/dashboard/laboratories/${lab.id}`)
    await x.getByRole('heading', { name: 'Laboratory not found' }).waitFor()
  },
}

const wanted = process.argv.slice(2)
let failed = 0
await enterOrganization()
lab = (await say(HEAD, 'GET', '/laboratories')).find((l) => l.role === 'manager' && l.status === 'active') ?? assert.fail('E2E_HEAD must manage an active laboratory.')
for (const [name, run] of Object.entries(tests)) {
  if (wanted.length && !wanted.some((word) => name.includes(word))) continue
  const from = Date.now()
  try { await run(); console.log(`ok    ${name} (${((Date.now() - from) / 1000).toFixed(1)} s)`) } catch (err) {
    failed += 1
    console.log(`FAIL  ${name}\n      ${String(err.message).split('\n').slice(0, 6).join('\n      ')}\n      ${err.stack.split('\n').find((l) => l.includes('laboratory.mjs')) ?? ''}`)
    if (process.env.E2E_SHOTS) await shots(process.env.E2E_SHOTS, `laboratory-${name.slice(0, 12).replace(/\W/g, '-')}`)
  }
  await Promise.all(open.splice(0).map((ctx) => ctx.close()))
}
for (const [what, ms] of times) console.log(`time  ${what}: ${ms} ms`)
await closeAll()
process.exit(failed ? 1 : 0)
