import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  Archive, BadgeCheck, Ban, CircleCheck, CircleDashed, CircleDot, CircleHelp, CirclePause, CircleSlash, CircleX, ClockAlert, FileText, Loader2, PenLine, Trash2, TriangleAlert, Upload, Wrench,
} from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { ACCREDITATION_STATES, INSTRUMENT_STATES, LAB_STATES, labPath, OFFERED_TYPES, REPORT_STATES, VERSION_STATES } from '../../lib/laboratory.js'
import { differences } from '../../lib/metals.js'
import { fmtDay, fmtNumber, fmtSize, fmtTime, labelOf, SAMPLE_TYPES, showUnit } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, ICON_BTN, Table } from '../dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Notice } from '../access/ui.jsx'
import { FormDialog } from '../organization/parts.jsx'
import { ActionDialog, Mark, Picture } from '../custody/parts.jsx'
import ConflictDialog from '../metals/ConflictDialog.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'

// Every state with an icon and its name, so nobody needs the colour.
const LAB = { draft: [CircleDashed, 'gray'], active: [CircleCheck, 'green'], suspended: [CirclePause, 'orange'], archived: [Archive, 'gray'] }
const INSTRUMENT = { available: [CircleCheck, 'green'], in_use: [CircleDot, 'blue'], maintenance: [Wrench, 'orange'], out_of_service: [CircleX, 'red'], retired: [Archive, 'gray'] }
const VERSION = { draft: [PenLine, 'gray'], in_review: [CircleDot, 'yellow'], approved: [CircleCheck, 'green'], replaced: [Archive, 'gray'] }
const ACCREDITATION = { valid: [CircleCheck, 'green'], ends_soon: [ClockAlert, 'orange'], expired: [CircleX, 'red'], suspended: [CirclePause, 'red'], withdrawn: [CircleSlash, 'red'], not_checked: [CircleHelp, 'yellow'] }
const REPORT = { draft: [PenLine, 'gray'], received: [CircleDashed, 'blue'], in_review: [CircleDot, 'yellow'], accepted: [CircleCheck, 'green'], questioned: [CircleHelp, 'orange'], replaced: [Archive, 'red'], withdrawn: [Ban, 'gray'] }
const state = (looks, names) => ({ value }) => <Mark icon={(looks[value] ?? [CircleHelp])[0]} tone={(looks[value] ?? [null, 'gray'])[1]}>{labelOf(names, value)}</Mark>
export const LabState = state(LAB, LAB_STATES)
export const InstrumentState = state(INSTRUMENT, INSTRUMENT_STATES)
export const VersionState = state(VERSION, VERSION_STATES)
export const AccreditationMark = state(ACCREDITATION, ACCREDITATION_STATES)
export const ReportState = state(REPORT, REPORT_STATES)

const SCOPE = { accredited: [BadgeCheck, 'green', 'Accredited for this test'], not_in_scope: [CircleSlash, 'gray', 'Not in the accredited scope'], not_checked: [CircleHelp, 'yellow', 'Not checked'] }
/** Of one metal, sample type, method and day; never of the whole laboratory. */
export function ScopeMark({ value }) {
  const { p } = useWorkspace()
  const [icon, tone, label] = SCOPE[value.state]
  return (
    <span className="flex flex-col items-start gap-1">
      <Mark icon={icon} tone={tone}>{label}</Mark>
      {value.certificate_number && <span className="text-[12px] text-ink/75 wrap-anywhere">{value.body}, {value.certificate_number}{value.state !== 'accredited' && value.certificate_state ? ` (${labelOf(ACCREDITATION_STATES, value.certificate_state).toLowerCase()})` : ''}. {value.checked_on ? `Checked on ${fmtDay(value.checked_on, p)}.` : 'Nobody checked it yet.'}</span>}
    </span>
  )
}

