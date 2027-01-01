import { useId, useRef, useState } from 'react'
import { Star, TriangleAlert } from 'lucide-react'
import { useMetalOptions } from '../../hooks/useMetals.js'
import { metalName, optionText } from '../../lib/metals.js'
import { Field, INPUT } from '../dashboard/ui.jsx'

const GROUPS = [['Favourites', (m) => m.favourite], ['Standard metals', (m) => m.is_standard && !m.favourite], ['Your organization', (m) => !m.is_standard && !m.favourite]]
/** The metals inside a <select>, in the same groups and order everywhere. closed(metal): shown, but it cannot be chosen. */
export const MetalGroups = ({ metals, valueOf, textOf = optionText, closed = () => false }) => GROUPS.map(([label, belongs]) => [label, metals.filter(belongs)]).filter(([, rows]) => rows.length > 0).map(([label, rows]) => (
  <optgroup key={label} label={label}>{rows.map((m) => <option key={m.id} value={valueOf(m)} disabled={closed(m)}>{textOf(m)}</option>)}</optgroup>
))

/** Somebody archived a metal that is chosen in this form, which is not saved yet. */
const Gone = ({ name }) => (
  <span role="alert" className="mt-1 flex items-start gap-1.5 text-[12px] font-semibold text-[#9a4a06]">
    <TriangleAlert className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> <span>{name} was archived just now and cannot be used for something new. Choose another metal. Everything else you typed is still here.</span>
  </span>
)

/**
 * The one list to choose a metal from. by: what is stored, 'id' or 'symbol'. only(metal): which ones can be chosen.
 * empty: the text for no metal, null where there is always one.
 * filter: above a list; then archived metals are offered too, because old records still have them.
 * A record that already has an archived metal keeps it.
 */
export function MetalSelect({ label = 'Metal', value, onChange, by = 'id', required = false, error, hint, empty, only = () => true, filter = false, disabled = false, className = '' }) {
  const request = useMetalOptions()
  const all = (request.data?.metals ?? []).filter(only)
  const started = useRef(String(value ?? ''))
  const names = useRef({}) // of metals that were deleted in the meantime
  all.forEach((m) => { names.current[m[by]] = metalName(m) })
  const is = (m) => String(m[by]) === String(value ?? '')
  const chosen = all.find((m) => is(m) && m.state === 'active') ?? all.find(is)
  const offered = all.filter((m) => filter || m.state === 'active')
  const has = value !== '' && value != null
  const gone = has && !filter && request.data && chosen?.state !== 'active' && String(value) !== started.current
  const select = (
    <select aria-label={label} aria-invalid={!!error || !!gone} value={value ?? ''} disabled={disabled} onChange={(e) => onChange(e.target.value)} className={`${INPUT} ${filter ? className : ''}`}>
      {empty !== null && <option value="">{empty ?? (filter ? 'All metals' : required ? 'Choose a metal' : 'None')}</option>}
      {has && !offered.some(is) && <option value={value}>{chosen ? optionText(chosen) : names.current[value] ?? (by === 'symbol' ? value : 'Loading…')}</option>}
      <MetalGroups metals={offered} valueOf={(m) => m[by]} />
    </select>
  )
  if (filter) return select
  return <div className={className}><Field label={label} required={required} error={error ?? request.error?.message} hint={hint}>{select}</Field>{gone && <Gone name={names.current[value] ?? 'This metal'} />}</div>
}

/** Several metals, by ID, with the saved groups of the organization. children: something next to the groups. */
export function MetalChecks({ label, value, onChange, error, hint, className = '', children }) {
  const request = useMetalOptions()
  const id = useId()
  const [term, setTerm] = useState('')
  const started = useRef(value)
  const names = useRef({})
  const all = request.data?.metals ?? []
  all.forEach((m) => { names.current[m.id] = metalName(m) })
  const active = all.filter((m) => m.state === 'active')
  const isActive = (metalId) => active.some((m) => m.id === metalId)
  const old = request.data ? value.filter((x) => !isActive(x)) : []
  const gone = old.filter((x) => !started.current.includes(x))
  const words = term.trim().toLowerCase()
  const shown = active.filter((m) => !words || [m.name, m.name_bn, m.symbol, m.cas_number].some((text) => text?.toLowerCase().includes(words)))
    .sort((a, b) => Number(b.favourite) - Number(a.favourite))
  const flip = (metalId, on) => onChange(on ? [...value, metalId] : value.filter((x) => x !== metalId))
  const groups = request.data?.groups ?? []
  const box = 'flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-[13px] text-ink'
  return (
    <fieldset className={`min-w-0 ${className}`}>
      <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">{label} {value.length > 0 && <span className="font-normal text-ink/70">({value.length} chosen)</span>}</legend>
      <div className="mb-2 flex flex-wrap items-center gap-2">
        <input type="search" value={term} onChange={(e) => setTerm(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()} placeholder="Search name, symbol or CAS" aria-label={`Search: ${label}`} className={`${INPUT} sm:w-60!`} />
        {groups.length > 0 && (
          <select aria-label="Add a saved group" value="" className={`${INPUT} sm:w-60!`} onChange={(e) => { const group = groups.find((g) => String(g.id) === e.target.value); onChange([...new Set([...value, ...group.metal_ids.filter(isActive)])]) }}>
            <option value="">Add a saved group</option>
            {groups.map((g) => <option key={g.id} value={g.id}>{g.name} ({g.metal_ids.filter(isActive).length})</option>)}
          </select>
        )}
        {children}
      </div>
      {request.error ? <p role="alert" className="text-[12.5px] text-red-700">{request.error.message}</p> : !request.data && <p role="status" className="text-[13px] text-ink/70">Loading metals…</p>}
      <div id={id} className="grid max-h-80 grid-cols-[repeat(auto-fill,minmax(min(100%,13rem),1fr))] gap-2 overflow-y-auto p-0.5">
        {old.map((x) => <label key={x} className={`${box} border-[#c46a14]/50 bg-[#fdf1de]`}><input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked onChange={() => flip(x, false)} /> {names.current[x] ?? 'A metal that is not there any more'}, archived</label>)}
        {shown.map((m) => (
          <label key={m.id} className={`${box} border-ink/12 has-checked:border-leaf-600 has-checked:bg-mint`}>
            <input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" checked={value.includes(m.id)} onChange={(e) => flip(m.id, e.target.checked)} />
            <span className="min-w-0 wrap-anywhere">{optionText(m)}</span>
            {m.favourite && <Star className="ml-auto h-3.5 w-3.5 shrink-0 fill-[#e0b91f] text-[#8a6d0a]" role="img" aria-label="Favourite" />}
          </label>
        ))}
      </div>
      {request.data && shown.length === 0 && <p className="text-[13px] text-ink/70">No metal matches “{term}”.</p>}
      {gone.length > 0 && <Gone name={gone.map((x) => names.current[x] ?? 'A chosen metal').join(', ')} />}
      {error ? <span role="alert" className="mt-1 block text-[11.5px] text-red-600">{error}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/65">{hint}</span>}
    </fieldset>
  )
}

/** IDs -> names, for pages that only show them. */
export function useMetalNames() {
  const metals = useMetalOptions().data?.metals ?? []
  return (ids) => (ids ?? []).map((x) => metals.find((m) => m.id === x)).filter(Boolean).map(optionText).join(', ')
}
