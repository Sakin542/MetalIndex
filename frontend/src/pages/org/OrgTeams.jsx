import { useCallback, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Microscope, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { BTN, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, StatusBadge } from '../../components/access/ui.jsx'
import { DepartmentField, FormDialog, MemberField, Options } from '../../components/organization/parts.jsx'
import { GROUP_STATUS, orgCan } from '../../lib/organizations.js'

/** Creates (no team) or edits. The leader is chosen here only for a new team. */
export function TeamDialog({ org, team, onDone, onClose }) {
  const url = `/organizations/${org.id}/teams`
  const everyTeam = orgCan(org, 'teams.manage')
  // A Team Leader edits the details, but does not move the team to another department.
  const mayMove = !team || team.can_archive
  return (
    <FormDialog
      title={team ? 'Edit team' : 'New team'} submitLabel={team ? 'Save' : 'Create team'}
      initial={{
        name: team?.name ?? '', research_focus: team?.research_focus ?? '', description: team?.description ?? '',
        ...(mayMove ? { department_id: team ? team.department?.id ?? null : everyTeam ? null : org.head_of[0] ?? null } : {}),
        ...(team ? {} : { leader_member_id: null }),
      }}
      send={(values) => (team ? api.put(`${url}/${team.id}`, values) : api.post(url, values))} onDone={onDone} onClose={onClose}
    >
      {({ values, errors, bind, set }) => (
        <>
          <Field label="Name" required error={errors.name}><input type="text" maxLength={255} {...bind('name')} /></Field>
          <Field label="Research focus" error={errors.research_focus} hint="E.g. Lead and cadmium in river sediment."><input type="text" maxLength={255} {...bind('research_focus')} /></Field>
          <Field label="Description" error={errors.description}><textarea rows={3} maxLength={2000} {...bind('description')} /></Field>
          {mayMove && (
            <DepartmentField
              orgId={org.id} value={values.department_id} onChange={(id) => set('department_id', id)} error={errors.department_id}
              only={everyTeam ? undefined : org.head_of} required={!everyTeam} current={team?.department}
            />
          )}
          {!team && <MemberField orgId={org.id} label="Leader" required value={values.leader_member_id} onChange={(id) => set('leader_member_id', id)} error={errors.leader_member_id} />}
        </>
      )}
    </FormDialog>
  )
}

export default function OrgTeams() {
  const { org } = useOutletContext()
  const navigate = useNavigate()
  const [params, setParams] = useListParams({ search: '', status: 'active', department: '', mine: '' })
  const request = useApi(`/organizations/${org.id}/teams`, { ...params, status: params.status === 'all' ? '' : params.status })
  const departments = useApi(`/organizations/${org.id}/departments`, { per_page: 100 })
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [creating, setCreating] = useState(false)
  const filtered = params.search || params.department || params.mine || params.status !== 'active'

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Microscope} title="Research teams" desc="Groups that work on one research topic.">
        {org.can_create_teams && <button type="button" className={BTN} onClick={() => setCreating(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New team</button>}
      </PageHeader>
      <section className={PANEL} aria-label="Research teams">
        <div className="flex flex-wrap items-center gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Team name" />
          <select aria-label="Department" value={params.department} onChange={(e) => setParams({ department: e.target.value })} className={`${INPUT} sm:w-44`}>
            <option value="">All departments</option><Options list={(departments.data ?? []).map((d) => [d.id, d.name])} />
          </select>
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <Options list={[['active', 'Active'], ['archived', 'Archived'], ['all', 'All']]} />
          </select>
          {org.is_member && (
            <label className="flex items-center gap-2 px-1 text-[13px] text-ink">
              <input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={params.mine === '1'} onChange={(e) => setParams({ mine: e.target.checked ? '1' : '' })} /> My teams
            </label>
          )}
        </div>
        <Loadable request={request} empty={<Empty icon={Microscope} title={filtered ? 'No teams found' : 'No teams yet'} />}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-230">
                <thead className="border-b border-ink/8"><tr>{['Name', 'Research focus', 'Leader', 'Department', 'Members', 'Status'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((t) => (
                    <tr key={t.id}>
                      <td className={TD}><Link to={String(t.id)} className="font-semibold text-[#0b7a86] hover:underline">{t.name}</Link></td>
                      <td className={TD}>{t.research_focus ?? '–'}</td>
                      <td className={TD}>{t.leader?.name ?? '–'}</td>
                      <td className={TD}>{t.department?.name ?? '–'}</td>
                      <td className={TD}>{t.members_count}</td>
                      <td className={TD}><StatusBadge map={GROUP_STATUS} value={t.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      {creating && <TeamDialog org={org} onDone={({ data }) => navigate(String(data.team.id))} onClose={() => setCreating(false)} />}
    </div>
  )
}