export const NotSet = ({ children = 'Not set' }) => <span className="text-ink/65">{children}</span>
export const Warning = ({ children }) => <span className="inline-flex items-start gap-1.5 text-[12.5px] font-semibold text-[#9a4a06]"><TriangleAlert className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> <span>{children}</span></span>
export const External = ({ href, children }) => <a href={href} target="_blank" rel="noreferrer" className={`${LINK} wrap-anywhere`}>{children ?? href}<span className="sr-only"> (opens in a new tab)</span></a>
/** What a fact rests on: who checked it and when, and the document. No general "verified". */
export function SourceLine({ row }) {
  const { p } = useWorkspace()
  return (
    <span className="block text-[12.5px] text-ink/75">
      {row.source_url ? <External href={row.source_url}>{row.source_name || row.source_url}</External> : row.source_name ?? 'No source'}. {row.checked_on ? `Checked by ${row.checked_by ?? 'somebody who left'} on ${fmtDay(row.checked_on, p)}.` : 'Not checked.'}
    </span>
  )
}
export const LabLink = ({ laboratory, tab }) => <Link to={labPath(laboratory.id, tab)} className={`${LINK} wrap-anywhere`}>{laboratory.name}</Link>

/** value with its unit, as the laboratory entered it. */
export const amountText = (value, unit, p) => (value === null || value === undefined ? null : `${fmtNumber(value, p)} ${showUnit(unit)}`)
export const rangeText = (row, p) => (row.range_min === null && row.range_max === null ? null : `${row.range_min === null ? '–' : fmtNumber(row.range_min, p)} to ${row.range_max === null ? '–' : fmtNumber(row.range_max, p)} ${showUnit(row.unit)}`)
const LOW = { low_enough: [CircleCheck, 'green', 'Low enough for the stored limits'], too_high: [TriangleAlert, 'orange', 'Cannot measure low enough'], not_set: [CircleHelp, 'gray', 'Quantification limit not set'], no_limit: [CircleHelp, 'gray', 'No limit stored'], not_comparable: [CircleHelp, 'gray', 'Cannot be compared'] }
/** The quantification limit against the limits that are stored for the metal. */
const micro = (text) => String(text).replace(/ u(?=g|mol)/, ' µ')
export function Comparison({ value }) {
  const [icon, tone, label] = LOW[value.state] ?? LOW.not_comparable
  const high = (value.limits ?? []).filter((l) => l.low_enough === false)
  return (
    <span className="flex flex-col items-start gap-1">
      <Mark icon={icon} tone={tone}>{label}</Mark>
      {high.map((l) => <span key={`${l.standard}-${l.limit}`} className="text-[12px] text-ink/75 wrap-anywhere">{l.standard}: {micro(l.limit)}{l.limit_in_unit !== l.limit && `, which is ${micro(l.limit_in_unit)}`}</span>)}
    </span>
  )
}

