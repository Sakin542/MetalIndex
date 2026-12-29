import { useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Download, FileUp, Loader2, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { can, humanize } from '../../lib/access.js'
import { fmtDay } from '../../lib/research.js'
import { SAMPLES_HOME, typeName } from '../../lib/samples.js'
import { BTN, BTN_GHOST, DataTable, Field, INPUT, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { RecordSelect } from '../../components/research/fields.jsx'
import { ResultBadge } from '../../components/site/results.jsx'

const SHOWN = 100
const POLL_MS = 1500
const samples = (n) => `${n.toLocaleString('en-US')} ${n === 1 ? 'sample' : 'samples'}`
const NAMES = { conductivity_us_cm: 'Conductivity (µS/cm)', dissolved_oxygen_mg_l: 'Dissolved oxygen (mg/L)', redox_mv: 'Redox (mV)', turbidity_ntu: 'Turbidity (NTU)', temperature_c: 'Temperature (°C)', ph: 'pH', filter_pore_um: 'Filter pore size (µm)' }
const STATE = { queued: 'Waiting to start', running: 'Importing', completed: 'Import finished', cancelled: 'Import cancelled', failed: 'Import stopped by an error' }

const Table = ({ heads, children }) => (
  <div className="overflow-x-auto">
    <DataTable className="dash-table-small">
      <thead className="border-y border-ink/8"><tr>{heads.map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
      <tbody className="divide-y divide-ink/6">{children}</tbody>
    </DataTable>
  </div>
)

/** An import that was started. It goes on without this page. */
function Progress({ id, onAgain }) {
  const { summary } = useWorkspace()
  const request = useApi(`/samples/imports/${id}`)
  const [failure, setFailure] = useState('')
  const { refresh } = request
  const open = request.data?.open
  useEffect(() => {
    if (!open) return undefined
    const timer = setInterval(refresh, POLL_MS)
    return () => clearInterval(timer)
  }, [open, refresh])
  const { reload } = summary
  useEffect(() => { if (open === false) reload() }, [open, reload])
  const cancel = () => api.delete(`/samples/imports/${id}`).then(refresh, (err) => setFailure(apiError(err).message))
  return (
    <Loadable request={request}>
      {(run) => (
        <Section icon={FileUp} title={STATE[run.status] ?? humanize(run.status)}>
          <div className="space-y-3 p-4 text-[13px] text-ink sm:px-5">
            <Notice>{failure}</Notice>
            <p className="wrap-anywhere">{run.original_name}</p>
            <div role="progressbar" aria-label="Rows done" aria-valuemin={0} aria-valuemax={run.total} aria-valuenow={run.processed} className="h-3 overflow-hidden rounded-full bg-ink/10"><div className="h-full bg-leaf-600" style={{ width: `${run.total ? (run.processed / run.total) * 100 : 0}%` }} /></div>
            <p role="status">{run.processed.toLocaleString('en-US')} of {run.total.toLocaleString('en-US')} rows done. {samples(run.imported)} imported, {run.existing} already there, {run.refused} refused.</p>
            {run.open && <p className="text-ink/75">You can leave this page. The import goes on.</p>}
            <div className="btn-row">
              {run.open ? <button type="button" className={BTN_GHOST} onClick={cancel}><X className="h-4 w-4" aria-hidden="true" /> Cancel the import</button> : (
                <>
                  <Link to={`${SAMPLES_HOME}?project_id=${run.project_id}`} className={BTN}>Open the samples</Link>
                  <button type="button" className={BTN_GHOST} onClick={onAgain}>Import another file</button>
                </>
              )}
            </div>
            {run.status === 'cancelled' && run.imported > 0 && <p>What was imported before stays. Import the file again to get the rest.</p>}
          </div>
          {run.problems.length > 0 && <Table heads={['Row', 'Column', 'Problem']}>{run.problems.map((x, i) => <tr key={i}><td className={TD}>{x.row ?? '–'}</td><td className={TD}>{x.column ?? '–'}</td><td className={TD}>{x.message}</td></tr>)}</Table>}
        </Section>
      )}
    </Loadable>
  )
}

function Preview({ found, project, busy, onImport }) {
  const { p } = useWorkspace()
  const [invalidOnly, setInvalidOnly] = useState(false)
  const { counts } = found
  const rows = found.rows.filter((r) => !invalidOnly || r.result === 'invalid')
  return (
    <Section title="Preview" action={counts.invalid > 0 && <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={invalidOnly} onChange={(e) => setInvalidOnly(e.target.checked)} /> Only rows with mistakes</label>}>
      <div className="space-y-3 p-4 sm:px-5">
        <Notice ok>{`${samples(counts.ready)} can be imported into ${project.name}. ${counts.exists} are already there, ${counts.invalid} have mistakes. Nothing is saved yet.`}</Notice>
        <button type="button" className={BTN} disabled={busy || !counts.ready} onClick={onImport}>Import {samples(counts.ready)}</button>
      </div>
      <Table heads={['Row', 'Site', 'Type', 'Collected', 'Field ID', 'Result', 'Check']}>
        {rows.slice(0, SHOWN).map((row) => (
          <tr key={row.row}>
            <td className={TD}>{row.row}</td><td className={TD}>{row.site_code ?? '–'}</td><td className={TD}>{row.sample_type ? typeName(row.sample_type) : '–'}</td><td className={TD}>{row.collection_date ? fmtDay(row.collection_date, p) : '–'}</td><td className={TD}>{row.field_code ?? '–'}</td>
            <td className={TD}><ResultBadge result={row.result} /></td>
            <td className={TD}>
              {row.errors.map((e, i) => <span key={i} className="block text-red-700">{e.column && <strong>{e.column}: </strong>}{e.message}</span>)}
              {row.warnings.map((text) => <span key={text} className="block text-amber-900">{text}</span>)}
              {row.errors.length + row.warnings.length === 0 && '–'}
            </td>
          </tr>
        ))}
      </Table>
      {(rows.length > SHOWN || found.total > found.rows.length) && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/70 sm:px-5">The first {Math.min(SHOWN, rows.length)} of {found.total.toLocaleString('en-US')} rows are shown, those with mistakes first.</p>}
    </Section>
  )
}

function Importer({ preset, onStarted }) {
  const { user } = useWorkspace()
  const navigate = useNavigate()
  const [project, setProject] = useState(preset)
  const [file, setFile] = useState(null)
  const [found, setFound] = useState(null) // the answer of the preview
  const [columns, setColumns] = useState({})
  const [checked, setChecked] = useState('') // the columns the preview used
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const [asking, setAsking] = useState(false)

  const used = Object.fromEntries(Object.entries(columns).filter(([, column]) => column))
  const request = (preview, chosen) => {
    const body = new FormData()
    body.append('project_id', project.id)
    body.append('file', file)
    if (preview) body.append('preview', '1')
    if (chosen) Object.entries(chosen).forEach(([field, column]) => body.append(`columns[${field}]`, column))
    return api.post('/samples/import', body, { timeout: 120000 }).then(({ data }) => data.data)
  }
  const preview = async (chosen) => {
    setBusy(true)
    setFailure('')
    try {
      const answer = await request(true, chosen)
      setFound(answer)
      setColumns({ ...answer.columns })
      setChecked(JSON.stringify({ ...answer.columns }))
    } catch (err) {
      setFailure(apiError(err).message)
    }
    setBusy(false)
  }
  const restart = () => { setFound(null); setFailure('') }
  const changed = found && JSON.stringify(used) !== checked
  const spinner = busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
  return (
    <>
      <Notice>{failure}</Notice>
      <Section icon={FileUp} title="File" action={<button type="button" className={BTN_GHOST} onClick={() => downloadFromApi('/samples/import-template', {}, 'samples-template.csv').catch((err) => setFailure(apiError(err).message))}><Download className="h-4 w-4" aria-hidden="true" /> Template</button>}>
        <div className="field-form grid gap-4 p-4 sm:grid-cols-2 sm:px-5">
          <RecordSelect label="Project" required path={can(user, 'projects.view') ? '/projects' : null} name={(x) => `${x.name} (${x.project_code})`} only={(x) => x.can.add_sites} value={project?.id ?? null} current={preset} empty="You need a project that is a draft or active, and be its Project Manager or Researcher." onChange={(_id, row) => { setProject(row); restart() }} />
          <Field label="CSV file" required hint="Up to 5,000 rows. Only the site code and the sample type are needed in every row."><input type="file" accept=".csv,text/csv" onChange={(e) => { setFile(e.target.files[0] ?? null); restart() }} className={INPUT} /></Field>
          {!found && <div className="flex gap-2 sm:col-span-2"><button type="button" className={BTN} disabled={!project || !file || busy} onClick={() => preview()}>{spinner} Check the file</button><button type="button" className={BTN_GHOST} onClick={() => navigate(SAMPLES_HOME)}>Cancel</button></div>}
        </div>
      </Section>
      {found && (
        <Section title="Columns">
          <div className="space-y-4 p-4 sm:px-5">
            <p className="text-[13px] text-ink/75">Which column of your file is which field. The sample ID is given by MetalIndex.</p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              {found.fields.map((field) => {
                const required = found.required.includes(field)
                return <Field key={field} label={NAMES[field] ?? humanize(field)} required={required} error={required && !columns[field] ? 'Choose a column.' : undefined}><select value={columns[field] ?? ''} disabled={busy} onChange={(e) => setColumns({ ...columns, [field]: e.target.value })} className={INPUT}><option value="">Not in the file</option>{found.header.map((column) => <option key={column}>{column}</option>)}</select></Field>
              })}
            </div>
            {(changed || !found.counts) && <button type="button" className={BTN} disabled={busy || found.required.some((field) => !columns[field])} onClick={() => preview(used)}>{spinner} Check again</button>}
          </div>
        </Section>
      )}
      {found?.counts && !changed && <Preview found={found} project={project} busy={busy} onImport={() => setAsking(true)} />}
      {asking && <ConfirmDialog title={`Import ${samples(found.counts.ready)}?`} confirmLabel="Import" consequences={[`They are added to ${project.name} and get their sample IDs.`, found.counts.invalid > 0 && `${found.counts.invalid} rows with mistakes are left out. Correct them and import the file again: rows that are already there are recognised.`]} onConfirm={async () => onStarted((await request(false, used)).id)} onClose={() => setAsking(false)} />}
    </>
  )
}

export default function ImportSamples() {
  const [query, setQuery] = useSearchParams()
  const id = query.get('project_id')
  const run = query.get('import') // in the address, so that a reload shows the same import
  const request = useApi(id && !run ? `/projects/${id}` : null, {}, null, { live: false })
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FileUp} title="Import samples" desc="From a CSV file. You see every row before anything is saved." />
      {run ? <Progress key={run} id={run} onAgain={() => setQuery({})} />
        : id && request.loading ? <p role="status" className="py-10 text-center text-[13px] text-ink/70">Loading the project…</p>
          : <Importer preset={request.data?.can.add_sites ? request.data : null} onStarted={(started) => setQuery({ import: String(started) })} />}
    </div>
  )
}
