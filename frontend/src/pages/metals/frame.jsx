import { useState } from 'react'
import { NavLink } from 'react-router-dom'
import { Archive, ArchiveRestore, BadgeCheck, Check, Star, Trash2 } from 'lucide-react'
import { api } from '../../lib/api.js'
import { METALS, metalName } from '../../lib/metals.js'
import { fmtTime, showUnit } from '../../lib/research.js'
import { BTN_GHOST, ICON_BTN, Modal } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable } from '../../components/access/ui.jsx'
import { useApi } from '../../hooks/useApi.js'

const TABS = [['All metals', METALS], ['Compare', `${METALS}/compare`], ['Saved groups', `${METALS}/groups`], ['Order', `${METALS}/order`]]
export const MetalTabs = () => (
  <nav aria-label="Metals" className="flex gap-1 overflow-x-auto border-b border-ink/12 print:hidden">
    {TABS.map(([label, to]) => <NavLink key={to} to={to} end className={({ isActive }) => `whitespace-nowrap border-b-2 px-3.5 py-2 text-[13.5px] font-semibold focus-visible:-outline-offset-2 ${isActive ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/70 hover:text-ink'}`}>{label}</NavLink>)}
  </nav>
)

const ACTIONS = {
  accept: { label: 'Accept draft', icon: Check, title: (m) => `Accept ${metalName(m)}?`, text: ['Everybody in the organization can choose this metal then.', 'It stays “Not verified” until somebody confirms it.'] },
  verify: { label: 'Confirm', icon: BadgeCheck, title: (m) => `Confirm ${metalName(m)}?`, text: ['You have compared every value with its source.', 'It is shown as “Verified by organization” with your name. Any later change takes that away.'] },
  archive: { label: 'Archive', icon: Archive, danger: true, title: (m) => `Archive ${metalName(m)}?`, text: ['It cannot be chosen for anything new, and it leaves open lists at once.', 'Samples, results and reports that have it stay as they are.'] },
  restore: { label: 'Restore', icon: ArchiveRestore, title: (m) => `Restore ${metalName(m)}?`, text: ['It can be chosen again.'] },
  delete: { label: 'Delete', icon: Trash2, danger: true, title: (m) => `Delete ${metalName(m)}?`, text: ['This is only possible while nothing uses it.', 'Its history is kept.'] },
}
/** Buttons for what this person may do with a metal. names: which of them. path: of the API. small: only the icons, for a table. */
export function MetalActions({ metal, can = metal.can, names = Object.keys(ACTIONS), path = '/organization-metals', small = false, onDone }) {
  const [open, setOpen] = useState(null)
  const action = ACTIONS[open?.name]
  // The version that the person saw when they pressed the button, also when a newer one arrives while the dialog is open.
  const send = async (values) => {
    const body = { ...values, version: open.metal.version }
    const { data } = await (open.name === 'delete' ? api.delete(`${path}/${metal.id}`, { data: body }) : api.post(`${path}/${metal.id}/${open.name}`, body))
    setOpen(null)
    onDone(data, open.name)
  }
  return (
    <>
      {names.filter((name) => can[name]).map((name) => {
        const { label, icon: Icon } = ACTIONS[name]
        return <button key={name} type="button" className={small ? ICON_BTN : BTN_GHOST} title={small ? label : undefined} aria-label={`${label}: ${metalName(metal)}`} onClick={() => setOpen({ name, metal })}><Icon className="h-4 w-4" aria-hidden="true" /> {!small && label}</button>
      })}
      {open && <ConfirmDialog title={action.title(open.metal)} confirmLabel={action.label} danger={action.danger} consequences={action.text} reason={['archive', 'restore', 'delete'].includes(open.name) ? 'required' : 'optional'} onConfirm={send} onClose={() => setOpen(null)} />}
    </>
  )
}

