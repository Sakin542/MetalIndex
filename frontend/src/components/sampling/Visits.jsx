import { useState } from 'react'
import { Link } from 'react-router-dom'
import { CalendarDays, CalendarPlus, ChevronLeft, ChevronRight, ClipboardCheck, List, Pencil, Plus, Trash2, UserRound } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { EVERY, monthDays, PLANS_HOME, SEASONS, shiftMonth, versionName, VISIT_STATUS } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, Empty, Field, ICON_BTN, INPUT, Modal, today } from '../dashboard/ui.jsx'
import { Loadable, Notice, Pagination, Section } from '../access/ui.jsx'
import { recordPath } from '../field/desk.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { LINK, Status } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import PrepareSamples from '../samples/PrepareSamples.jsx'
import { Warnings } from '../site/SiteLocation.jsx'

const SHOWN = 200
const LOOK = { planned: 'border-[#1d6fa8] bg-[#e3f0fb]', in_progress: 'border-[#c46a14] bg-[#fdf1de]', completed: 'border-leaf-600 bg-[#eaf6e2]', missed: 'border-red-500 bg-red-50', cancelled: 'border-ink/40 bg-ink/6 line-through' }
const VISIT_TITLE = (v, p) => `${fmtDay(v.start_date, p)}${v.end_date === v.start_date ? '' : ` – ${fmtDay(v.end_date, p)}`}`

/** Which points a visit goes to. value: ids, or null for all of the plan. */
function PointChoice({ plan, value, onChange, error }) {
  const [term, setTerm] = useState('')
  const map = useApi(`/sampling-plans/${plan.id}/map`, {}, null, { live: false })
  const points = (map.data?.points ?? []).filter((x) => ['suggested', 'accepted'].includes(x.status))
  const found = points.filter((x) => `${x.label} ${x.stratum ?? ''}`.toLowerCase().includes(term.trim().toLowerCase()))
  const toggle = (id) => onChange(value.includes(id) ? value.filter((x) => x !== id) : [...value, id])
  return (
    <fieldset className="space-y-2">
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">Points</legend>
      <div className="flex flex-wrap gap-4 text-[13px] text-ink">
        {[[true, 'All points of the plan'], [false, 'Chosen points']].map(([all, label]) => <label key={label} className="flex items-center gap-2"><input type="radio" className="h-4 w-4 accent-leaf-600" checked={(value === null) === all} onChange={() => onChange(all ? null : [])} /> {label}</label>)}
      </div>
      {value !== null && (
        <>
          <div className="flex flex-wrap items-center gap-2">
            <input type="search" aria-label="Search points" placeholder="Label or stratum" value={term} onChange={(e) => setTerm(e.target.value)} className={`${INPUT} sm:w-56`} />
            <button type="button" className={BTN_GHOST} onClick={() => onChange([...new Set([...value, ...found.map((x) => x.id)])])}>Choose all {found.length}</button>
            <button type="button" className={BTN_GHOST} disabled={!value.length} onClick={() => onChange([])}>Clear</button>
            <span className="text-[12.5px] text-ink/70">{value.length} chosen</span>
          </div>
          <div className="grid max-h-44 grid-cols-2 gap-x-3 gap-y-1 overflow-y-auto rounded-lg border border-ink/12 p-3 sm:grid-cols-4">
            {found.slice(0, SHOWN).map((x) => <label key={x.id} className="flex min-w-0 items-center gap-1.5 text-[12.5px] text-ink"><input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked={value.includes(x.id)} onChange={() => toggle(x.id)} /> <span className="truncate">{x.label}{x.stratum && ` ${x.stratum}`}</span></label>)}
          </div>
          {found.length > SHOWN && <p className="text-[12px] text-ink/70">The first {SHOWN} of {found.length} are shown. Search to see the others.</p>}
        </>
      )}
      {error && <p role="alert" className="text-[11.5px] text-red-600">{error}</p>}
    </fieldset>
  )
}

