import { useState } from 'react'
import { ArrowDown, ArrowUp, Pencil, Plus, Target, Trash2 } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { fmtDay } from '../../lib/research.js'
import { OBJECTIVE_OWNERS, OBJECTIVE_STATUS, progressText } from '../../lib/projects.js'
import { BTN, Empty, Field, ICON_BTN } from '../dashboard/ui.jsx'
import { ConfirmDialog, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { toBody } from '../research/fields.jsx'
import { Status } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { OwnerField, StatusSelect } from './items.jsx'

/** Achieved ÷ objectives that were not dropped, with how it is worked out. */
export function ObjectiveProgress({ progress }) {
  const { achieved, counted, dropped, percent } = progress
  return (
    <div className="px-4 py-3.5 sm:px-5">
      <p className="flex items-baseline justify-between gap-3 text-[13.5px] text-ink"><span>{progressText(progress)}</span> <strong className="font-display text-[22px] tabular-nums">{percent === null ? '–' : `${percent} %`}</strong></p>
      <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-ink/8" aria-hidden="true"><span className="grow-x block h-full rounded-full bg-leaf-600" style={{ width: `${percent ?? 0}%` }} /></span>
      <p className="mt-2 text-[12.5px] text-ink/70">
        {percent === null ? 'Progress is the achieved objectives divided by all objectives that were not dropped.' : `${achieved} achieved ÷ ${counted} that were not dropped = ${percent} %.`}
        {dropped > 0 && ` ${dropped} dropped, not counted.`}
      </p>
    </div>
  )
}

function ObjectiveForm({ project, objective, onDone, onClose }) {
  const initial = { title: '', description: '', success_measure: '', target_date: '', status: 'not_started', ...Object.fromEntries(Object.entries(objective ?? {}).filter(([k, v]) => ['title', 'description', 'success_measure', 'target_date', 'status'].includes(k) && v !== null)), owner_id: objective?.owner?.id ?? null }
  const path = `/projects/${project.id}/objectives`
  return (
    <FormDialog
      title={objective ? 'Edit objective' : 'New objective'} submitLabel="Save" wide initial={initial} onDone={onDone} onClose={onClose}
      send={(values) => (objective ? api.put(`${path}/${objective.id}`, { ...toBody(values), version: objective.version }) : api.post(path, toBody(values)))}
    >
      {({ values, errors, bind, set }) => (
        <div className="grid gap-3.5 sm:grid-cols-2">
          <Field label="Title" required error={errors.title} className="sm:col-span-2"><input maxLength={255} {...bind('title')} /></Field>
          <Field label="Description" error={errors.description} className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('description')} /></Field>
          <Field label="Success measure" error={errors.success_measure} hint="How you will know that it is achieved, e.g. 30 sites sampled twice." className="sm:col-span-2"><input maxLength={500} {...bind('success_measure')} /></Field>
          <OwnerField project={project} roles={OBJECTIVE_OWNERS} value={values.owner_id} current={objective?.owner} onChange={(id) => set('owner_id', id)} error={errors.owner_id} />
          <Field label="Target date" error={errors.target_date}><input type="date" {...bind('target_date')} /></Field>
          <Field label="Status" error={errors.status}><select {...bind('status')}><Options list={OBJECTIVE_STATUS} /></select></Field>
        </div>
      )}
    </FormDialog>
  )
}

/** The objectives of a project in their order. onChange() after something was saved. */
export default function Objectives({ project, onChange }) {
  const { p } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const [busy, setBusy] = useState(false)
  const edit = project.can.update
  const path = `/projects/${project.id}/objectives`
  const rows = project.objectives
  const done = ({ message }) => {
    setDialog(null)
    setResult({ ok: true, message })
    onChange()
  }
  const run = async (request) => {
    setBusy(true)
    try {
      done((await request()).data)
    } catch (err) {
      setResult({ ok: false, message: apiError(err).message })
      onChange()
    }
    setBusy(false)
  }
  const move = (i, by) => {
    const ids = rows.map((o) => o.id)
    ;[ids[i], ids[i + by]] = [ids[i + by], ids[i]]
    run(() => api.put(`${path}/order`, { ids }).then((r) => ({ data: { ...r.data, message: 'New order saved.' } })))
  }
  const add = edit && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'form' })}><Plus className="h-4 w-4" aria-hidden="true" /> Add objective</button>
  return (
    <div className="space-y-5">
      <Notice ok={result.ok}>{result.message}</Notice>
      <Section icon={Target} title="Objectives" action={add}>
        <ObjectiveProgress progress={project.progress} />
        {rows.length === 0 ? <div className="border-t border-ink/8"><Empty icon={Target} title="No objectives yet">{edit ? 'Say what the study should find out. An active project needs at least one.' : 'A Project Manager adds them.'}</Empty></div> : (
          <ol className="divide-y divide-ink/8 border-t border-ink/8">
            {rows.map((o, i) => (
              <li key={o.id} className="flex flex-wrap items-start gap-x-4 gap-y-2 px-4 py-3.5 text-[13.5px] text-ink sm:px-5">
                <span className="w-5 shrink-0 pt-0.5 text-right font-semibold tabular-nums text-ink/60" aria-hidden="true">{i + 1}</span>
                <div className="min-w-52 flex-1">
                  <strong className="block wrap-anywhere">{o.title}</strong>
                  {o.description && <p className="mt-0.5 whitespace-pre-line text-ink/80 wrap-anywhere">{o.description}</p>}
                  <p className="mt-1 flex flex-wrap gap-x-4 text-[12.5px] text-ink/70">
                    <span>Owner: {o.owner?.name ?? 'nobody'}</span>
                    {o.target_date && <span>Target: {fmtDay(o.target_date, p)}</span>}
                    {o.success_measure && <span className="wrap-anywhere">Success: {o.success_measure}</span>}
                  </p>
                </div>
                <div className="flex items-center gap-1">
                  {o.can.report ? <StatusSelect item={o} options={OBJECTIVE_STATUS} busy={busy} onChange={(status) => run(() => api.put(`${path}/${o.id}/status`, { status }))} /> : <Status value={o.status} />}
                  {edit && (
                    <>
                      <button type="button" className={`${ICON_BTN} disabled:opacity-30`} aria-label={`Move ${o.title} up`} disabled={busy || i === 0} onClick={() => move(i, -1)}><ArrowUp className="h-4 w-4" aria-hidden="true" /></button>
                      <button type="button" className={`${ICON_BTN} disabled:opacity-30`} aria-label={`Move ${o.title} down`} disabled={busy || i === rows.length - 1} onClick={() => move(i, 1)}><ArrowDown className="h-4 w-4" aria-hidden="true" /></button>
                      <button type="button" className={ICON_BTN} aria-label={`Edit ${o.title}`} onClick={() => setDialog({ kind: 'form', item: o })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                      <button type="button" className={ICON_BTN} aria-label={`Remove ${o.title}`} onClick={() => setDialog({ kind: 'remove', item: o })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                    </>
                  )}
                </div>
              </li>
            ))}
          </ol>
        )}
      </Section>
      {dialog?.kind === 'form' && <ObjectiveForm project={project} objective={dialog.item} onDone={done} onClose={() => { setDialog(null); onChange() }} />}
      {dialog?.kind === 'remove' && (
        <ConfirmDialog
          title="Remove this objective?" confirmLabel="Remove" danger consequences={[dialog.item.title, 'It no longer counts for the progress. To keep it on record, set it to Dropped instead.']}
          onConfirm={async () => done((await api.delete(`${path}/${dialog.item.id}`)).data)} onClose={() => setDialog(null)}
        />
      )}
    </div>
  )
}
