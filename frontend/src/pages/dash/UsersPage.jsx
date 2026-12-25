import { useCallback, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { ArrowDown, ArrowUp, ArrowUpDown, Download, Loader2, MailPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { can, formatDate, ROLES, USER_STATUS } from '../../lib/access.js'
import { BTN, BTN_GHOST, DataTable, Empty, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Avatar, downloadFromApi, Loadable, Notice, Pagination, StatusBadge } from '../../components/access/ui.jsx'

const DEFAULTS = { search: '', role: '', status: '', sort: 'created_at', direction: 'desc' }

function SortHeader({ column, params, onSort, children }) {
  const active = params.sort === column
  const Icon = !active ? ArrowUpDown : params.direction === 'asc' ? ArrowUp : ArrowDown
  return (
    <th scope="col" className={TH} aria-sort={active ? (params.direction === 'asc' ? 'ascending' : 'descending') : 'none'}>
      <button
        type="button"
        onClick={() => onSort({ sort: column, direction: active && params.direction === 'asc' ? 'desc' : 'asc' })}
        className="inline-flex items-center gap-1 rounded uppercase hover:text-ink"
      >
        {children} <Icon className="h-3 w-3" aria-hidden="true" />
      </button>
    </th>
  )
}

export default function UsersPage() {
  const { user } = useOutletContext()
  const [params, setParams] = useListParams(DEFAULTS)
  const request = useApi('/users', params)
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [exporting, setExporting] = useState(false)
  const [failure, setFailure] = useState('')

  const exportCsv = async () => {
    setExporting(true)
    setFailure('')
    try {
      const { page: _page, ...filters } = params
      await downloadFromApi('/users/export', filters, 'metalindex-users.csv')
    } catch (err) {
      setFailure(apiError(err).message)
    } finally {
      setExporting(false)
    }
  }

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Users} title="Users" desc="Everyone with a MetalIndex account.">
        {can(user, 'users.export') && (
          <button type="button" className={BTN_GHOST} onClick={exportCsv} disabled={exporting}>
            {exporting ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Download className="h-4 w-4" aria-hidden="true" />} Export CSV
          </button>
        )}
        {can(user, 'users.invite') && (
          <Link to="/dashboard/invitations?new=1" className={BTN}>
            <MailPlus className="h-4 w-4" aria-hidden="true" /> Invite user
          </Link>
        )}
      </PageHeader>
      <Notice>{failure}</Notice>

      <section className={PANEL} aria-label="User list">
        <div className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Name, email or institution" />
          <select aria-label="Role" value={params.role} onChange={(e) => setParams({ role: e.target.value })} className={`${INPUT} sm:w-48`}>
            <option value="">All roles</option>
            {ROLES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
          </select>
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <option value="">All statuses</option>
            {Object.entries(USER_STATUS).map(([value, [label]]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <Loadable request={request} empty={<Empty icon={Users} title="No users found">Change the search or the filters.</Empty>}>
          {(users) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-230">
                <thead className="border-b border-ink/8">
                  <tr>
                    <SortHeader column="name" params={params} onSort={setParams}>Name</SortHeader>
                    <th scope="col" className={TH}>Institution</th>
                    <th scope="col" className={TH}>Role</th>
                    <SortHeader column="status" params={params} onSort={setParams}>Status</SortHeader>
                    <SortHeader column="last_login_at" params={params} onSort={setParams}>Last login</SortHeader>
                    <SortHeader column="created_at" params={params} onSort={setParams}>Created</SortHeader>
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {users.map((u) => (
                    <tr key={u.id} className="hover:bg-mint/40">
                      <td className={TD}>
                        <Link to={`/dashboard/users/${u.id}`} className="flex items-center gap-2.5 rounded-lg">
                          <Avatar name={u.name} photoUrl={u.photo_url} />
                          <span className="min-w-0">
                            <span className="block font-semibold text-ink hover:underline">{u.name}</span>
                            <span className="block text-[12px] text-ink/60">{u.email}</span>
                          </span>
                        </Link>
                      </td>
                      <td className={TD}>{u.organization || '–'}</td>
                      <td className={TD}>{u.role_label ?? '–'}</td>
                      <td className={TD}><StatusBadge map={USER_STATUS} value={u.status} /></td>
                      <td className={TD}>{u.last_login_at ? formatDate(u.last_login_at) : 'Never'}</td>
                      <td className={TD}>{formatDate(u.created_at, false)}</td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
    </div>
  )
}
