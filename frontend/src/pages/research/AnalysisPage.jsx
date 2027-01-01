import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { LineChart, RefreshCw } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { PageHeader, DataTable, INPUT, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { Steps } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { BarChart, CorrelationMatrix, TrendChart } from '../../components/research/charts.jsx'
import Files from '../../components/research/Files.jsx'
import { ANALYSIS_TYPES, fmtConcentration, fmtDay, fmtNumber, fmtTime, GROUPS, labelOf, MEDIA, preferredUnit } from '../../lib/research.js'

export function Table({ heads, rows }) {
  return (
    <div className="overflow-x-auto">
      <DataTable>
        <thead className="border-b border-ink/8"><tr>{heads.map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
        <tbody className="divide-y divide-ink/6">{rows.map((cells, i) => <tr key={i}>{cells.map((c, j) => <td key={j} className={`${TD} ${j ? 'tabular-nums' : 'font-semibold'}`}>{c}</td>)}</tr>)}</tbody>
      </DataTable>
    </div>
  )
}

/** Statistics of every metal in every group; the bars compare the groups for one metal. */
export function GroupStatistics({ groups, unit, p, label }) {
  const metals = [...new Set(groups.flatMap((g) => g.metals.map((m) => m.metal)))].sort()
  const [metal, setMetal] = useState(metals[0])
  const shown = metals.includes(metal) ? metal : metals[0]
  const [factor, preferred] = preferredUnit(unit, p)
  const c = (value) => fmtConcentration(value, unit, p, false)
  const bars = groups.flatMap((g) => g.metals.filter((m) => m.metal === shown).map((m) => ({ name: g.name, value: m.mean, title: `${g.name}: ${c(m.mean)} ${preferred}, ${m.n} results` })))
  return (
    <>
      {groups.length > 1 && (
        <div className="space-y-4 border-b border-ink/8 p-4 sm:p-5">
          <label className="flex items-center gap-2 text-[13px] font-semibold text-ink">Mean of <select value={shown} onChange={(e) => setMetal(e.target.value)} className={`${INPUT} w-28!`}>{metals.map((m) => <option key={m}>{m}</option>)}</select></label>
          <BarChart rows={bars} unit={preferred} factor={factor} p={p} label={`${label}: mean of ${shown}`} />
        </div>
      )}
      <Table
        heads={['Group', 'Metal', 'Results', `Mean (${preferred})`, 'Median', 'Standard deviation', 'Minimum', 'Maximum', 'Variation (%)', 'Below limit']}
        rows={groups.flatMap((g) => g.metals.map((m) => [g.name, m.metal, m.n, c(m.mean), c(m.median), c(m.sd), c(m.min), c(m.max), m.cv === null ? '–' : fmtNumber(m.cv, p, 3), m.below_limit]))}
      />
    </>
  )
}

function Output({ type, output, p, parameters }) {
  const { unit } = output
  const [factor, preferred] = preferredUnit(unit, p)
  const c = (value) => fmtConcentration(value, unit, p, false)
  if (type === 'descriptive_statistics') return <GroupStatistics groups={output.groups} unit={unit} p={p} label="Statistics" />
  if (type === 'correlation') return <div className="p-4 sm:p-5"><CorrelationMatrix metals={output.metals} pairs={output.pairs} p={p} /></div>
  if (type === 'spatial') {
    return (
      <>
        <div className="space-y-4 border-b border-ink/8 p-4 sm:p-5">
          <p className="text-[14px] text-ink">{output.hotspots.length ? <><strong>Hotspots: {output.hotspots.join(', ')}.</strong> Their mean is more than one standard deviation above the mean of all sites.</> : 'No site stands out: no mean is more than one standard deviation above the mean of all sites.'}</p>
          <BarChart rows={output.sites.map((s) => ({ name: s.site, value: s.mean, title: `${s.site}: ${c(s.mean)} ${preferred}, ${s.n} results` }))} unit={preferred} factor={factor} p={p} label={`Mean of ${parameters.metal} at every site`} reference={output.reference} />
        </div>
        <Table heads={['Site', 'Results', `Mean (${preferred})`, `Maximum (${preferred})`, 'Times the reference', 'Last sample']} rows={output.sites.map((s) => [s.site, s.n, c(s.mean), c(s.max), s.ratio === null ? '–' : fmtNumber(s.ratio, p, 3), fmtDay(s.last_date, p)])} />
      </>
    )
  }
  if (type === 'pollution_index') {
    const { without_reference: without = [], counted_in_total: forms = [] } = output
    return (
      <>
        {(without.length > 0 || forms.length > 0) && (
          <div className="space-y-1 border-b border-ink/8 p-4 text-[13px] text-ink sm:px-5">
            {without.length > 0 && <p>Not in the calculation: {without.join(', ')}. The chosen reference has no value for {without.length === 1 ? 'it' : 'them'}.</p>}
            {forms.length > 0 && <p>Left out where the sample also has a result for the total: {forms.join(', ')}. A form is part of its total and would count twice.</p>}
          </div>
        )}
        <Table heads={['Sample', 'Site', 'Index', 'Metal', 'Value', 'Class']} rows={output.results.map((r) => [r.sample, r.site, r.code, r.metal ?? 'All', fmtNumber(r.value, p, 4), r.class])} />
      </>
    )
  }
  const rising = output.slope_per_year >= 0
  return (
    <>
      <div className="space-y-4 border-b border-ink/8 p-4 sm:p-5">
        <TrendChart output={output} unit={preferred} factor={factor} p={p} label={parameters.metal} />
        <p className="max-w-[80ch] text-[14px] text-ink">
          {`${rising ? 'Rises' : 'Falls'} by about ${c(Math.abs(output.slope_per_year))} ${preferred} a year. `}
          {output.r_squared !== null && `The line explains ${fmtNumber(Math.max(0, output.r_squared * 100), p, 2)} % of the differences between the days (${output.n} days).`}
        </p>
        {output.forecast && <p className="max-w-[80ch] text-[13px] text-ink/75">This is the straight line continued, not a model of the environment. New sources, floods or seasons are not in it.</p>}
      </div>
      {output.forecast && <Table heads={['Date', `Predicted (${preferred})`, 'From', 'To']} rows={output.forecast.map((f) => [fmtDay(f.date, p), c(f.value), c(f.low), c(f.high)])} />}
      <details className="px-4 py-3 text-[13px] text-ink sm:px-5"><summary className="cursor-pointer font-semibold">Values of the days</summary><Table heads={['Date', `Mean (${preferred})`, 'Results']} rows={output.points.map((q) => [fmtDay(q.date, p), c(q.value), q.n])} /></details>
    </>
  )
}

export default function AnalysisPage() {
  const { id } = useParams()
  const { p } = useWorkspace()
  const request = useApi(`/analyses/${id}`)
  const [version, setVersion] = useState('')
  const [result, setResult] = useState({ ok: true, message: '' })
  const rerun = {
    key: 'run', label: 'Calculate again', icon: RefreshCw, can: 'run', title: () => 'Calculate again', text: ['Uses the approved results of now.', 'The result becomes a new version; this one stays.'], send: (r) => api.post(`/analyses/${r.id}/run`),
  }
  return (
    <Loadable request={request}>
      {(a) => {
        const shown = a.versions.find((v) => String(v.version) === version) ?? a.versions.at(-1)
        const { medium, metal, group_by: group } = a.analysis_parameters
        return (
          <div className="space-y-5 p-4 sm:p-6">
            <PageHeader icon={LineChart} title={a.name} desc={a.description}>
              <Steps steps={[rerun]} row={a} onDone={({ message }) => { setVersion(''); setResult({ ok: true, message }); request.reload() }} />
            </PageHeader>
            <Notice ok={result.ok}>{result.message}</Notice>
            <Section
              title={labelOf(ANALYSIS_TYPES, a.analysis_type)}
              action={a.versions.length > 1 && (
                <select aria-label="Version" value={shown.version} onChange={(e) => setVersion(e.target.value)} className={`${INPUT} w-auto!`}>
                  {a.versions.toReversed().map((v) => <option key={v.version} value={v.version}>Version {v.version}, {fmtTime(v.created_at, p)}</option>)}
                </select>
              )}
            >
              {shown && <Output key={shown.version} type={a.analysis_type} output={shown.output} p={p} parameters={a.analysis_parameters} />}
            </Section>
            <Section title="How it was calculated">
              <div className="px-4 pb-4 sm:px-5">
                <Details
                  rows={[
                    ['Project', a.project?.name], ['Code', a.analysis_code], ['Medium', labelOf(MEDIA, medium)], metal && ['Metal', metal], group && group !== 'none' && ['Grouped by', labelOf(GROUPS, group)], shown?.output.reference && ['Reference', shown.output.reference.name ?? shown.output.reference],
                    ['Approved results used', shown?.inputs], ['Calculated', shown && `${fmtTime(shown.created_at, p)}${shown.by ? `, ${shown.by}` : ''}`], ['Below the detection limit', 'Counted as half of the limit', true],
                  ]}
                />
                <Files type="analysis" id={a.id} />
              </div>
            </Section>
          </div>
        )
      }}
    </Loadable>
  )
}
