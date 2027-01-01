import { Link } from 'react-router-dom'
import { apiError } from '../../lib/api.js'
import { REPORT_STATES, reportPath } from '../../lib/laboratory.js'
import { fmtDay } from '../../lib/research.js'
import { Table } from '../dashboard/ui.jsx'
import { downloadFromApi } from '../access/ui.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { Pick } from '../samples/parts.jsx'
import { LabLink, NotSet, ReportState } from './parts.jsx'

export function ReportTable({ rows, withLaboratory = true }) {
  const { p } = useWorkspace()
  return (
    <Table
      heads={['Report', 'State', ...(withLaboratory ? ['Laboratory'] : []), 'For', 'Received', 'Analysed', 'Issued']}
      rows={rows.map((r) => [r.id, [
        <span key="n"><Link to={reportPath(r.id)} className={`${LINK} wrap-anywhere`}>{r.number}</Link>{r.replaced_by && <span className="block text-[12px] font-semibold text-red-700">Replaced by {r.replaced_by.number}</span>}{r.replaces && <span className="block text-[12px] text-ink/70">Corrects {r.replaces.number}</span>}</span>, <ReportState key="s" value={r.state} />,
        ...(withLaboratory ? [<LabLink key="l" laboratory={r.laboratory} tab="reports" />] : []), r.project?.name ?? r.customer ?? <NotSet key="c" />, r.received_on ? fmtDay(r.received_on, p) : <NotSet key="r" />, r.analysed_from || r.analysed_until ? [r.analysed_from, r.analysed_until].filter(Boolean).filter((d, i, all) => all.indexOf(d) === i).map((d) => fmtDay(d, p)).join(' to ') : <NotSet key="a" />, r.issued_on ? fmtDay(r.issued_on, p) : <NotSet key="i" />,
      ]])}
    />
  )
}
ReportTable.States = ({ value, onChange }) => <Pick label="State" all="All states" value={value} list={[['to_review', 'To review'], ...REPORT_STATES]} onChange={onChange} />

export async function exportList(filters, say) {
  const { page: _page, tab: _tab, ...rest } = filters
  try { await downloadFromApi('/laboratory-reports/export', rest, 'laboratory-reports.csv') } catch (err) { say(apiError(err).message, false) }
}