function Team({ projectId, members, leader, onChange, error }) {
  const request = useApi(`/projects/${projectId}/members`, {}, null, { live: false })
  const people = (request.data ?? []).filter((m) => m.is_active || members.includes(m.id))
  const toggle = (id) => onChange(members.includes(id) ? { members: members.filter((x) => x !== id), leader_id: leader === id ? '' : leader } : { members: [...members, id] })
  return (
    <div className="grid gap-3.5 sm:grid-cols-2">
      <fieldset>
        <legend className="mb-1 text-[12.5px] font-semibold text-ink">Team</legend>
        <div className="max-h-40 space-y-1 overflow-y-auto rounded-lg border border-ink/12 p-3">
          {people.map((m) => <label key={m.id} className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={members.includes(m.id)} onChange={() => toggle(m.id)} /> {m.name}</label>)}
        </div>
        {(error || request.error) && <p role="alert" className="mt-1 text-[11.5px] text-red-600">{error ?? request.error.message}</p>}
      </fieldset>
      <Field label="Leader"><select value={leader ?? ''} onChange={(e) => onChange({ leader_id: e.target.value === '' ? '' : Number(e.target.value) })} className={INPUT}><option value="">Nobody</option><Options list={people.filter((m) => members.includes(m.id)).map((m) => [m.id, m.name])} /></select></Field>
    </div>
  )
}

function Seasons({ value, onChange, errors }) {
  const change = (i, patch) => onChange(value.map((s, j) => (j === i ? { ...s, ...patch } : s)))
  return (
    <fieldset className="space-y-2">
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">Seasons</legend>
      <p className="text-[12px] text-ink/70">An example for Bangladesh. Change the names and days (month-day) to those of your study.</p>
      {value.map((s, i) => (
        <div key={i} className="grid grid-cols-[1fr_5rem_5rem_2rem] items-start gap-2">
          {[['name', 'Name'], ['from', 'First day'], ['to', 'Last day']].map(([key, label]) => (
            <span key={key}>
              <input aria-label={`${label} of season ${i + 1}`} value={s[key]} maxLength={key === 'name' ? 50 : 5} onChange={(e) => change(i, { [key]: e.target.value })} aria-invalid={!!errors[`seasons.${i}.${key}`]} className={INPUT} />
              {errors[`seasons.${i}.${key}`] && <span className="mt-0.5 block text-[11.5px] text-red-600">{errors[`seasons.${i}.${key}`]}</span>}
            </span>
          ))}
          <button type="button" className={ICON_BTN} aria-label={`Remove season ${i + 1}`} disabled={value.length === 1} onClick={() => onChange(value.filter((_, j) => j !== i))}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
        </div>
      ))}
      <button type="button" className={BTN_GHOST} onClick={() => onChange([...value, { name: '', from: '', to: '' }])}><Plus className="h-4 w-4" aria-hidden="true" /> Add season</button>
    </fieldset>
  )
}

