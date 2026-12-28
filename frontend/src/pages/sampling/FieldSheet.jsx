import { Link, useParams } from 'react-router-dom'
import { Printer } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { METHODS, PLANS_HOME, versionName } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { PlanMapView } from '../../components/sampling/PlanMap.jsx'
import { PlanNotFound } from '../../components/sampling/frame.jsx'

const CELL = 'border border-ink/40 px-2 py-1.5 text-left align-top text-[12px] text-ink'

/** The plan on paper, for places without a connection. */
function Sheet({ sheet }) {
  const { org, p } = useWorkspace()
  const { plan, map, reasons, visits } = sheet
  const points = map.points.filter((x) => ['suggested', 'accepted'].includes(x.status))
  return (
    <div className={`${PANEL} space-y-5 p-4 sm:p-6 print:border-0 print:p-0`}>
      <header>
        <h1 className="font-display text-[22px] font-semibold text-ink">{versionName(plan)}</h1>
        <p className="text-[13px] text-ink">{plan.project.name} ({plan.project.project_code}), {org.name}. {labelOf(METHODS, plan.method)}, {points.length} points. {plan.status === 'approved' ? 'Approved.' : 'Not approved.'}</p>
      </header>
      <div className="-mx-4 break-inside-avoid print:[&_button]:hidden"><PlanMapView data={map} label={`Map of ${plan.name}`} className="h-96" /></div>
      {visits.length > 0 && (
        <section>
          <h2 className="mb-2 font-display text-[16px] font-semibold text-ink">Visits</h2>
          <table className="w-full border-collapse">
            <thead><tr>{['Days', 'Points', 'Team', 'Equipment', 'Notes'].map((h) => <th key={h} scope="col" className={`${CELL} font-semibold`}>{h}</th>)}</tr></thead>
            <tbody>
              {visits.filter((v) => ['planned', 'in_progress'].includes(v.status)).map((v) => (
                <tr key={v.id} className="break-inside-avoid">
                  <td className={CELL}>{fmtDay(v.start_date, p)}{v.end_date !== v.start_date && ` – ${fmtDay(v.end_date, p)}`}</td><td className={CELL}>{v.point_ids === null ? 'All' : points.filter((x) => v.point_ids.includes(x.id)).map((x) => x.label).join(', ')}</td>
                  <td className={CELL}>{v.team.map((m) => (m.is_leader ? `${m.name} (leader)` : m.name)).join(', ')}</td><td className={CELL}>{v.equipment.join(', ')}</td><td className={`${CELL} whitespace-pre-line`}>{v.notes}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}
      <section>
        <h2 className="mb-2 font-display text-[16px] font-semibold text-ink">Points</h2>
        <table className="w-full table-fixed border-collapse">
          <thead><tr>{[['Label', 'w-[11%]'], ['Latitude, longitude (WGS84)', 'w-[25%]'], ['Why here', 'w-[24%]'], ['Date and time', 'w-[14%]'], ['Notes', '']].map(([h, width]) => <th key={h} scope="col" className={`${CELL} ${width} font-semibold`}>{h}</th>)}</tr></thead>
          <tbody>
            {points.map((x) => (
              <tr key={x.id} className="h-14 break-inside-avoid"><td className={`${CELL} font-semibold`}>{x.label}{x.is_background && <span className="block font-normal">Background</span>}</td><td className={`${CELL} tabular-nums`}>{x.latitude.toFixed(6)}, {x.longitude.toFixed(6)}{x.stratum && <span className="block">{x.stratum}</span>}</td><td className={`${CELL} wrap-anywhere`}>{reasons[x.id]}</td><td className={CELL} /><td className={CELL} /></tr>
            ))}
          </tbody>
        </table>
      </section>
    </div>
  )
}

export default function FieldSheet() {
  const { id } = useParams()
  const request = useApi(`/sampling-plans/${id}/export`, { format: 'sheet' }, null, { live: false }) // every answer is an export in the history
  if ([403, 404].includes(request.error?.status)) return <PlanNotFound />
  return (
    <div className="space-y-5 p-4 sm:p-6 print:p-0">
      <div className="print:hidden">
        <PageHeader icon={Printer} title="Field sheet" desc="Print it, or save it as a PDF, before you go to the field.">
          <Link to={`${PLANS_HOME}/${id}`} className={BTN_GHOST}>Back to the plan</Link>
          <button type="button" className={BTN} disabled={!request.data} onClick={() => window.print()}><Printer className="h-4 w-4" aria-hidden="true" /> Print</button>
        </PageHeader>
      </div>
      <Loadable request={request}>{(sheet) => <Sheet sheet={sheet} />}</Loadable>
    </div>
  )
}
