import { useState } from 'react'
import { Link, useOutletContext, useParams } from 'react-router-dom'
import { Archive, ArrowLeft, Building2, Microscope, Pencil, RotateCcw, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { BTN, BTN_GHOST, Empty, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Avatar, ConfirmDialog, Loadable, Notice, Pagination, Section, StatusBadge } from '../../components/access/ui.jsx'
import { RoleBadge } from '../../components/organization/parts.jsx'
import { GROUP_STATUS, orgCan } from '../../lib/organizations.js'
import { DepartmentDialog } from './OrgDepartments.jsx'

export function BackLink({ to, children }) {
  return <Link to={to} className="inline-flex items-center gap-1 text-[13px] font-semibold text-[#0b7a86] hover:underline"><ArrowLeft className="h-4 w-4" aria-hidden="true" /> {children}</Link>
}

function DepartmentMembers({ org, id }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/organizations/${org.id}/members`, { department: id, page })
  return (
    <Section icon={Users} title="Members">
      <Loadable request={request} empty={<Empty icon={Users} title="No members in this department" />}>
        {(rows) => (
          <ul className="divide-y divide-ink/6 px-5 pb-2 pt-1">
            {rows.map((m) => (
              <li key={m.id} className="flex items-center gap-2.5 py-2.5 text-[13px] text-ink"><Avatar name={m.name} /><span className="min-w-0 flex-1 font-semibold">{m.name}</span><RoleBadge role={m.role} /></li>
            ))}
          </ul>
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={setPage} />
    </Section>
  )
}

function DepartmentTeams({ org, id }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/organizations/${org.id}/teams`, { department: id, page })
  return (
    <Section icon={Microscope} title="Research teams">
      <Loadable request={request} empty={<Empty icon={Microscope} title="No teams in this department" />}>
        {(rows) => (
          <ul className="divide-y divide-ink/6 px-5 pb-2 pt-1">
            {rows.map((t) => (
              <li key={t.id} className="flex items-center gap-2.5 py-2.5 text-[13px] text-ink">
                <span className="min-w-0 flex-1">
                  <Link to={`/dashboard/organizations/${org.id}/teams/${t.id}`} className="font-semibold text-[#0b7a86] hover:underline">{t.name}</Link>
                  <span className="block text-[12px] text-ink/60">{t.leader ? `Led by ${t.leader.name}` : 'No leader'}</span>
                </span>
                <StatusBadge map={GROUP_STATUS} value={t.status} />
              </li>
            ))}
          </ul>
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={setPage} />
    </Section>
  )
}

export default function OrgDepartment() {
  const { org, reloadOrg } = useOutletContext()
  const { id } = useParams()
  const url = `/organizations/${org.id}/departments/${id}`
  const request = useApi(url)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const manages = orgCan(org, 'departments.manage')
  const close = () => setDialog(null)
  const done = ({ message: text }) => {
    close()
    setMessage(text)
    request.reload()
    reloadOrg()
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <BackLink to={`/dashboard/organizations/${org.id}/departments`}>Departments</BackLink>
      <Loadable request={request}>
        {({ department: d }) => (
          <div className="space-y-5">
            <PageHeader icon={Building2} title={d.name} desc={`${d.code} · ${d.head ? `Head: ${d.head.name}` : 'No head yet'}`}>
              {manages && d.status === 'active' && (
                <>
                  <button type="button" className={BTN_GHOST} onClick={() => setDialog('edit')}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>
                  <button type="button" className={BTN_GHOST} onClick={() => setDialog('archive')}><Archive className="h-4 w-4" aria-hidden="true" /> Archive</button>
                </>
              )}
              {manages && d.status === 'archived' && <button type="button" className={BTN} onClick={() => setDialog('restore')}><RotateCcw className="h-4 w-4" aria-hidden="true" /> Restore</button>}
            </PageHeader>
            <Notice ok>{message}</Notice>
            {d.status === 'archived' && <p><StatusBadge map={GROUP_STATUS} value="archived" /></p>}
            {d.description && <p className={`${PANEL} whitespace-pre-line p-4 text-[14px] text-ink/80 sm:px-5`}>{d.description}</p>}
            <div className="grid gap-5 xl:grid-cols-2">
              <DepartmentMembers key={`m${d.head?.member_id}`} org={org} id={d.id} />
              <DepartmentTeams org={org} id={d.id} />
            </div>
            {dialog === 'edit' && <DepartmentDialog org={org} department={d} onDone={done} onClose={close} />}
            {dialog === 'archive' && (
              <ConfirmDialog
                title={`Archive ${d.name}?`} confirmLabel="Archive" danger
                consequences={['It must have no members and no active teams. Move them first.', d.head && `${d.head.name} is no longer its head.`, 'You can restore it later.']}
                onConfirm={async () => done((await api.post(`${url}/archive`)).data)} onClose={close}
              />
            )}
            {dialog === 'restore' && <ConfirmDialog title={`Restore ${d.name}?`} confirmLabel="Restore" consequences={['Members and teams can be added again.']} onConfirm={async () => done((await api.post(`${url}/restore`)).data)} onClose={close} />}
          </div>
        )}
      </Loadable>
    </div>
  )
}
