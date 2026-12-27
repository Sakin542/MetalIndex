import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { Download, FileUp, Loader2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { humanize } from '../../lib/access.js'
import { BTN, BTN_GHOST, DataTable, Field, INPUT, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Notice, Section } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { RecordSelect } from '../../components/research/fields.jsx'
import { SITES_HOME } from '../../components/site/frame.jsx'
import { ResultBadge, RowNotes } from '../../components/site/results.jsx'

const SHOWN = 100
const sites = (n) => `${n} ${n === 1 ? 'site' : 'sites'}`

function Importer({ preset }) {
  const { summary } = useWorkspace()
  const navigate = useNavigate()
  const [project, setProject] = useState(preset)
  const [file, setFile] = useState(null)
  const [found, setFound] = useState(null) // the answer of the preview, then of the import
  const [columns, setColumns] = useState({})
  const [checked, setChecked] = useState('') // the columns the preview used
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const [asking, setAsking] = useState(false)
  const [done, setDone] = useState(false)
  const [invalidOnly, setInvalidOnly] = useState(false)

  const request = (preview, chosen) => {
    const body = new FormData()
    body.append('file', file)
    if (preview) body.append('preview', '1')
    if (chosen) Object.entries(chosen).forEach(([field, column]) => column && body.append(`columns[${field}]`, column))
    return api.post(`/projects/${project.id}/sites/import`, body, { timeout: 120000 }).then(({ data }) => data.data)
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
  const save = async () => {
    const answer = await request(false, columns)
    setAsking(false)
    setFound(answer)
    setDone(true)
    summary.reload()
  }
  const restart = () => { setFound(null); setDone(false); setFailure(''); setInvalidOnly(false) }
  const used = Object.fromEntries(Object.entries(columns).filter(([, column]) => column))
  const changed = found && JSON.stringify(used) !== checked
  const counts = found?.counts
  const rows = (found?.rows ?? []).filter((r) => !invalidOnly || r.result === 'invalid')
  return (
    <>
      <Notice>{failure}</Notice>
      <Section icon={FileUp} title="File" action={<button type="button" className={BTN_GHOST} onClick={() => downloadFromApi('/sites/import-template', {}, 'sampling-sites-template.csv').catch((err) => setFailure(apiError(err).message))}><Download className="h-4 w-4" aria-hidden="true" /> Template</button>}>
        <div className="field-form grid gap-4 p-4 sm:grid-cols-2 sm:px-5">
          <RecordSelect label="Project" required path="/projects" name={(p) => `${p.name} (${p.project_code})`} only={(p) => p.can.add_sites} value={project?.id ?? null} current={preset} empty="You need a project that is a draft or active, and be its Project Manager or Researcher." onChange={(_id, row) => { setProject(row); restart() }} />
          <Field label="CSV file" required hint="Up to 1,000 rows. Coordinates in decimal degrees, or degrees, minutes and seconds."><input type="file" accept=".csv,text/csv" onChange={(e) => { setFile(e.target.files[0] ?? null); restart() }} className={INPUT} /></Field>
          {!found && <div className="flex gap-2 sm:col-span-2"><button type="button" className={BTN} disabled={!project || !file || busy} onClick={() => preview()}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Check the file</button><button type="button" className={BTN_GHOST} onClick={() => navigate(SITES_HOME)}>Cancel</button></div>}
        </div>
      </Section>
      {found && !done && (
        <Section title="Columns">
          <div className="space-y-4 p-4 sm:px-5">
            <p className="text-[13px] text-ink/75">Which column of your file is which field. The site ID is given by MetalIndex.</p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
              {found.fields.map((field) => {
                const required = found.required.includes(field)
                return <Field key={field} label={humanize(field)} required={required} error={required && !columns[field] ? 'Choose a column.' : undefined}><select value={columns[field] ?? ''} disabled={busy} onChange={(e) => setColumns({ ...columns, [field]: e.target.value })} className={INPUT}><option value="">Not in the file</option>{found.header.map((column) => <option key={column}>{column}</option>)}</select></Field>
              })}
            </div>
            {(changed || !counts) && <button type="button" className={BTN} disabled={busy || found.required.some((field) => !columns[field])} onClick={() => preview(used)}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Check again</button>}
          </div>
        </Section>
      )}
      {counts && !changed && (
        <Section title={done ? 'Result' : 'Preview'} action={counts.invalid > 0 && <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={invalidOnly} onChange={(e) => setInvalidOnly(e.target.checked)} /> Only rows with mistakes</label>}>
          <div className="space-y-3 p-4 sm:px-5">
            <Notice ok>{done
              ? `${sites(counts.imported)} imported into ${project.name}. ${counts.exists} were already there, ${counts.invalid} had mistakes and were left out.`
              : `${sites(counts.ready)} can be imported. ${counts.exists} are already there, ${counts.invalid} have mistakes. Nothing is saved yet.`}</Notice>
            <div className="flex flex-wrap gap-2">
              {!done && <button type="button" className={BTN} disabled={busy || !counts.ready} onClick={() => setAsking(true)}>Import {sites(counts.ready)}</button>}
              {done && <Link to={`${SITES_HOME}?project_id=${project.id}`} className={BTN}>Open the sites of this project</Link>}
            </div>
          </div>
          <DataTable>
            <thead className="border-y border-ink/8"><tr>{['Row', 'Site', 'Result'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-ink/6">
              {rows.slice(0, SHOWN).map((row) => <tr key={row.row}><td className={`${TD} align-top`}>Row {row.row}</td><td className={`${TD} align-top wrap-anywhere`}><strong>{row.name ?? 'No name'}</strong><RowNotes row={row} /></td><td className={`${TD} align-top`}><ResultBadge result={row.result} /></td></tr>)}
            </tbody>
          </DataTable>
          {rows.length > SHOWN && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/70 sm:px-5">The first {SHOWN} of {rows.length} rows are shown.</p>}
        </Section>
      )}
      {asking && <ConfirmDialog title={`Import ${sites(counts.ready)}?`} confirmLabel="Import" consequences={[`They are added to ${project.name} and get their site IDs.`, counts.invalid > 0 && `${counts.invalid} rows with mistakes are left out. Correct them and import the file again: rows that are already there are recognised.`]} onConfirm={save} onClose={() => setAsking(false)} />}
    </>
  )
}

export default function ImportSites() {
  const [query] = useSearchParams()
  const id = query.get('project_id')
  const request = useApi(id ? `/projects/${id}` : null, {}, null, { live: false })
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FileUp} title="Import sites" desc="From a CSV file. You see every row before anything is saved." />
      {id && request.loading ? <p role="status" className="py-10 text-center text-[13px] text-ink/70">Loading the project…</p> : <Importer preset={request.data?.can.add_sites ? request.data : null} />}
    </div>
  )
}
