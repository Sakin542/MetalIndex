import { useMemo, useState } from 'react'
import { Ban, Layers, Pencil, Plus, Trash2 } from 'lucide-react'
import { api } from '../../lib/api.js'
import { formatArea } from '../../lib/geo.js'
import { boundaryArea } from '../../lib/projects.js'
import { labelOf } from '../../lib/research.js'
import { fieldsOf, REASONS } from '../../lib/sampling.js'
import { BTN_GHOST, DataTable, Empty, Field, ICON_BTN, TD, TH } from '../dashboard/ui.jsx'
import { ConfirmDialog, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import DrawField, { UploadButton } from './DrawField.jsx'
import { shapesOf } from './PlanMap.jsx'

const KIND = {
  exclusions: { title: 'Exclusion zones', one: 'exclusion zone', icon: Ban, extra: 'reason', empty: 'No exclusion zones. Add buildings, restricted or unsafe places where no sample can be taken.' },
  strata: { title: 'Strata', one: 'stratum', icon: Layers, extra: 'weight', empty: 'No strata yet. Draw them, or upload a file with a category such as land use, distance from industry or soil type.' },
}
/** The errors of the API are named after the place in the list. */
const errorOf = (errors, key) => errors[key] ?? Object.entries(errors).find(([name]) => name.endsWith(`.${key}`))?.[1]

/** The exclusion zones or strata of a draft. Every change is saved at once. onSaved(plan, message) */
export default function Zones({ kind, plan, onSaved }) {
  const { title, one, icon, extra, empty } = KIND[kind]
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const [failure, setFailure] = useState('')
  const zones = plan[kind]
  const custom = kind === 'exclusions' || plan.settings.share === 'custom'
  const around = useMemo(() => shapesOf({ ...plan, line: plan.method === 'line' ? plan.line : null }), [plan])
  const send = (next, more = {}) => api.put(`/sampling-plans/${plan.id}/${kind}`, { version: plan.version, zones: next.map(({ name, geometry, [extra]: value }) => ({ name, geometry, [extra]: value === '' ? null : value })), ...more }, { timeout: 120000 })
  const done = ({ data, message: text }) => { setDialog(null); setMessage(text); onSaved(data) }
  const open = (next) => { setMessage(''); setFailure(''); setDialog(next) }
  const close = () => setDialog(null)
  const { zone, index, file } = dialog ?? {}
  const extraField = (form) => (kind === 'exclusions' ? (
    <Field label="Reason" required error={errorOf(form.errors, 'reason')}><select {...form.bind('reason')}><option value="">Choose</option><Options list={REASONS} /></select></Field>
  ) : custom && <Field label="Weight" error={errorOf(form.errors, 'weight')} hint="A stratum with weight 2 gets twice as many points as one with weight 1."><input type="number" min="0" step="any" {...form.bind('weight')} /></Field>)
  return (
    <Section
      icon={icon} title={title}
      action={(
        <span className="btn-row">
          <button type="button" className={BTN_GHOST} onClick={() => open({ mode: 'form', index: zones.length, zone: { name: '', geometry: null, [extra]: '' } })}><Plus className="h-4 w-4" aria-hidden="true" /> Add {one}</button>
          <UploadButton label="Upload file" onRead={(geojson) => open({ mode: 'upload', file: geojson })} onFail={setFailure} />
        </span>
      )}
    >
      {(message || failure) && <div className="px-4 pt-3 sm:px-5"><Notice ok>{message}</Notice><Notice>{failure}</Notice></div>}
      {zones.length === 0 ? <Empty icon={icon} title={`No ${title.toLowerCase()}`}>{empty}</Empty> : (
        <DataTable>
          <thead className="border-b border-ink/8"><tr>{['Name', ...(custom ? [extra === 'reason' ? 'Reason' : 'Weight'] : []), 'Size', 'Actions'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
          <tbody className="divide-y divide-ink/6">
            {zones.map((z, i) => (
              <tr key={z.id}>
                <td className={`${TD} wrap-anywhere`}>{z.name}</td>
                {custom && <td className={TD}>{kind === 'exclusions' ? labelOf(REASONS, z.reason) : z.weight ?? 'Not set'}</td>}
                <td className={TD}>{formatArea(boundaryArea(z.geometry))}</td>
                <td className={TD}>
                  <span className="flex gap-1">
                    <button type="button" className={ICON_BTN} aria-label={`Edit ${z.name}`} title="Edit" onClick={() => open({ mode: 'form', index: i, zone: z })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                    <button type="button" className={ICON_BTN} aria-label={`Remove ${z.name}`} title="Remove" onClick={() => open({ mode: 'remove', index: i, zone: z })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                  </span>
                </td>
              </tr>
            ))}
          </tbody>
        </DataTable>
      )}
      {dialog?.mode === 'form' && (
        <FormDialog
          title={zone.id ? `Edit ${zone.name}` : `New ${one}`} submitLabel="Save" wide initial={{ name: zone.name, geometry: zone.geometry, [extra]: zone[extra] ?? '' }} onDone={done} onClose={close}
          send={(values) => send([...zones.slice(0, index), { ...zone, ...values }, ...zones.slice(index + 1)])}
        >
          {(form) => (
            <>
              <LeaveGuard dirty />
              <div className="grid gap-3.5 sm:grid-cols-2">
                <Field label="Name" required error={errorOf(form.errors, 'name')}><input maxLength={100} {...form.bind('name')} /></Field>
                {extraField(form)}
              </div>
              <DrawField legend="Place" className="h-72 sm:h-80" value={form.values.geometry} onChange={(geometry) => form.set('geometry', geometry)} around={around} error={errorOf(form.errors, 'geometry')} />
            </>
          )}
        </FormDialog>
      )}
      {dialog?.mode === 'upload' && (
        <FormDialog title={`Upload ${title.toLowerCase()}`} submitLabel="Add to the plan" initial={{ field: kind === 'strata' ? fieldsOf(file)[0] ?? '' : '', reason: '', weight: '' }} send={({ field, reason }) => send(zones, { file, field: field || null, ...(kind === 'exclusions' ? { reason } : {}) })} onDone={done} onClose={close}>
          {(form) => (
            <>
              <Field
                label={kind === 'strata' ? 'Property with the category' : 'Property with the name'} required={kind === 'strata'} error={form.errors.field}
                hint={kind === 'strata' ? 'Areas with the same value become one stratum.' : 'Areas with the same value become one zone. Without it, every area is a zone of its own.'}
              >
                <select {...form.bind('field')}><option value="">{kind === 'strata' ? 'Choose' : 'None'}</option>{fieldsOf(file).map((name) => <option key={name}>{name}</option>)}</select>
              </Field>
              {kind === 'exclusions' && extraField(form)}
              <Notice>{form.errors.file ?? form.errors.zones}</Notice>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.mode === 'remove' && <ConfirmDialog title={`Remove ${zone.name}?`} confirmLabel="Remove" danger onConfirm={async () => done((await send(zones.filter((_, i) => i !== index))).data)} onClose={close} />}
    </Section>
  )
}
