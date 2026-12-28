import { Link, useSearchParams } from 'react-router-dom'
import { GitCompare } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { labelOf } from '../../lib/research.js'
import { METHODS, PLANS_HOME, versionName } from '../../lib/sampling.js'
import { DataTable, Empty, Field, INPUT, PageHeader, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Section } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LINK, Status } from '../../components/research/RecordPage.jsx'
import { densityRows } from '../../components/sampling/Density.jsx'
import PlanMap from '../../components/sampling/PlanMap.jsx'

/** The plans of the list, and the chosen one when it is archived or not on the first page. */
function Choice({ label, value, plans, chosen, onChange }) {
  const rows = chosen && !plans.some((x) => x.id === chosen.id) ? [chosen, ...plans] : plans
  return (
    <Field label={label}>
      <select value={value} onChange={(e) => onChange(e.target.value)} className={INPUT}>
        <option value="">Choose a plan</option>
        {rows.map((x) => <option key={x.id} value={x.id}>{versionName(x)} ({x.project.name})</option>)}
      </select>
    </Field>
  )
}

const usePlan = (id) => [useApi(id ? `/sampling-plans/${id}` : null), useApi(id ? `/sampling-plans/${id}/map` : null, {}, null, { live: false })]

function Numbers({ plans, maps }) {
  const { p } = useWorkspace()
  const sides = maps.map((map) => new Map(densityRows(map.density, p)))
  const labels = [...new Set(sides.flatMap((side) => [...side.keys()]))]
  const rows = [['Status', plans.map((x) => <Status key={x.id} value={x.status} />)], ['Method', plans.map((x) => labelOf(METHODS, x.method))], ...labels.map((label) => [label, sides.map((side) => side.get(label) ?? '–')])]
  return (
    <Section title="Numbers">
      <DataTable>
        <thead className="border-b border-ink/8"><tr><th scope="col" className={TH}>What</th>{plans.map((x, i) => <th key={i} scope="col" className={TH}>{versionName(x)}</th>)}</tr></thead>
        <tbody className="divide-y divide-ink/6">{rows.map(([label, values]) => <tr key={label}><th scope="row" className={`${TD} text-left font-semibold`}>{label}</th>{values.map((value, i) => <td key={i} className={TD}>{value}</td>)}</tr>)}</tbody>
      </DataTable>
    </Section>
  )
}

export default function ComparePlans() {
  const [query, setQuery] = useSearchParams()
  const ids = ['a', 'b'].map((key) => query.get(key) ?? '')
  const list = useApi('/sampling-plans', { per_page: 100 })
  const [a, b] = [usePlan(ids[0]), usePlan(ids[1])]
  const sides = [a, b]
  const choose = (key) => (id) => setQuery((old) => { const next = new URLSearchParams(old); if (id) next.set(key, id); else next.delete(key); return next }, { replace: true })
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={GitCompare} title="Compare plans" desc="Two plans, or two versions of one plan, side by side." />
      <section className={`${PANEL} grid gap-4 p-4 sm:grid-cols-2`} aria-label="Plans">
        {['First plan', 'Second plan'].map((label, i) => <Choice key={label} label={label} value={ids[i]} plans={list.data ?? []} chosen={sides[i][0].data} onChange={choose(['a', 'b'][i])} />)}
      </section>
      {ids.every((id) => !id) && <section className={PANEL}><Empty icon={GitCompare} title="Choose two plans" /></section>}
      <div className="grid gap-5 xl:grid-cols-2">
        {sides.map(([plan, map], i) => ids[i] && (
          <Section key={i} title={plan.data ? <Link to={`${PLANS_HOME}/${plan.data.id}`} className={LINK}>{versionName(plan.data)}</Link> : 'Plan'}>
            {plan.error ? <Loadable request={plan} /> : <PlanMap request={map} label={`Map of the ${i ? 'second' : 'first'} plan`} className="h-80 sm:h-96" />}
          </Section>
        ))}
      </div>
      {sides.every(([plan, map]) => plan.data && map.data) && <Numbers plans={sides.map(([plan]) => plan.data)} maps={sides.map(([, map]) => map.data)} />}
    </div>
  )
}
