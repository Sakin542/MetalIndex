import { useState } from 'react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { filled } from '../../lib/custody.js'
import { typeName } from '../../lib/samples.js'
import { BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import { ActionDialog } from '../custody/parts.jsx'
import { MetalChecks } from '../metals/select.jsx'
import { RecordSelect } from '../research/fields.jsx'
import { Choices, EditDialog } from './parts.jsx'

const KEYS = ['number', 'customer', 'received_on', 'analysed_from', 'analysed_until', 'issued_on', 'authorized_by', 'subcontracted', 'accreditation_statement']
const LABELS = { number: 'Report number', customer: 'Customer', received_on: 'Received on', analysed_from: 'Analysed from', analysed_until: 'Analysed until', issued_on: 'Issued on', authorized_by: 'Authorized by', subcontracted: 'Work done by others', accreditation_statement: 'Statement on accreditation', project_id: 'Project', container_ids: 'Samples', metal_ids: 'Metals', method_version_ids: 'Methods' }
const formOf = (r = {}) => ({ ...Object.fromEntries(KEYS.map((key) => [key, r[key] ?? ''])), project_id: r.project?.id ?? '', container_ids: (r.items ?? []).map((i) => i.container_id), metal_ids: r.metal_ids ?? [], method_version_ids: r.method_version_ids ?? [] })
/** A person of the laboratory does not see the project. Then it is left as it is. */
const toBody = (row) => ({ project_id, ...v }) => ({ ...filled(v), ...(row?.has_project && !row.project ? {} : { project_id: project_id || null }) })

function Containers({ options, values, set, errors }) {
  const [term, setTerm] = useState('')
  const words = term.trim().toLowerCase()
  const rows = options.containers.filter((c) => !words || [c.sample_code, c.transfer, c.laboratory_number].some((x) => x?.toLowerCase().includes(words)))
  const chosen = values.container_ids
  return (
    <fieldset>
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">Samples in the report <span className="font-normal text-ink/70">({chosen.length} chosen)</span></legend>
      <div className="mb-2 flex flex-wrap gap-2"><input type="search" value={term} onChange={(e) => setTerm(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()} placeholder="Search sample or transfer" aria-label="Search the samples" className={`${INPUT} sm:w-60!`} />{rows.length > 0 && <button type="button" className={BTN_GHOST} onClick={() => set('container_ids', [...new Set([...chosen, ...rows.map((c) => c.id)])])}>Choose all shown</button>}</div>
      {options.containers.length === 0 ? <p className="text-[13px] text-ink/70">No transfer was sent to this laboratory yet.</p> : (
        <div className="max-h-60 divide-y divide-ink/8 overflow-y-auto rounded-lg border border-ink/12">
          {rows.map((c) => <label key={c.id} className="flex min-h-10 items-center gap-2.5 px-3 py-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked={chosen.includes(c.id)} onChange={(e) => set('container_ids', e.target.checked ? [...chosen, c.id] : chosen.filter((x) => x !== c.id))} /><span className="min-w-0 wrap-anywhere">{c.sample_code}, container {c.number}<span className="block text-[12px] text-ink/70">{[typeName(c.sample_type), c.transfer, c.laboratory_number, c.received_on ? `received ${c.received_on}` : 'receipt not finished'].filter(Boolean).join(', ')}</span></span></label>)}
        </div>
      )}
      {errors.container_ids && <span role="alert" className="mt-1 block text-[11.5px] text-red-600">{errors.container_ids}</span>}
    </fieldset>
  )
}

function Fields({ form, laboratoryId, row }) {
  const { errors, bind, values, set } = form
  const request = useApi(`/laboratories/${laboratoryId}/report-options`, {}, laboratoryId, { live: false })
  const text = (name, props = {}) => <Field label={LABELS[name]} required={props.required} hint={props.hint} error={errors[name]} className={props.wide ? 'sm:col-span-2' : ''}><input type={props.type} maxLength={props.type ? undefined : props.max ?? 255} {...bind(name)} /></Field>
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        {text('number', { required: true, max: 100, hint: 'As it stands on the report.' })}{text('customer')}
        {row?.has_project && !row.project ? <p className="text-[13px] text-ink/75 sm:col-span-2">It belongs to a project that is not open to you. This stays as it is.</p> : <div className="sm:col-span-2"><RecordSelect label="Project" path="/projects" name={(x) => `${x.name} (${x.project_code})`} value={values.project_id} current={row?.project} onChange={(id) => set('project_id', id ?? '')} error={errors.project_id} hint="Empty: the project of the samples." /></div>}
        {text('received_on', { type: 'date' })}{text('issued_on', { type: 'date' })}{text('analysed_from', { type: 'date' })}{text('analysed_until', { type: 'date' })}{text('authorized_by', { max: 150, hint: 'The name on the report.' })}{text('subcontracted', { max: 1000, hint: 'Which work, and by whom. Empty: not set.' })}
      </div>
      <Loadable request={request}>{(options) => (
        <div className="space-y-3.5">
          <Containers options={options} values={values} set={set} errors={errors} />
          {options.methods.length > 0 ? <Choices label="Methods in the report" list={options.methods.map((m) => [m.id, `${m.code}, version ${m.number}${m.state === 'replaced' ? ' (replaced)' : ''}`])} value={values.method_version_ids} onChange={(v) => set('method_version_ids', v)} error={errors.method_version_ids} /> : <p className="text-[13px] text-ink/70">The laboratory has no approved method to choose.</p>}
        </div>
      )}</Loadable>
      <MetalChecks label="Metals in the report" value={values.metal_ids} onChange={(ids) => set('metal_ids', ids)} error={errors.metal_ids} />
      <Field label={LABELS.accreditation_statement} error={errors.accreditation_statement} hint="Word for word from the report."><textarea rows={2} maxLength={1000} {...bind('accreditation_statement')} /></Field>
    </>
  )
}

export default function ReportDialog({ laboratoryId, report, ...rest }) {
  if (report) return <EditDialog wide title={`Edit ${report.number}`} row={report} formOf={formOf} labels={LABELS} url={`/laboratory-reports/${report.id}`} load={async () => (await api.get(`/laboratory-reports/${report.id}`)).data.data} toBody={toBody(report)} {...rest}>{(form) => <Fields form={form} laboratoryId={laboratoryId} row={report} />}</EditDialog>
  return <ActionDialog wide title="New laboratory report" submitLabel="Save draft" url={`/laboratories/${laboratoryId}/reports`} initial={formOf()} body={toBody(null)} {...rest}>{(form) => <Fields form={form} laboratoryId={laboratoryId} />}</ActionDialog>
}
