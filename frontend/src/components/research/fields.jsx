import { lazy, Suspense, useState } from 'react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { useCountries } from '../../data/countries.js'
import { Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { fmtNumber } from '../../lib/research.js'

const SiteMap = lazy(() => import('../dashboard/SiteMap.jsx'))

/** Chooses one record of a list of the API. A search box appears when there are more than fit. */
export function RecordSelect({ label, path, params, name, value, onChange, required, error, hint, current, empty }) {
  const [term, setTerm] = useState('')
  const [text, setText] = useDebouncedInput(term, setTerm)
  const request = useApi(path, { ...params, per_page: 50, search: term })
  const [chosen, setChosen] = useState(current ?? null)
  const rows = request.data ?? []
  const more = term !== '' || (request.meta?.total ?? 0) > rows.length
  const keep = chosen && value && !rows.some((r) => String(r.id) === String(value))
  const none = path && !request.loading && !request.error && rows.length === 0 && !term && !keep
  return (
    <Field label={label} required={required} error={error ?? request.error?.message} hint={!path ? empty : none ? `Nothing to choose yet. ${empty ?? ''}` : hint}>
      {more && <input type="search" value={text} onChange={(e) => setText(e.target.value)} placeholder="Search" aria-label={`Search: ${label}`} className={`${INPUT} mb-1.5`} />}
      <select
        aria-label={label} aria-invalid={!!error} disabled={!path} value={value ?? ''} className={INPUT}
        onChange={(e) => {
          const row = rows.find((r) => String(r.id) === e.target.value) ?? null
          setChosen(row)
          onChange(row?.id ?? null, row)
        }}
      >
        <option value="">{required ? 'Choose' : 'None'}</option>
        {keep && <option value={value}>{name(chosen)}</option>}
        {rows.map((r) => <option key={r.id} value={r.id}>{name(r)}</option>)}
      </select>
    </Field>
  )
}

function Coordinates({ form }) {
  const { values, errors, bind, set } = form
  const [lat, lng] = [values.latitude, values.longitude].map((v) => (v === '' || v == null ? NaN : Number(v)))
  return (
    <fieldset className="space-y-2 sm:col-span-2">
      <legend className="text-[12.5px] font-semibold text-ink">Position <span className="font-normal text-ink/60">(type it, or click on the map)</span></legend>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Latitude" required error={errors.latitude}><input type="number" step="any" min={-90} max={90} {...bind('latitude')} /></Field>
        <Field label="Longitude" required error={errors.longitude}><input type="number" step="any" min={-180} max={180} {...bind('longitude')} /></Field>
      </div>
      <Suspense fallback={<div className="h-56 rounded-xl bg-ink/6" />}>
        <SiteMap className="h-56" label="Choose the position" picked={{ lat, lng }} onPick={(point) => { set('latitude', point.lat.toFixed(6)); set('longitude', point.lng.toFixed(6)) }} />
      </Suspense>
    </fieldset>
  )
}

function CountrySelect(props) {
  const countries = useCountries()
  return <select {...props}><option value="">Choose</option><Options list={countries} /></select>
}

/** All metals of the catalogue as options; key: symbol or id. */
export const useMetals = (key = 'symbol') => (useApi('/metals', { per_page: 100 }).data ?? []).map((m) => [m[key], `${m.name} (${m.symbol})`])

function MetalSelect(props) {
  const metals = useMetals()
  return <select {...props}><option value="">Choose</option><Options list={metals} /></select>
}

/**
 * One field of a record.
 * field: { key, label, type, required, options, hint, wide, record: { path(values), params(values), name(row), relation, empty, pick(row, set) } }
 */
export function RecordField({ field, form, row }) {
  const { key, label, type = 'text', required, options, hint, wide } = field
  const { values, errors, bind, set } = form
  const className = wide || type === 'textarea' ? 'sm:col-span-2' : ''

  if (type === 'hidden') return null
  if (type === 'coordinates') return <Coordinates form={form} />
  if (type === 'record') {
    const { path, params, name, relation, empty, pick } = field.record
    const known = { ...row, ...values } // a fixed field, e.g. the project, is not part of the form
    const url = path(known)
    return (
      <div className={className}>
        <RecordSelect
          key={url + JSON.stringify(params?.(known) ?? {})} label={label} required={required} error={errors[key]} hint={hint} empty={empty}
          path={url} params={params?.(known)} name={name} value={values[key]} current={row?.[relation]}
          onChange={(id, chosen) => { set(key, id); if (chosen) pick?.(chosen, set) }}
        />
      </div>
    )
  }
  if (type === 'checkbox') {
    return (
      <label className={`flex items-center gap-2 text-[13px] text-ink ${className}`}>
        <input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={!!values[key]} onChange={(e) => set(key, e.target.checked)} /> {label}
      </label>
    )
  }
  let input
  if (type === 'textarea') input = <textarea rows={field.rows ?? 3} {...bind(key)} />
  else if (type === 'select') input = <select {...bind(key)}>{!field.initial && !field.plain && <option value="">{required ? 'Choose' : 'None'}</option>}<Options list={options} /></select>
  else if (type === 'metal') input = <MetalSelect {...bind(key)} />
  else if (type === 'country') input = <CountrySelect {...bind(key)} />
  else if (type === 'file') input = <input type="file" accept={field.accept} onChange={(e) => set(key, e.target.files[0] ?? null)} className={INPUT} aria-invalid={!!errors[key]} />
  else input = <input type={type} step={type === 'number' ? 'any' : undefined} max={field.max} {...bind(key)} />
  return <Field label={label} required={required} error={errors[key]} hint={hint} className={className}>{input}</Field>
}

/** Start values of a form. row = null: a new record. */
export const startValues = (fields, row, preset = {}) =>
  Object.fromEntries(fields.flatMap((f) => (f.type === 'coordinates' ? [{ key: 'latitude' }, { key: 'longitude' }] : [f])).map((f) => {
    const value = row ? row[f.key] : (preset[f.key] ?? f.initial)
    return [f.key, f.type === 'time' && value ? value.slice(0, 5) : f.type === 'date' && value ? value.slice(0, 10) : value ?? (f.type === 'checkbox' ? false : '')]
  }))

/** Empty inputs are sent as null; a file needs a multipart form, which leaves them out. */
export function toBody(values) {
  const clean = Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v === '' ? null : v]))
  if (!Object.values(clean).some((v) => v instanceof File)) return clean
  const form = new FormData()
  Object.entries(clean).forEach(([k, v]) => v !== null && form.append(k, v))
  return form
}

export function Details({ rows, className = '' }) {
  return (
    <dl className={`grid gap-x-8 sm:grid-cols-2 ${className}`}>
      {rows.filter(Boolean).map(([label, value, wide]) => (
        <div key={label} className={`grid grid-cols-[8.5rem_1fr] gap-3 border-b border-ink/8 py-2 text-[13px] ${wide ? 'sm:col-span-2' : ''}`}>
          <dt className="text-ink/65">{label}</dt>
          <dd className="min-w-0 whitespace-pre-line text-ink wrap-anywhere">{value === null || value === undefined || value === '' ? <span className="text-ink/55">–</span> : value}</dd>
        </div>
      ))}
    </dl>
  )
}

export const amount = (value, unit, p) => (value == null ? null : `${fmtNumber(value, p)}${unit ? ` ${unit}` : ''}`)
