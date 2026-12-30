// Small things the screens of Field Mode share.
import { useParams } from 'react-router-dom'
import { humanize } from '../access.js'
import { labelOf } from '../research.js'
import { nameOf } from '../samples.js'
import { CONDITIONS, showCode } from '../tracking.js'
import { sampleTitle, store, useField } from './app.js'
import { valueAt } from './form.js'
import { isUnsent } from './store.js'

/** The visit of the address; writable: new work may be written on this phone. */
export function useVisit() {
  const { id } = useParams()
  useField()
  const visitId = Number(id)
  const pack = store.pack(visitId)
  const view = store.view(visitId)
  if (!view) return { visitId, view: null }
  const locked = !!view.visit.locked_at
  const closed = locked ? 'The field record is signed, so it is locked. Add a correction to a note, or ask a Project Manager to reopen the visit.'
    : pack.gone ? 'You cannot open this visit on the server any more. What you recorded stays here and waits for a Project Manager.'
      : !view.visit.can_collect ? 'This visit takes no new field work. The project may be on hold or closed, or you are not in the team.' : ''
  return { visitId, pack, view, locked, closed, writable: !closed }
}

export const at = (iso) => (iso ? new Date(iso).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '')
export const isTaken = (s) => !s.draft && !['planned', 'cancelled'].includes(s.status)
/** Whose place in the plan: samples of the site, and what is planned there and not started yet. */
export function planOf(view, site) {
  const points = view.points.filter((p) => p.sampling_site_id === site.id)
  const samples = view.samples.filter((s) => s.sampling_site?.ref === site.ref && s.status !== 'cancelled')
  return { points, samples, open: points.filter((p) => !samples.some((s) => s.point_id === p.id)), taken: samples.filter(isTaken) }
}
export const isDone = (site) => ['done', 'skipped'].includes(site.progress.status)

export const CUSTODY = {
  types: [['taken', 'Taken into custody'], ['moved', 'Moved to location'], ['stored', 'Placed in storage'], ['checked', 'Checked']].map(([value, label]) => ({ value, label, needs_location: ['moved', 'stored'].includes(value) })),
  conditions: Object.entries(CONDITIONS).map(([value, [label]]) => ({ value, label, problem: value !== 'good' })),
}

const containerOf = (view, ref) => {
  const sample = view.samples.find((s) => s.containers.some((c) => c.ref === ref))
  return sample ? `container ${sample.containers.find((c) => c.ref === ref).number} of ${sampleTitle(sample)}` : 'a container that is not here any more'
}
const siteName = (view, ref) => view.sites.find((s) => s.ref === ref)?.site_name ?? 'a site'
const sampleName = (view, ref) => { const s = view.samples.find((row) => row.ref === ref); return s ? sampleTitle(s) : 'a sample' }

/** A waiting record in the words of the person. */
export function recordTitle({ kind, ref, values: v = {} }, view) {
  if (!view) return humanize(kind)
  const about = v.sample ? sampleName(view, v.sample) : v.site ? siteName(view, v.site) : 'the visit'
  return {
    visit: () => ({ start: 'Visit started', pause: 'Visit paused', resume: 'Visit continued' })[v.action], site: () => `New site: ${v.site_name || 'without a name'}`, site_status: () => `${siteName(view, v.site)}: ${humanize(v.status).toLowerCase()}`,
    sample: () => `Sample ${sampleName(view, ref)}`, status: () => `${sampleName(view, v.sample)}: ${humanize(v.to).toLowerCase()}`, code: () => `Code ${showCode(v.code)} for ${containerOf(view, v.container)}`,
    custody: () => `${labelOf(CUSTODY.types.map((t) => [t.value, t.label]), v.type)}: ${containerOf(view, v.container)}`, note: () => `${{ note: 'Note', correction: 'Correction', comment: 'Comment' }[v.kind]} for ${about}`,
    photo: () => `Photo of ${about}`, finish: () => 'Visit finished', signature: () => `Signature of ${v.printed_name}`,
  }[kind]()
}

const LABELS = { sampling_site_id: 'Sampling site', collected_by: 'Collector', original_sample_id: 'Duplicate of', field_code: 'Field ID', qc_kind: 'QC kind', place: 'Position', body: 'Text', mark: 'Mark', choices: 'Quick choices', time_unknown: 'Time is not known', is_filtered: 'Filtered' }
/** One side of a conflict: { label, text } */
export function conflictText(record, conflict, view) {
  const [first, second, third] = conflict.path.split('.')
  const label = first === 'containers' ? `Container${third ? `: ${humanize(third).toLowerCase()}` : ''}` : LABELS[conflict.path] ?? humanize(second ? `${first === 'details' ? '' : `${first} `}${second}`.trim() : first)
  const say = (value) => {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && !value.length)) return first === 'containers' && !third ? 'Removed' : 'Empty'
    if (first === 'sampling_site_id') return siteName(view, value)
    if (first === 'original_sample_id') return sampleName(view, value)
    if (first === 'collected_by') return view.options.members.find((m) => String(m.id) === String(value))?.name ?? String(value)
    if (first === 'team') return value.map((id) => view.options.members.find((m) => m.id === id)?.name ?? id).join(', ')
    if (first === 'place') return `${value.latitude}, ${value.longitude}`
    if (first === 'readings') return [value.value, value.unit, value.instrument].filter(Boolean).join(' ') || 'Empty'
    if (first === 'containers' && !third) return nameOf(value.type || 'container')
    if (typeof value === 'object') return Object.values(value).flat().filter(Boolean).map(humanize).join(', ') || 'Empty'
    return typeof value === 'boolean' ? (value ? 'Yes' : 'No') : /^[a-z]+(_[a-z]+)*$/.test(value) ? nameOf(value) : String(value)
  }
  const mine = record.kind === 'note' ? record.values[conflict.path] : valueAt(record.form, conflict.path)
  return { label, mine: say(conflict.mine ?? mine), theirs: say(conflict.theirs) }
}

export const waitingOf = (visitId) => store.records(visitId).filter(isUnsent)
