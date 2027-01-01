import { Columns2, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { countryOf, countsText, MAX_COMPARED, metalName, unitText, USES } from '../../lib/metals.js'
import { fmtNumber, labelOf, SAMPLE_TYPES, showUnit } from '../../lib/research.js'
import { Empty, ICON_BTN, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { MetalSelect } from '../../components/metals/select.jsx'
import { Bangla, ESSENTIAL_NOTE, MetalLink, MetalMarks, MetalTile, Values } from '../../components/metals/parts.jsx'
import { MetalTabs } from './frame.jsx'

const TYPES = ['groundwater', 'surface_water', 'soil', 'sediment']
const medium = (type) => labelOf(SAMPLE_TYPES, type)

function LimitLines({ metal, p }) {
  if (!metal.limits.length) return <span className="text-ink/65">No limit stored</span>
  return (
    <ul className="space-y-2">
      {[...metal.limits].sort((a, b) => countryOf(a.standard.country).localeCompare(countryOf(b.standard.country))).map((l) => (
        <li key={l.id}>
          <strong className="tabular-nums">{l.limit_value !== null ? fmtNumber(l.limit_value, p) : `${fmtNumber(l.minimum_value, p)} to ${fmtNumber(l.maximum_value, p)}`} {showUnit(l.unit)}</strong>, {(l.sample_type ? medium(l.sample_type) : l.environmental_medium_label).toLowerCase()}
          <span className="block text-[12px] text-ink/70">{countryOf(l.standard.country)}: {l.standard.name}</span>
        </li>
      ))}
    </ul>
  )
}

export default function CompareMetals() {
  const { p } = useWorkspace()
  const [params, setParams] = useListParams({ ids: '' })
  const ids = [...new Set(params.ids.split(',').map(Number).filter(Boolean))].slice(0, MAX_COMPARED)
  const request = useApi(ids.length ? `/organization-metals/compare?${ids.map((id) => `ids[]=${id}`).join('&')}` : null, {}, ids.join())
  const live = useMetalsLive(request.refresh)
  const choose = (next) => setParams({ ids: next.join(',') })
  const value = (field, unit) => (m) => <Values metal={m} field={field} unit={unit} p={p} />
  const rows = [
    ['Type', (m) => m.type_label], ['CAS number', value('cas_number')], ['Atomic weight or molar mass', value('atomic_weight', 'g/mol')], ['Role', value('role')], ['IARC group', value('iarc_group')], ['Health effects', value('health_effects')],
    ['Natural sources', value('natural_sources')], ['Industrial sources', value('industrial_sources')],
    ['Shown units', (m) => <ul className="space-y-0.5">{TYPES.map((type) => <li key={type}>{medium(type)}: {unitText(m.display_units[type])}</li>)}</ul>],
    ['Limits', (m) => <LimitLines metal={m} p={p} />], ['Used in', (m) => countsText(m.counts, USES) || <span className="text-ink/65">Not used yet</span>],
  ]
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Columns2} title="Compare metals" desc={`Up to ${MAX_COMPARED} metals or forms side by side, each value with its source.`} />
      <MetalTabs />
      <LiveState live={live} />
      {ids.length < MAX_COMPARED && <section className={`${PANEL} p-4`} aria-label="Choose metals"><MetalSelect key={ids.join()} label="Add a metal" empty="Choose a metal" className="max-w-sm" value="" only={(m) => !ids.includes(m.id)} onChange={(id) => id && choose([...ids, Number(id)])} /></section>}
      <section className={PANEL} aria-label="Comparison">
        {!ids.length ? <Empty icon={Columns2} title="Nothing to compare yet">Choose the first metal above.</Empty> : (
          <Loadable request={request}>
            {(metals) => (
              <div className="overflow-x-auto" role="region" aria-label="Comparison table" tabIndex={0}>
                <table className="w-full border-collapse text-[13px] text-ink">
                  <thead>
                    <tr className="border-b border-ink/12 align-top">
                      <td className="w-36 p-3" />
                      {metals.map((m) => (
                        <th key={m.id} scope="col" className="min-w-60 p-3 text-left font-normal">
                          <span className="flex items-start gap-3"><MetalTile metal={m} /><span className="min-w-0 flex-1"><MetalLink metal={m} /><Bangla className="block text-ink/75">{m.name_bn}</Bangla></span><button type="button" className={ICON_BTN} aria-label={`Remove ${metalName(m)}`} onClick={() => choose(ids.filter((id) => id !== m.id))}><X className="h-4 w-4" aria-hidden="true" /></button></span>
                          <span className="mt-2 block"><MetalMarks metal={m} /></span>
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-ink/8">{rows.map(([label, cell]) => <tr key={label} className="align-top"><th scope="row" className="p-3 text-left text-[12.5px] font-semibold text-ink/75">{label}</th>{metals.map((m) => <td key={m.id} className="p-3 wrap-anywhere">{cell(m)}</td>)}</tr>)}</tbody>
                </table>
              </div>
            )}
          </Loadable>
        )}
      </section>
      <p className="text-[12.5px] text-ink/70">{ESSENTIAL_NOTE} Effects are general information, not medical advice.</p>
    </div>
  )
}
