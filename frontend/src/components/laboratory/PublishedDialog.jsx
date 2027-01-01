import { api } from '../../lib/api.js'
import { FRACTIONS, METHOD_KINDS } from '../../lib/laboratory.js'
import { Field, INPUT } from '../dashboard/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { Check } from '../custody/parts.jsx'
import { MetalChecks, useMetalNames } from '../metals/select.jsx'
import { RecordSelect } from '../research/fields.jsx'
import { Choices, EditDialog, SampleTypes } from './parts.jsx'

const TEXT = ['method_code', 'name', 'kind', 'technique', 'publisher', 'revision', 'published', 'listed_analytes', 'scope_note', 'source_name', 'source_url']
const LABELS = { method_code: 'Code', name: 'Title', kind: 'Type', technique: 'Technique', publisher: 'Publisher', revision: 'Revision', published: 'Date of the document', listed_analytes: 'List of the document', scope_note: 'Scope of the document', source_name: 'Source', source_url: 'Link', metal_ids: 'Metals', notes: 'Notes on metals', applicable_sample_types: 'Sample types', fractions: 'Total or dissolved', replaced_by_id: 'Replaced by', checked: 'Checked today' }
const formOf = (m = {}) => ({
  ...Object.fromEntries(TEXT.map((key) => [key, m[key] ?? ''])), kind: m.kind ?? 'measurement', applicable_sample_types: m.sample_types ?? [], fractions: m.fractions ?? [], replaced_by_id: m.replaced_by?.id ?? '', checked: false,
  metal_ids: (m.metals ?? []).map((x) => x.id), notes: Object.fromEntries((m.metals ?? []).filter((x) => x.note).map((x) => [x.id, x.note])),
})
const toBody = ({ metal_ids, notes, ...v }) => ({ ...Object.fromEntries(Object.entries(v).map(([key, value]) => [key, value === '' ? null : value])), ...(v.revision ? {} : { revision: undefined }), metals: metal_ids.map((id) => ({ heavy_metal_id: id, note: notes[id]?.trim() || null })) })

function Fields({ form, current }) {
  const { errors, bind, values, set } = form
  const names = useMetalNames()
  const text = (name, props = {}) => <Field label={LABELS[name]} required={props.required} hint={props.hint} error={errors[name]} className={props.wide ? 'sm:col-span-2' : ''}>{props.rows ? <textarea rows={props.rows} maxLength={2000} {...bind(name)} /> : <input type={props.type} maxLength={props.max ?? 255} {...bind(name)} />}</Field>
  return (
    <>
      <p className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink">Copy every fact from the document itself. For a paid standard, for example ISO or ASTM, store the reference and the link only.</p>
      <div className="grid gap-3.5 sm:grid-cols-2">
        {text('method_code', { required: true, max: 50 })}{text('technique', { required: true, max: 100 })}{text('name', { required: true, wide: true })}
        <Field label="Type" required error={errors.kind}><select {...bind('kind')}><Options list={METHOD_KINDS} /></select></Field>{text('publisher', { max: 150 })}{text('revision', { max: 20 })}{text('published', { max: 40, hint: 'As the document says it, for example 1994 or July 2014.' })}
        {text('source_name')}{text('source_url', { type: 'url', max: 500 })}
      </div>
      <SampleTypes form={form} name="applicable_sample_types" /><Choices label="Total or dissolved" list={FRACTIONS} value={values.fractions} onChange={(v) => set('fractions', v)} error={errors.fractions} />
      <MetalChecks label="Metals that the document lists" value={values.metal_ids} onChange={(ids) => set('metal_ids', ids)} error={errors.metals} hint="Only what stands in the document. Chromium VI needs a method made for it." />
      {values.metal_ids.map((id) => <Field key={id} label={`Note on ${names([id])}`} hint="Optional"><input maxLength={500} value={values.notes[id] ?? ''} onChange={(e) => set('notes', { ...values.notes, [id]: e.target.value })} className={INPUT} /></Field>)}
      {text('listed_analytes', { rows: 2, hint: 'The whole list of the document, also what is not a metal here.' })}{text('scope_note', { rows: 2 })}
      <RecordSelect label="Replaced by" path="/analytical-methods" name={(m) => `${m.method_code}, ${m.name}`} only={(m) => m.id !== current?.id} value={values.replaced_by_id} current={current?.replaced_by} onChange={(id) => set('replaced_by_id', id ?? '')} error={errors.replaced_by_id} />
      <Check form={form} name="checked">I compared this with the official document today.</Check>
    </>
  )
}

export default function PublishedDialog({ method, ...rest }) {
  if (method) return <EditDialog wide title={`Edit ${method.method_code}`} row={method} formOf={formOf} labels={LABELS} url={`/analytical-methods/${method.id}`} load={async () => (await api.get(`/analytical-methods/${method.id}`)).data.data} toBody={toBody} {...rest}>{(form) => <Fields form={form} current={method} />}</EditDialog>
  return <FormDialog wide clear title="New published method" submitLabel="Add" initial={formOf()} send={(v) => api.post('/analytical-methods', toBody(v))} {...rest}>{(form) => <Fields form={form} />}</FormDialog>
}
