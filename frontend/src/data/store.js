// Browser-side data store (localStorage) until the Laravel API is connected.
// Every page reads from useDB() and writes through `db`, so swapping in the API later touches only this file.
import { useSyncExternalStore } from 'react'
import { DEFAULT_REFERENCES, MEDIUM_LABEL, mediumOf } from './reference.js'

const KEY = 'metalindex.db'
const VERSION = 1

// ---------- sample dataset (clearly labelled in the UI) ----------

function rng(seed) {
  let s = seed
  return () => (s = (s * 16807) % 2147483647) / 2147483647
}
const round = (v) => +v.toPrecision(3)

const RANGES = {
  water: { Pb: [0.005, 0.09], Cd: [0.001, 0.012], Cr: [0.01, 0.08], As: [0.003, 0.04], Hg: [0.0005, 0.008], Ni: [0.01, 0.09], Cu: [0.02, 0.6] },
  solid: { Pb: [18, 85], Cd: [0.2, 2.4], Cr: [55, 160], As: [6, 28], Hg: [0.08, 0.9], Ni: [30, 95], Cu: [25, 110], Zn: [70, 280] },
}
const LOD = {
  water: { Pb: 0.001, Cd: 0.0005, Cr: 0.002, As: 0.001, Hg: 0.0002, Ni: 0.002, Cu: 0.005 },
  solid: { Pb: 0.5, Cd: 0.05, Cr: 1, As: 0.5, Hg: 0.02, Ni: 1, Cu: 1, Zn: 2 },
}

function seed() {
  const projects = [
    ['prj-1', 'Dhaka River Heavy Metal Study', 'Dhaka, Bangladesh', 'In Progress', '2026-01-15', 'Surface-water monitoring of the Buriganga and Turag rivers.'],
    ['prj-2', 'Soil Contamination Assessment', 'Rangpur', 'Completed', '2025-09-01', 'Agricultural soils on the Teesta floodplain.'],
    ['prj-3', 'Groundwater Quality Analysis', 'Chattogram', 'In Progress', '2026-02-10', 'Tube-well groundwater around Chattogram.'],
    ['prj-4', 'Coastal Sediment Study', "Cox's Bazar", 'Planning', '2026-07-01', 'Planned beach and estuary sediment survey.'],
    ['prj-5', 'Industrial Area Monitoring', 'Gazipur', 'Completed', '2025-11-20', 'Soils near the Konabari industrial zone.'],
  ].map(([id, name, location, status, startDate, description]) => ({ id, name, location, status, startDate, description }))

  const sites = [
    ['site-1', 'Buriganga — Sadarghat', 'prj-1', 'Surface Water', 23.7046, 90.4066],
    ['site-2', 'Turag — Tongi Bridge', 'prj-1', 'Surface Water', 23.8836, 90.4005],
    ['site-3', 'Teesta Floodplain', 'prj-2', 'Soil', 25.7559, 89.2445],
    ['site-4', 'Karnaphuli Tube Well', 'prj-3', 'Groundwater', 22.3236, 91.8437],
    ['site-5', 'Patenga Tube Well', 'prj-3', 'Groundwater', 22.2465, 91.79],
    ['site-6', "Cox's Bazar Shoreline", 'prj-4', 'Sediment', 21.4272, 91.9702],
    ['site-7', 'Konabari Industrial Zone', 'prj-5', 'Soil', 24.01, 90.33],
  ].map(([id, name, projectId, sampleType, lat, lng]) => ({ id, name, projectId, sampleType, lat, lng, elevation: '', description: '' }))

  const rand = rng(20260115)
  const samples = []
  const measurements = []
  let n = 1
  for (const site of sites) {
    if (site.projectId === 'prj-4') continue // planned: no samples yet
    for (let k = 0; k < 2; k++) {
      const id = `smp-${n}`
      const medium = mediumOf(site.sampleType)
      const status = n === 10 ? 'Received by Laboratory' : 'Analyzed'
      samples.push({
        id,
        code: `SMP-${String(n).padStart(3, '0')}`,
        siteId: site.id,
        type: site.sampleType,
        collectedOn: `2026-0${(n % 6) + 3}-${String(4 + n).padStart(2, '0')}`,
        depth: medium === 'water' ? '0.3' : '0.15',
        preservation: medium === 'water' ? 'HNO₃, 4 °C' : 'Air-dried, sealed bag',
        collector: '',
        status,
        notes: '',
      })
      if (status === 'Analyzed') {
        for (const [metal, [lo, hi]] of Object.entries(RANGES[medium])) {
          measurements.push({
            id: `msr-${measurements.length + 1}`,
            sampleId: id,
            metal,
            value: round(lo + (hi - lo) * rand()),
            lod: LOD[medium][metal],
            method: medium === 'water' ? 'ICP-MS' : 'AAS after acid digestion',
            analyst: '',
            analyzedOn: `2026-0${(n % 6) + 3}-${String(12 + n).padStart(2, '0')}`,
          })
        }
      }
      n++
    }
  }

  return { version: VERSION, sample: true, projects, sites, samples, measurements, users: [], references: structuredClone(DEFAULT_REFERENCES), activity: [], readAlerts: [] }
}

