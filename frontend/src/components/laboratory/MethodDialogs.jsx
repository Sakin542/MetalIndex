import { useState } from 'react'
import { Plus, X } from 'lucide-react'
import { api } from '../../lib/api.js'
import { filled } from '../../lib/custody.js'
import { FRACTIONS, isSolid, METHOD_KINDS, newPerformance, NUMBER_FIELDS, PERCENT_FIELDS, performanceBody, performanceForm, unitsFor } from '../../lib/laboratory.js'
import { labelOf, SAMPLE_TYPES, showUnit } from '../../lib/research.js'
import { BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { ActionDialog } from '../custody/parts.jsx'
import { MetalChecks, useMetalNames } from '../metals/select.jsx'
import { RecordSelect } from '../research/fields.jsx'
import { Choices, EditDialog, SampleTypes, Warning } from './parts.jsx'

const LABELS = { technique: 'Technique', sop_number: 'SOP number', changes: 'Changes from the published method', metal_ids: 'Metals', sample_types: 'Sample types', fractions: 'Total or dissolved', instrument_ids: 'Instruments' }
const versionForm = (v) => ({ technique: v.technique ?? '', sop_number: v.sop_number ?? '', changes: v.changes ?? '', metal_ids: v.metal_ids, sample_types: v.sample_types, fractions: v.fractions, instrument_ids: v.instruments.map((i) => i.id) })

function Fields({ form, published, instruments }) {
  const { errors, bind, values, set } = form
  const names = useMetalNames()
  const listed = published?.metals.map((m) => m.id)
  const outside = listed ? values.metal_ids.filter((id) => !listed.includes(id)) : []
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2"><Field label="Technique" error={errors.technique}><input maxLength={100} {...bind('technique')} /></Field><Field label="SOP number" error={errors.sop_number}><input maxLength={100} {...bind('sop_number')} /></Field></div>
      <MetalChecks label="Metals and forms that the laboratory measures with it" value={values.metal_ids} onChange={(ids) => set('metal_ids', ids)} error={errors.metal_ids} hint="Chromium VI needs a method made for it. A method for total chromium is refused.">
        {listed?.length > 0 && <button type="button" className={BTN_GHOST} onClick={() => set('metal_ids', listed)}>As in {published.method_code}</button>}
      </MetalChecks>
      {outside.length > 0 && <Warning>{names(outside)}: not in the list of {published.method_code}. This is shown with the method.</Warning>}
      <SampleTypes form={form} /><Choices label="Total or dissolved" list={FRACTIONS} value={values.fractions} onChange={(v) => set('fractions', v)} error={errors.fractions} />
      {instruments.length > 0 && <Choices label="Instruments" list={instruments.filter((i) => i.state !== 'retired' || values.instrument_ids.includes(i.id)).map((i) => [i.id, `${i.name} (${i.instrument_code})`])} value={values.instrument_ids} onChange={(v) => set('instrument_ids', v)} error={errors.instrument_ids} />}
      <Field label="Changes from the published method" error={errors.changes} hint={published ? undefined : 'For an in-house method: what it is based on.'}><textarea rows={3} maxLength={5000} {...bind('changes')} /></Field>
    </>
  )
}

/** The laboratory's own version of a published method, or its in-house method. It starts as a draft. */
export function NewMethodDialog({ laboratoryId, instruments, ...rest }) {
  const [published, setPublished] = useState(null)
  const body = ({ base, analytical_method_id, kind, code, name, ...v }) => ({ ...filled(v), ...(base === 'published' ? { analytical_method_id: analytical_method_id || null, code: code.trim() || null, name: name.trim() || null } : { kind, code: code.trim() || null, name: name.trim() || null }) })
  const choose = (form) => (id, row) => {
    setPublished(row)
    form.set('analytical_method_id', id ?? '')
    if (row) { form.set('technique', row.technique); form.set('metal_ids', row.metals.map((m) => m.id)); form.set('sample_types', row.sample_types); form.set('fractions', row.fractions) }
  }
  return (
    <ActionDialog wide title="New method of the laboratory" submitLabel="Add as a draft" url={`/laboratories/${laboratoryId}/methods`} body={body} initial={{ base: 'published', analytical_method_id: '', kind: 'measurement', code: '', name: '', technique: '', sop_number: '', changes: '', metal_ids: [], sample_types: [], fractions: [], instrument_ids: [] }} {...rest}>
      {(form) => {
        const own = form.values.base === 'own'
        return (
          <>
            <Field label="What is it?"><select {...form.bind('base')} onChange={(e) => { form.set('base', e.target.value); setPublished(null); form.set('analytical_method_id', '') }}><option value="published">Our version of a published method</option><option value="own">Our in-house method</option></select></Field>
            {own ? <Field label="Type" required error={form.errors.kind}><select {...form.bind('kind')}><Options list={METHOD_KINDS} /></select></Field> : <RecordSelect label="Published method" required path="/analytical-methods" name={(m) => `${m.method_code}, ${m.name}`} value={form.values.analytical_method_id} onChange={choose(form)} error={form.errors.analytical_method_id} hint="Its metals and sample types are filled in. Keep only what your laboratory does." />}
            <div className="grid gap-3.5 sm:grid-cols-2"><Field label="Code" required={own} error={form.errors.code} hint={own ? undefined : 'Empty: the code of the published method.'}><input maxLength={50} {...form.bind('code')} /></Field><Field label="Name" required={own} error={form.errors.name} hint={own ? undefined : 'Empty: its title.'}><input maxLength={255} {...form.bind('name')} /></Field></div>
            <Fields form={form} published={published} instruments={instruments} />
          </>
        )
      }}
    </ActionDialog>
  )
}

