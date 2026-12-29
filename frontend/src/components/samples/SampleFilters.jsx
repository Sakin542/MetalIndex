import { useCallback, useState } from 'react'
import { BookmarkPlus, SlidersHorizontal, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { SAMPLE_STATUS } from '../../lib/research.js'
import { HOLDING, PROBLEMS, QC_KINDS, TAKEN, TYPES, WAITING } from '../../lib/samples.js'
import { BTN_GHOST, Field, ICON_BTN, INPUT, PANEL, SearchBox } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { FormDialog } from '../organization/parts.jsx'
import { ProjectFilter } from '../research/RecordPage.jsx'
import { LAB_STATUS } from '../../lib/tracking.js'
import { Pick, useSampleOptions } from './parts.jsx'

export const FILTERS = { search: '', project_id: '', sample_type: '', status: '', laboratory: '', qc_kind: '', holding: '', sampling_site_id: '', sampling_visit_id: '', collected_by: '', from: '', to: '', collected: '', depth_min: '', depth_max: '' }
const MORE = ['sampling_site_id', 'sampling_visit_id', 'collected_by', 'from', 'to', 'depth_min', 'depth_max']
const LABORATORY = Object.entries(LAB_STATUS).map(([value, [label]]) => [value, label])
const STATUSES = [...SAMPLE_STATUS, [WAITING, 'Waiting to be sent'], [PROBLEMS, 'Problems'], [TAKEN, 'Taken in the field']]

/** Filters somebody named, for the next time. */
function SavedFilters({ params, setParams }) {
  const request = useApi('/samples/filters')
  const [naming, setNaming] = useState(false)
  const [failure, setFailure] = useState('')
  const query = new URLSearchParams(Object.entries(params).filter(([key, value]) => key !== 'page' && value)).toString()
  const saved = request.data ?? []
  const open = saved.find((f) => f.query === query)
  const choose = (id) => {
    const filter = saved.find((f) => String(f.id) === id)
    setParams({ ...Object.fromEntries(Object.keys(params).map((key) => [key, ''])), ...(filter ? Object.fromEntries(new URLSearchParams(filter.query)) : {}) })
  }
  const remove = () => api.delete(`/samples/filters/${open.id}`).then(request.reload, (err) => setFailure(apiError(err).message))
  return (
    <>
      <div className="flex items-center gap-1">
        <Pick label="Saved filters" all={saved.length ? 'Saved filters' : 'No saved filters'} value={open ? String(open.id) : ''} list={saved.map((f) => [f.id, f.name])} onChange={choose} disabled={!saved.length} />
        {open && <button type="button" className={ICON_BTN} title="Delete this saved filter" aria-label={`Delete the saved filter ${open.name}`} onClick={remove}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
      </div>
      {!open && query && <button type="button" className={BTN_GHOST} onClick={() => setNaming(true)}><BookmarkPlus className="h-4 w-4" aria-hidden="true" /> Save filter</button>}
      <Notice className="col-span-full">{failure}</Notice>
      {naming && (
        <FormDialog title="Save this filter" submitLabel="Save" initial={{ name: '' }} send={({ name }) => api.post('/samples/filters', { name, query })} onDone={() => { setNaming(false); request.reload() }} onClose={() => setNaming(false)}>
          {({ errors, bind }) => <Field label="Name" required error={errors.name ?? errors.query} hint="Only you see it. The same name replaces the old one."><input maxLength={60} {...bind('name')} /></Field>}
        </FormDialog>
      )}
    </>
  )
}

/** short: only the filters of the board. children: more controls in the row. */
export default function SampleFilters({ params, setParams, short = false, children }) {
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const extra = MORE.filter((key) => params[key]).length
  const [more, setMore] = useState(extra > 0)
  const options = useSampleOptions(more && params.project_id ? params.project_id : null).data
  const pick = (key, label, all, list, disabled = false) => <Pick label={label} all={all} value={params[key]} list={list} disabled={disabled} onChange={(value) => setParams({ [key]: value, ...(key === 'status' ? { collected: '' } : {}) })} />
  const input = (key, props) => <input value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={INPUT} {...props} />
  const first = params.project_id ? '' : 'Choose a project first'
  return (
    <section className={`${PANEL} p-4`} aria-label="Filters">
      <div className="filter-row">
        <SearchBox value={search} onChange={setSearch} placeholder="Sample ID, field ID or site" />
        <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id, sampling_site_id: '', sampling_visit_id: '', collected_by: '' })} />
        {pick('sample_type', 'Type', 'All types', TYPES)}
        {!short && pick('status', 'Status', 'All statuses', STATUSES)}
        {!short && pick('laboratory', 'Laboratory status', 'Any laboratory status', LABORATORY)}
        {!short && pick('qc_kind', 'QC kind', 'Samples and QC', [...QC_KINDS, ['quality_control', 'All blanks and duplicates']])}
        {!short && pick('holding', 'Holding time', 'Any holding time', HOLDING)}
        {!short && <button type="button" className={BTN_GHOST} aria-expanded={more} onClick={() => setMore(!more)}><SlidersHorizontal className="h-4 w-4" aria-hidden="true" /> More filters{extra > 0 && ` (${extra})`}</button>}
        {!short && <SavedFilters params={params} setParams={setParams} />}
        {children}
      </div>
      {more && !short && (
        <div className="mt-4 grid items-end gap-3 border-t border-ink/8 pt-4 sm:grid-cols-2 xl:grid-cols-4">
          <Field label="Site">{pick('sampling_site_id', 'Site', first || 'All sites', (options?.sites ?? []).map((s) => [s.id, `${s.site_name} (${s.site_code})`]), !options?.sites)}</Field>
          <Field label="Visit">{pick('sampling_visit_id', 'Visit', first || 'All visits', (options?.visits ?? []).map((v) => [v.id, `${v.start_date}, ${v.plan}`]), !options?.visits)}</Field>
          <Field label="Collector">{pick('collected_by', 'Collector', first || 'Everybody', (options?.members ?? []).map((m) => [m.id, m.name]), !options?.members)}</Field>
          <Field label="Depth in metres"><span className="grid grid-cols-2 gap-2">{input('depth_min', { type: 'number', min: 0, step: 'any', placeholder: 'from', 'aria-label': 'Depth from, in metres' })}{input('depth_max', { type: 'number', min: 0, step: 'any', placeholder: 'to', 'aria-label': 'Depth to, in metres' })}</span></Field>
          <Field label="Collected from">{input('from', { type: 'date', max: params.to || undefined })}</Field>
          <Field label="Collected until">{input('to', { type: 'date', min: params.from || undefined })}</Field>
        </div>
      )}
      {params.collected === 'today' && <p className="mt-3 flex flex-wrap items-center gap-2 text-[13px] text-ink">Only samples collected today. <button type="button" className={BTN_GHOST} onClick={() => setParams({ collected: '' })}>Show all days</button></p>}
    </section>
  )
}
