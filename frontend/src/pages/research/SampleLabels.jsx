import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Barcode, Printer } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { bars } from '../../lib/code128.js'
import { fmtDay, labelOf, SAMPLE_TYPES } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'

export function Code128({ text }) {
  const code = bars(text)
  if (!code) return <p className="py-2 text-[11px] text-ink">No barcode: the code has letters that Code 128 cannot print.</p>
  // 10 modules of white on both sides, or scanners do not find the start.
  return (
    <svg viewBox={`-10 0 ${code.width + 20} 40`} preserveAspectRatio="none" className="h-12 w-full" role="img" aria-label={`Barcode ${text}`} shapeRendering="crispEdges">
      {code.bars.map(([x, width]) => <rect key={x} x={x} width={width} height="40" fill="#000" />)}
    </svg>
  )
}

/** Labels of the samples that the list showed (same filters in the address). */
export default function SampleLabels() {
  const { org, p } = useWorkspace()
  const [query] = useSearchParams()
  const [page, setPage] = useState(1)
  const [skipped, setSkipped] = useState([])
  const request = useApi('/samples', { ...Object.fromEntries(query), tab: null, page, per_page: 60 })
  const toggle = (id) => setSkipped((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]))
  return (
    <div className="space-y-5 p-4 sm:p-6 print:p-0">
      <div className="print:hidden">
        <PageHeader icon={Barcode} title="Sample labels" desc="One label for every sample of the list. Untick the ones you do not need.">
          <Link to="/dashboard/samples" className={BTN_GHOST}>Back to samples</Link>
          <button type="button" className={BTN} disabled={!request.data?.length} onClick={() => window.print()}><Printer className="h-4 w-4" aria-hidden="true" /> Print</button>
        </PageHeader>
      </div>
      <Loadable request={request} empty={<Empty icon={Barcode} title="No samples found">Change the filters on the page Samples.</Empty>}>
        {(rows) => (
          <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 print:grid-cols-2 print:gap-2">
            {rows.map((s) => (
              <li key={s.id} className={`${PANEL} break-inside-avoid p-3 text-ink ${skipped.includes(s.id) ? 'opacity-45 print:hidden' : ''}`}>
                <label className="flex items-center justify-between gap-2 text-[12px]">
                  <span className="truncate">{org.name}</span>
                  <input type="checkbox" className="h-4 w-4 accent-leaf-600 print:hidden" aria-label={`Print ${s.sample_code}`} checked={!skipped.includes(s.id)} onChange={() => toggle(s.id)} />
                </label>
                <Code128 text={s.sample_code} />
                <p className="text-center font-display text-[17px] font-semibold tracking-wide">{s.sample_code}</p>
                <p className="mt-1 text-[12px] wrap-anywhere">{s.sampling_site?.site_name} · {labelOf(SAMPLE_TYPES, s.sample_type)} · {fmtDay(s.collection_date, p)}{s.preservation_method ? ` · ${s.preservation_method}` : ''}</p>
              </li>
            ))}
          </ul>
        )}
      </Loadable>
      <div className="print:hidden"><Pagination meta={request.meta} onPage={setPage} /></div>
    </div>
  )
}
