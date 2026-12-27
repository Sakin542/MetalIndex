import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { HardDriveDownload, Loader2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { browserSites, rememberImportedSites, removeBrowserSites } from '../../lib/browserProjects.js'
import { Badge, BTN, BTN_DANGER, BTN_GHOST, Field, INPUT, Modal } from '../dashboard/ui.jsx'
import { Loadable, Notice } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'
import { ResultBadge, RowNotes } from './results.jsx'

const SIZE = 1000 // the most the API takes at once

/** The sites of one old project: choose where they belong, look at the result, import, and remove them here if wanted. */
function Group({ group, projects, onImported }) {
  const { org } = useWorkspace()
  const { found } = group
  const [target, setTarget] = useState(() => String(projects.find((p) => p.project_code === group.code)?.id ?? ''))
  const [rows, setRows] = useState(null)
  const [chosen, setChosen] = useState([])
  const [step, setStep] = useState('choose') // choose, imported, removed
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const send = async (records, preview) => {
    const all = []
    for (let i = 0; i < records.length; i += SIZE) all.push(...(await api.post(`/projects/${target}/sites/import`, { sites: records.slice(i, i + SIZE), preview }, { timeout: 120000 })).data.data.rows)
    return all
  }
  useEffect(() => {
    setRows(null)
    setFailure('')
    if (!target) return undefined
    let current = true
    setBusy(true)
    send(found.map((f) => f.record), true).then((checked) => {
      if (!current) return
      setRows(checked)
      setChosen(checked.flatMap((r, i) => (r.result === 'ready' && !found[i].example ? [i] : [])))
    }, (err) => current && setFailure(apiError(err).message)).finally(() => current && setBusy(false))
    return () => { current = false }
  }, [target]) // eslint-disable-line react-hooks/exhaustive-deps

  const importChosen = async () => {
    setBusy(true)
    setFailure('')
    try {
      const results = await send(chosen.map((i) => found[i].record), false)
      rememberImportedSites(results, org.id)
      setRows(rows.map((row, i) => (chosen.includes(i) ? results[chosen.indexOf(i)] : row)))
      setStep('imported')
      onImported()
    } catch (err) {
      setFailure(apiError(err).message)
    }
    setBusy(false)
  }
  const saved = (rows ?? []).filter((r) => ['imported', 'exists'].includes(r.result))
  const remove = () => {
    rememberImportedSites(saved, org.id)
    removeBrowserSites(saved.map((r) => r.id))
    setStep('removed')
  }
  const imported = (rows ?? []).filter((r) => r.result === 'imported').length
  return (
    <section aria-label={group.name} className="space-y-3 rounded-xl border border-ink/12 p-4">
      <h3 className="font-display text-[15px] font-semibold text-ink wrap-anywhere">{group.name} <span className="font-sans text-[13px] font-normal text-ink/70">({found.length} {found.length === 1 ? 'site' : 'sites'})</span></h3>
      <Notice>{failure}</Notice>
      {step === 'imported' && <Notice ok>{`${imported} ${imported === 1 ? 'site was' : 'sites were'} imported. The copies in this browser are still there until you remove them.`}</Notice>}
      {step === 'removed' ? <Notice ok>The imported sites were removed from this browser. Its samples were left as they are.</Notice> : (
        <>
          {step === 'choose' && (
            <Field label="Import into the project">
              <select value={target} disabled={busy} onChange={(e) => setTarget(e.target.value)} className={INPUT}><option value="">Choose</option>{projects.map((p) => <option key={p.id} value={p.id}>{p.name} ({p.project_code})</option>)}</select>
            </Field>
          )}
          {busy && rows === null && <p role="status" className="text-[13px] text-ink/70">Checking the sites…</p>}
          {rows && (
            <ul className="max-h-72 divide-y divide-ink/8 overflow-y-auto rounded-xl border border-ink/12">
              {rows.map((row, i) => (
                <li key={i} className="flex items-start gap-3 px-3 py-2.5 text-[13px] text-ink">
                  <input type="checkbox" aria-label={`Import ${row.name ?? `record ${i + 1}`}`} className="mt-0.5 h-4 w-4 accent-leaf-600" disabled={busy || step !== 'choose' || row.result !== 'ready'} checked={chosen.includes(i)} onChange={(e) => setChosen(e.target.checked ? [...chosen, i].sort((a, b) => a - b) : chosen.filter((c) => c !== i))} />
                  <span className="min-w-0 flex-1 wrap-anywhere"><strong className="block">{row.name ?? `Record ${i + 1}`}</strong><RowNotes row={row} /></span>
                  <span className="flex flex-wrap justify-end gap-1">{found[i].example && <Badge>Example</Badge>}<ResultBadge result={row.result} /></span>
                </li>
              ))}
            </ul>
          )}
          <div className="flex flex-wrap gap-2">
            {step === 'choose' && <button type="button" className={BTN} onClick={importChosen} disabled={busy || !rows || !chosen.length}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Import {rows ? chosen.length : ''} {chosen.length === 1 && rows ? 'site' : 'sites'}</button>}
            {saved.length > 0 && <button type="button" className={BTN_DANGER} onClick={remove} disabled={busy}>Remove {saved.length} imported from this browser</button>}
          </div>
        </>
      )}
    </section>
  )
}

/** Offers old sites of this browser, if there are any besides the examples. */
export default function BrowserSites({ onImported }) {
  const { org } = useWorkspace()
  const [groups, setGroups] = useState(() => browserSites(org.id))
  const [open, setOpen] = useState(false)
  const own = groups.flatMap((g) => g.found).filter((f) => !f.example).length
  // shortcut: the newest 100 projects can be chosen, add a search when somebody imports into more.
  const projects = useApi(open ? '/projects' : null, { per_page: 100 }, null, { live: false })
  if (!own && !open) return null
  const close = () => { setOpen(false); setGroups(browserSites(org.id)) }
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ink/12 bg-mint/70 px-4 py-3 text-[13.5px] text-ink">
      <span className="flex min-w-60 flex-1 items-center gap-2.5"><HardDriveDownload className="h-5 w-5 shrink-0 text-leaf-700" aria-hidden="true" /> {own} {own === 1 ? 'site is' : 'sites are'} saved only in this browser, from an earlier version of MetalIndex.</span>
      <button type="button" className={BTN_GHOST} onClick={() => setOpen(true)}>Review and import</button>
      {open && (
        <Modal title="Sites saved in this browser" wide onClose={close} footer={<button type="button" className={BTN_GHOST} onClick={close}>Close</button>}>
          <div className="space-y-4">
            <p className="text-[13px] text-ink/80">Choose the project each group of sites belongs to. Nothing is removed from this browser until you ask for it, and its samples are not changed. If the project is missing here, <Link to="/dashboard/projects" className="font-semibold text-[#0b7a86] underline">import it first</Link>.</p>
            <Loadable request={projects}>{(rows) => <div className="space-y-4">{groups.map((group) => <Group key={group.key} group={group} projects={rows.filter((p) => p.can.add_sites)} onImported={onImported} />)}</div>}</Loadable>
          </div>
        </Modal>
      )}
    </div>
  )
}
