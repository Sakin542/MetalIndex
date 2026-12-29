import { Link } from 'react-router-dom'
import { Printer } from 'lucide-react'
import { fmtTime, labelOf, SAMPLE_STATUS } from '../../lib/research.js'
import { READINGS, SAMPLES_HOME } from '../../lib/samples.js'
import { BTN, BTN_GHOST, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { collectionRows, CONTAINER_HEADS, containerCells, depthText, readingCells, summaryRows, typeRows } from '../../components/samples/facts.jsx'
import { WithSample } from '../../components/samples/frame.jsx'
import { useSampleOptions } from '../../components/samples/parts.jsx'

const CELL = 'border border-ink/40 px-2 py-1.5 text-left align-top text-[12px] text-ink wrap-anywhere'

const Part = ({ title, children }) => <section className="break-inside-avoid"><h2 className="mb-2 font-display text-[16px] font-semibold text-ink">{title}</h2>{children}</section>
const Table = ({ heads, rows }) => (
  <table className="w-full table-fixed border-collapse">
    {heads && <thead><tr>{heads.map((h) => <th key={h} scope="col" className={`${CELL} font-semibold`}>{h}</th>)}</tr></thead>}
    <tbody>{rows.map((cells, i) => <tr key={i}>{cells.map((cell, n) => (!heads && n % 2 === 0 ? <th key={n} scope="row" className={`${CELL} w-[17%] font-semibold`}>{cell}</th> : <td key={n} className={`${CELL} whitespace-pre-line`}>{cell || '–'}</td>))}</tr>)}</tbody>
  </table>
)
/** Name and value, two pairs in each row. */
const pairs = (rows) => rows.reduce((all, [name, value], i) => (i % 2 ? [...all.slice(0, -1), [...all.at(-1), name, value]] : [...all, [name, value]]), []).map((row) => (row.length === 2 ? [...row, '', ' '] : row))

function Record({ sample: s }) {
  const { org, p } = useWorkspace()
  const type = useSampleOptions(null).data?.types.find((t) => t.value === s.sample_type)
  return (
    <div className="space-y-5 p-4 sm:p-6 print:p-0">
      <div className="print:hidden">
        <PageHeader icon={Printer} title="Field record" desc="Print it, or save it as a PDF.">
          <Link to={`${SAMPLES_HOME}/${s.id}`} className={BTN_GHOST}>Back to the sample</Link>
          <button type="button" className={BTN} disabled={!type} onClick={() => window.print()}><Printer className="h-4 w-4" aria-hidden="true" /> Print</button>
        </PageHeader>
      </div>
      <article className={`${PANEL} space-y-5 p-4 sm:p-6 print:border-0 print:p-0`}>
        <header>
          <h1 className="font-display text-[22px] font-semibold text-ink">{s.sample_code}</h1>
          <p className="text-[13px] text-ink">{org.name}. {labelOf(SAMPLE_STATUS, s.status)}. Printed {fmtTime(new Date().toISOString(), p)}.</p>
        </header>
        <Part title="Sample"><Table rows={pairs([...summaryRows(s), ['Depth', depthText(s, p)], ...(type ? typeRows(s, type.fields, p) : [])])} /></Part>
        <Part title="Collection"><Table rows={pairs(collectionRows(s, p))} /></Part>
        {s.containers.length > 0 && <Part title="Containers and preservation"><Table heads={CONTAINER_HEADS} rows={s.containers.map((c) => containerCells(c, s, p))} /></Part>}
        {s.readings.length > 0 && <Part title="Field readings"><Table heads={['Reading', 'Value', 'Instrument', 'Time']} rows={s.readings.map((r) => [labelOf(READINGS, r.parameter), ...readingCells(r, s, p)])} /></Part>}
        <Part title="Status"><Table heads={['Status', 'Time', 'Person', 'Reason']} rows={s.status_changes.map((c) => [labelOf(SAMPLE_STATUS, c.to), fmtTime(c.at, p), c.by, c.reason])} /></Part>
        {s.notes && <Part title="Notes"><p className="whitespace-pre-line text-[12.5px] text-ink">{s.notes}</p></Part>}
      </article>
    </div>
  )
}

export default function SampleRecord() {
  return <WithSample>{(context) => <Record {...context} />}</WithSample>
}