/** plan: { id, seasons }; visit = null plans a new one. Moving a repeated visit asks which ones. */
export function VisitDialog({ plan, projectId, visit, onDone, onClose }) {
  const [later, setLater] = useState(null)
  const day = visit?.start_date ?? ''
  const initial = {
    start_date: day, end_date: visit?.end_date ?? '', point_ids: visit?.point_ids ?? null, members: visit?.team.map((m) => m.id) ?? [], leader_id: visit?.team.find((m) => m.is_leader)?.id ?? '', equipment: visit?.equipment.join('\n') ?? '', notes: visit?.notes ?? '',
    ...(visit ? { scope: '' } : { every: 'once', end: 'count', count: 4, until: '', seasons: plan.seasons?.length ? plan.seasons : SEASONS }),
  }
  const send = ({ end, count, until, every, seasons, scope, ...values }) => {
    const body = { ...values, end_date: values.end_date || values.start_date, leader_id: values.leader_id || null, equipment: values.equipment.split('\n').map((x) => x.trim()).filter(Boolean) }
    if (visit) {
      return api.put(`/sampling-plans/${plan.id}/visits/${visit.id}`, { ...body, version: visit.version, scope: scope || null }).catch((err) => {
        if (err.response?.data?.code === 'choose_scope') setLater(err.response.data.data.later)
        throw err
      })
    }
    return api.post(`/sampling-plans/${plan.id}/visits`, { ...body, every, ...(every === 'once' ? {} : end === 'count' ? { count } : { until }), ...(every === 'seasonal' ? { seasons } : {}) })
  }
  return (
    <FormDialog title={visit ? 'Edit visit' : 'Plan a visit'} submitLabel="Save" wide initial={initial} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind, set }) => (
        <>
          <LeaveGuard dirty />
          {later !== null && (
            <fieldset className="rounded-xl bg-mint/70 px-4 py-3">
              <legend className="sr-only">Which visits</legend>
              {[['one', 'Only this visit'], ['following', `This and the ${later} later ${later === 1 ? 'visit' : 'visits'}`]].map(([value, label]) => <label key={value} className="flex items-center gap-2 py-0.5 text-[13px] text-ink"><input type="radio" name="scope" className="h-4 w-4 accent-leaf-600" checked={values.scope === value} onChange={() => set('scope', value)} /> {label}</label>)}
            </fieldset>
          )}
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="First day" required error={errors.start_date}><input type="date" {...bind('start_date')} /></Field>
            <Field label="Last day" error={errors.end_date} hint="Empty: one day."><input type="date" min={values.start_date} {...bind('end_date')} /></Field>
            {!visit && <Field label="Repeat" error={errors.every}><select {...bind('every')}><Options list={EVERY} /></select></Field>}
            {!visit && values.every !== 'once' && (
              <div className="grid grid-cols-2 gap-3.5">
                <Field label="Ends"><select {...bind('end')}><Options list={[['count', 'After a number of visits'], ['until', 'On a day']]} /></select></Field>
                {values.end === 'count' ? <Field label="Visits" required error={errors.count}><input type="number" min="1" {...bind('count')} /></Field> : <Field label="Last possible day" required error={errors.until}><input type="date" {...bind('until')} /></Field>}
              </div>
            )}
          </div>
          {values.every === 'seasonal' && <Seasons value={values.seasons} onChange={(seasons) => set('seasons', seasons)} errors={errors} />}
          <PointChoice plan={plan} value={values.point_ids} onChange={(ids) => set('point_ids', ids)} error={errors.point_ids} />
          <Team projectId={projectId} members={values.members} leader={values.leader_id} onChange={(patch) => Object.entries(patch).forEach(([key, value]) => set(key, value))} error={errors.members ?? errors.leader_id} />
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Equipment" hint="One in each line." error={errors.equipment}><textarea rows={4} {...bind('equipment')} /></Field>
            <Field label="Notes" error={errors.notes}><textarea rows={4} maxLength={5000} {...bind('notes')} /></Field>
          </div>
        </>
      )}
    </FormDialog>
  )
}

function ReportDialog({ visit, onDone, onClose }) {
  return (
    <FormDialog
      title="Report on the visit" submitLabel="Save" initial={{ status: visit.status, reason: visit.status_reason ?? '', notes: visit.notes ?? '' }} onDone={onDone} onClose={onClose}
      send={({ reason, ...values }) => api.put(`/sampling-plans/${visit.plan.id}/visits/${visit.id}/status`, { ...values, version: visit.version, ...(['missed', 'cancelled'].includes(values.status) ? { reason } : {}) })}
    >
      {({ values, errors, bind }) => (
        <>
          <Field label="Status" error={errors.status}><select {...bind('status')}><Options list={VISIT_STATUS} /></select></Field>
          {['missed', 'cancelled'].includes(values.status) && <Field label="Reason" required error={errors.reason} hint="For example: flood, no boat."><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>}
          <Field label="Notes" error={errors.notes}><textarea rows={4} maxLength={5000} {...bind('notes')} /></Field>
        </>
      )}
    </FormDialog>
  )
}

