// What the browser tests share: the installed Chrome, two people, and a visit made through the API.
import assert from 'node:assert/strict'
import { chromium } from 'playwright-core'

const need = (name) => process.env[name] ?? (console.error(`Set ${name}. FIELD.md, CUSTODY.md and METALS.md say how.`), process.exit(2))
export const BASE = need('E2E_URL').replace(/\/$/, '')
const PASSWORD = need('E2E_PASSWORD')
export const MANAGER = process.env.E2E_MANAGER ?? 'manager@example.test'
export const RESEARCHER = process.env.E2E_RESEARCHER ?? 'researcher@example.test'
export const ANALYST = process.env.E2E_ANALYST ?? 'analyst@example.test'
// The tests write samples: only a test copy on this computer is allowed.
assert.match(new URL(BASE).hostname, /^(localhost|127\.0\.0\.1|.+\.(localhost|test))$/, 'E2E_URL must be a test copy on this computer.')

export const HERE = { latitude: 23.72, longitude: 90.32, accuracy: 6 }
const PHONE = { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, permissions: ['geolocation'], geolocation: HERE }
const DESK = { viewport: { width: 1440, height: 900 } }

let browser
const pages = []
/** What every open page shows, to understand a failure. */
export async function shots(dir, name) {
  for (const [i, page] of pages.filter((p) => !p.isClosed()).entries()) await page.screenshot({ path: `${dir}/${name}-${i}.png`, fullPage: true, timeout: 5000 }).catch(() => {})
  pages.length = 0
}
const cookies = {}
async function open(mail, options) {
  browser ??= await chromium.launch({ channel: 'chrome' })
  cookies[mail] ??= await logIn(await browser.newContext(), mail)
  const ctx = await browser.newContext({ ...options, storageState: cookies[mail] })
  const page = await ctx.newPage()
  pages.push(page)
  page.setDefaultTimeout(15000)
  return { ctx, page }
}
async function logIn(ctx, mail) {
  await fillLogin(await ctx.newPage(), mail)
  const state = await ctx.storageState()
  await ctx.close()
  return state
}
export async function fillLogin(page, mail, go = true) {
  if (go) await page.goto(`${BASE}/login`)
  await page.getByLabel(/email/i).first().fill(mail)
  await page.locator('input[type=password]').first().fill(PASSWORD)
  await page.locator('form button[type=submit]').first().click()
  await page.waitForURL(/dashboard|field/)
}
export const phone = (options = {}, mail = RESEARCHER) => open(mail, { ...PHONE, ...options })
export const desk = (mail = MANAGER) => open(mail, DESK)
/** A phone whose data stays on the disk, so that the browser can be closed. */
export async function phoneOnDisk(dir, options = {}) {
  const ctx = await chromium.launchPersistentContext(dir, { channel: 'chrome', ...PHONE, ...options })
  const page = ctx.pages()[0] ?? await ctx.newPage()
  pages.push(page)
  page.setDefaultTimeout(15000)
  return { ctx, page }
}
export const closeAll = () => browser?.close()

/** The API with the login of this browser */
let organization
export async function api(ctx, method, path, data) {
  const { cookies: all } = await ctx.storageState()
  const token = decodeURIComponent(all.find((c) => c.name === 'XSRF-TOKEN')?.value ?? '')
  const answer = await ctx.request.fetch(`${BASE}/api/v1${path}`, { method, data, headers: { Accept: 'application/json', Referer: `${BASE}/`, Origin: BASE, 'X-XSRF-TOKEN': token, ...(organization ? { 'X-Organization-Id': String(organization) } : {}) } })
  const body = await answer.json().catch(() => ({}))
  if (!answer.ok()) throw Object.assign(new Error(`${method} ${path}: ${answer.status()} ${JSON.stringify(body).slice(0, 400)}`), { status: answer.status() })
  return body.data
}

