import { useRef, useState } from 'react'
import { Loader2, LocateFixed } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { newKey } from '../../lib/samples.js'
import { CONDITIONS } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Field, INPUT, Modal } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'
import { containerName } from './parts.jsx'

const HINTS = { taken: 'You have it from now on.', moved: 'It is at another place now.', stored: 'It is put away. Nobody carries it any more.', checked: 'You saw it. Nothing changes hands.' }

/** The position of this device, only after the button. */
function Position({ value, onChange }) {
  const [state, setState] = useState({ busy: false, problem: '' })
  const find = () => {
    if (!window.isSecureContext || !navigator.geolocation) return setState({ busy: false, problem: 'The position is only available over HTTPS or on localhost.' })
    setState({ busy: true, problem: '' })
    return navigator.geolocation.getCurrentPosition(
      ({ coords }) => { setState({ busy: false, problem: '' }); onChange({ latitude: Number(coords.latitude.toFixed(7)), longitude: Number(coords.longitude.toFixed(7)), gps_accuracy: Math.round(coords.accuracy) }) },
      () => setState({ busy: false, problem: 'The position was not found, or this site may not use it. You can save without it.' }),
      { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
    )
  }
  return (
    <div className="space-y-1.5">
      <button type="button" className={`${BTN_GHOST} w-full`} disabled={state.busy} onClick={value ? () => onChange(null) : find}><LocateFixed className="h-4 w-4" aria-hidden="true" /> {state.busy ? 'Finding the position…' : value ? 'Remove the GPS position' : 'Add the GPS position (optional)'}</button>
      {value && <p role="status" className="text-[12.5px] text-ink/75">{value.latitude.toFixed(5)}, {value.longitude.toFixed(5)}, accurate to {value.gps_accuracy} m. It is read once and not followed.</p>}
      <Notice>{state.problem}</Notice>
    </div>
  )
}

/**
 * One entry for one container, or the same for many (then the API answers for each).
 * containers: rows with id and holder, as the person sees them. refresh(): loads the newest after somebody else was faster.
 * onSave(values): instead of sending it, e.g. in Field Mode, where it waits on the phone.
 */
export default function CustodyDialog({ containers, options, type: first = 'taken', onDone, onRefresh, onSave, onClose }) {
  const { user } = useWorkspace()
  const many = containers.length > 1
  const [one] = containers
  const [values, setValues] = useState({ type: first, location: '', condition: '', temperature: '', note: '' })
  const [photo, setPhoto] = useState(null)
  const [place, setPlace] = useState(null)
  const [spot, setSpot] = useState({ id: '', warning: '', confirmed: false })
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [state, setState] = useState('') // '', sending, failed
  const key = useRef(newKey())
  const set = (name) => (e) => { setValues((v) => ({ ...v, [name]: e.target.value })); setErrors(({ [name]: _gone, ...rest }) => rest) }
  const bind = (name) => ({ value: values[name], onChange: set(name), className: INPUT, 'aria-invalid': !!errors[name] })
  const others = containers.filter((c) => c.holder && c.holder.id !== user.id)
  const storing = values.type === 'stored' && !onSave
  // A laboratory keeps its containers in its own places.
  const storage = (useApi(storing ? '/storage-places' : null, {}, 'places', { live: false }).data?.places ?? []).filter((x) => x.is_active && x.can.work && containers.every((c) => (c.laboratory?.id ?? null) === x.laboratory_id))
  const problem = options.conditions.find((c) => c.value === values.condition)?.problem
  const needsPlace = options.types.find((t) => t.value === values.type)?.needs_location && !(storing && spot.id)

  const submit = async (e) => {
    e.preventDefault()
    e.stopPropagation()
    const missing = { ...(needsPlace && !values.location.trim() ? { location: 'Say where it is now.' } : {}), ...(problem && !values.note.trim() ? { note: 'Describe what is wrong.' } : {}) }
    setErrors(missing)
    setFailure('')
    if (Object.keys(missing).length) return
    setState('sending')
    const body = Object.fromEntries(Object.entries({ ...values, ...place, ...(storing && spot.id ? { storage_place_id: Number(spot.id), confirmed: spot.confirmed ? 1 : '' } : {}), device_at: new Date().toISOString(), request_key: key.current }).filter(([, value]) => value !== '' && value !== null))
    try {
      if (onSave) {
        const { device_at: _at, request_key: _key, ...values_ } = body
        return void (await onSave({ ...values_, ...(one.holder ? { holder_seen: one.holder.id } : {}) }))
      }
      let answer
      if (many) answer = await api.post('/custody-events/batch', { ...body, items: containers.map((c) => ({ container_id: c.id, holder_seen: c.holder?.id ?? null })) }, { timeout: 120000 })
      else {
        if (one.holder) body.holder_seen = one.holder.id
        const form = photo && new FormData()
        if (form) Object.entries({ ...body, photo }).forEach(([name, value]) => form.append(name, value))
        answer = await api.post(`/containers/${one.id}/custody-events`, form || body, { timeout: 120000 })
      }
      onDone(answer.data)
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      setFailure(Object.keys(fields).some((name) => name in values) ? '' : `Not saved. ${message}`)
      setState('failed')
      if (err.response?.data?.code === 'storage_warning') {
        setSpot((s) => ({ ...s, warning: message }))
        setFailure('')
      } else if (err.response?.status === 409) onRefresh?.() // the new holder is shown, and the person confirms again
    }
  }
  const busy = state === 'sending'
  const id = 'custody-form'
  return (
    <Modal
      title={many ? `Record custody of ${containers.length} containers` : 'Record custody'} onClose={busy ? () => {} : onClose}
      footer={<><button type="button" className={BTN_GHOST} disabled={busy} onClick={onClose}>Cancel</button><button type="submit" form={id} className={BTN} disabled={busy}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {busy ? 'Sending…' : state === 'failed' ? 'Retry' : 'Save'}</button></>}
    >
      <form id={id} onSubmit={submit} noValidate className="space-y-3.5">
        <Notice>{failure}</Notice>
        {!many && <p className="text-[13px] text-ink wrap-anywhere">{containerName(one)}</p>}
        {others.length > 0 && <p role="alert" className="rounded-lg border border-[#c46a14]/45 bg-white px-3.5 py-2.5 text-[13px] text-ink">{many ? `${others.length} of these containers are with somebody else.` : <><strong>{one.holder.name}</strong> has this container now.</>} It changes hands with a transfer that the receiver accepts. You can still record a check.{onSave && ' Another entry is checked when it is sent, and it may then need attention.'}</p>}
        <fieldset>
          <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">What did you do?</legend>
          <div className="grid gap-2 sm:grid-cols-2">
            {options.types.map((t) => (
              <label key={t.value} className={`flex min-h-16 cursor-pointer items-start gap-2.5 rounded-lg border px-3 py-2.5 text-[13px] text-ink ${values.type === t.value ? 'border-leaf-600 bg-mint/60' : 'border-ink/15'}`}>
                <input type="radio" name="custody-type" value={t.value} checked={values.type === t.value} onChange={set('type')} className="mt-0.5 h-4 w-4 shrink-0 accent-leaf-600" />
                <span><strong className="block font-semibold">{t.label}</strong><span className="text-[12px] text-ink/70">{HINTS[t.value]}</span></span>
              </label>
            ))}
          </div>
        </fieldset>
        {storing && storage.length > 0 && <Field label="Storage place" error={errors.storage_place_id}><select value={spot.id} onChange={(e) => setSpot({ id: e.target.value, warning: '', confirmed: false })} className={INPUT}><option value="">Not in the list</option><Options list={storage.map((x) => [x.id, x.path])} /></select></Field>}
        {(spot.warning || (many && storing && spot.id)) && <label className="flex items-start gap-2.5 rounded-lg border border-[#c46a14]/45 bg-white px-3.5 py-2.5 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 accent-leaf-600" checked={spot.confirmed} onChange={(e) => setSpot((s) => ({ ...s, confirmed: e.target.checked }))} /> <span>{spot.warning} Store {many ? 'them' : 'it'} there {many ? 'even if the place is full or does not fit the preservation.' : 'anyway.'}</span></label>}
        <Field label="Location" required={needsPlace} error={errors.location} hint="Choose one from the list or type a new one."><input list="custody-places" maxLength={255} {...bind('location')} /></Field>
        <datalist id="custody-places">{options.locations.map((name) => <option key={name} value={name} />)}</datalist>
        <div className="grid gap-3.5 sm:grid-cols-2">
          <Field label="Condition" error={errors.condition}><select {...bind('condition')}><option value="">Not checked</option><Options list={options.conditions.map((c) => [c.value, CONDITIONS[c.value]?.[0] ?? c.label])} /></select></Field>
          <Field label="Temperature (°C)" error={errors.temperature}><input type="number" step="any" min={-100} max={100} inputMode="decimal" {...bind('temperature')} /></Field>
        </div>
        <Field label="Note" required={problem} error={errors.note} hint={problem ? 'The Project Managers are told.' : undefined}><textarea rows={2} maxLength={1000} {...bind('note')} /></Field>
        {!many && !onSave && <Field label="Photo (optional)" error={errors.photo} hint="JPEG, PNG or WebP. The place and time inside the file are removed."><input type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => setPhoto(e.target.files[0] ?? null)} className={INPUT} /></Field>}
        <Position value={place} onChange={setPlace} />
      </form>
    </Modal>
  )
}
