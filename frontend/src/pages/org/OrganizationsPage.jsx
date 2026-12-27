import { useCallback, useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Archive, Building2, Eye, Plus, RotateCcw, ShieldOff, UserPlus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { Badge, BTN, DataTable, Empty, Field, ICON_BTN, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, StatusBadge } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import OrganizationFields, { organizationBody, organizationValues } from '../../components/organization/OrganizationFields.jsx'
import { VisitDialog } from '../../components/organization/WorkspaceGate.jsx'
import { ORG_STATUS, ORG_TYPES } from '../../lib/organizations.js'

/** What a platform administrator can do with an organization without opening it. [key, icon, label, when(org, user, the ones they can open)] */
const ACTIONS = [
  ['owner', UserPlus, 'Assign Owner of', (o, user) => can(user, 'organizations.update') && !o.has_owner && o.status === 'active'],
  ['visit', Eye, 'Visit', (o, user, rows) => o.status !== 'suspended' && !rows.get(o.id)?.is_member && !rows.get(o.id)?.visit],
  ['suspend', ShieldOff, 'Suspend', (o, user) => can(user, 'organizations.update') && o.status === 'active'],
  ['archive', Archive, 'Archive', (o, user) => can(user, 'organizations.delete') && o.status !== 'archived'],
  ['restore', RotateCcw, 'Restore', (o, user) => can(user, 'organizations.delete') && o.status !== 'active'],
]
const DIALOG = {
  suspend: { danger: true, reason: 'required', consequences: ['Nobody can open it, not even its members, until you restore it.', 'Nothing is deleted.'] },
  archive: { danger: true, reason: 'optional', password: true, consequences: ['The organization becomes read-only for its members.', 'All data is kept. An administrator can restore it.'] },
  restore: { consequences: ['Members can work in it again with the roles they had.'] },
}

/** All organizations, for platform administrators. */
export default function OrganizationsPage() {
  const { user, organizations } = useOutletContext()
  const navigate = useNavigate()
  const [params, setParams] = useListParams({ search: '', type: '', status: '', owner: '' })
  const request = useApi('/organizations', params)
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [creating, setCreating] = useState(false)
  const [pending, setPending] = useState(null) // { action, org }
  const [result, setResult] = useState({ ok: true, message: '' })
  const visited = organizations.data?.support_visit?.organization
  const open = new Map([...(organizations.data?.organizations ?? []), ...(visited ? [{ ...visited, visit: true }] : [])].map((o) => [o.id, o]))
  const { action, org } = pending ?? {}
  const done = ({ message, data }) => {
    setPending(null)
    setCreating(false)
    setResult({ ok: data?.email_sent !== false, message })
    request.reload()
    organizations.reload()
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Building2} title="Organizations" desc="Universities, laboratories and agencies that use MetalIndex.">
        {can(user, 'organizations.create') && (
          <button type="button" className={BTN} onClick={() => setCreating(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New organization</button>
        )}
      </PageHeader>
      <Notice ok={result.ok}>{result.message}</Notice>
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
                  <tr>{['Name', 'Short code', 'Type', 'Country', 'Members', 'Owner', 'Status', 'Actions'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((o) => (
                    <tr key={o.id}>
                      <td className={TD}>{open.has(o.id) ? <Link to={`/dashboard/organizations/${o.id}`} className="font-semibold text-[#0b7a86] hover:underline">{o.name}</Link> : <span className="font-semibold">{o.name}</span>}</td>
                      <td className={TD}>{o.code}</td>
                      <td className={TD}>{o.organization_type_label}</td>
                      <td className={TD}>{o.country}</td>
                      <td className={TD}>{o.members_count}</td>
                      <td className={TD}>{o.has_owner ? 'Assigned' : <Badge tone="orange">No Owner</Badge>}</td>
                      <td className={TD}><StatusBadge map={ORG_STATUS} value={o.status} /></td>
                      <td className={TD}>
                        <span className="flex gap-1">
                          {ACTIONS.filter(([, , , when]) => when(o, user, open)).map(([key, Icon, label]) => (
                            <button key={key} type="button" className={ICON_BTN} title={label.replace(' of', '')} aria-label={`${label} ${o.name}`} onClick={() => setPending({ action: key, org: o })}><Icon className="h-4 w-4" aria-hidden="true" /></button>
                          ))}
                        </span>
                      </td>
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
          onDone={done}
          onClose={() => setCreating(false)}
        >
          {(form) => <OrganizationFields form={form} withCode />}
        </FormDialog>
      )}
      {action === 'visit' && <VisitDialog organization={org} onDone={() => { organizations.reload(); navigate('/dashboard') }} onClose={() => setPending(null)} />}
      {action === 'owner' && (
        <FormDialog title={`Assign an Owner of ${org.name}`} submitLabel="Assign Owner" initial={{ email: '' }} send={(values) => api.post(`/organizations/${org.id}/owner`, { email: values.email.trim() })} onDone={done} onClose={() => setPending(null)}>
          {({ bind, errors }) => (
            <>
              <p className="text-[13px] text-ink/70">A member becomes Owner at once. Anybody else gets an invitation and becomes Owner after accepting it.</p>
              <Field label="Email address" required error={errors.email}><input type="email" autoComplete="off" {...bind('email')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {DIALOG[action] && (
        <ConfirmDialog
          {...DIALOG[action]} title={`${action[0].toUpperCase()}${action.slice(1)} ${org.name}?`} confirmLabel={`${action[0].toUpperCase()}${action.slice(1)}`}
          onConfirm={async (values) => done((await api.post(`/organizations/${org.id}/${action}`, values)).data)} onClose={() => setPending(null)}
        />
      )}
    </div>
  )
}