const empty = () => ({ version: VERSION, sample: false, projects: [], sites: [], samples: [], measurements: [], users: [], references: structuredClone(DEFAULT_REFERENCES), activity: [], readAlerts: [] })

// ---------- store ----------

/** Reads a stored database; null when missing or unusable. Fields added after a browser saved its data get defaults. */
function parse(json) {
  try {
    const s = JSON.parse(json)
    if (s?.version === VERSION) return { ...s, activity: s.activity ?? [], readAlerts: s.readAlerts ?? [] }
  } catch {
    /* unusable data: the caller falls back to the sample dataset */
  }
  return null
}

let state = parse(localStorage.getItem(KEY)) ?? seed()
const listeners = new Set()

const emit = () => listeners.forEach((l) => l())

function commit(next) {
  state = next
  localStorage.setItem(KEY, JSON.stringify(state))
  emit()
}

// Live updates: a change saved in another tab or window of this browser shows up here at once.
window.addEventListener('storage', (e) => {
  if (e.key !== KEY && e.key !== null) return // key is null when the whole storage was cleared
  state = parse(localStorage.getItem(KEY)) ?? seed()
  emit()
})

export function useDB() {
  return useSyncExternalStore(
    (cb) => {
      listeners.add(cb)
      return () => listeners.delete(cb)
    },
    () => state,
  )
}

export const uid = (prefix) => `${prefix}-${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`

const PREFIX = { projects: 'prj', sites: 'site', samples: 'smp', measurements: 'msr', users: 'usr' }

// ---------- activity log ----------

const ACTIVITY_LIMIT = 200

/** Identifies this tab, so it can tell its own changes from those made in another one. */
export const TAB_ID = uid('tab')

let actor = ''
/** Name recorded with each activity entry (the signed-in user). */
export const setActor = (name) => {
  actor = name || ''
}

