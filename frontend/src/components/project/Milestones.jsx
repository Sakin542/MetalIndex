import { useEffect, useRef, useState } from 'react'
import { CalendarRange, List, ListPlus, Pencil, Plus, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { CATEGORIES, gantt, MILESTONE_OWNERS, MILESTONE_STATUS } from '../../lib/projects.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, ICON_BTN, TD, TH } from '../dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { toBody } from '../research/fields.jsx'
import { Status } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { OwnerField, StatusSelect } from './items.jsx'

function MilestoneForm({ project, milestone, onDone, onClose }) {
  const { p } = useWorkspace()
  const pick = (key, other) => milestone?.[key] ?? other
  const initial = { title: pick('title', ''), category: pick('category', 'planning'), description: pick('description', ''), start_date: pick('start_date', project.start_date ?? ''), due_date: pick('due_date', ''), status: pick('status', 'planned'), owner_id: milestone?.owner?.id ?? null }
  const path = `/projects/${project.id}/milestones`
  const limits = { min: project.start_date ?? undefined, max: project.end_date ?? undefined }
  return (
    <FormDialog
      title={milestone ? 'Edit milestone' : 'New milestone'} submitLabel="Save" wide initial={initial} onDone={onDone} onClose={onClose}
      send={(values) => (milestone ? api.put(`${path}/${milestone.id}`, { ...toBody(values), version: milestone.version }) : api.post(path, toBody(values)))}
    >
      {({ values, errors, bind, set }) => (
        <div className="grid gap-3.5 sm:grid-cols-2">
          <Field label="Title" required error={errors.title} className="sm:col-span-2"><input maxLength={255} {...bind('title')} /></Field>
          <Field label="Start date" required error={errors.start_date} hint={project.start_date && `The project starts on ${fmtDay(project.start_date, p)}.`}><input type="date" {...limits} {...bind('start_date')} /></Field>
          <Field label="Due date" required error={errors.due_date} hint={project.end_date && `The project ends on ${fmtDay(project.end_date, p)}.`}><input type="date" {...limits} {...bind('due_date')} /></Field>
          <Field label="Category" required error={errors.category}><select {...bind('category')}><Options list={CATEGORIES} /></select></Field>
          <Field label="Status" error={errors.status}><select {...bind('status')}><Options list={MILESTONE_STATUS} /></select></Field>
          <OwnerField project={project} roles={MILESTONE_OWNERS} value={values.owner_id} current={milestone?.owner} onChange={(id) => set('owner_id', id)} error={errors.owner_id} />
          <Field label="Description" error={errors.description} className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('description')} /></Field>
        </div>
      )}
    </FormDialog>
  )
}

const BAR = { planned: 'bg-white ring-2 ring-inset ring-[#5b7a88]', in_progress: 'bg-[#2a7fb8]', done: 'bg-leaf-600', cancelled: 'bg-ink/20', overdue: 'bg-[#c2411c]' }
const stateOf = (m) => (m.is_overdue ? 'overdue' : m.status)
const STATES = [...MILESTONE_STATUS, ['overdue', 'Overdue']]

/** Bars over the time of the project. The list has the same facts for phones and screen readers. */
function Gantt({ rows, project, today }) {
  const { p } = useWorkspace()
  const { bars, months, position } = gantt(rows, project)
  const now = position(today)
  return (
    <figure className="px-4 pb-4 pt-3 sm:px-5" role="img" aria-label={`Timeline with ${rows.length} milestones from ${fmtDay(project.start_date ?? rows[0].start_date, p)}. The list shows the same dates.`}>
      <div className="ml-60 flex h-6 text-[11.5px] text-ink/70" aria-hidden="true">
        <div className="relative w-full">{months.map(({ month, left }) => <span key={month} className="absolute whitespace-nowrap border-l border-ink/20 pl-1" style={{ left: `${left}%` }}>{new Date(`${month}-01T00:00:00Z`).toLocaleDateString('en-GB', { month: 'short', ...(month.endsWith('-01') || month === months[0].month ? { year: '2-digit' } : {}), timeZone: 'UTC' })}</span>)}</div>
      </div>
      <ul aria-hidden="true">
        {bars.map((m, i) => (
          <li key={m.id} className="flex h-12 items-center border-t border-ink/8">
            <span className="w-60 shrink-0 pr-4 text-[13px] leading-tight text-ink"><span className="line-clamp-1 font-semibold">{m.title}</span><span className="text-[12px] text-ink/70">{labelOf(CATEGORIES, m.category)}</span></span>
            <span className="relative h-full min-w-0 flex-1">
              {months.map(({ month, left }) => <span key={month} className="absolute inset-y-0 border-l border-ink/6" style={{ left: `${left}%` }} />)}
              <span title={`${m.title}: ${fmtDay(m.start_date, p)} – ${fmtDay(m.due_date, p)}, ${labelOf(STATES, stateOf(m))}`} className={`grow-x absolute top-1/2 h-4 -translate-y-1/2 rounded-[4px] ${BAR[stateOf(m)]}`} style={{ left: `${m.left}%`, width: `max(6px, ${m.width}%)`, animationDelay: `${i * 60}ms` }} />
              {now !== null && <span className="absolute inset-y-0 border-l-2 border-dashed border-ink/50" style={{ left: `${now}%` }} />}
            </span>
          </li>
        ))}
      </ul>
      <figcaption className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-[12px] text-ink/80" aria-hidden="true">
        {STATES.filter(([key]) => rows.some((m) => stateOf(m) === key)).map(([key, label]) => <span key={key} className="flex items-center gap-1.5"><span className={`h-3 w-5 rounded-[3px] ${BAR[key]}`} /> {label}</span>)}
        {now !== null && <span className="flex items-center gap-1.5"><span className="h-3.5 border-l-2 border-dashed border-ink/50" /> Today</span>}
      </figcaption>
    </figure>
  )
}

