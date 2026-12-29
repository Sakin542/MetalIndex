import { useCallback, useState } from 'react'
import { PenLine, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { SAMPLE_STATUS } from '../../lib/research.js'
import { TYPES } from '../../lib/samples.js'
import { SITE_STATUS, SITE_TYPES } from '../../lib/sites.js'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'

const LEVELS = [['division', 'Division'], ['district', 'District'], ['upazila', 'Upazila'], ['union', 'Union']]

function AreaSelect({ level, label, parent, value, onChange }) {
  const { data } = useApi('/map/areas', { level, parent }, `${level}${parent}`, { live: false })
  if (data?.length === 0) return <p className="text-[12.5px] text-ink/70">There is no list of {label.toLowerCase()}s for this area.</p>
  return (
    <Field label={label}>
      <select value={value} onChange={(e) => onChange(e.target.value)} className={INPUT}><option value="">All</option>{(data ?? []).map((a) => <option key={a.code} value={a.code}>{a.name}{a.name_bn ? ` (${a.name_bn})` : ''}</option>)}</select>
    </Field>
  )
}

/** The BBS codes contain each other: 30, 3026, 30260014. For a union its upazila has to be remembered. */
function AreaFilter({ value, name, onChange }) {
  const [level, code] = value ? value.split(':') : ['', '']
  const [above, setAbove] = useState('') // upazila of the chosen union
  const bbs = level === 'union' ? above : code
  const chosen = { division: bbs.slice(0, 2), district: bbs.length >= 4 ? bbs.slice(0, 4) : '', upazila: bbs.length >= 8 ? bbs : '', union: level === 'union' ? code : '' }
  const parents = { division: '', district: chosen.division, upazila: chosen.district, union: chosen.upazila }
  const change = (at) => (next) => {
    const up = LEVELS[LEVELS.findIndex(([key]) => key === at) - 1]?.[0]
    if (at === 'union') setAbove(chosen.upazila)
    onChange(next ? `${at}:${next}` : up ? `${up}:${chosen[up]}` : '')
  }
  if (level === 'union' && !above) return <p className="flex items-center gap-2 text-[13px] text-ink">Union {name ?? ''} <button type="button" className={BTN_GHOST} onClick={() => onChange('')}><X className="h-4 w-4" aria-hidden="true" /> All areas</button></p>
  return LEVELS.filter(([key], i) => i === 0 || parents[key]).map(([key, label]) => <AreaSelect key={`${key}${parents[key]}`} level={key} label={label} parent={parents[key]} value={chosen[key]} onChange={change(key)} />)
}

/** samples: the person may see them. draw: { active, corners, start(), finish(), undo(), addCentre(), cancel() } for the outline that is being drawn. */
export default function FiltersPanel({ filters, setFilters, samples, projects, areaName, draw }) {
  const [search, setSearch] = useDebouncedInput(filters.search, useCallback((text) => setFilters({ search: text }), [setFilters]))
  const any = Object.values(filters).some(Boolean)
  const select = (key, label, all, options) => <Field label={label}><select value={filters[key]} onChange={(e) => setFilters({ [key]: e.target.value })} className={INPUT}><option value="">{all}</option><Options list={options} /></select></Field>
  return (
    <div className="space-y-3">
      <Field label="Name or code"><input type="search" value={search} maxLength={100} onChange={(e) => setSearch(e.target.value)} className={INPUT} /></Field>
      {projects && select('project_id', 'Project', 'All my projects', projects)}
      {select('site_type', 'Type', 'All types', SITE_TYPES)}
      {select('site_status', 'Status', 'All but archived', SITE_STATUS)}
      {samples && select('sample_type', 'Has samples of', 'Any type', TYPES.filter(([type]) => type !== 'water'))}
      {samples && select('sample_status', 'Has samples that are', 'Any status', SAMPLE_STATUS)}
      <div className="grid grid-cols-2 gap-2">
        <Field label="Registered from"><input type="date" value={filters.from} max={filters.to || undefined} onChange={(e) => setFilters({ from: e.target.value })} className={INPUT} /></Field>
        <Field label="until"><input type="date" value={filters.to} min={filters.from || undefined} onChange={(e) => setFilters({ to: e.target.value })} className={INPUT} /></Field>
      </div>
      <AreaFilter value={filters.admin_area} name={areaName} onChange={(value) => setFilters({ admin_area: value })} />
      <div className="border-t border-ink/10 pt-3">
        <p className="text-[12.5px] font-semibold text-ink">Area on the map</p>
        {draw.active ? (
          <>
            <p className="mt-1 text-[12.5px] text-ink/75" role="status">Click the corners on the map: {draw.corners.length} so far. Without a mouse: move the map and add its centre.</p>
            <div className="mt-2 flex flex-wrap gap-1.5">
              <button type="button" className={BTN_GHOST} onClick={draw.addCentre}>Add centre of map</button>
              <button type="button" className={BTN_GHOST} disabled={!draw.corners.length} onClick={draw.undo}>Undo</button>
              <button type="button" className={BTN} disabled={draw.corners.length < 3} onClick={draw.finish}>Use this area</button>
              <button type="button" className={BTN_GHOST} onClick={draw.cancel}>Cancel</button>
            </div>
          </>
        ) : <button type="button" className={`${BTN_GHOST} mt-1.5`} onClick={draw.start}><PenLine className="h-4 w-4" aria-hidden="true" /> {filters.drawn ? 'Draw another area' : 'Draw an area'}</button>}
        {filters.drawn && !draw.active && <button type="button" className={`${BTN_GHOST} ml-2 mt-1.5`} onClick={() => setFilters({ drawn: '' })}><X className="h-4 w-4" aria-hidden="true" /> Remove it</button>}
      </div>
      {any && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => { setSearch(''); setFilters(Object.fromEntries(Object.keys(filters).map((key) => [key, '']))) }}>Clear all filters</button>}
    </div>
  )
}
