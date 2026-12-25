import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { ClipboardList, FlaskConical, FolderKanban, MapPin, Pencil, ShieldCheck, TestTube, Trash2, UserPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { fmtDay, MEMBER_ROLES } from '../../lib/research.js'
import { BTN_GHOST, Field, ICON_BTN, INPUT, PageHeader, StatRow } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details, RecordSelect } from '../../components/research/fields.jsx'
import { RecordForm, Status } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import Files from '../../components/research/Files.jsx'
import { PROJECTS } from './modules.jsx'

const ROLE_HINT = { manager: 'Changes the project, its people and approves.', researcher: 'Adds sites, samples, analyses and reports.', analyst: 'Enters laboratory results.', reviewer: 'Reads and reviews.', viewer: 'Reads.' }

function Members({ project }) {
  const request = useApi(`/projects/${project.id}/members`)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const manage = project.can.manage_members
  const done = (body) => {
    setDialog(null)
    setMessage(body.message)
    request.reload()
  }
  return (
    <Section icon={Users} title="People" action={manage && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'save' })}><UserPlus className="h-4 w-4" aria-hidden="true" /> Add person</button>}>
      <Notice ok className="m-4 mb-0">{message}</Notice>
      <Loadable request={request}>
        {(people) => (
          <ul className="divide-y divide-ink/8 px-4 sm:px-5">
            {people.map((m) => (
              <li key={m.id} className="flex items-center gap-2 py-2.5 text-[13.5px] text-ink">
                <span className="min-w-0 flex-1 wrap-anywhere">{m.name}</span>
                <span className="text-ink/70">{MEMBER_ROLES.find(([r]) => r === m.member_role)?.[1]}</span>
                {manage && (
                  <>
                    <button type="button" className={ICON_BTN} aria-label={`Change role of ${m.name}`} onClick={() => setDialog({ kind: 'save', member: m })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                    <button type="button" className={ICON_BTN} aria-label={`Remove ${m.name}`} onClick={() => setDialog({ kind: 'remove', member: m })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                  </>
                )}
              </li>
            ))}
          </ul>
        )}
      </Loadable>
      {dialog?.kind === 'save' && (
        <FormDialog
          title={dialog.member ? `Role of ${dialog.member.name}` : 'Add a person'} submitLabel="Save" initial={{ user_id: dialog.member?.id ?? null, member_role: dialog.member?.member_role ?? 'researcher' }}
          send={(values) => api.post(`/projects/${project.id}/members`, values)} onDone={done} onClose={() => setDialog(null)}
        >
          {({ values, errors, set, bind }) => (
            <>
              {!dialog.member && <PersonSelect project={project} value={values.user_id} error={errors.user_id} onChange={(id) => set('user_id', id)} />}
              <Field label="Role in this project" required error={errors.member_role} hint={ROLE_HINT[values.member_role]}><select {...bind('member_role')}><Options list={MEMBER_ROLES} /></select></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'remove' && (
        <ConfirmDialog
          title={`Remove ${dialog.member.name}?`} confirmLabel="Remove" danger consequences={['They no longer see this project and its data.', 'Their past work stays. Their open tasks become free.']}
          onConfirm={async () => done((await api.delete(`/projects/${project.id}/members/${dialog.member.id}`)).data)} onClose={() => setDialog(null)}
        />
      )}
    </Section>
  )
}

/** The first 50 names; the search asks for others. */
function PersonSelect({ project, value, onChange, error }) {
  const [search, setSearch] = useState('')
  return (
    <div className="space-y-1.5">
      <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search by name" aria-label="Search by name" className={INPUT} />
      <RecordSelect key={search} label="Person" required path={`/projects/${project.id}/candidates`} params={{ search }} name={(u) => u.name} value={value} onChange={onChange} error={error} hint="Active members of the organization who are not in the project yet." empty="Invite people to the organization first." />
    </div>
  )
}

function Progress({ id }) {
  const request = useApi(`/projects/${id}/progress`)
  return (
    <Loadable request={request}>
      {(g) => {
        const all = g.results.pending + g.results.signed_off + g.results.approved
        const to = (page) => `/dashboard/${page}?project_id=${id}`
        return (
          <StatRow
            items={[
              { icon: TestTube, label: 'Samples', value: g.samples, note: `${g.samples_received} at the laboratory, ${g.sites} sites`, to: to('samples') },
              { icon: FlaskConical, label: 'Results', value: all, note: `${g.results.approved} approved, ${g.results.signed_off} to review`, to: to('measurements') },
              { icon: ShieldCheck, label: 'Open QA/QC checks', value: g.qaqc_open, note: 'waiting for a review', to: to('qaqc') },
              { icon: ClipboardList, label: 'Open tasks', value: g.tasks.open, note: `${g.tasks.late} late, ${g.tasks.done} done`, to: to('tasks') },
            ]}
          />
        )
      }}
    </Loadable>
  )
}

const PARTS = [['Sampling sites', 'sampling-sites', MapPin, 'sampling_sites.view'], ['Samples', 'samples', TestTube, 'samples.view'], ['Measurements', 'measurements', FlaskConical, 'measurements.view'], ['Tasks', 'tasks', ClipboardList, 'projects.view']]

export default function ProjectPage() {
  const { id } = useParams()
  const { p, user } = useWorkspace()
  const request = useApi(`/projects/${id}`)
  const [editing, setEditing] = useState(false)
  return (
    <Loadable request={request}>
      {(project) => (
        <div className="space-y-5 p-4 sm:p-6">
          <PageHeader icon={FolderKanban} title={project.name} desc={project.project_code}>
            {PARTS.filter(([, , , permission]) => can(user, permission)).map(([label, path, Icon]) => <Link key={path} to={`/dashboard/${path}?project_id=${project.id}`} className={BTN_GHOST}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</Link>)}
            {project.can.update && <button type="button" className={BTN_GHOST} onClick={() => setEditing(true)}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
          </PageHeader>
          {can(user, 'projects.view_progress') && <Progress id={project.id} />}
          <div className="grid gap-5 xl:grid-cols-2">
            <Section icon={FolderKanban} title="About">
              <div className="px-4 pb-4 sm:px-5">
                <Details rows={[['Status', <Status key="s" value={project.status} />], ['Manager', project.manager?.name], ['Start', fmtDay(project.start_date, p)], ['End', fmtDay(project.end_date, p)], ['Description', project.description, true], ['Objectives', project.objectives, true]]} />
                <Files type="project" id={project.id} />
              </div>
            </Section>
            <Members project={project} />
          </div>
          {editing && <RecordForm config={PROJECTS} row={project} onDone={() => { setEditing(false); request.reload() }} onClose={() => setEditing(false)} />}
        </div>
      )}
    </Loadable>
  )
}