/** One of some words, as boxes to tick. */
export function Choices({ label, list, value, onChange, error, hint, required }) {
  return (
    <fieldset>
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">{label}{required && <span className="text-red-500"> *</span>}</legend>
      <div className="flex flex-wrap gap-2">
        {list.map(([key, name]) => (
          <label key={key} className="flex min-h-10 items-center gap-2 rounded-lg border border-ink/12 px-3 py-2 text-[13px] text-ink has-checked:border-leaf-600 has-checked:bg-mint">
            <input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked={value.includes(key)} onChange={(e) => onChange(e.target.checked ? [...value, key] : value.filter((x) => x !== key))} /> {name}
          </label>
        ))}
      </div>
      {error ? <span role="alert" className="mt-1 block text-[11.5px] text-red-600">{error}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/65">{hint}</span>}
    </fieldset>
  )
}
export const SampleTypes = ({ form, name = 'sample_types', label = 'Sample types', list = OFFERED_TYPES, ...rest }) => <Choices label={label} list={list} value={form.values[name]} onChange={(v) => form.set(name, v)} error={form.errors[name]} {...rest} />

const showValue = (value) => {
  if (value === null || value === undefined || value === '' || (Array.isArray(value) && !value.length)) return 'Empty'
  return Array.isArray(value) ? value.map((v) => (typeof v === 'string' ? labelOf(SAMPLE_TYPES, v) : typeof v === 'object' ? JSON.stringify(v) : v)).join(', ') : String(value)
}
/**
 * Changes a record. If somebody else saved it since this form was opened, the person sees both versions and decides; nothing is overwritten.
 * row: what the form starts from. formOf(row): its flat fields. load(): the newest row. toBody(values): what is sent. labels: names of the fields.
 */
export function EditDialog({ row, formOf, url, load, toBody, labels, show = showValue, children, ...rest }) {
  const [start, setStart] = useState(() => ({ base: formOf(row), values: formOf(row), version: row.version, round: 0 }))
  const [conflict, setConflict] = useState(null)
  const send = async (values) => {
    try {
      return await api.put(url, { ...toBody(values), version: start.version }, { timeout: 60000 })
    } catch (err) {
      if (err.response?.data?.code === 'edit_conflict') {
        const now = await load()
        setConflict({ mine: values, now: formOf(now), version: now.version })
      }
      throw err
    }
  }
  if (conflict) {
    const again = (values, version) => { setStart({ base: version === start.version ? start.base : conflict.now, values, version, round: start.round + 1 }); setConflict(null) }
    return (
      <ConflictDialog
        rows={differences(start.base, conflict.mine, conflict.now)} labelOf={(key) => labels[key] ?? key} show={show} onClose={() => again(conflict.mine, start.version)}
        onApply={(taken) => again({ ...conflict.mine, ...Object.fromEntries(taken.map((key) => [key, conflict.now[key]])) }, conflict.version)}
      />
    )
  }
  return <FormDialog key={start.round} clear submitLabel="Save" {...rest} initial={start.values} send={send}>{children}</FormDialog>
}

const SCANNED = { clean: 'No virus found', not_scanned: 'Not scanned for viruses' }
/** Files of a record. offered: [[purpose, label, accept]] that can be added here. canRemove: only what is not evidence. */
export function Files({ files = [], offered = [], id, can = false, onDone, empty = 'No file yet.', maxMb }) {
  const { p } = useWorkspace()
  const [busy, setBusy] = useState(null)
  const [failure, setFailure] = useState('')
  const [removing, setRemoving] = useState(null)
  const inputs = useRef({})
  const names = Object.fromEntries(offered.map(([purpose, label]) => [purpose, label]))
  const add = async (purpose, file) => {
    if (!file) return
    setBusy(purpose)
    setFailure('')
    const body = new FormData()
    Object.entries({ purpose, id, file }).forEach(([key, value]) => body.append(key, value))
    try { await api.post('/laboratory-files', body, { timeout: 180000 }); onDone('File saved.') } catch (err) { const { message, errors } = apiError(err); setFailure(errors.file ?? message) }
    setBusy(null)
    if (inputs.current[purpose]) inputs.current[purpose].value = ''
  }
  const open = async (file) => { setFailure(''); try { await downloadFromApi(`/laboratory-files/${file.id}`, {}, file.name) } catch (err) { setFailure(apiError(err).message) } }
  return (
    <div className="space-y-2.5 text-[13px] text-ink">
      {files.length === 0 ? <p className="text-ink/70">{empty}</p> : (
        <ul className="divide-y divide-ink/8">
          {files.map((f) => (
            <li key={f.id} className="flex items-start gap-3 py-2">
              {f.purpose === 'photo' ? <Picture url={`/laboratory-files/${f.id}`} alt={f.text || f.name} className="h-14 w-14 rounded-lg object-cover" /> : <FileText className="mt-0.5 h-4 w-4 shrink-0 text-ink/60" aria-hidden="true" />}
              <span className="min-w-0 flex-1">
                <button type="button" className={`${LINK} text-left wrap-anywhere`} onClick={() => open(f)}>{f.name}</button>
                <span className="block text-[12px] text-ink/70">{[names[f.purpose], fmtSize(f.size), SCANNED[f.scan_state] ?? f.scan_state, `${f.added_by ?? 'Somebody who left'}, ${fmtTime(f.added_at, p)}`].filter(Boolean).join(' · ')}</span>
              </span>
              {can && !f.kept && <button type="button" className={ICON_BTN} title="Remove" aria-label={`Remove ${f.name}`} onClick={() => setRemoving(f)}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
            </li>
          ))}
        </ul>
      )}
      <Notice>{failure}</Notice>
      {can && offered.length > 0 && (
        <div className="btn-row">
          {offered.map(([purpose, label, accept]) => (
            <span key={purpose}>
              <input ref={(el) => { inputs.current[purpose] = el }} type="file" hidden accept={accept ?? '.pdf,.jpg,.jpeg,.png'} aria-label={`Add: ${label}`} onChange={(e) => add(purpose, e.target.files[0])} />
              <button type="button" className={BTN_GHOST} disabled={!!busy} onClick={() => inputs.current[purpose].click()}>{busy === purpose ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Upload className="h-4 w-4" aria-hidden="true" />} {busy === purpose ? 'Sending…' : `Add: ${label.toLowerCase()}`}</button>
            </span>
          ))}
          {maxMb && <span className="self-center text-[12px] text-ink/70">PDF, JPG or PNG, {maxMb} MB at most.</span>}
        </div>
      )}
      {removing && <ConfirmDialog title={`Remove ${removing.name}?`} danger confirmLabel="Remove" consequences={['The file is deleted. That you removed it stays in the activity log.']} onClose={() => setRemoving(null)} onConfirm={async () => { await api.delete(`/laboratory-files/${removing.id}`); setRemoving(null); onDone('File removed.') }} />}
    </div>
  )
}

/** One question with a reason. extra: more fields to send. */
export const ReasonDialog = ({ text, label = 'Reason', hint, extra = {}, name = 'reason', rows = 2, max = 500, ...rest }) => (
  <ActionDialog initial={{ [name]: '' }} body={(v) => ({ ...v, ...extra })} {...rest}>
    {(form) => <>{text && <p className="text-[13px] text-ink">{text}</p>}<label className="block"><span className="mb-1 block text-[12.5px] font-semibold text-ink">{label}<span className="text-red-500"> *</span></span><textarea rows={rows} maxLength={max} {...form.bind(name)} />{form.errors[name] ? <span className="mt-1 block text-[11.5px] text-red-600">{form.errors[name]}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/65">{hint}</span>}</label></>}
  </ActionDialog>
)

/** What changed, newest last or first, as the API sends it: { id, from, to, reason, by, at } */
export function StateHistory({ rows, icon }) {
  const { p } = useWorkspace()
  if (!rows.length) return <Empty icon={icon} title="No change yet" />
  return <Table heads={['When', 'Change', 'Reason', 'By']} rows={rows.map((h) => [h.id, [fmtTime(h.at, p), `${h.from ? `${h.from} → ` : ''}${h.to}`, h.reason && <span key="r" className="wrap-anywhere">{h.reason}</span>, h.by ?? 'MetalIndex']])} />
}

export function Missing({ icon: Icon, what, to = '/dashboard/laboratories', back = 'All laboratories' }) {
  return (
    <div className="p-4 sm:p-6">
      <section className="mx-auto max-w-lg rounded-xl border border-ink/12 bg-white px-6 py-12 text-center" role="alert">
        <Icon className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">{what} not found</h1>
        <p className="mt-2 text-[14px] text-ink/70">It does not exist, or it is not open to you.</p>
        <Link to={to} className={`${BTN} mt-6`}>{back}</Link>
      </section>
    </div>
  )
}
