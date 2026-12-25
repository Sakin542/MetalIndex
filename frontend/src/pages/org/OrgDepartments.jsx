import { useCallback, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Building2, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { BTN, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, StatusBadge } from '../../components/access/ui.jsx'
import { FormDialog, MemberField, Options } from '../../components/organization/parts.jsx'
import { GROUP_STATUS, orgCan } from '../../lib/organizations.js'

/** Creates (no department) or edits. */
export function DepartmentDialog({ org, department, onDone, onClose }) {
  const url = `/organizations/${org.id}/departments`
  const head = department?.head && { id: department.head.member_id, name: department.head.name }
  return (
    <FormDialog
      title={department ? 'Edit department' : 'New department'} submitLabel={department ? 'Save' : 'Create department'}
      initial={{ name: department?.name ?? '', code: department?.code ?? '', description: department?.description ?? '', head_member_id: head?.id ?? null }}
      send={(values) => (department ? api.put(`${url}/${department.id}`, values) : api.post(url, values))} onDone={onDone} onClose={onClose}
    >
      {({ values, errors, bind, set }) => (
        <>
          <Field label="Name" required error={errors.name}><input type="text" maxLength={255} {...bind('name')} /></Field>
          <Field label="Code" required error={errors.code} hint="Unique inside the organization, e.g. WATER."><input type="text" maxLength={20} autoComplete="off" {...bind('code')} className={`${INPUT} uppercase`} /></Field>
          <Field label="Description" error={errors.description}><textarea rows={3} maxLength={2000} {...bind('description')} /></Field>
          <MemberField orgId={org.id} label="Head" value={values.head_member_id} current={head} onChange={(id) => set('head_member_id', id)} error={errors.head_member_id} hint="The head manages the teams of this department." />
        </>
      )}
    </FormDialog>
  )
}

export default function OrgDepartments() {
  const { org } = useOutletContext()
  const navigate = useNavigate()
  const [params, setParams] = useListParams({ search: '', status: 'active' })
  const request = useApi(`/organizations/${org.id}/departments`, { ...params, status: params.status === 'all' ? '' : params.status })
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [creating, setCreating] = useState(false)

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Building2} title="Departments" desc="How the organization is divided.">
        {orgCan(org, 'departments.manage') && <button type="button" className={BTN} onClick={() => setCreating(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New department</button>}
      </PageHeader>
      <section className={PANEL} aria-label="Departments">
        <div className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Department name" />
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <Options list={[['active', 'Active'], ['archived', 'Archived'], ['all', 'All']]} />
          </select>
        </div>
        <Loadable request={request} empty={<Empty icon={Building2} title={params.search || params.status !== 'active' ? 'No departments found' : 'No departments yet'} />}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-220">
                <thead className="border-b border-ink/8"><tr>{['Name', 'Code', 'Head', 'Members', 'Teams', 'Status'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((d) => (
                    <tr key={d.id}>
                      <td className={TD}><Link to={String(d.id)} className="font-semibold text-[#0b7a86] hover:underline">{d.name}</Link></td>
                      <td className={TD}>{d.code}</td>
                      <td className={TD}>{d.head?.name ?? '–'}</td>
                      <td className={TD}>{d.members_count}</td>
                      <td className={TD}>{d.teams_count}</td>
                      <td className={TD}><StatusBadge map={GROUP_STATUS} value={d.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      {creating && <DepartmentDialog org={org} onDone={({ data }) => navigate(String(data.department.id))} onClose={() => setCreating(false)} />}
    </div>
  )
}
