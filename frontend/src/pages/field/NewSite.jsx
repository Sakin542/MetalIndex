import { useRef, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { sitePath, store, visitPath } from '../../lib/field/app.js'
import { useVisit } from '../../lib/field/screens.js'
import { newKey } from '../../lib/samples.js'
import { BTN_GHOST, Field, INPUT } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import Position, { siteCoordinates } from '../../components/field/Position.jsx'
import { MAIN, Missing, Saved, Screen } from '../../components/field/ui.jsx'

const EMPTY = { site_name: '', site_type: '', type_description: '', sampling_environment: null, description: '', reason: '', latitude: null, longitude: null }

/** A place that is not in the plan. It can be sampled at once; a Project Manager decides about it. */
export default function NewSite() {
  const { visitId, view, closed, writable } = useVisit()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const fresh = useRef(newKey())
  const [shown, setShown] = useState(false)
  const [remove, setRemove] = useState(false)
  if (!view) return <Missing />
  const ref = params.get('ref') ?? fresh.current
  const record = store.record(ref)
  const values = record?.values ?? EMPTY
  const save = (patch, draft = true) => store.saveSite(visitId, ref, { ...(store.record(ref)?.values ?? EMPTY), ...patch }, { draft }).catch(() => {})
  const set = (patch) => { save(patch); if (!params.has('ref')) setParams({ ref }, { replace: true }) }
  const errors = {
    site_name: values.site_name.trim() ? '' : 'Give the site a name.', site_type: values.site_type ? '' : 'Choose the type of the site.',
    type_description: values.site_type === 'other' && !values.type_description.trim() ? 'Describe the type of this site.' : '',
    place: values.latitude === null ? 'Capture the position, or type it.' : '', reason: values.reason.trim() ? '' : 'Say why this site is needed.', ...Object.fromEntries(Object.entries(record?.problem?.errors ?? {})),
  }
  const wrong = Object.values(errors).some(Boolean)
  const bind = (key) => ({ value: values[key] ?? '', onChange: (e) => set({ [key]: e.target.value }), className: INPUT, 'aria-invalid': shown && !!errors[key], name: key })
  const send = async () => {
    setShown(true)
    if (wrong && !record?.problem) return
    await save({}, false)
    navigate(sitePath(visitId, ref), { replace: true })
  }
  const place = values.latitude === null ? null : { latitude: values.latitude, longitude: values.longitude, gps_accuracy: values.coordinate_accuracy ?? null, gps_source: values.coordinate_source === 'phone' ? 'gps' : values.coordinate_source, gps_altitude: null, gps_captured_at: values.coordinates_captured_at ?? null }
  const say = (key) => (shown ? errors[key] : '')
  return (
    <Screen back={visitPath(visitId)} title="Propose a new site" progress="A Project Manager approves it" action={writable && <button type="button" className={MAIN} onClick={send}>Propose this site</button>}>
      <Notice>{closed}</Notice>
      <Notice>{record?.problem?.message}</Notice>
      <Field label="Name" required error={say('site_name')}><input maxLength={255} autoComplete="off" {...bind('site_name')} /></Field>
      <Field label="Type" required error={say('site_type')}><select {...bind('site_type')} onChange={(e) => set({ site_type: e.target.value, sampling_environment: view.site_types.find((t) => t.value === e.target.value)?.environment ?? null })}><option value="">Choose</option><Options list={view.site_types.map((t) => [t.value, t.label])} /></select></Field>
      {values.site_type === 'other' && <Field label="What kind of place" required error={say('type_description')}><input maxLength={255} {...bind('type_description')} /></Field>}
      <Field label="Why it is needed" required error={say('reason')}><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>
      <Notice>{say('place')}</Notice>
      <Position value={place} onChange={(p) => set({ ...siteCoordinates(p) })} sites={view.sites.filter((s) => s.ref !== ref)} area={view.project.study_area} wanted={view.settings.gps_accuracy_m} />
      <Field label="Description (optional)"><textarea rows={3} maxLength={2000} {...bind('description')} /></Field>
      <Saved />
      {record && !record.sent && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => setRemove(true)}>Delete this proposal</button>}
      {remove && <ConfirmDialog title="Delete this proposal?" consequences={['It is only on this phone.']} confirmLabel="Delete" danger onConfirm={async () => { await store.drop([store.record(ref)]); navigate(visitPath(visitId), { replace: true }) }} onClose={() => setRemove(false)} />}
    </Screen>
  )
}