/** The visits as a list. withPlan: also which plan. */
export function VisitList({ visits, withPlan = false, onEdit, onReport }) {
  const { p } = useWorkspace()
  return (
    <ul className="divide-y divide-ink/8">
      {visits.map((v) => (
        <li key={v.id} className="flex flex-wrap items-start gap-x-6 gap-y-2 px-4 py-3 text-[13px] text-ink sm:px-5">
          <div className="w-full sm:w-52">
            <p className="font-semibold">{VISIT_TITLE(v, p)}</p>
            <p className="mt-1 flex flex-wrap gap-1.5"><Status value={v.status} />{v.overdue && <Status value="overdue" />}</p>
            {v.repeated && <p className="mt-1 text-[12px] text-ink/70">{labelOf(EVERY, v.every)}{v.season && `, ${v.season}`}</p>}
          </div>
          <div className="min-w-0 flex-1 basis-64 space-y-1 wrap-anywhere">
            {withPlan && <p><Link to={`${PLANS_HOME}/${v.plan.id}`} className={LINK}>{versionName(v.plan)}</Link> <span className="text-ink/70">{v.project.name}</span></p>}
            <p>{v.point_ids === null ? 'All points of the plan' : `${v.point_ids.length} ${v.point_ids.length === 1 ? 'point' : 'points'}`}{v.equipment.length > 0 && `. Equipment: ${v.equipment.join(', ')}`}</p>
            {v.team.length > 0 && <p className="flex items-start gap-1.5"><UserRound className="mt-0.5 h-4 w-4 shrink-0 text-ink/60" aria-hidden="true" /> {v.team.map((m) => (m.is_leader ? `${m.name} (leader)` : m.name)).join(', ')}</p>}
            {v.status_reason && <p>Reason: {v.status_reason}</p>}
            {v.notes && <p className="whitespace-pre-line text-ink/80">{v.notes}</p>}
            <Warnings rows={v.warnings} />
            <PrepareSamples visit={v} />
            {v.status !== 'planned' && <p><Link to={recordPath(v.id)} className={LINK}>Field record</Link></p>}
          </div>
          {(onEdit || onReport) && (
            <span className="flex gap-1">
              {v.can.update && <button type="button" className={ICON_BTN} title="Edit" aria-label={`Edit the visit of ${VISIT_TITLE(v, p)}`} onClick={() => onEdit(v)}><Pencil className="h-4 w-4" aria-hidden="true" /></button>}
              {v.can.report && <button type="button" className={ICON_BTN} title="Report" aria-label={`Report on the visit of ${VISIT_TITLE(v, p)}`} onClick={() => onReport(v)}><ClipboardCheck className="h-4 w-4" aria-hidden="true" /></button>}
            </span>
          )}
        </li>
      ))}
    </ul>
  )
}

