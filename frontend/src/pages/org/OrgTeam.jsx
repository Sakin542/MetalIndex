import { useState } from 'react'
import { useOutletContext, useParams } from 'react-router-dom'
import { Archive, Crown, LogOut, Microscope, Pencil, RotateCcw, Trash2, UserPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { Badge, BTN, BTN_GHOST, Empty, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Avatar, ConfirmDialog, Loadable, Notice, Pagination, Section, StatusBadge } from '../../components/access/ui.jsx'
import { FormDialog, MemberField } from '../../components/organization/parts.jsx'
import { GROUP_STATUS } from '../../lib/organizations.js'
import { BackLink } from './OrgDepartment.jsx'
import { TeamDialog } from './OrgTeams.jsx'

function TeamView({ org, team, url, reload, reloadOrg }) {
  const [page, setPage] = useState(1)
  const members = useApi(`${url}/members`, { page })
  const [dialog, setDialog] = useState(null) // { kind, member }
  const [message, setMessage] = useState('')
  const active = team.status === 'active'
  const mayLeave = org.status === 'active'
  const close = () => setDialog(null)
  const done = ({ message: text }) => {
    close()
    setMessage(text)
    reload()
    members.reload()
    reloadOrg()
  }
  const run = (request) => async () => done((await request()).data)
  const { kind, member } = dialog ?? {}
  const small = `${BTN_GHOST} px-2.5 py-1.5 text-[12px]`

  return (
    <div className="space-y-5">
      <PageHeader icon={Microscope} title={team.name} desc={[team.leader ? `Led by ${team.leader.name}` : 'No leader', team.department?.name].filter(Boolean).join(' · ')}>
        {team.can_edit && active && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'edit' })}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
        {team.can_archive && active && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'archive' })}><Archive className="h-4 w-4" aria-hidden="true" /> Archive</button>}
        {team.can_archive && !active && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'restore' })}><RotateCcw className="h-4 w-4" aria-hidden="true" /> Restore</button>}
      </PageHeader>
      <Notice ok>{message}</Notice>
      {!active && <p><StatusBadge map={GROUP_STATUS} value={team.status} /></p>}
      {(team.research_focus || team.description) && (
        <div className={`${PANEL} space-y-2 p-4 text-[14px] text-ink/80 sm:px-5`}>
          {team.research_focus && <p><strong className="text-ink">Research focus:</strong> {team.research_focus}</p>}
          {team.description && <p className="whitespace-pre-line">{team.description}</p>}
        </div>
      )}
      <Section
        icon={Users} title="Team members"
        action={team.can_edit && active && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'add' })}><UserPlus className="h-4 w-4" aria-hidden="true" /> Add member</button>}
      >
        <Loadable request={members} empty={<Empty icon={Users} title="Nobody is in this team" />}>
          {(rows) => (
            <ul className="divide-y divide-ink/6 px-5 pb-2 pt-1">
              {rows.map((m) => (
                <li key={m.id} className="flex flex-wrap items-center gap-2.5 py-2.5 text-[13px] text-ink">
                  <Avatar name={m.name} />
                  <span className="min-w-0 flex-1 font-semibold">{m.name}{m.is_me && <span className="block text-[11.5px] font-normal text-leaf-700">This is you</span>}</span>
                  {m.team_role === 'leader' && <Badge tone="purple">Leader</Badge>}
                  {active && m.team_role !== 'leader' && (
                    <span className="flex gap-1.5">
                      {team.can_edit && m.status === 'active' && <button type="button" className={small} onClick={() => setDialog({ kind: 'leader', member: m })} aria-label={`Make ${m.name} the leader`}><Crown className="h-3.5 w-3.5" aria-hidden="true" /> Make leader</button>}
                      {m.is_me && mayLeave ? (
                        <button type="button" className={small} onClick={() => setDialog({ kind: 'remove', member: m })}><LogOut className="h-3.5 w-3.5" aria-hidden="true" /> Leave team</button>
                      ) : (
                        team.can_edit && <button type="button" className={small} onClick={() => setDialog({ kind: 'remove', member: m })} aria-label={`Remove ${m.name} from the team`}><Trash2 className="h-3.5 w-3.5" aria-hidden="true" /> Remove</button>
                      )}
                    </span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </Loadable>
        <Pagination meta={members.meta} onPage={setPage} />
      </Section>

      {kind === 'edit' && <TeamDialog org={org} team={team} onDone={done} onClose={close} />}
      {kind === 'add' && (
        <FormDialog title={`Add someone to ${team.name}`} submitLabel="Add" initial={{ member_id: null }} send={(values) => api.post(`${url}/members`, values)} onDone={done} onClose={close}>
          {({ values, errors, set }) => (
            <MemberField orgId={org.id} label="Member of the organization" required value={values.member_id} onChange={(id) => set('member_id', id)} error={errors.member_id} exclude={(m) => members.data?.some((t) => t.id === m.id)} />
          )}
        </FormDialog>
      )}
      {kind === 'leader' && (
        <ConfirmDialog
          title={`Make ${member.name} the leader?`} confirmLabel="Change leader"
          consequences={[`${member.name} can edit the team and choose its members.`, team.leader && `${team.leader.name} stays in the team as a member.`]}
          onConfirm={run(() => api.put(`${url}/leader`, { member_id: member.id }))} onClose={close}
        />
      )}
      {kind === 'remove' && (
        <ConfirmDialog
          title={member.is_me ? `Leave ${team.name}?` : `Remove ${member.name} from the team?`} confirmLabel={member.is_me ? 'Leave' : 'Remove'} danger
          consequences={[member.is_me ? 'You stay a member of the organization.' : 'They stay a member of the organization.']}
          onConfirm={run(() => api.delete(`${url}/members/${member.id}`))} onClose={close}
        />
      )}
      {kind === 'archive' && <ConfirmDialog title={`Archive ${team.name}?`} confirmLabel="Archive" danger consequences={['Nothing in the team can be changed until it is restored.', 'Its members and history are kept.']} onConfirm={run(() => api.post(`${url}/archive`))} onClose={close} />}
      {kind === 'restore' && (
        <FormDialog title={`Restore ${team.name}?`} submitLabel="Restore" initial={{ leader_member_id: null }} send={(values) => api.post(`${url}/restore`, values)} onDone={done} onClose={close}>
          {({ values, errors, set }) => (
            <MemberField orgId={org.id} label="New leader" value={values.leader_member_id} onChange={(id) => set('leader_member_id', id)} error={errors.leader_member_id} hint={team.leader ? `Leave empty to keep ${team.leader.name}.` : 'The previous leader is gone. Choose a new one.'} />
          )}
        </FormDialog>
      )}
    </div>
  )
}

export default function OrgTeam() {
  const { org, reloadOrg } = useOutletContext()
  const { id } = useParams()
  const url = `/organizations/${org.id}/teams/${id}`
  const request = useApi(url)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <BackLink to={`/dashboard/organizations/${org.id}/teams`}>Research teams</BackLink>
      <Loadable request={request}>{({ team }) => <TeamView org={org} team={team} url={url} reload={request.reload} reloadOrg={reloadOrg} />}</Loadable>
    </div>
  )
}
