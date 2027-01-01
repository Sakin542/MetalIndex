import { useCallback, useState } from 'react'
import { Link } from 'react-router-dom'
import { Atom, Columns2, Download, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { apiError } from '../../lib/api.js'
import { countsText, MAX_COMPARED, METALS, metalName, metalPath, USES } from '../../lib/metals.js'
import { BTN, BTN_GHOST, DataTable, Empty, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Pagination } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { Bangla, MetalMarks, MetalTile, Values } from '../../components/metals/parts.jsx'
import { Favourite, MetalTabs } from './frame.jsx'

const FILTERS = [
  ['list', 'Standard or custom', 'Standard and custom', [['standard', 'Standard'], ['custom', 'Custom']]],
  ['type', 'Type', 'All types', [['metal', 'Metal'], ['metalloid', 'Metalloid']]],
  ['state', 'State', 'All states', [['active', 'Active'], ['draft', 'Draft'], ['archived', 'Archived']]],
  ['verified', 'Verified', 'Verified or not', [['1', 'Verified or standard'], ['0', 'Not verified']]],
  ['in_use', 'Use', 'Used or not', [['1', 'In use'], ['0', 'Not in use']]],
  ['missing', 'Missing data', 'Complete or not', [['any', 'Something is not set'], ['cas_number', 'No CAS number'], ['atomic_weight', 'No atomic weight'], ['role', 'No role'], ['natural_sources', 'No natural sources'], ['industrial_sources', 'No industrial sources'], ['health_effects', 'No health effects'], ['iarc_group', 'No IARC group']]],
]

export default function MetalsPage() {
  const { p } = useWorkspace()
  const [params, setParams] = useListParams({ search: '', list: '', type: '', state: '', verified: '', in_use: '', missing: '', favourite: '' })
  const request = useApi('/organization-metals', { ...params, per_page: 50 })
  const live = useMetalsLive(request.refresh)
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const [chosen, setChosen] = useState([])
  const [failure, setFailure] = useState('')
  const can = request.meta?.can ?? {}
  const fail = (err) => { setFailure(apiError(err).message); request.refresh() }
  const exportCsv = () => {
    const { page: _page, ...filters } = params
    setFailure('')
    downloadFromApi('/organization-metals/export', filters, 'metals.csv').catch(fail)
  }
  const filtered = Object.entries(params).some(([key, value]) => key !== 'page' && value)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Atom} title="Metals" desc="The standard metals with the source of every value, and those your organization added. Projects, samples and limits all choose from this list.">
        {request.data?.length > 0 && <button type="button" className={BTN_GHOST} onClick={exportCsv}><Download className="h-4 w-4" aria-hidden="true" /> Export CSV</button>}
        {chosen.length > 1 && <Link to={`${METALS}/compare?ids=${chosen.join(',')}`} className={BTN_GHOST}><Columns2 className="h-4 w-4" aria-hidden="true" /> Compare {chosen.length}</Link>}
        {(can.create || can.propose) && <Link to={`${METALS}/new`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> {can.create ? 'Add metal' : 'Propose metal'}</Link>}
      </PageHeader>
      <MetalTabs />
      <LiveState live={live} />
      <Notice>{failure}</Notice>
      <section className={PANEL} aria-label="Metals">
        <div className="filter-row border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Name, symbol or CAS" />
          {FILTERS.map(([key, label, all, options]) => <select key={key} aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={INPUT}><option value="">{all}</option><Options list={options} /></select>)}
          <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={params.favourite === '1'} onChange={(e) => setParams({ favourite: e.target.checked ? '1' : '' })} /> Favourites</label>
        </div>
        <Loadable request={request} empty={<Empty icon={Atom} title={filtered ? 'No metal matches these filters' : 'No metals yet'}>{filtered && 'Change the search or the filters.'}</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable free className="min-w-270">
                <thead className="border-b border-ink/8"><tr>{['Metal', 'Status', 'CAS number', 'Atomic weight', 'Role', 'Used in', 'Compare'].map((h) => <th key={h} scope="col" className={`${TH} ${{ Metal: 'w-64', Status: 'w-54', Compare: 'w-24' }[h] ?? ''}`}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((m) => (
                    <tr key={m.id} className={m.state === 'archived' ? 'bg-ink/3' : ''}>
                      <td className={TD}>
                        <span className="flex items-center gap-3">
                          <MetalTile metal={m} />
                          <span className="min-w-0"><Link to={metalPath(m.id)} className={`${LINK} wrap-anywhere`}>{m.name}</Link><Bangla className="block text-[13px] text-ink/75">{m.name_bn}</Bangla></span>
                          <Favourite metal={m} manages={can.manage_settings} onDone={() => { setFailure(''); request.refresh() }} onFail={fail} />
                        </span>
                      </td>
                      <td className={TD}><MetalMarks metal={m} />{m.missing.length > 0 && <Link to={metalPath(m.id)} className="mt-1 block text-[12px] text-ink/70 hover:underline">{m.missing.length} {m.missing.length === 1 ? 'value' : 'values'} not set</Link>}</td>
                      <td className={TD}><Values metal={m} field="cas_number" p={p} short /></td>
                      <td className={TD}><Values metal={m} field="atomic_weight" unit="g/mol" p={p} short /></td>
                      <td className={TD}><Values metal={m} field="role" p={p} short /></td>
                      <td className={TD}>{countsText(m.counts, USES) || <span className="text-ink/65">Not used yet</span>}</td>
                      <td className={TD}><input type="checkbox" className="h-4.5 w-4.5 accent-leaf-600" aria-label={`Compare ${metalName(m)}`} checked={chosen.includes(m.id)} disabled={!chosen.includes(m.id) && chosen.length >= MAX_COMPARED} onChange={(e) => setChosen(e.target.checked ? [...chosen, m.id] : chosen.filter((id) => id !== m.id))} /></td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      <p className="text-[12.5px] text-ink/70">An essential metal is needed in small amounts and can still be harmful at high levels. At most {MAX_COMPARED} metals can be compared.</p>
    </div>
  )
}
