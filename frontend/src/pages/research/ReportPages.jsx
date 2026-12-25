import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { BadgeCheck, Download, FileText, Printer, RefreshCw, Send } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { fmtConcentration, fmtDay, fmtNumber, fmtTime, labelOf, MEDIA, preferredUnit, REPORT_STATUS, REPORT_TYPES, STATUS } from '../../lib/research.js'
import { BTN_GHOST, PageHeader } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import Files from '../../components/research/Files.jsx'
import RecordPage, { PROJECT, Status, Steps } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Table } from './AnalysisPage.jsx'

export const REPORT_REVIEW = {
  key: 'review', label: 'Review', icon: BadgeCheck, can: 'review', title: (r) => `Review ${r.title}`, submitLabel: 'Save review',
  fields: [
    { key: 'decision', label: 'Decision', type: 'select', required: true, initial: 'approved', options: [['approved', 'Approve'], ['returned', 'Return: changes are needed'], ['rejected', 'Reject']] },
    { key: 'comment', label: 'Comment', type: 'textarea', required: (v) => v.decision !== 'approved', hint: 'The author gets this text.' },
  ],
  send: (r, v) => api.post(`/reports/${r.id}/review`, v),
}
const STEPS = [
  { key: 'export', label: 'CSV', icon: Download, can: 'export', title: (r) => `Export ${r.title}`, now: (r) => downloadFromApi(`/reports/${r.id}/export`, {}, `${r.report_code}.csv`) },
  { key: 'refresh', label: 'Update numbers', icon: RefreshCw, can: 'refresh', title: () => 'Update numbers', text: ['The report takes the approved results, indices and citations of now.', 'The old numbers in it are replaced.'], send: (r) => api.post(`/reports/${r.id}/refresh`) },
  { key: 'submit', label: 'Submit for review', icon: Send, can: 'submit', title: (r) => `Submit ${r.title}`, text: ['Project managers are asked to review it.', 'It cannot be changed while it is in review.'], send: (r) => api.post(`/reports/${r.id}/submit`) },
  REPORT_REVIEW,
]
export const REPORT_COLUMNS = [['Title', (r) => r.title], ['Code', (r) => r.report_code], ['Kind', (r) => labelOf(REPORT_TYPES, r.report_type)], ['Project', (r) => r.project?.name], ['Author', (r) => r.creator?.name], ['Status', (r) => <Status value={r.status} />]]
export const reportPath = (r) => `/dashboard/reports/${r.id}`

export function ReportsPage() {
  return (
    <RecordPage
      config={{
        path: 'reports', icon: FileText, title: 'Reports', one: 'report', submitLabel: 'Create', desc: 'A report collects the approved results of a project with statistics, indices, quality checks and citations.', empty: 'Create the first report of a project.', project: true, name: (r) => r.title, href: reportPath, after: reportPath,
        columns: REPORT_COLUMNS, steps: STEPS.slice(0, 1).concat(STEPS.slice(3)), filters: [{ key: 'report_type', all: 'All kinds', options: REPORT_TYPES }, { key: 'status', all: 'All statuses', options: REPORT_STATUS }],
        fields: [PROJECT, { key: 'report_type', label: 'Kind', type: 'select', options: REPORT_TYPES, required: true, initial: 'research_report' }, { key: 'title', label: 'Title', required: true, wide: true }, { key: 'report_code', label: 'Code', hint: 'Leave empty for the next number, e.g. R-0001.' }, { key: 'description', label: 'Summary', type: 'textarea' }],
      }}
    />
  )
}

