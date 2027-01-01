import { useState } from 'react'
import { api } from '../../lib/api.js'
import { fmtDay } from '../../lib/research.js'
import { RESEARCH_TYPES, SAMPLE_ENVIRONMENTS } from '../../lib/projects.js'
import { Field } from '../dashboard/ui.jsx'
import { ConfirmDialog } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { toBody } from '../research/fields.jsx'
import { useWorkspace } from '../research/context.js'
import RemovalDialog from '../metals/RemovalDialog.jsx'
import { MetalChecks } from '../metals/select.jsx'
import SavedForm from './SavedForm.jsx'

/** Several of a few choices. */
function Checks({ label, options, value, onChange, error, hint }) {
  return (
    <fieldset className="sm:col-span-2">
      <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">{label}</legend>
      <div className="grid grid-cols-[repeat(auto-fill,minmax(10.5rem,1fr))] gap-2">
        {options.map(([key, text]) => (
          <label key={key} className="flex items-center gap-2 rounded-lg border border-ink/12 px-3 py-2 text-[13px] text-ink has-checked:border-leaf-600 has-checked:bg-mint">
            <input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked={value.includes(key)} onChange={(e) => onChange(e.target.checked ? [...value, key] : value.filter((v) => v !== key))} /> {text}
          </label>
        ))}
      </div>
      {error ? <span role="alert" className="mt-1 block text-[11.5px] text-red-600">{error}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/65">{hint}</span>}
    </fieldset>
  )
}

const TEXTS = ['name', 'project_code', 'summary', 'description', 'research_type', 'funding_source', 'grant_number']

/** Everything about a project except its dates. Without a project it creates the draft. */
export function DetailsForm({ project, onSaved, ...form }) {
  const [removal, setRemoval] = useState(null)
  const initial = { ...Object.fromEntries(TEXTS.map((key) => [key, project?.[key] ?? ''])), environments: project?.environments ?? [], target_metals: project?.target_metals ?? [], keywords: (project?.keywords ?? []).join(', ') }
  const [version] = useState(project?.version)
  const put = (body, confirmed) => api.put(`/projects/${project.id}`, { ...body, version, ...(confirmed ? { confirm_removal: true } : {}) })
  const send = (values) => {
    const body = toBody({ ...values, keywords: values.keywords.split(',').map((k) => k.trim()).filter(Boolean) })
    if (!project) return api.post('/projects', body)
    return put(body).catch((err) => {
      const { code, data } = err.response?.data ?? {}
      if (code === 'target_metals_in_use') setRemoval({ body, metals: data.metals })
      throw err
    })
  }
  return (
    <>
      <SavedForm initial={initial} send={send} onSaved={onSaved} {...form}>
        {({ values, errors, bind, set }) => (
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Title" required error={errors.name} className="sm:col-span-2"><input maxLength={255} {...bind('name')} /></Field>
            <Field label="Code" error={errors.project_code} hint={project ? 'Used in reports and on labels.' : 'Leave it empty for the next number of your organization, e.g. MI-2026-001.'}><input maxLength={50} {...bind('project_code')} /></Field>
            <Field label="Research type" error={errors.research_type}><select {...bind('research_type')}><option value="">Choose</option><Options list={RESEARCH_TYPES} /></select></Field>
            <Field label="Summary" error={errors.summary} hint="One or two sentences for lists and the overview." className="sm:col-span-2"><textarea rows={2} maxLength={500} {...bind('summary')} /></Field>
            <Field label="Description" error={errors.description} className="sm:col-span-2"><textarea rows={5} maxLength={5000} {...bind('description')} /></Field>
            <Checks label="Sample environments" options={SAMPLE_ENVIRONMENTS} value={values.environments} onChange={(v) => set('environments', v)} error={errors.environments} />
            <MetalChecks label="Target metals" className="sm:col-span-2" value={values.target_metals} onChange={(v) => set('target_metals', v)} error={errors.target_metals} />
            <Field label="Funding source" error={errors.funding_source}><input maxLength={255} {...bind('funding_source')} /></Field>
            <Field label="Grant number" error={errors.grant_number}><input maxLength={100} {...bind('grant_number')} /></Field>
            <Field label="Keywords" error={errors.keywords} hint="Separate them with commas." className="sm:col-span-2"><input {...bind('keywords')} /></Field>
          </div>
        )}
      </SavedForm>
      {removal && <RemovalDialog metals={removal.metals} onConfirm={async () => { const { data } = await put(removal.body, true); setRemoval(null); onSaved(data, 'save') }} onClose={() => setRemoval(null)} />}
    </>
  )
}

/** Start and end. When milestones would fall outside, they are shown before anything is saved. */
export function DatesForm({ project, onSaved, ...form }) {
  const { p } = useWorkspace()
  const [version] = useState(project.version)
  const [moving, setMoving] = useState(null)
  const put = (values, adjust) => api.put(`/projects/${project.id}`, { ...toBody(values), version, ...(adjust ? { adjust_milestones: true } : {}) })
  const send = (values) => put(values).catch((err) => {
    const { code, data } = err.response?.data ?? {}
    if (code === 'milestones_outside_dates') setMoving({ values, milestones: data.milestones })
    throw err
  })
  return (
    <>
      <SavedForm initial={{ start_date: project.start_date ?? '', end_date: project.end_date ?? '' }} send={send} onSaved={onSaved} {...form}>
        {({ errors, bind }) => (
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Start date" error={errors.start_date} hint="Needed before the project can be active."><input type="date" {...bind('start_date')} /></Field>
            <Field label="End date" error={errors.end_date}><input type="date" {...bind('end_date')} /></Field>
          </div>
        )}
      </SavedForm>
      {moving && (
        <ConfirmDialog
          title="Move these milestones?" confirmLabel="Save and move them" consequences={['They are outside the new dates of the project. Nothing has been saved yet.']}
          onConfirm={async () => { const { data } = await put(moving.values, true); setMoving(null); onSaved(data, 'save') }} onClose={() => setMoving(null)}
        >
          <ul className="max-h-64 divide-y divide-ink/8 overflow-y-auto text-[13px] text-ink">
            {moving.milestones.map((m) => (
              <li key={m.id} className="py-2">
                <strong className="block wrap-anywhere">{m.title}</strong>
                <span className="text-ink/70">{fmtDay(m.start_date, p)} – {fmtDay(m.due_date, p)}</span> → {fmtDay(m.new_start_date, p)} – {fmtDay(m.new_due_date, p)}
              </li>
            ))}
          </ul>
        </ConfirmDialog>
      )}
    </>
  )
}
