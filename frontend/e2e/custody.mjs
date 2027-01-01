// Browser tests of the chain of custody against a running test copy. CUSTODY.md says how to start them.
// node e2e/custody.mjs             all of them
// node e2e/custody.mjs laboratory  only these
import assert from 'node:assert/strict'
import { ANALYST, api, BASE, closeAll, desk, makeVisit, manager, MANAGER, phone, RESEARCHER, shots } from './kit.mjs'

const CUSTODY = `${BASE}/dashboard/custody`
const live = (page) => page.getByText('Live', { exact: true }).first().waitFor({ timeout: 20000 })
const at = async (page, path) => { await page.goto(path.startsWith('http') ? path : CUSTODY + path); await live(page) }
const dialog = (page) => page.getByRole('dialog')
const key = () => crypto.randomUUID()

let place
/** A sample with containers that the researcher collected just now. */
async function bottles(count, about = 'Custody') {
  place ??= await makeVisit(about, { sites: 1 })
  const { ctx } = await desk(RESEARCHER)
  const site = (await api(ctx, 'GET', `/projects/${place.project}/samples/options`)).sites[0].id
  const now = new Date(Date.now() - 60000 + 6 * 3600000).toISOString() // the clock in Dhaka
  const sample = await api(ctx, 'POST', `/projects/${place.project}/samples`, { sampling_site_id: site, sample_type: 'groundwater', collection_date: now.slice(0, 10), collection_time: now.slice(11, 16), collected_timezone: 'Asia/Dhaka', collected_by: place.researcher, containers: Array.from({ length: count }, () => ({ type: 'hdpe_bottle', amount: 500, unit: 'mL' })), request_key: key() })
  return { sample, ctx }
}
async function laboratory() {
  const { ctx } = await desk(ANALYST)
  return (await api(ctx, 'GET', '/custody-laboratories')).find((l) => l.can.board) ?? assert.fail('Add the analyst to a laboratory first.')
}
const draft = (ctx, sample, values) => api(ctx, 'POST', '/transfers', { metal_ids: [], containers: sample.containers.map((c) => ({ id: c.id })), request_key: key(), ...values })
const details = (ctx, t) => api(ctx, 'GET', `/transfers/${t.id}`)

async function sign(page, button) {
  const form = dialog(page)
  const pad = form.locator('canvas[role=img]')
  await pad.scrollIntoViewIfNeeded()
  const box = await pad.boundingBox()
  await page.mouse.move(box.x + 40, box.y + 50)
  await page.mouse.down()
  for (let i = 0; i < 20; i++) await page.mouse.move(box.x + 40 + i * 10, box.y + 50 + Math.sin(i) * 20)
  await page.mouse.up()
  await form.locator('fieldset input[type=checkbox]').last().check()
  await form.getByRole('button', { name: button }).click()
}
async function send(page) {
  await page.getByRole('button', { name: 'Check and send' }).click()
  await dialog(page).getByText(/Warning|The check found nothing/).first().waitFor()
  const why = dialog(page).getByLabel(/Why do you send it anyway/)
  if (await why.count()) await why.fill('Goes straight to the receiver')
  await sign(page, 'Sign and send')
}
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
const enter = async (page, code) => { await page.getByLabel('Code on the label').fill(code); await page.getByRole('button', { name: 'Count', exact: true }).click() }

