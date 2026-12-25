import { useCallback, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Building2, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { Badge, BTN, DataTable, Empty, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, StatusBadge } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import OrganizationFields, { organizationBody, organizationValues } from '../../components/organization/OrganizationFields.jsx'
import { ORG_STATUS, ORG_TYPES } from '../../lib/organizations.js'

/** All organizations, for platform administrators. */
export default function OrganizationsPage() {
  const { user } = useOutletContext()
  const navigate = useNavigate()
  const [params, setParams] = useListParams({ search: '', type: '', status: '', owner: '' })
  const request = useApi('/organizations', params)
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [creating, setCreating] = useState(false)

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Building2} title="Organizations" desc="Universities, laboratories and agencies that use MetalIndex.">
        {can(user, 'organizations.create') && (
          <button type="button" className={BTN} onClick={() => setCreating(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New organization</button>
        )}
      </PageHeader>
      <section className={PANEL} aria-label="Organizations">
        <div className="flex flex-wrap items-center gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Name or short code" />
          <select aria-label="Type" value={params.type} onChange={(e) => setParams({ type: e.target.value })} className={`${INPUT} sm:w-44`}>
            <option value="">All types</option>
            <Options list={ORG_TYPES} />
          </select>
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <option value="">All statuses</option>
            <Options list={Object.entries(ORG_STATUS).map(([value, [label]]) => [value, label])} />
          </select>
          <label className="flex items-center gap-2 px-1 text-[13px] text-ink">
            <input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={params.owner === 'missing'} onChange={(e) => setParams({ owner: e.target.checked ? 'missing' : '' })} />
            Without an Owner
          </label>
        </div>
        <Loadable request={request} empty={<Empty icon={Building2} title="No organizations found">Change the filters or create a new organization.</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-260">
                <thead className="border-b border-ink/8">
                  <tr>{['Name', 'Short code', 'Type', 'Country', 'Members', 'Owner', 'Status'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((o) => (
                    <tr key={o.id}>
                      <td className={TD}><Link to={`/dashboard/organizations/${o.id}`} className="font-semibold text-[#0b7a86] hover:underline">{o.name}</Link></td>
                      <td className={TD}>{o.code}</td>
                      <td className={TD}>{o.organization_type_label}</td>
                      <td className={TD}>{o.country}</td>
                      <td className={TD}>{o.members_count}</td>
                      <td className={TD}>{o.has_owner ? 'Assigned' : <Badge tone="orange">No Owner</Badge>}</td>
                      <td className={TD}><StatusBadge map={ORG_STATUS} value={o.status} /></td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      {creating && (
        <FormDialog
          title="New organization"
          submitLabel="Create organization"
          wide
          initial={organizationValues()}
          send={(values) => api.post('/organizations', organizationBody(values, true))}
          onDone={({ data }) => navigate(`/dashboard/organizations/${data.organization.id}`)}
          onClose={() => setCreating(false)}
        >
          {(form) => <OrganizationFields form={form} withCode />}
        </FormDialog>
      )}
    </div>
  )
}