const versionOf = (method, id) => method.versions.find((v) => v.id === id)
export const VersionDialog = ({ method, version, instruments, ...rest }) => (
  <EditDialog wide title={`Edit ${method.code}, version ${version.number}`} row={version} formOf={versionForm} labels={LABELS} url={`/method-versions/${version.id}`} load={async () => versionOf((await api.get(`/laboratory-methods/${method.id}`)).data.data, version.id)} toBody={filled} {...rest}>
    {(form) => <Fields form={form} published={method.published} instruments={instruments} />}
  </EditDialog>
)

/** What the laboratory found out about its method: per metal, sample type and instrument. Never copied from the published method. */
export function PerformanceDialog({ method, version, instruments, ...rest }) {
  const names = useMetalNames()
  const formOf = (v) => ({ rows: v.performances.length ? v.performances.map(performanceForm) : [newPerformance(v.metal_ids[0], v.sample_types[0])] })
  const show = ({ length } = []) => `${length} ${length === 1 ? 'line' : 'lines'}`
  return (
    <EditDialog wide title={`Performance of ${method.code}, version ${version.number}`} row={version} formOf={formOf} labels={{ rows: 'All lines' }} show={show} url={`/method-versions/${version.id}/performances`} load={async () => versionOf((await api.get(`/laboratory-methods/${method.id}`)).data.data, version.id)} toBody={({ rows }) => ({ rows: performanceBody(rows) })} {...rest}>
      {({ values, errors, set }) => {
        const change = (n, patch) => set('rows', values.rows.map((row, j) => (j === n ? { ...row, ...patch } : row)))
        return (
          <>
            <p className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink">Enter what your laboratory determined itself. Leave empty what is not known: it is shown as “Not set”.</p>
            {errors.rows && typeof errors.rows === 'string' && <p role="alert" className="text-[12.5px] text-red-700">{errors.rows}</p>}
            {values.rows.map((row, n) => {
              const error = (key) => errors[`rows.${n}.${key}`]
              const input = (key, label, props = {}) => <Field key={key} label={label} error={error(key)}><input value={row[key]} onChange={(e) => change(n, { [key]: e.target.value })} className={INPUT} aria-invalid={!!error(key)} {...props} /></Field>
              const select = (key, label, list, first, patch = () => ({})) => <Field label={label} error={error(key)}><select value={row[key]} onChange={(e) => change(n, { [key]: e.target.value, ...patch(e.target.value) })} className={INPUT}>{first !== null && <option value="">{first}</option>}<Options list={list} /></select></Field>
              const number = { type: 'number', min: 0, step: 'any', inputMode: 'decimal' }
              return (
                <fieldset key={n} className="rounded-xl border border-ink/12 p-3.5">
                  <legend className="px-1 text-[12.5px] font-semibold text-ink">Line {n + 1}</legend>
                  <div className="grid gap-3 sm:grid-cols-4">
                    {select('heavy_metal_id', 'Metal', version.metal_ids.map((id) => [id, names([id])]), 'Choose')}{select('sample_type', 'Sample type', version.sample_types.map((t) => [t, labelOf(SAMPLE_TYPES, t)]), 'Choose', (type) => ({ unit: type ? unitsFor(type)[0] : '', basis: isSolid(type) ? 'dry' : '' }))}
                    {select('instrument_id', 'Instrument', instruments.filter((i) => version.instruments.some((x) => x.id === i.id)).map((i) => [i.id, i.name]), 'Any of the method')}{select('unit', 'Unit', unitsFor(row.sample_type).map((u) => [u, showUnit(u)]), 'Choose')}
                    {isSolid(row.sample_type) && select('basis', 'Weight', [['dry', 'Dry weight'], ['wet', 'Wet weight']], 'Choose')}
                    {NUMBER_FIELDS.map(([key, label]) => input(key, label, number))}{PERCENT_FIELDS.map(([key, label]) => input(key, label, number))}
                    {input('determined_on', 'Determined on', { type: 'date' })}
                  </div>
                  <div className="mt-3 grid gap-3 sm:grid-cols-2">{input('determined_how', 'How it was determined', { maxLength: 500 })}{input('document', 'Document', { maxLength: 255 })}</div>
                  <button type="button" className={`${BTN_GHOST} mt-3`} onClick={() => set('rows', values.rows.filter((_, j) => j !== n))}><X className="h-4 w-4" aria-hidden="true" /> Remove line {n + 1}</button>
                </fieldset>
              )
            })}
            <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => set('rows', [...values.rows, newPerformance(version.metal_ids[0], version.sample_types[0])])}><Plus className="h-4 w-4" aria-hidden="true" /> Another line</button>
          </>
        )
      }}
    </EditDialog>
  )
}
