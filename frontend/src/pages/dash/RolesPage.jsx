import { Fragment, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Lock, RotateCcw, Save, ShieldCheck } from 'lucide-react'
import { refreshUser } from '../../auth.js'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { Badge, BTN, BTN_GHOST, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice } from '../../components/access/ui.jsx'

function Matrix({ data, editable, onSaved, onOutdated }) {
  // slug of a role -> Set of permissions the administrator is editing
  const [draft, setDraft] = useState({})
  const [search, setSearch] = useState('')
  const [dialog, setDialog] = useState(null) // { kind: 'save' | 'reset', role }
  const names = Object.fromEntries(data.groups.flatMap((g) => g.permissions.map((p) => [p.slug, p.name])))
  const held = (role) => draft[role.slug] ?? new Set(role.permissions)
  const diff = (role) => {
    const now = held(role)
    return { added: [...now].filter((p) => !role.permissions.includes(p)), removed: role.permissions.filter((p) => !now.has(p)) }
  }
  const isChanged = (role) => diff(role).added.length + diff(role).removed.length > 0

  const toggle = (role, slug) => {
    const next = new Set(held(role))
    if (!next.delete(slug)) next.add(slug)
    setDraft((d) => ({ ...d, [role.slug]: next }))
  }
  const forget = (role) => setDraft(({ [role.slug]: _drop, ...rest }) => rest)

  const term = search.trim().toLowerCase()
  const groups = data.groups
    .map((g) => ({ ...g, permissions: g.permissions.filter((p) => !term || `${p.name} ${p.slug} ${p.description} ${g.label}`.toLowerCase().includes(term)) }))
    .filter((g) => g.permissions.length)

  const { kind, role } = dialog ?? {}
  const changes = role && diff(role)

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-ink/8 p-4">
        <SearchBox value={search} onChange={setSearch} placeholder="Find a permission" />
        <p className="text-[12.5px] text-ink/60">Changes apply to the next click of every user with the role.</p>
      </div>
      <div className="max-h-[70vh] overflow-auto">
        <table className="dash-table dash-table-tall min-w-260 border-separate border-spacing-0 text-[13px] text-ink">
          <thead>
            <tr>
              <th scope="col" className="sticky left-0 top-0 z-20 min-w-36 sm:min-w-60 border-b border-ink/10 bg-white p-3 text-left align-bottom font-semibold">Permission</th>
              {data.roles.map((r) => (
                <th key={r.slug} scope="col" className="sticky top-0 z-10 min-w-32 border-b border-ink/10 bg-white p-3 text-center align-top font-semibold">
                  {r.name}
                  <span className="block text-[11.5px] font-normal text-ink/60">{r.users_count} {r.users_count === 1 ? 'user' : 'users'}{r.is_default ? '' : ' · customized'}</span>
                  {editable && (
                    <span className="mt-1.5 flex flex-col items-center gap-1">
                      {isChanged(r) && (
                        <>
                          <button type="button" className={`${BTN} px-2.5 py-1 text-[12px]`} onClick={() => setDialog({ kind: 'save', role: r })} aria-label={`Save changes for ${r.name}`}>
                            <Save className="h-3.5 w-3.5" aria-hidden="true" /> Save
                          </button>
                          <button type="button" className="text-[12px] font-semibold text-ink/60 hover:underline" onClick={() => forget(r)} aria-label={`Undo changes for ${r.name}`}>Undo</button>
                        </>
                      )}
                      {!isChanged(r) && !r.is_default && (
                        <button type="button" className={`${BTN_GHOST} px-2.5 py-1 text-[12px]`} onClick={() => setDialog({ kind: 'reset', role: r })} aria-label={`Reset ${r.name} to defaults`}>
                          <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" /> Reset
                        </button>
                      )}
                    </span>
                  )}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {groups.map((g) => (
              <Fragment key={g.key}>
                <tr>
                  <th scope="colgroup" colSpan={data.roles.length + 1} className="bg-mint/70 px-3 py-2 text-left text-[12px] font-semibold uppercase tracking-wide text-ink/70">{g.label}</th>
                </tr>
                {g.permissions.map((p) => (
                  <tr key={p.slug}>
                    <th scope="row" className="sticky left-0 z-10 border-b border-ink/6 bg-white px-3 py-2 text-left font-normal">
                      <span className="font-semibold">{p.name}</span>{' '}
                      <Badge tone={p.is_available ? 'green' : 'gray'}>{p.is_available ? 'Available now' : `Coming later · step ${p.available_in_step}`}</Badge>
                      <span className="hidden text-[12px] text-ink/60 sm:block">{p.description}</span>
                      <code className="hidden text-[11px] text-ink/60 sm:inline">{p.slug}</code>
                    </th>
                    {data.roles.map((r) => {
                      const locked = r.locked_on.includes(p.slug) || r.locked_off.includes(p.slug)
                      const on = held(r).has(p.slug)
                      const changed = on !== r.permissions.includes(p.slug)
                      return (
                        <td key={r.slug} className={`border-b border-ink/6 text-center ${changed ? 'bg-[#fdf6d8]' : ''}`}>
                          <span className="inline-flex items-center gap-1">
                            <input
                              type="checkbox"
                              checked={on}
                              disabled={!editable || locked}
                              onChange={() => toggle(r, p.slug)}
                              aria-label={`${p.name}: ${r.name}`}
                              className="h-4.5 w-4.5 accent-leaf-600"
                            />
                            {editable && locked && <Lock className="h-3 w-3 text-ink/40" role="img" aria-label="Cannot be changed" />}
                          </span>
                        </td>
                      )
                    })}
                  </tr>
                ))}
              </Fragment>
            ))}
          </tbody>
        </table>
        {groups.length === 0 && <p className="p-8 text-center text-[13px] text-ink/60">No permission matches your search.</p>}
      </div>

      {dialog && (
        <ConfirmDialog
          title={kind === 'save' ? `Change permissions of ${role.name}?` : `Reset ${role.name} to defaults?`}
          confirmLabel={kind === 'save' ? 'Save permissions' : 'Reset role'}
          danger={kind === 'reset' || changes.removed.length > 0}
          reason="optional"
          password
          consequences={[
            `This affects ${role.users_count} ${role.users_count === 1 ? 'user' : 'users'}, starting with their next click.`,
            ...(kind === 'save'
              ? [changes.added.length > 0 && `They can now: ${changes.added.map((p) => names[p]).join(', ')}.`, changes.removed.length > 0 && `They can no longer: ${changes.removed.map((p) => names[p]).join(', ')}.`]
              : ['All your changes to this role are replaced by the original permissions.']),
          ]}
          onConfirm={async (values) => {
            let body
            try {
              const response =
                kind === 'save'
                  ? await api.put(`/roles/${role.slug}/permissions`, { permissions: [...held(role)], loaded_permissions: role.permissions, ...values })
                  : await api.post(`/roles/${role.slug}/reset`, values)
              body = response.data
            } catch (err) {
              if (err.response?.status !== 409) throw err
              // Another administrator was faster: start again from the current state.
              setDialog(null)
              forget(role)
              onOutdated(apiError(err).message)
              return
            }
            setDialog(null)
            forget(role)
            onSaved(body.message)
          }}
          onClose={() => setDialog(null)}
        />
      )}
    </>
  )
}

export default function RolesPage() {
  const { user } = useOutletContext()
  const request = useApi('/roles')
  const [result, setResult] = useState({ ok: true, message: '' })

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ShieldCheck} title="Roles & permissions" desc="What each role may do." />
      <Notice ok={result.ok}>{result.message}</Notice>
      <section className={PANEL} aria-label="Permission matrix">
        <Loadable request={request}>
          {(data) => (
            <Matrix
              data={data}
              editable={can(user, 'roles.update')}
              onOutdated={(m) => {
                setResult({ ok: false, message: m })
                request.reload()
              }}
              onSaved={(m) => {
                setResult({ ok: true, message: m })
                request.reload()
                refreshUser().catch(() => {}) // my own menu may have changed
              }}
            />
          )}
        </Loadable>
      </section>
    </div>
  )
}
