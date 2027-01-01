import { useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../../lib/api.js'
import { CONTACTS, LAB_TYPES, labPath, LAB_STATES, profileBody, profileForm, PROFILE_LABELS } from '../../lib/laboratory.js'
import { TIMEZONES } from '../../lib/organizations.js'
import { labelOf } from '../../lib/research.js'
import { useCountries } from '../../data/countries.js'
import { Field } from '../dashboard/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { EditDialog, SampleTypes } from './parts.jsx'

const Part = ({ title, children }) => <fieldset className="rounded-xl border border-ink/12 p-4"><legend className="px-1 text-[13px] font-semibold text-ink">{title}</legend><div className="grid gap-3.5 sm:grid-cols-2">{children}</div></fieldset>

function Fields({ form, similar }) {
  const countries = useCountries()
  const { errors, bind, values } = form
  const text = (name, props = {}) => <Field label={props.label ?? PROFILE_LABELS[name]} required={props.required} error={errors[name]} hint={props.hint} className={props.wide ? 'sm:col-span-2' : ''}>{props.rows ? <textarea rows={props.rows} maxLength={props.max} {...bind(name)} /> : <input type={props.type} maxLength={props.max ?? 255} lang={props.lang} {...bind(name)} />}</Field>
  const zones = TIMEZONES.some(([zone]) => zone === values.timezone) || !values.timezone ? TIMEZONES : [[values.timezone, values.timezone], ...TIMEZONES]
  return (
    <div className="space-y-4">
      {similar?.length > 0 && (
        <div role="alert" className="rounded-xl border border-[#c46a14]/50 bg-[#fdf1de] px-4 py-3 text-[13px] text-ink">
          <p className="font-semibold">There may be a laboratory like this already. Look at it first. Save again if this is another one.</p>
          <ul className="mt-1.5 list-disc space-y-1 pl-5">{similar.map((l) => <li key={l.id}><Link to={labPath(l.id)} target="_blank" className={LINK}>{l.name}</Link>{[l.city, l.registration_number, labelOf(LAB_STATES, l.status)].filter(Boolean).map((x) => `, ${x}`)}. Same {l.same.join(' and ')}.</li>)}</ul>
        </div>
      )}
      <Part title="Name">
        {text('name', { required: true })}{text('name_bn', { lang: 'bn' })}
        {text('laboratory_code', { max: 50, hint: 'Empty: MetalIndex makes one.' })}
        <Field label="Type" error={errors.type}><select {...bind('type')}><option value="">Not set</option><Options list={LAB_TYPES} /></select></Field>
        {text('registration_number', { max: 100, hint: 'If it has one.', wide: true })}
      </Part>
      <Part title="Place">
        {text('address', { wide: true })}{text('city', { max: 100 })}
        <Field label="Country" required error={errors.country}><select {...bind('country')}><option value="">Choose</option><Options list={countries} /></select></Field>
        <Field label="Latitude" error={errors.latitude} hint="Position on the map, for example 23.7272."><input inputMode="decimal" {...bind('latitude')} /></Field>
        <Field label="Longitude" error={errors.longitude}><input inputMode="decimal" {...bind('longitude')} /></Field>
        <Field label="Time zone" error={errors.timezone} hint="Dates of calibration, authorization and accreditation end in this time zone. Empty: that of the organization."><select {...bind('timezone')}><option value="">As the organization</option><Options list={zones} /></select></Field>
        {text('opening_hours', { max: 500 })}
      </Part>
      <Part title="Contact">
        {text('phone', { max: 40, type: 'tel' })}{text('email', { type: 'email' })}{text('website', { type: 'url', wide: true })}
        {CONTACTS.map(([kind, label]) => ['name', 'email', 'phone'].map((key) => (
          <Field key={`${kind}-${key}`} label={`${label}: ${key}`} error={errors[`contacts.${kind}.${key}`]} className={key === 'name' ? 'sm:col-span-2' : ''}><input type={key === 'email' ? 'email' : undefined} maxLength={150} {...bind(`contact_${kind}_${key}`)} /></Field>
        )))}
      </Part>
      <Part title="Samples">
        <div className="sm:col-span-2"><SampleTypes form={form} label="Sample types it accepts" /></div>
        {text('delivery_instructions', { rows: 3, max: 2000, wide: true })}
      </Part>
    </div>
  )
}

/** A new laboratory, or the profile of one. Similar ones are shown first; the person decides. */
export default function ProfileDialog({ laboratory, onDone, onClose }) {
  const { org } = useWorkspace()
  const [similar, setSimilar] = useState([])
  const looking = (values) => (run) => run.catch(async (err) => {
    if (err.response?.data?.code === 'possible_duplicate') {
      const { name, registration_number, address } = profileBody(values)
      setSimilar((await api.post('/laboratories/duplicates', { name, registration_number, address, except: laboratory?.id })).data.data)
    }
    throw err
  })
  if (laboratory) {
    return (
      <EditDialog wide title={`Edit ${laboratory.name}`} row={laboratory} formOf={profileForm} labels={PROFILE_LABELS} url={`/laboratories/${laboratory.id}`} load={async () => (await api.get(`/laboratories/${laboratory.id}`)).data.data} toBody={profileBody} onDone={onDone} onClose={onClose}>
        {(form) => <Fields form={form} />}
      </EditDialog>
    )
  }
  const send = (values) => looking(values)(api.post('/laboratories', { ...profileBody(values), ...(similar.length ? { confirmed: true } : {}) }))
  return <FormDialog wide clear title="New laboratory" submitLabel="Add as a draft" initial={{ ...profileForm(), country: org.country ?? '' }} send={send} onDone={onDone} onClose={onClose}>{(form) => <Fields form={form} similar={similar} />}</FormDialog>
}