export function MilestoneState({ milestone }) {
  return <span className="inline-flex flex-wrap gap-1"><Status value={milestone.status} />{milestone.is_overdue && <Status value="overdue" />}</span>
}

/** The timeline of a project as a list and, on larger screens, as a chart. onChange() after something was saved. */
export default function Milestones({ project, onChange }) {
  const { p } = useWorkspace()
  const request = useApi(`/projects/${project.id}/milestones`)
  const { reload: load } = request
  // The dates of the project can move milestones.
  const version = useRef(project.version)
  useEffect(() => {
    if (version.current !== project.version) load()
    version.current = project.version
  }, [project.version, load])
  const [chart, setChart] = useState(false)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const [busy, setBusy] = useState(false)
  const edit = project.can.update
  const path = `/projects/${project.id}/milestones`
  const reload = () => {
    request.reload()
    onChange?.()
  }
  const done = ({ message }) => {
    setDialog(null)
    setResult({ ok: true, message })
    reload()
  }
  const run = async (send) => {
    setBusy(true)
    try {
      done((await send()).data)
    } catch (err) {
      setResult({ ok: false, message: apiError(err).message })
    }
    setBusy(false)
  }
  const starter = () => run(() => api.post(`${path}/starter`).then((r) => ({ data: { ...r.data, message: 'Five milestones to start with. Change them as you need.' } })))
  const views = [[false, 'List', List], [true, 'Chart', CalendarRange]]
  return (
    <div className="space-y-5">
      <Notice ok={result.ok}>{result.message}</Notice>
      <Section
        icon={CalendarRange} title="Milestones"
        action={(
          <span className="flex flex-wrap gap-2">
            {request.data?.length > 0 && (
              <span role="group" aria-label="View" className="hidden overflow-hidden rounded-lg ring-1 ring-ink/12 md:flex">
                {views.map(([value, label, Icon]) => <button key={label} type="button" aria-pressed={chart === value} onClick={() => setChart(value)} className={`flex items-center gap-1.5 px-3 py-2 text-[13px] font-semibold focus-visible:-outline-offset-2 ${chart === value ? 'bg-mint text-leaf-700' : 'bg-white text-ink/75 hover:bg-mint'}`}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>)}
              </span>
            )}
            {edit && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'form' })}><Plus className="h-4 w-4" aria-hidden="true" /> Add milestone</button>}
          </span>
        )}
      >
        <Loadable
          request={request}
          empty={(
            <Empty icon={CalendarRange} title="No milestones yet">
              {edit ? (project.start_date ? 'Start with five usual steps from planning to reporting, spread over the project time, or add your own.' : 'Set the start date of the project first. Then you can start with five usual steps.') : 'A Project Manager plans them.'}
              {edit && project.start_date && <button type="button" className={`${BTN_GHOST} mx-auto mt-3 flex`} disabled={busy} onClick={starter}><ListPlus className="h-4 w-4" aria-hidden="true" /> Use the starter set</button>}
            </Empty>
          )}
        >
          {(rows) => (
            <>
              {chart && <div className="hidden md:block"><Gantt rows={rows} project={project} today={request.meta?.today ?? project.today} /></div>}
              <div className={`overflow-x-auto ${chart ? 'md:sr-only' : ''}`}>
                <DataTable>
                  <thead className="border-b border-ink/8"><tr>{['Milestone', 'Category', 'Start', 'Due', 'Owner', 'Status', ...(edit ? ['Actions'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                  <tbody className="divide-y divide-ink/6">
                    {rows.map((m) => (
                      <tr key={m.id}>
                        <td className={TD}><strong className="font-semibold">{m.title}</strong>{m.description && <span className="line-clamp-2 text-[12.5px] text-ink/70">{m.description}</span>}</td>
                        <td className={TD}>{labelOf(CATEGORIES, m.category)}</td>
                        <td className={TD}>{fmtDay(m.start_date, p)}</td>
                        <td className={TD}>{fmtDay(m.due_date, p)}</td>
                        <td className={TD}>{m.owner?.name ?? 'Nobody'}</td>
                        <td className={TD}>{m.can.report && !chart ? <span className="flex flex-wrap items-center gap-1"><StatusSelect item={m} options={MILESTONE_STATUS} busy={busy} onChange={(status) => run(() => api.put(`${path}/${m.id}/status`, { status }))} />{m.is_overdue && <Status value="overdue" />}</span> : <MilestoneState milestone={m} />}</td>
                        {edit && (
                          <td className={TD}>
                            <span className="flex gap-1">
                              <button type="button" className={ICON_BTN} aria-label={`Edit ${m.title}`} onClick={() => setDialog({ kind: 'form', item: m })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                              <button type="button" className={ICON_BTN} aria-label={`Remove ${m.title}`} onClick={() => setDialog({ kind: 'remove', item: m })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                            </span>
                          </td>
                        )}
                      </tr>
                    ))}
                  </tbody>
                </DataTable>
              </div>
            </>
          )}
        </Loadable>
      </Section>
      {dialog?.kind === 'form' && <MilestoneForm project={project} milestone={dialog.item} onDone={done} onClose={() => { setDialog(null); request.reload() }} />}
      {dialog?.kind === 'remove' && (
        <ConfirmDialog
          title="Remove this milestone?" confirmLabel="Remove" danger consequences={[dialog.item.title, 'To keep it on record, set it to Cancelled instead.']}
          onConfirm={async () => done((await api.delete(`${path}/${dialog.item.id}`)).data)} onClose={() => setDialog(null)}
        />
      )}
    </div>
  )
}
