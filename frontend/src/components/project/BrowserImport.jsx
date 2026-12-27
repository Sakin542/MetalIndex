import { useEffect, useState } from 'react'
import { HardDriveDownload, Loader2 } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { browserProjects, rememberImported, removeBrowserProjects } from '../../lib/browserProjects.js'
import { Badge, BTN, BTN_DANGER, BTN_GHOST, Modal } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'

const RESULT = { ready: ['Can be imported', 'blue'], exists: ['Already imported', 'green'], imported: ['Imported', 'green'], invalid: ['Cannot be imported', 'red'] }
const SIZE = 100 // the most the API takes at once

async function send(records, preview) {
  const rows = []
  for (let i = 0; i < records.length; i += SIZE) rows.push(...(await api.post('/projects/import', { projects: records.slice(i, i + SIZE), preview }, { timeout: 120000 })).data.data)
  return rows
}

function ImportDialog({ found, onImported, onClose }) {
  const { org } = useWorkspace()
  const [rows, setRows] = useState(null)
  const [chosen, setChosen] = useState([])
  const [step, setStep] = useState('choose') // choose, imported, removed
  const [busy, setBusy] = useState(true)
  const [failure, setFailure] = useState('')
  const run = async (work) => {
    setBusy(true)
    setFailure('')
    try {
      await work()
    } catch (err) {
      setFailure(apiError(err).message)
    }
    setBusy(false)
  }
  useEffect(() => {
    run(async () => {
      const checked = await send(found.map((f) => f.record), true)
      setRows(checked)
      setChosen(checked.flatMap((r, i) => (r.result === 'ready' && !found[i].example ? [i] : [])))
    })
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const importChosen = () => run(async () => {
    const results = await send(chosen.map((i) => found[i].record), false)
    rememberImported(results, org.id)
    setRows(rows.map((row, i) => (chosen.includes(i) ? results[chosen.indexOf(i)] : row)))
    setStep('imported')
    onImported()
  })
  const saved = (rows ?? []).filter((r) => ['imported', 'exists'].includes(r.result))
  const remove = () => {
    rememberImported(saved, org.id)
    removeBrowserProjects(saved.map((r) => r.id))
    setStep('removed')
  }
  const imported = (rows ?? []).filter((r) => r.result === 'imported').length

  return (
    <Modal
      title="Projects saved in this browser" wide onClose={busy ? () => {} : onClose}
      footer={(
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose} disabled={busy}>{step === 'choose' ? 'Not now' : 'Close'}</button>
          {step !== 'removed' && saved.length > 0 && <button type="button" className={BTN_DANGER} onClick={remove} disabled={busy}>Remove {saved.length} imported from this browser</button>}
          {step === 'choose' && <button type="button" className={BTN} onClick={importChosen} disabled={busy || !chosen.length}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Import {chosen.length} {chosen.length === 1 ? 'project' : 'projects'}</button>}
        </>
      )}
    >
      <div className="space-y-3.5">
        <Notice>{failure}</Notice>
        {step === 'imported' && <Notice ok>{`${imported} ${imported === 1 ? 'project was' : 'projects were'} imported as ${imported === 1 ? 'a draft' : 'drafts'}. The copies in this browser are still there until you remove them.`}</Notice>}
        {step === 'removed' && <Notice ok>The imported projects were removed from this browser. Its sites and samples were left as they are.</Notice>}
        {step === 'choose' && <p className="text-[13px] text-ink/80">Choose what to copy to <strong>{org.name}</strong>. Each project becomes a draft that you lead. The place becomes the name of the study area. Sites and samples in this browser are not imported or changed.</p>}
        {rows === null && busy && <p role="status" className="py-6 text-center text-[13px] text-ink/70">Checking the projects…</p>}
        {rows && step !== 'removed' && (
          <ul className="max-h-96 divide-y divide-ink/8 overflow-y-auto rounded-xl border border-ink/12">
            {found.map(({ record, example }, i) => {
              const row = rows[i]
              const name = typeof record?.name === 'string' && record.name.trim() ? record.name : `Record ${i + 1}`
              return (
                <li key={i} className="flex items-start gap-3 px-4 py-3 text-[13px] text-ink">
                  <input type="checkbox" aria-label={`Import ${name}`} className="mt-0.5 h-4 w-4 accent-leaf-600" disabled={busy || step !== 'choose' || row.result !== 'ready'} checked={chosen.includes(i)} onChange={(e) => setChosen(e.target.checked ? [...chosen, i].sort((a, b) => a - b) : chosen.filter((c) => c !== i))} />
                  <span className="min-w-0 flex-1 wrap-anywhere">
                    <strong className="block">{name}</strong>
                    <span className="text-ink/70">{[record?.location, record?.startDate, record?.status].filter((v) => typeof v === 'string' && v).join(' · ')}</span>
                    {row.project && <span className="block text-ink/70">Now {row.project.project_code}</span>}
                    {row.errors.map((text) => <span key={text} className="block text-red-700">{text}</span>)}
                  </span>
                  <span className="flex flex-wrap justify-end gap-1">{example && <Badge>Example</Badge>}<Badge tone={RESULT[row.result][1]}>{RESULT[row.result][0]}</Badge></span>
                </li>
              )
            })}
          </ul>
        )}
      </div>
    </Modal>
  )
}

/** Offers old projects of this browser, if there are any besides the examples. */
export default function BrowserImport({ onImported }) {
  const [found, setFound] = useState(browserProjects)
  const [open, setOpen] = useState(false)
  const own = found.filter((f) => !f.example).length
  if (!own && !open) return null
  return (
    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ink/12 bg-mint/70 px-4 py-3 text-[13.5px] text-ink">
      <span className="flex min-w-60 flex-1 items-center gap-2.5"><HardDriveDownload className="h-5 w-5 shrink-0 text-leaf-700" aria-hidden="true" /> {own} {own === 1 ? 'project is' : 'projects are'} saved only in this browser, from an earlier version of MetalIndex.</span>
      <button type="button" className={BTN_GHOST} onClick={() => setOpen(true)}>Review and import</button>
      {open && <ImportDialog found={found} onImported={onImported} onClose={() => { setOpen(false); setFound(browserProjects()) }} />}
    </div>
  )
}