const RIVER = { type: 'Polygon', coordinates: [[[90.3, 23.7], [90.34, 23.7], [90.34, 23.74], [90.3, 23.74], [90.3, 23.7]]] }
let boss
let who
export const manager = async () => (boss ??= await desk()).ctx
/** From here on api() works in the organization of the manager. */
export const enterOrganization = async () => { organization ??= (await api(await manager(), 'GET', '/auth/organizations')).organizations[0].id }
/** An active project with the researcher in it, and a visit of today. */
export async function makeVisit(about, { sites = 2, project, photos = [], days = 0 } = {}) {
  const name = `${about} ${Date.now().toString(36)}` // the list shows the visits of earlier runs too
  const ctx = await manager()
  const say = (method, path, data) => api(ctx, method, path, data)
  if (!who) {
    await enterOrganization()
    const other = await phone()
    who = (await api(other.ctx, 'GET', '/auth/me')).user.id
    await other.ctx.close()
  }
  const day = (by) => new Date(Date.now() + by * 86400000).toISOString().slice(0, 10)
  if (!project) {
    project = (await say('POST', '/projects', { name: `Browser test: ${name}`, start_date: day(-30) })).id
    await say('POST', `/projects/${project}/objectives`, { title: 'Test' })
    await say('PUT', `/projects/${project}/study-area`, { name: 'Test river', country: 'BD', version: null })
    await say('POST', `/projects/${project}/members`, { user_id: who, member_role: 'researcher' })
    await say('POST', `/projects/${project}/status`, { status: 'active' })
  }
  const plan = (await say('POST', `/projects/${project}/sampling-plans`, { name, sample_environment: 'water', method: 'random', area_source: 'drawn', area: RIVER, settings: { count: sites, seed: 7 }, field_requirements: { qc: {}, photos } })).id
  const version = async () => (await say('GET', `/sampling-plans/${plan}`)).version
  await say('POST', `/sampling-plans/${plan}/generate`, { version: await version(), confirm: [] })
  await say('POST', `/sampling-plans/${plan}/points/decide`, { action: 'accept' })
  await say('POST', `/sampling-plans/${plan}/approve`, { version: await version() })
  await say('POST', `/sampling-plans/${plan}/create-sites`, { site_type: 'river' })
  const points = (await say('GET', `/sampling-plans/${plan}/points?per_page=100`)).map((p) => p.id)
  const [visit] = await say('POST', `/sampling-plans/${plan}/visits`, { start_date: day(-days), end_date: day(0), members: [who], leader_id: who, point_ids: points, equipment: ['GPS', 'Bottles'] })
  return { project, plan, visit: visit.id, name, researcher: who }
}
export const record = async (visit) => api(await manager(), 'GET', `/visits/${visit}/field-record`)

/** Loads the visit on the phone and starts it. */
export async function prepare(page, { visit, name }, { start = true } = {}) {
  await page.goto(`${BASE}/field`)
  await page.getByRole('heading', { name: "Today's visits" }).waitFor()
  await page.locator('li', { hasText: name }).getByRole('button', { name: 'Prepare for offline' }).click()
  await page.locator('li', { hasText: name }).getByText('Ready for offline').waitFor()
  await page.goto(`${BASE}/field/visits/${visit}`)
  if (start) await page.getByRole('button', { name: 'Start the visit' }).click()
}
/** The app itself is stored: from here on pages open without a connection. */
export const appStored = (page) => page.evaluate(async () => { await navigator.serviceWorker.ready; while (!navigator.serviceWorker.controller) await new Promise((r) => { setTimeout(r, 50) }) })
export const synced = (page) => page.getByRole('link', { name: /\. 0 waiting/ }).waitFor({ timeout: 45000 })
export const waiting = async (page) => Number((await page.getByRole('link', { name: /waiting\. Open sync/ }).getAttribute('aria-label')).match(/(\d+) waiting/)[1])
/** Opens another page of the app without loading the site again. */
export const tab = (page, name) => page.getByRole('navigation', { name: 'Field Mode' }).getByRole('link', { name }).click()

