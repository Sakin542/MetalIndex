import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Archive, ArchiveRestore, CheckCheck, Copy, Pause, Play, Trash2 } from 'lucide-react'
import { api } from '../../lib/api.js'
import { statusAction } from '../../lib/projects.js'
import { BTN, BTN_DANGER, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { ConfirmDialog } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'

const ICON = { active: Play, on_hold: Pause, completed: CheckCheck }
const EFFECT = {
  active: (from) => [from === 'completed' ? 'The project can be changed again.' : 'The team can work in the project.'],
  on_hold: () => ['The project stays open for changes, but everybody sees that work has paused.'],
  completed: () => ['The project and everything in it become read-only.', 'A Project Manager can reopen it.'],
}

/** What an active project still needs. */
export function MissingList({ missing }) {
  return <ul className="list-disc space-y-1 rounded-xl bg-[#fdf6d8] py-3 pl-8 pr-4 text-[13px] text-ink">{missing.map((text) => <li key={text}>{text}</li>)}</ul>
}

/** Buttons for the changes of status that are allowed now. onDone(body) gets the project as it is afterwards. */
export function StatusButtons({ project, onDone, main = true }) {
  const [next, setNext] = useState(null)
  if (!project.can.change_status) return null
  const missing = next?.status === 'active' ? project.missing : []
  return (
    <>
      {project.next_statuses.map((option) => {
        const Icon = ICON[option.status]
        return <button key={option.status} type="button" className={main && option.status === 'active' ? BTN : BTN_GHOST} onClick={() => setNext(option)}><Icon className="h-4 w-4" aria-hidden="true" /> {statusAction(project.status, option.status)}</button>
      })}
      {next && (
        <ConfirmDialog
          title={missing.length ? 'Not ready to be active' : next.status === 'on_hold' ? 'Put this project on hold?' : `${statusAction(project.status, next.status)} this project?`} confirmLabel={statusAction(project.status, next.status)}
          disabled={missing.length > 0} reason={next.needs_reason && !missing.length ? 'required' : undefined} consequences={missing.length ? undefined : EFFECT[next.status](project.status)}
          onConfirm={async (values) => { const { data } = await api.post(`/projects/${project.id}/status`, { status: next.status, ...values }); setNext(null); onDone(data) }} onClose={() => setNext(null)}
        >
          {missing.length > 0 && <><p className="text-[13px] text-ink">This is still missing:</p><MissingList missing={missing} /></>}
        </ConfirmDialog>
      )}
    </>
  )
}

/** Archive or restore, duplicate, and delete an empty draft. */
export function ProjectLifecycle({ project, onDone }) {
  const navigate = useNavigate()
  const { summary } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const [name, setName] = useState(`${project.name} (copy)`)
  const [code, setCode] = useState('')
  const close = () => setDialog(null)
  const send = (path, change) => async (values) => {
    const { data } = await api.post(`/projects/${project.id}/${path}`, { ...values, ...change })
    close()
    onDone(data)
  }
  const rows = [
    project.can.duplicate && ['Duplicate the setup', 'A new draft with the same details, objectives and study area. People, dates, milestones, samples and results are not copied.', <button key="b" type="button" className={BTN_GHOST} onClick={() => setDialog('duplicate')}><Copy className="h-4 w-4" aria-hidden="true" /> Duplicate</button>],
    project.can.archive && ['Archive', 'Hides the project from the lists and makes it read-only. All data is kept, and it can be restored.', <button key="b" type="button" className={BTN_GHOST} onClick={() => setDialog('archive')}><Archive className="h-4 w-4" aria-hidden="true" /> Archive</button>],
    project.status === 'active' && project.can.change_status && ['Archive', 'An active project has to be put on hold or completed first.', null],
    project.can.restore && ['Restore', 'Brings the project back with the status it had before.', <button key="b" type="button" className={BTN_GHOST} onClick={() => setDialog('restore')}><ArchiveRestore className="h-4 w-4" aria-hidden="true" /> Restore</button>],
    project.can.delete && ['Delete permanently', 'Only for a draft without sites, samples, files or results. This cannot be undone.', <button key="b" type="button" className={BTN_DANGER} onClick={() => setDialog('delete')}><Trash2 className="h-4 w-4" aria-hidden="true" /> Delete</button>],
  ].filter(Boolean)
  if (!rows.length) return <p className="px-4 py-4 text-[13px] text-ink/70 sm:px-5">Only a Project Manager can archive, restore or delete this project.</p>
  return (
    <>
      <ul className="divide-y divide-ink/8">
        {rows.map(([title, text, button]) => (
          <li key={title} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3.5 text-[13.5px] text-ink sm:px-5"><span className="min-w-60 flex-1"><strong className="block">{title}</strong><span className="text-ink/75">{text}</span></span>{button}</li>
        ))}
      </ul>
      {dialog === 'duplicate' && (
        <ConfirmDialog title="Duplicate the setup" confirmLabel="Create draft" onClose={close} onConfirm={async () => { const { data } = await api.post(`/projects/${project.id}/duplicate`, { name: name.trim() || null }); summary.reload(); navigate(`/dashboard/projects/${data.data.id}`) }}>
          <Field label="Title of the new project"><input value={name} maxLength={255} onChange={(e) => setName(e.target.value)} className={INPUT} /></Field>
        </ConfirmDialog>
      )}
      {dialog === 'archive' && <ConfirmDialog title="Archive this project?" confirmLabel="Archive" reason="required" consequences={['It disappears from the lists and becomes read-only.', 'Nothing is deleted. It can be restored.']} onConfirm={send('archive')} onClose={close} />}
      {dialog === 'restore' && <ConfirmDialog title="Restore this project?" confirmLabel="Restore" consequences={[`It is ${(project.status_before_archive ?? 'draft').replace('_', ' ')} again, as before.`]} onConfirm={send('restore')} onClose={close} />}
      {dialog === 'delete' && (
        <ConfirmDialog
          title="Delete this draft permanently?" confirmLabel="Delete" danger disabled={code !== project.project_code} consequences={['Its details, objectives, study area and milestones are deleted. This cannot be undone.']} onClose={close}
          onConfirm={async () => { await api.delete(`/projects/${project.id}`, { data: { code } }); summary.reload(); navigate('/dashboard/projects', { replace: true }) }}
        >
          <Field label={`Type ${project.project_code} to confirm`}><input value={code} onChange={(e) => setCode(e.target.value)} autoComplete="off" className={INPUT} /></Field>
        </ConfirmDialog>
      )}
    </>
  )
}