function Content({ report, content, p }) {
  const number = (value) => fmtNumber(value, p, 4)
  return (
    <>
      <Section title="Project">
        <div className="px-4 pb-4 sm:px-5">
          <Details
            rows={[
              ['Name', content.project.name], ['Code', content.project.code], ['Period', `${fmtDay(content.project.start_date, p)} to ${content.project.end_date ? fmtDay(content.project.end_date, p) : 'open'}`], ['Data', `${content.counts.sites} sites, ${content.counts.samples} samples, ${content.counts.results} approved results`],
              report.description && ['Summary', report.description, true], ['Description', content.project.description, true], content.project.objectives && ['Objectives', content.project.objectives, true],
            ]}
          />
        </div>
      </Section>
      {MEDIA.map(([medium, label]) => {
        const rows = content.metals.filter((m) => m.medium === medium)
        if (!rows.length) return null
        const [, unit] = preferredUnit(rows[0].unit, p)
        const c = (value) => fmtConcentration(value, rows[0].unit, p, false)
        return (
          <Section key={medium} title={`Metals in ${label.toLowerCase()}`}>
            <Table heads={['Metal', 'Results', `Mean (${unit})`, 'Median', 'Minimum', 'Maximum', 'Reference', 'Above reference']} rows={rows.map((m) => [m.metal, m.n, c(m.mean), c(m.median), c(m.min), c(m.max), c(m.reference), m.above ?? '–'])} />
            {content.references[medium] && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75 sm:px-5">Reference: {content.references[medium]}</p>}
          </Section>
        )
      })}
      {content.metals.length === 0 && <Section title="Metals"><p className="px-5 py-5 text-[13.5px] text-ink/75">The project has no approved results yet. Approve results, then update the numbers of this report.</p></Section>}
      {content.indices.length > 0 && <Section title="Pollution indices"><Table heads={['Sample', 'Index', 'Metal', 'Value', 'Class']} rows={content.indices.map((i) => [i.sample ?? '–', i.code, i.metal ?? 'All', number(i.value), i.classification])} /></Section>}
      <div className="grid gap-5 xl:grid-cols-2 print:block print:space-y-5">
        <Section title="Quality checks">
          <ul className="space-y-1 px-4 py-4 text-[13.5px] text-ink sm:px-5">
            {Object.entries(content.quality).map(([status, count]) => <li key={status}>{STATUS[status]?.[0] ?? status}: <strong className="tabular-nums">{count}</strong></li>)}
            {Object.keys(content.quality).length === 0 && <li>No quality checks were recorded.</li>}
          </ul>
        </Section>
        <Section title="Method"><p className="whitespace-pre-line px-4 py-4 text-[13.5px] text-ink sm:px-5">{content.method}</p></Section>
      </div>
      {content.citations.length > 0 && (
        <Section title="Sources">
          <ol className="list-decimal space-y-1.5 py-4 pl-9 pr-5 text-[13.5px] text-ink">
            {content.citations.map((s, i) => <li key={i}>{[s.authors, s.publication_year && `(${s.publication_year})`, s.title, s.journal, s.doi && `https://doi.org/${s.doi}`].filter(Boolean).join('. ')}</li>)}
          </ol>
        </Section>
      )}
    </>
  )
}

export function ReportPage() {
  const { id } = useParams()
  const { p, org, summary } = useWorkspace()
  const request = useApi(`/reports/${id}`)
  const [result, setResult] = useState({ ok: true, message: '' })
  const done = ({ message }) => {
    setResult({ ok: true, message })
    request.reload()
    summary.reload()
  }
  return (
    <Loadable request={request}>
      {(report) => (
        <article className="space-y-5 p-4 sm:p-6">
          <PageHeader icon={FileText} title={report.title} desc={`${labelOf(REPORT_TYPES, report.report_type)} ${report.report_code} · ${org.name}`}>
            <Steps steps={STEPS} row={report} onDone={done} onFail={(message) => setResult({ ok: false, message })} />
            <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} onClick={() => window.print()}><Printer className="h-4 w-4" aria-hidden="true" /> Print or PDF</button>
          </PageHeader>
          <div className="print:hidden"><Notice ok={result.ok}>{result.message}</Notice></div>
          <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-ink/75">
            <Status value={report.status} /> {report.creator && <span>By {report.creator.name}</span>} {report.content && <span>Numbers of {fmtTime(report.content.generated_at, p)}</span>}
          </p>
          {report.content && <Content report={report} content={report.content} p={p} />}
          <div className="print:hidden"><Files type="report" id={report.id} /></div>
        </article>
      )}
    </Loadable>
  )
}