function OpenVisit({ visit, onClose, onEdit, onReport }) {
  return (
    <Modal
      title="Visit" onClose={onClose}
      footer={(
        <>
          {visit.can.update && <button type="button" className={BTN_GHOST} onClick={onEdit}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
          {visit.can.report && <button type="button" className={BTN} onClick={onReport}><ClipboardCheck className="h-4 w-4" aria-hidden="true" /> Report</button>}
        </>
      )}
    >
      <div className="-mx-4 -my-3"><VisitList visits={[visit]} withPlan /></div>
    </Modal>
  )
}

const WEEK = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
const monthName = (month) => new Date(`${month}-01T00:00:00Z`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' })

/** One month. onOpen(visit) */
function Calendar({ month, visits, now, onOpen }) {
  const { p } = useWorkspace()
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-180 table-fixed border-collapse text-[12px] text-ink">
        <caption className="sr-only">{monthName(month)}</caption>
        <thead><tr>{WEEK.map((d) => <th key={d} scope="col" className="border-b border-ink/10 px-2 py-2 text-left font-semibold text-ink/65">{d}</th>)}</tr></thead>
        <tbody>
          {Array.from({ length: monthDays(month).length / 7 }, (_, w) => monthDays(month).slice(w * 7, w * 7 + 7)).map((week) => (
            <tr key={week[0]}>
              {week.map((day) => (
                <td key={day} className={`h-24 border border-ink/8 p-1.5 align-top ${day.startsWith(month) ? '' : 'bg-ink/3 text-ink/55'}`}>
                  <time dateTime={day} className={`inline-grid h-5 min-w-5 place-items-center rounded-full px-1 tabular-nums ${day === now ? 'bg-leaf-600 font-semibold text-white' : ''}`} aria-current={day === now ? 'date' : undefined}>{Number(day.slice(8))}</time>
                  {visits.filter((v) => v.start_date <= day && v.end_date >= day).map((v) => (
                    <button key={v.id} type="button" onClick={() => onOpen(v)} title={`${v.plan.name}: ${VISIT_TITLE(v, p)}`} className={`mt-1 block w-full truncate rounded border-l-3 px-1.5 py-0.5 text-left text-ink hover:brightness-95 ${LOOK[v.status]}`}>
                      {v.plan.name}<span className="sr-only">, {labelOf(VISIT_STATUS, v.status)}</span>{v.overdue && <strong className="block text-red-700">Overdue</strong>}
                    </button>
                  ))}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

/**
 * Visits as a calendar or a list, with their dialogs.
 * path: of the API; plan: planning new visits is possible in it; filters: for the API.
 */
export default function VisitPanel({ path, plan, filters, start = 'calendar', onChange, title = 'Visits' }) {
  const { p } = useWorkspace()
  const [view, setView] = useState(start)
  const [month, setMonth] = useState(today().slice(0, 7))
  const [page, setPage] = useState(1)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const [warnings, setWarnings] = useState([])
  const days = monthDays(month)
  const calendar = view === 'calendar'
  const request = useApi(path, { ...filters, ...(calendar ? { from: days[0], to: days.at(-1), per_page: 100 } : { page, per_page: 20 }) }, view)
  const key = JSON.stringify(filters)
  const [seen, setSeen] = useState(key)
  if (seen !== key) { setSeen(key); setPage(1) }
  const now = request.meta?.today ?? today()
  const close = () => setDialog(null)
  const done = ({ message: text, data }) => {
    close()
    setMessage(text)
    const rows = Array.isArray(data) ? data : [data]
    setWarnings([...new Set(rows.flatMap((v) => (v.warnings ?? []).map((w) => `${VISIT_TITLE(v, p)}: ${w}`)))])
    if (calendar && dialog.mode === 'visit' && rows[0]?.start_date) setMonth(rows[0].start_date.slice(0, 7))
    request.reload()
    onChange?.()
  }
  const opened = dialog?.visit
  return (
    <Section
      icon={CalendarDays} title={title}
      action={(
        <span className="btn-row">
          <span role="group" aria-label="View" className="contents">
            {[['calendar', 'Calendar', CalendarDays], ['list', 'List', List]].map(([value, label, Icon]) => <button key={value} type="button" aria-pressed={view === value} className={view === value ? BTN : BTN_GHOST} onClick={() => setView(value)}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>)}
          </span>
          {plan?.can.schedule && <button type="button" className={BTN} onClick={() => setDialog({ mode: 'visit', visit: null })}><CalendarPlus className="h-4 w-4" aria-hidden="true" /> Plan a visit</button>}
        </span>
      )}
    >
      {(message || warnings.length > 0) && <div className="space-y-2 px-4 pt-3 sm:px-5"><Notice ok>{message}</Notice><Warnings rows={warnings} /></div>}
      {calendar && (
        <div className="flex items-center gap-2 px-4 py-2.5 sm:px-5">
          <button type="button" className={ICON_BTN} aria-label="Previous month" onClick={() => setMonth(shiftMonth(month, -1))}><ChevronLeft className="h-4 w-4" aria-hidden="true" /></button>
          <h3 aria-live="polite" className="min-w-36 text-center font-display text-[15px] font-semibold text-ink">{monthName(month)}</h3>
          <button type="button" className={ICON_BTN} aria-label="Next month" onClick={() => setMonth(shiftMonth(month, 1))}><ChevronRight className="h-4 w-4" aria-hidden="true" /></button>
          <button type="button" className={BTN_GHOST} disabled={month === now.slice(0, 7)} onClick={() => setMonth(now.slice(0, 7))}>This month</button>
        </div>
      )}
      <Loadable request={request} empty={calendar ? null : <Empty icon={CalendarDays} title="No visits">{plan?.can.schedule ? 'Plan the first day in the field.' : 'Visits appear here when a Project Manager plans them.'}</Empty>}>
        {(visits) => (calendar ? <Calendar month={month} visits={visits} now={now} onOpen={(visit) => setDialog({ mode: 'open', visit })} /> : <VisitList visits={visits} withPlan={!plan} onEdit={(visit) => setDialog({ mode: 'visit', visit })} onReport={(visit) => setDialog({ mode: 'report', visit })} />)}
      </Loadable>
      {calendar ? request.meta?.total > 100 && <p className="px-4 py-2 text-[12.5px] text-ink/70 sm:px-5">The first 100 of {request.meta.total} visits of this month are shown. The list has all of them.</p> : <Pagination meta={request.meta} onPage={setPage} />}
      {dialog?.mode === 'open' && (
        <OpenVisit visit={opened} onClose={close} onEdit={() => setDialog({ mode: 'visit', visit: opened })} onReport={() => setDialog({ mode: 'report', visit: opened })} />
      )}
      {dialog?.mode === 'visit' && <VisitDialog plan={plan ?? opened.plan} projectId={(plan ?? opened).project.id} visit={opened} onDone={done} onClose={close} />}
      {dialog?.mode === 'report' && <ReportDialog visit={opened} onDone={done} onClose={close} />}
    </Section>
  )
}