/** Favourite of the organization. Everybody sees it; only who manages the settings changes it. */
export function Favourite({ metal, manages, onDone, onFail }) {
  const on = metal.settings.is_favourite
  const star = <Star className={`h-4.5 w-4.5 ${on ? 'fill-[#e0b91f] text-[#8a6d0a]' : 'text-ink/45'}`} aria-hidden="true" />
  if (!manages) return on ? <span role="img" aria-label="Favourite of your organization" title="Favourite of your organization">{star}</span> : null
  const flip = () => api.put(`/organization-metals/${metal.id}/settings`, { is_favourite: !on, version: metal.settings.version }).then(({ data }) => onDone(data), onFail)
  return <button type="button" className={ICON_BTN} aria-pressed={on} aria-label={`Favourite: ${metalName(metal)}`} title={on ? 'Remove from the favourites' : 'Make it a favourite of your organization'} onClick={flip}>{star}</button>
}

const DID = { created: 'Added', updated: 'Changed', accepted: 'Draft accepted', verified: 'Confirmed', archived: 'Archived', restored: 'Restored', deleted: 'Deleted', released: 'Values from the sources added' }
const STATES = { draft: 'Draft', active: 'Active', archived: 'Archived' }
function shown(value, field) {
  if (value === null || value === undefined || value === '') return 'Not set'
  if (field === 'state') return STATES[value] ?? value
  if (field === 'default_units') return Object.entries(value).map(([type, u]) => `${type.replace('_', ' ')}: ${showUnit(u.unit)}${u.basis ? ` ${u.basis} weight` : ''}`).join(', ') || 'Not set'
  if (typeof value !== 'object') return String(value)
  return (
    <>
      {value.value}{value.unit && ` ${value.unit}`}{value.note && <span className="block text-ink/75">{value.note}</span>}
      <span className="block text-[12px] text-ink/70">{[value.source_name, value.source_version].filter(Boolean).join(', ') || 'No source'}{value.checked_on && `, checked ${value.checked_on}`}</span>
    </>
  )
}
/** Every version, the newest first. */
export function MetalHistory({ url, version, p }) {
  const request = useApi(url, { version }) // a new version of the metal loads it again
  return (
    <Loadable request={request} empty={<p className="p-5 text-[13px] text-ink/70">Nothing was changed yet.</p>}>
      {(versions) => (
        <ol className="divide-y divide-ink/8">
          {versions.map((v) => (
            <li key={v.version} className="px-4 py-3.5 text-[13px] text-ink sm:px-5">
              <p><strong>Version {v.version}: {DID[v.action] ?? v.action}</strong> <span className="text-ink/70">by {v.person}, {fmtTime(v.at, p)}</span></p>
              {v.reason && <p className="mt-0.5 wrap-anywhere">Reason: {v.reason}</p>}
              {v.changes.length > 0 && (
                <details className="mt-1.5">
                  <summary className="cursor-pointer font-semibold text-[#0b7a86]">{v.changes.length} {v.changes.length === 1 ? 'change' : 'changes'}</summary>
                  <dl className="mt-2 space-y-2.5">
                    {v.changes.map((c) => (
                      <div key={c.field}>
                        <dt className="font-semibold">{c.label}</dt>
                        <dd className="mt-0.5 grid gap-2 sm:grid-cols-2"><span className="rounded-lg bg-ink/4 px-2.5 py-1.5 wrap-anywhere"><span className="sr-only">Before: </span>{shown(c.old, c.field)}</span><span className="rounded-lg bg-mint px-2.5 py-1.5 wrap-anywhere"><span className="sr-only">After: </span>{shown(c.new, c.field)}</span></dd>
                      </div>
                    ))}
                  </dl>
                </details>
              )}
            </li>
          ))}
        </ol>
      )}
    </Loadable>
  )
}
export const HistoryDialog = ({ metal, url, p, onClose }) => <Modal title={`History of ${metalName(metal)}`} wide onClose={onClose}><MetalHistory url={url} version={metal.version} p={p} /></Modal>
