import { api } from '../../lib/api.js'
import { filled } from '../../lib/custody.js'
import { INSTRUMENT_TYPES } from '../../lib/laboratory.js'
import { useApi } from '../../hooks/useApi.js'
import { Field } from '../dashboard/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { EditDialog } from './parts.jsx'

const TEXT = ['name', 'instrument_type', 'instrument_code', 'manufacturer', 'model', 'serial_number', 'no_serial_reason', 'room', 'installed_on', 'calibration_interval_days', 'maintenance_interval_days', 'remarks']
const LABELS = { name: 'Name', instrument_type: 'Type', instrument_code: 'Internal number', manufacturer: 'Manufacturer', model: 'Model', serial_number: 'Serial number', no_serial_reason: 'Why there is no serial number', room: 'Room', installed_on: 'Installed on', calibration_interval_days: 'Calibrate every (days)', maintenance_interval_days: 'Maintain every (days)', remarks: 'Notes', responsible_id: 'Responsible person' }
const formOf = (i = {}) => ({ ...Object.fromEntries(TEXT.map((key) => [key, i[key] === null || i[key] === undefined ? '' : String(i[key])])), responsible_id: i.responsible?.id ? String(i.responsible.id) : '' })
const toBody = (v) => { const body = filled(v); if (!body.instrument_code) delete body.instrument_code; return body }

function Fields({ form, people, current }) {
  const { errors, bind, values } = form
  const text = (name, props = {}) => <Field label={LABELS[name]} required={props.required} hint={props.hint} error={errors[name]} className={props.wide ? 'sm:col-span-2' : ''}><input type={props.type} min={props.type === 'number' ? 1 : undefined} max={props.type === 'number' ? 3650 : undefined} maxLength={props.max ?? 100} list={props.list} {...bind(name)} /></Field>
  const offered = current && !people.some(([id]) => id === current.id) ? [[current.id, current.name], ...people] : people
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        {text('name', { required: true, max: 255 })}{text('instrument_type', { required: true, max: 50, list: 'instrument-types', hint: 'Choose one, or type another.' })}
        <datalist id="instrument-types">{INSTRUMENT_TYPES.map((type) => <option key={type} value={type} />)}</datalist>
        {text('instrument_code', { max: 50, hint: 'Empty: MetalIndex makes one.' })}{text('manufacturer')}{text('model')}{text('serial_number')}
        {!values.serial_number.trim() && text('no_serial_reason', { required: true, max: 500, wide: true })}
        {text('room')}{text('installed_on', { type: 'date' })}
        <Field label={LABELS.responsible_id} error={errors.responsible_id}><select {...bind('responsible_id')}><option value="">Not set</option><Options list={offered} /></select></Field>
        {text('calibration_interval_days', { type: 'number', hint: 'Your laboratory decides. Empty: interval not set.' })}{text('maintenance_interval_days', { type: 'number' })}
      </div>
      <Field label={LABELS.remarks} error={errors.remarks}><textarea rows={2} maxLength={5000} {...bind('remarks')} /></Field>
    </>
  )
}

export default function InstrumentDialog({ laboratoryId, instrument, ...rest }) {
  const people = (useApi(`/laboratories/${laboratoryId}/people`, {}, laboratoryId, { live: false }).data ?? []).filter((m) => m.current && m.user_id).map((m) => [m.user_id, m.name])
  if (instrument) return <EditDialog wide title={`Edit ${instrument.name}`} row={instrument} formOf={formOf} labels={LABELS} url={`/instruments/${instrument.id}`} load={async () => (await api.get(`/instruments/${instrument.id}`)).data.data} toBody={toBody} {...rest}>{(form) => <Fields form={form} people={people} current={instrument.responsible} />}</EditDialog>
  return <FormDialog wide clear title="New instrument" submitLabel="Add" initial={formOf()} send={(v) => api.post(`/laboratories/${laboratoryId}/instruments`, toBody(v))} {...rest}>{(form) => <Fields form={form} people={people} />}</FormDialog>
}