const NOUN = { projects: 'project', sites: 'sampling site', samples: 'sample', measurements: 'result', users: 'team member' }
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`

function nameOf(coll, row, s) {
  if (coll === 'samples') return row.code
  if (coll === 'measurements') return `${row.metal} for ${s.samples.find((x) => x.id === row.sampleId)?.code ?? 'unknown sample'}`
  return row.name
}

/** Saves `next` together with an activity entry describing the change. */
function record(next, action, kind, text) {
  const entry = { id: uid('act'), at: new Date().toISOString(), action, kind, text, by: actor, tab: TAB_ID }
  commit({ ...next, activity: [entry, ...next.activity].slice(0, ACTIVITY_LIMIT) })
}

export const db = {
  add(coll, item) {
    const row = { ...item, id: uid(PREFIX[coll]) }
    record({ ...state, [coll]: [...state[coll], row] }, 'added', coll, `Added ${NOUN[coll]} ${nameOf(coll, row, state)}`)
    return row
  },
  addMany(coll, items) {
    if (!items.length) return
    const rows = items.map((it) => ({ ...it, id: uid(PREFIX[coll]) }))
    record({ ...state, [coll]: [...state[coll], ...rows] }, 'imported', coll, `Imported ${plural(rows.length, NOUN[coll])}`)
  },
  update(coll, id, patch) {
    const before = state[coll].find((r) => r.id === id)
    if (!before || Object.keys(patch).every((k) => patch[k] === before[k])) return
    const after = { ...before, ...patch }
    const name = nameOf(coll, after, state)
    const field = ['status', 'role'].find((k) => before[k] !== after[k])
    const text = field ? `${name}: ${field} changed from ${before[field]} to ${after[field]}` : `Updated ${NOUN[coll]} ${name}`
    record({ ...state, [coll]: state[coll].map((r) => (r.id === id ? after : r)) }, 'updated', coll, text)
  },
  /** Removes a record and everything that depends on it (project → sites → samples → measurements). */
  remove(coll, id) {
    const row = state[coll].find((r) => r.id === id)
    if (!row) return
    let { projects, sites, samples, measurements, users } = state
    const dropSamples = (ids) => {
      samples = samples.filter((s) => !ids.has(s.id))
      measurements = measurements.filter((m) => !ids.has(m.sampleId))
    }
    const dropSites = (ids) => {
      sites = sites.filter((s) => !ids.has(s.id))
      dropSamples(new Set(samples.filter((s) => ids.has(s.siteId)).map((s) => s.id)))
    }
    if (coll === 'projects') {
      projects = projects.filter((p) => p.id !== id)
      dropSites(new Set(sites.filter((s) => s.projectId === id).map((s) => s.id)))
    } else if (coll === 'sites') dropSites(new Set([id]))
    else if (coll === 'samples') dropSamples(new Set([id]))
    else if (coll === 'measurements') measurements = measurements.filter((m) => m.id !== id)
    else if (coll === 'users') users = users.filter((u) => u.id !== id)
    const lost = [
      [state.sites.length - sites.length, 'site', 'sites'],
      [state.samples.length - samples.length, 'sample', 'samples'],
      [state.measurements.length - measurements.length, 'result', 'measurements'],
    ]
      .filter(([n, , c]) => n > 0 && c !== coll)
      .map(([n, word]) => plural(n, word))
    record(
      { ...state, projects, sites, samples, measurements, users },
      'deleted',
      coll,
      `Deleted ${NOUN[coll]} ${nameOf(coll, row, state)}${lost.length ? ` with ${lost.join(', ')}` : ''}`,
    )
  },
  setReferences(medium, values) {
    record(
      { ...state, references: { ...state.references, [medium]: { ...state.references[medium], values } } },
      'updated',
      'references',
      `Updated ${MEDIUM_LABEL[medium].toLowerCase()} reference values`,
    )
  },
  resetReferences(medium) {
    record(
      { ...state, references: { ...state.references, [medium]: structuredClone(DEFAULT_REFERENCES[medium]) } },
      'updated',
      'references',
      `Reset ${MEDIUM_LABEL[medium].toLowerCase()} reference values to the defaults`,
    )
  },
  markAlertsRead(ids) {
    const read = new Set(state.readAlerts)
    if (ids.every((id) => read.has(id))) return
    commit({ ...state, readAlerts: [...new Set([...state.readAlerts, ...ids])] })
  },
  restoreSample: () => record(seed(), 'restored', 'data', 'Restored the sample dataset'),
  clear: () => record(empty(), 'deleted', 'data', 'Cleared all data'),
}

// ---------- selectors ----------

export function indexBy(rows) {
  return Object.fromEntries(rows.map((r) => [r.id, r]))
}

/** Measurements joined with their sample, site and project. */
export function enrich(d) {
  const samples = indexBy(d.samples)
  const sites = indexBy(d.sites)
  const projects = indexBy(d.projects)
  return d.measurements
    .map((m) => {
      const sample = samples[m.sampleId]
      const site = sample && sites[sample.siteId]
      return { ...m, sample, site, project: site && projects[site.projectId], medium: mediumOf(sample?.type) }
    })
    .filter((r) => r.sample)
}

/** Value used in calculations: results below the LOD are substituted with LOD/2. */
export const calcValue = (m) => (m.lod > 0 && m.value < m.lod ? m.lod / 2 : m.value)

/** One entry per sample: { sample, site, project, medium, conc: { metal: value } }. */
export function concBySample(rows) {
  const out = {}
  for (const r of rows) {
    const e = (out[r.sampleId] ||= { sample: r.sample, site: r.site, project: r.project, medium: r.medium, sums: {}, counts: {} })
    e.sums[r.metal] = (e.sums[r.metal] || 0) + calcValue(r)
    e.counts[r.metal] = (e.counts[r.metal] || 0) + 1
  }
  return Object.values(out).map((e) => ({
    ...e,
    conc: Object.fromEntries(Object.keys(e.sums).map((m) => [m, e.sums[m] / e.counts[m]])),
  }))
}
