import { useCallback, useState } from 'react'
import { Ruler } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { fmtNumber, labelOf, SAMPLE_TYPES, showUnit } from '../../lib/research.js'
import { DataTable, Empty, INPUT, Modal, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { MetalSelect } from '../../components/metals/select.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Table } from './AnalysisPage.jsx'

const MEDIUMS = [['water', 'Water'], ['soil', 'Soil'], ['sediment', 'Sediment']]

function limitOf(l, p) {
  const value = l.limit_value !== null ? fmtNumber(l.limit_value, p) : [l.minimum_value, l.maximum_value].map((v) => fmtNumber(v, p)).join(' to ')
  return `${value} ${showUnit(l.unit)}`
}

function Standard({ id, onClose }) {
  const { p } = useWorkspace()
  const request = useApi(`/standards/${id}`)
  return (
    <Modal title={request.data?.name ?? 'Standard'} wide onClose={onClose}>
      <Loadable request={request}>
        {(s) => (
          <>
            <Details rows={[['Published by', s.issuing_authority], ['Country', s.country ?? 'International'], ['Kind', s.standard_type_label], ['Year', s.publication_year], ['Document', s.reference_document, true], ['Description', s.description, true]]} />
            <h3 className="mt-5 font-display text-[15px] font-semibold text-ink">Values</h3>
            <Table heads={['Metal', 'Medium', 'Value', 'Applies to', 'Notes']} rows={(s.limits ?? []).map((l) => [`${l.metal.name} (${l.metal.symbol})`, l.environmental_medium_label, limitOf(l, p), [l.sample_type && labelOf(SAMPLE_TYPES, l.sample_type), l.exposure_basis].filter(Boolean).join(', ') || '–', l.notes ?? '–'])} />
          </>
        )}
      </Loadable>
    </Modal>
  )
}

export default function StandardsPage() {
  const [params, setParams] = useListParams({ search: '', medium: '', metal_id: '' })
  const request = useApi('/standards', params)
  const commit = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commit)
  const [open, setOpen] = useState(null)
  const select = (key, label, all, options) => (
    <select aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={`${INPUT} sm:w-44`}>
      <option value="">{all}</option>
      {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
    </select>
  )
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Ruler} title="Standards" desc="Published limits and natural amounts of heavy metals. Calculations and maps use them as reference." />
      <section className={PANEL} aria-label="Standards">
        <div className="filter-row border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Search standards" />
          {select('medium', 'Medium', 'All media', MEDIUMS)}
          <MetalSelect filter className="sm:w-44" value={params.metal_id} onChange={(id) => setParams({ metal_id: id })} />
        </div>
        <Loadable request={request} empty={<Empty icon={Ruler} title="No standards found">Change the search or the filters.</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable>
                <thead className="border-b border-ink/8"><tr>{['Name', 'Published by', 'Country', 'Kind', 'Year', 'Values'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((s) => (
                    <tr key={s.id}>
                      <td className={TD}><button type="button" className={LINK} onClick={() => setOpen(s.id)}>{s.name}</button></td>
                      <td className={TD}>{s.issuing_authority}</td><td className={TD}>{s.country ?? 'International'}</td><td className={TD}>{s.standard_type_label}</td><td className={TD}>{s.publication_year ?? '–'}</td><td className={`${TD} tabular-nums`}>{s.limits_count ?? '–'}</td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      {open && <Standard id={open} onClose={() => setOpen(null)} />}
    </div>
  )
}