const main = (page) => page.locator('.field-action .field-main-btn').last()
const heading = (page) => page.locator('h1').innerText()
export async function step(page, name) {
  await page.getByLabel('Go to').selectOption({ label: await page.getByLabel('Go to').locator('option', { hasText: name }).first().innerText() })
  await page.getByRole('heading', { name, level: 1 }).waitFor()
}
/** One sample through all its screens. change: { step: async (page) => … } */
export async function collect(page, { fieldId = 'F-1', change = {}, save = true } = {}) {
  await page.getByRole('button', { name: /^Collect (a )?sample|Add an unplanned sample/ }).first().click()
  await page.getByRole('radio', { name: 'Water', exact: true }).check()
  await page.getByRole('radio', { name: 'Surface Water' }).check()
  await page.getByLabel('Field ID').fill(fieldId)
  const does = {
    Details: () => page.getByRole('radio', { name: /No: total/ }).check(),
    Time: () => page.getByRole('button', { name: 'Now', exact: true }).click(),
    Position: () => capture(page),
    Depth: async () => { await page.getByLabel(/^Top/).fill('20'); await page.getByLabel(/^Unit/).selectOption('cm') },
    Containers: async () => {
      if (!(await page.locator('select[name$="type"]').count())) await page.getByRole('button', { name: /Add/ }).first().click()
      await page.locator('select[name$="type"]').first().selectOption({ index: 1 })
    },
    ...change,
  }
  for (let at = await heading(page); ;) {
    await does[at]?.(page)
    await reasons(page)
    if (at === 'Check and save') break
    await main(page).click()
    await page.waitForFunction((old) => document.querySelector('h1').innerText !== old, at)
    at = await heading(page)
  }
  if (save) { await page.getByRole('button', { name: 'Save sample' }).click(); await page.getByRole('heading', { name: 'Check and save' }).waitFor({ state: 'detached' }) }
}
/** A reason for each open warning. A reason comes with a little delay after what it is about. */
export async function reasons(page) {
  await page.waitForTimeout(120)
  for (const input of await page.locator('main input[name^="reason."], main input[name$=".reason"]').all()) if (!(await input.inputValue())) await input.fill('Checked in the field')
}
export async function capture(page) {
  await page.getByRole('button', { name: /^Capture GPS/ }).click()
  await page.getByRole('button', { name: 'Use this position' }).click()
}
export async function sign(page) {
  const pad = page.locator('canvas[role=img]')
  await pad.scrollIntoViewIfNeeded()
  const box = await pad.boundingBox()
  await page.mouse.move(box.x + 40, box.y + 60)
  await page.mouse.down()
  for (let i = 0; i < 20; i++) await page.mouse.move(box.x + 40 + i * 12, box.y + 60 + Math.sin(i) * 25)
  await page.mouse.up()
  await page.getByRole('checkbox', { name: /I looked at/ }).check()
  await page.getByRole('button', { name: 'Sign', exact: true }).click()
  await page.getByText('Signed by').waitFor()
}
/** Every site is done or skipped, the visit is finished and signed. */
export async function finish(page) {
  await page.getByRole('heading', { name: 'Review and sign' }).waitFor()
  for (const input of await page.getByLabel(/Why you continue/).all()) await input.fill('Checked in the field')
  await page.getByRole('button', { name: 'Finish the visit' }).click()
  await sign(page)
}
/** A large picture without a person or a place in it: dots of all colours, which a JPEG cannot make small. */
let picture
const makePicture = (page) => page.evaluate(async () => {
  const canvas = Object.assign(document.createElement('canvas'), { width: 3200, height: 2400 })
  const ctx = canvas.getContext('2d')
  const image = ctx.createImageData(3200, 2400)
  for (let i = 0; i < image.data.length; i++) image.data[i] = i % 4 === 3 ? 255 : Math.random() * 255
  ctx.putImageData(image, 0, 0)
  return canvas.toDataURL('image/jpeg', 0.8).split(',')[1]
})
export async function takePhoto(page, caption = '') {
  picture ??= Buffer.from(await makePicture(page), 'base64')
  await page.locator('input[aria-label="Take a photo"]').first().setInputFiles({ name: 'photo.jpg', mimeType: 'image/jpeg', buffer: picture })
  await page.getByRole('button', { name: 'Keep the photo' }).waitFor({ timeout: 30000 })
  if (caption) await page.getByLabel(/Caption/).fill(caption)
  await page.getByRole('button', { name: 'Keep the photo' }).click()
}
