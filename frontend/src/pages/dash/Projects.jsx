import { useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { FolderKanban, Plus, Pencil, Trash2 } from 'lucide-react'
import { useDB, db } from '../../data/store.js'
import { PROJECT_STATUS } from '../../data/reference.js'
import { useSearchQuery } from '../../hooks/useSearchQuery.js'
import { PANEL, INPUT, BTN, BTN_GHOST, ICON_BTN, TH, TD, STATUS_TONE, Badge, PageHeader, Modal, Field, SearchBox, Empty, SampleDataNote, today, confirmDelete } from '../../components/dashboard/ui.jsx'

export default function Projects() {
  const d = useDB()
  const [params, setParams] = useSearchParams()
  const [status, setStatus] = useState('All')
  const [q, setQ] = useSearchQuery(() => setStatus('All'))
  const [editing, setEditing] = useState(params.get('new') ? {} : null)

  const counts = useMemo(() => {
    const siteProject = Object.fromEntries(d.sites.map((s) => [s.id, s.projectId]))
    const out = {}
    for (const s of d.sites) (out[s.projectId] ||= { sites: 0, samples: 0 }).sites++
    for (const s of d.samples) {
      const p = siteProject[s.siteId]
      if (p) (out[p] ||= { sites: 0, samples: 0 }).samples++
    }
    return out
  }, [d.sites, d.samples])

  const rows = d.projects.filter(
    (p) => (status === 'All' || p.status === status) && `${p.name} ${p.location}`.toLowerCase().includes(q.toLowerCase()),
  )

  const close = () => {
    setEditing(null)
    if (params.has('new')) setParams({}, { replace: true })
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderKanban} title="Projects" desc="Research projects with their study area, sites and samples.">
        <button type="button" className={BTN} onClick={() => setEditing({})}>
          <Plus className="h-4 w-4" /> New project
        </button>
      </PageHeader>
      <SampleDataNote show={d.sample} />

      <div className={PANEL}>
        <div className="flex flex-col gap-2 border-b border-ink/8 p-4 sm:flex-row sm:items-center sm:justify-between">
          <SearchBox value={q} onChange={setQ} placeholder="Search projects" />
          <select value={status} onChange={(e) => setStatus(e.target.value)} className={`${INPUT} sm:w-44`} aria-label="Filter by status">
            <option>All</option>
            {PROJECT_STATUS.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </div>

        {rows.length ? (
          <div className="overflow-x-auto">
            <table className="w-full min-w-170">
              <thead>
                <tr className="border-b border-ink/8">
                  <th className={TH}>Project</th>
                  <th className={TH}>Location</th>
                  <th className={TH}>Status</th>
                  <th className={`${TH} text-right`}>Sites</th>
                  <th className={`${TH} text-right`}>Samples</th>
                  <th className={TH}>Start date</th>
                  <th className={TH}>
                    <span className="sr-only">Actions</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                {rows.map((p) => (
                  <tr key={p.id} className="border-b border-ink/6 last:border-0 hover:bg-mint/40">
                    <td className={TD}>
                      <p className="font-semibold">{p.name}</p>
                      {p.description && <p className="max-w-md truncate text-[12px] text-ink/55">{p.description}</p>}
                    </td>
                    <td className={TD}>{p.location}</td>
                    <td className={TD}>
                      <Badge tone={STATUS_TONE[p.status]}>{p.status}</Badge>
                    </td>
                    <td className={`${TD} text-right tabular-nums`}>{counts[p.id]?.sites || 0}</td>
                    <td className={`${TD} text-right tabular-nums`}>{counts[p.id]?.samples || 0}</td>
                    <td className={`${TD} whitespace-nowrap`}>{p.startDate || '—'}</td>
                    <td className={`${TD} whitespace-nowrap text-right`}>
                      <button type="button" className={ICON_BTN} aria-label={`Edit ${p.name}`} onClick={() => setEditing(p)}>
                        <Pencil className="h-4 w-4" />
                      </button>
                      <button
                        type="button"
                        className={`${ICON_BTN} hover:text-red-600`}
                        aria-label={`Delete ${p.name}`}
                        onClick={() => confirmDelete(`“${p.name}” and all its sites, samples and results`) && db.remove('projects', p.id)}
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : (
          <Empty icon={FolderKanban} title={d.projects.length ? 'No matching projects' : 'No projects yet'}>
            {d.projects.length ? 'Try a different search or status.' : 'Create your first research project to start adding sites and samples.'}
          </Empty>
        )}
      </div>

      {editing && <ProjectForm item={editing} onClose={close} />}
    </div>
  )
}

function ProjectForm({ item, onClose }) {
  const [v, setV] = useState({ name: '', location: '', status: 'Planning', startDate: today(), description: '', ...item })
  const [tried, setTried] = useState(false)
  const errors = { name: !v.name.trim() && 'Enter a project name.', location: !v.location.trim() && 'Enter the study area.' }
  const valid = !errors.name && !errors.location
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))

  const save = (e) => {
    e.preventDefault()
    setTried(true)
    if (!valid) return
    const { id, ...data } = v
    if (id) db.update('projects', id, data)
    else db.add('projects', data)
    onClose()
  }

  return (
    <Modal
      title={item.id ? 'Edit project' : 'New project'}
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            Cancel
          </button>
          <button type="submit" form="project-form" className={BTN}>
            {item.id ? 'Save changes' : 'Create project'}
          </button>
        </>
      }
    >
      <form id="project-form" onSubmit={save} noValidate className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Project name" required error={tried && errors.name} className="sm:col-span-2">
          <input value={v.name} onChange={set('name')} className={INPUT} />
        </Field>
        <Field label="Study area / location" required error={tried && errors.location}>
          <input value={v.location} onChange={set('location')} className={INPUT} placeholder="e.g. Dhaka, Bangladesh" />
        </Field>
        <Field label="Status">
          <select value={v.status} onChange={set('status')} className={INPUT}>
            {PROJECT_STATUS.map((s) => (
              <option key={s}>{s}</option>
            ))}
          </select>
        </Field>
        <Field label="Start date">
          <input type="date" value={v.startDate} onChange={set('startDate')} className={INPUT} />
        </Field>
        <Field label="Description / objectives" className="sm:col-span-2">
          <textarea rows={3} value={v.description} onChange={set('description')} className={INPUT} />
        </Field>
      </form>
    </Modal>
  )
}