const tests = {
  async 'to a laboratory: both see every step without a refresh'() {
    const { sample } = await bottles(3)
    const lab = await laboratory()
    const { page: a, ctx: actx } = await desk(ANALYST)
    await at(a, `/receipt?laboratory_id=${lab.id}`)
    const { page: r, ctx } = await desk(RESEARCHER)
    await at(r, '/new-transfer')
    if (await r.getByRole('button', { name: 'Start again' }).count()) await r.getByRole('button', { name: 'Start again' }).click()
    await r.getByRole('button', { name: 'Choose from a list' }).click()
    await dialog(r).getByPlaceholder('Search by sample ID').fill(sample.sample_code)
    await dialog(r).getByRole('button', { name: 'Choose all 3' }).click()
    await dialog(r).getByRole('button', { name: 'Add 3' }).click()
    await r.getByLabel(/^Type/).selectOption({ label: 'To laboratory' })
    await r.getByLabel(/^Laboratory/).selectOption({ label: lab.name })
    await r.getByLabel('Cooler or box number').fill('BOX-1')
    await r.getByText(/Lead \(Pb\)/).click()
    await r.getByRole('button', { name: 'Save draft' }).click()
    await r.waitForURL(/transfers\/\d+$/)
    await r.getByRole('heading', { name: /^TR-/ }).waitFor()
    await live(r)
    const number = await r.locator('h1').innerText()
    const id = Number(r.url().match(/\d+$/)[0])
    assert.equal(await a.getByText(number).count(), 0, 'a draft is not shown to the laboratory')
    await measured('Sent, seen in the laboratory', r, '/send', () => send(r), () => a.getByRole('link', { name: number }).waitFor())
    await r.getByText('Waiting for acceptance.').waitFor()
    await r.getByText(/You stay responsible until/).waitFor()

    await a.getByRole('link', { name: number }).click()
    await live(a)
    const codes = (await details(actx, { id })).items.map((i) => i.code)
    await measured('Scanned, seen by the sender', a, '/scans', () => enter(a, codes[0]), () => r.getByText('Partly received').first().waitFor())
    await enter(a, codes[1])
    await a.getByRole('button', { name: '2 Received' }).waitFor()
    await a.getByRole('button', { name: '1 Missing' }).waitFor()
    await a.getByRole('button', { name: 'Choose all 2' }).click()
    await a.getByRole('button', { name: 'Check 2 together' }).click()
    await dialog(a).getByRole('button', { name: 'Everything is in order' }).click()
    await dialog(a).getByRole('button', { name: 'Save check' }).click()
    await dialog(a).waitFor({ state: 'detached' })
    await a.getByRole('button', { name: 'Sign receipt' }).click()
    await sign(a, 'Sign receipt')
    await r.getByText('2 of 3 answered').waitFor()
    // The third one was in the other box.
    await enter(a, codes[2])
    await a.getByRole('button', { name: `Check ${sample.sample_code}, container 3` }).click()
    await dialog(a).getByRole('button', { name: 'Everything is in order' }).click()
    await dialog(a).getByRole('button', { name: 'Save check' }).click()
    await dialog(a).waitFor({ state: 'detached' })
    await a.getByRole('button', { name: 'Sign receipt' }).click()
    await measured('Received, seen by the sender', a, '/receive', () => sign(a, 'Sign receipt'), () => r.getByText('3 of 3 answered').waitFor())
    await r.getByText('Received', { exact: true }).first().waitFor()
    assert.equal((await api(ctx, 'GET', `/samples/${sample.id}`)).status, 'received')
    const check = await api(ctx, 'GET', `/samples/${sample.id}/custody/verify`)
    assert.ok(check.containers.every((c) => c.ok))
  },

  async 'person to person: nothing changes hands before it is accepted'() {
    const { sample, ctx } = await bottles(2)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me })
    const { page: m } = await desk(MANAGER)
    await at(m, '/mine')
    const { page: r } = await desk(RESEARCHER)
    await at(r, `/transfers/${t.id}`)
    await measured('Sent, seen on My custody', r, '/send', () => send(r), () => m.getByRole('link', { name: t.number }).waitFor())
    const holders = async () => (await api(ctx, 'GET', `/samples/${sample.id}/custody`)).containers.map((c) => c.holder?.id)
    assert.ok((await holders()).every((id) => id === place.researcher), 'still with the sender')
    await m.getByRole('link', { name: t.number }).click()
    await m.getByRole('button', { name: 'Accept', exact: true }).click()
    await dialog(m).getByRole('button', { name: 'All here and good' }).click()
    await dialog(m).getByLabel(/Answer for .* container 2/).selectOption('refused')
    await dialog(m).getByLabel(/What is wrong with .* container 2/).fill('The cap is broken')
    await measured('Accepted, seen by the sender', m, '/accept', () => sign(m, 'Sign and save'), () => r.getByText('2 of 2 answered').waitFor())
    await r.getByText('The cap is broken').waitFor()
    assert.deepEqual(await holders(), [me, place.researcher])
  },

  async 'a save that failed is not shown to anybody, and Retry sends it once'() {
    const { sample, ctx } = await bottles(1)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me })
    const { page: m } = await desk(MANAGER)
    await at(m, '/mine')
    const { page: r } = await desk(RESEARCHER)
    await at(r, `/transfers/${t.id}`)
    await r.route('**/send', (route) => route.abort())
    await send(r)
    await dialog(r).getByRole('alert').first().waitFor()
    assert.equal((await details(ctx, t)).state, 'draft')
    await m.waitForTimeout(1500)
    assert.equal(await m.getByRole('link', { name: t.number }).count(), 0)
    await r.unroute('**/send')
    await dialog(r).getByRole('button', { name: 'Try again' }).click()
    await m.getByRole('link', { name: t.number }).waitFor()
    assert.equal(await m.getByRole('link', { name: t.number }).count(), 1)
  },

  async 'after a lost connection the missed changes are loaded'() {
    const { sample, ctx } = await bottles(1)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me })
    const { page: m, ctx: mctx } = await desk(MANAGER)
    await at(m, '/mine')
    await mctx.setOffline(true)
    await m.getByText('Offline', { exact: true }).first().waitFor({ timeout: 45000 })
    await m.getByText(/You are offline\. Sending, accepting/).waitFor()
    await api(ctx, 'POST', `/transfers/${t.id}/send`, { version: t.version, warning_reason: 'Checked', request_key: key(), signature: { printed_name: 'Researcher', method: 'typed', consent: true } })
    await mctx.setOffline(false)
    const from = performance.now()
    await m.getByRole('link', { name: t.number }).waitFor({ timeout: 45000 })
    times.push(['Loaded after the connection came back', Math.round(performance.now() - from)])
    await m.getByText('Live', { exact: true }).first().waitFor({ timeout: 60000 })
  },

  async 'two people accept at the same moment: one of them does it'() {
    const { sample, ctx } = await bottles(1)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me })
    await api(ctx, 'POST', `/transfers/${t.id}/send`, { version: t.version, warning_reason: 'Checked', request_key: key(), signature: { printed_name: 'Researcher', method: 'typed', consent: true } })
    const pages = await Promise.all([desk(MANAGER), desk(MANAGER)])
    for (const { page } of pages) {
      await at(page, `/transfers/${t.id}`)
      await page.getByRole('button', { name: 'Accept', exact: true }).click()
      await dialog(page).getByRole('button', { name: 'All here and good' }).click()
      await dialog(page).getByLabel('How').selectOption('typed')
      await dialog(page).locator('fieldset input[type=checkbox]').last().check()
    }
    const answers = await Promise.all(pages.map(async ({ page }) => {
      const answer = page.waitForResponse((r) => r.url().endsWith('/accept'))
      await dialog(page).getByRole('button', { name: 'Sign and save' }).click()
      return (await answer).status()
    }))
    assert.deepEqual(answers.sort(), [200, 409])
  },

  async 'analysis, return and disposal by two people'() {
    const { sample, ctx } = await bottles(1)
    const lab = await laboratory()
    const { page: a, ctx: actx } = await desk(ANALYST)
    const t = await draft(ctx, sample, { type: 'laboratory', to_laboratory_id: lab.id })
    const signature = { printed_name: 'Test', method: 'typed', consent: true }
    await api(ctx, 'POST', `/transfers/${t.id}/send`, { version: t.version, warning_reason: 'Checked', request_key: key(), signature })
    const item = (await details(actx, t)).items[0]
    await api(actx, 'POST', `/transfers/${t.id}/scans`, { code: item.code })
    await api(actx, 'PUT', `/transfers/${t.id}/items`, { containers: [item.container_id], result: 'accepted', condition: 'good', seal_state: 'none', label_readable: true, amount_enough: true, container_correct: true, preservation_ok: true })
    await api(actx, 'POST', `/transfers/${t.id}/receive`, { version: (await details(actx, t)).version, request_key: key(), signature })
    const open = (page) => at(page, `${BASE}/dashboard/samples/${sample.id}?tab=custody`)
    await open(a)
    assert.equal(await a.getByRole('link', { name: 'Details', exact: true }).count(), 0, 'the laboratory sees no data of the project')
    const { page: r } = await desk(RESEARCHER)
    await open(r)
    await a.getByRole('button', { name: 'Take for analysis: container 1' }).click()
    await dialog(a).getByText(/Lead \(Pb\)/).click()
    await dialog(a).getByLabel(/^Reason/).fill('No limit is set yet')
    await measured('Taken for analysis, seen on the sample', a, '/analysis-use', () => dialog(a).getByRole('button', { name: 'Take for analysis' }).click(), () => r.getByText('In analysis', { exact: true }).first().waitFor())
    await a.getByRole('button', { name: 'End analysis: container 1' }).click()
    await dialog(a).getByLabel(/^Amount used/).fill('600')
    await dialog(a).getByRole('button', { name: 'Save' }).click()
    await dialog(a).getByText('Only 500 mL are left.').waitFor()
    await dialog(a).getByLabel(/^Amount used/).fill('0.1')
    await dialog(a).getByLabel('Unit').selectOption('L')
    await dialog(a).getByRole('button', { name: 'Save' }).click()
    await r.getByText('400 mL').first().waitFor()
    await a.getByRole('button', { name: 'Ask for disposal: container 1' }).click()
    await dialog(a).getByLabel(/^Reason/).fill('The analysis is finished')
    await dialog(a).getByRole('button', { name: 'Ask for disposal' }).click()
    await a.getByText('Disposal requested').waitFor()
    assert.equal(await a.getByRole('button', { name: /^Approve/ }).count(), 0, 'not by the person who asked')
    const { page: m } = await desk(MANAGER)
    await at(m, '/disposal')
    await m.getByRole('button', { name: `Approve: ${sample.sample_code}, container 1` }).click()
    await dialog(m).getByRole('button', { name: 'Approve' }).click()
    await a.getByRole('button', { name: new RegExp(`^(Record|Dispose).*${sample.sample_code}`) }).click()
    await dialog(a).getByLabel(/^Method/).fill('Hazardous waste')
    await measured('Disposed of, seen on the sample', a, '/finish', () => dialog(a).getByRole('button', { name: 'Save disposal' }).click(), () => r.getByText('1 of 1 disposed of').waitFor())
    assert.equal((await api(ctx, 'GET', `/samples/${sample.id}`)).status, 'disposed')
  },

  async 'a transfer is prepared on the phone without a connection'() {
    const { sample, ctx } = await bottles(2)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me }) // shows the codes of the labels
    const codes = (await details(ctx, t)).items.map((i) => i.code)
    await api(ctx, 'POST', `/transfers/${t.id}/cancel`, { request_key: key() })
    const { page, ctx: pctx } = await phone()
    await page.goto(`${BASE}/field/transfer`)
    await page.getByRole('heading', { name: 'Prepare a transfer' }).waitFor()
    await pctx.setOffline(true)
    for (const code of codes) { await page.getByLabel('Code on the label').fill(code); await page.getByRole('button', { name: 'Add', exact: true }).click() }
    await page.getByRole('heading', { name: '2 scanned' }).waitFor()
    await pctx.setOffline(false)
    await page.goto(`${CUSTODY}/new-transfer`)
    await page.getByRole('heading', { name: 'Containers (2)' }).waitFor()
    await page.evaluate(() => { for (const name of Object.keys(localStorage)) if (name.includes('transfer')) localStorage.removeItem(name) })
  },

  async 'somebody else gets no transfer, and no button'() {
    const { sample, ctx } = await bottles(1)
    const me = (await api(await manager(), 'GET', '/auth/me')).user.id
    const t = await draft(ctx, sample, { type: 'person', to_user_id: me })
    const { page } = await desk(ANALYST)
    await page.goto(`${CUSTODY}/transfers/${t.id}`)
    await page.getByText('Transfer not found').waitFor()
    await page.goto(`${BASE}/dashboard/samples/${sample.id}?tab=custody`)
    await page.getByText(/not found|cannot open|no access/i).first().waitFor()
  },
}

const wanted = process.argv.slice(2)
let failed = 0
for (const [name, run] of Object.entries(tests)) {
  if (wanted.length && !wanted.some((word) => name.includes(word))) continue
  const from = Date.now()
  try { await run(); console.log(`ok    ${name} (${((Date.now() - from) / 1000).toFixed(1)} s)`) } catch (err) {
    failed += 1
    console.log(`FAIL  ${name}\n      ${String(err.message).split('\n').slice(0, 6).join('\n      ')}\n      ${err.stack.split('\n').find((l) => l.includes('custody.mjs')) ?? ''}`)
    if (process.env.E2E_SHOTS) await shots(process.env.E2E_SHOTS, `custody-${name.slice(0, 12).replace(/\W/g, '-')}`)
  }
}
for (const [what, ms] of times) console.log(`time  ${what}: ${ms} ms`)
await closeAll()
process.exit(failed ? 1 : 0)
