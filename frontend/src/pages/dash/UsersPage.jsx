import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Users, UserPlus, Trash2 } from 'lucide-react'
import { useDB, db } from '../../data/store.js'
import { USER_ROLES } from '../../data/reference.js'
import { PANEL, INPUT, BTN, BTN_GHOST, ICON_BTN, TH, TD, Badge, PageHeader, Modal, Field, SearchBox, confirmDelete } from '../../components/dashboard/ui.jsx'

const ROLE_TONE = { Admin: 'red', Researcher: 'green', 'Laboratory Analyst': 'purple', 'Project Manager': 'blue', Reviewer: 'orange', Viewer: 'gray' }
const initials = (n) =>
  n
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0].toUpperCase())
    .join('')

export default function UsersPage() {
  const d = useDB()
  const { user } = useOutletContext()
  const [q, setQ] = useState('')
  const [adding, setAdding] = useState(false)
  const team = [{ id: 'me', ...user, you: true }, ...d.users].filter((u) => `${u.name} ${u.email} ${u.role}`.toLowerCase().includes(q.toLowerCase()))

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Users} title="Users" desc="Team members and their roles. Invitations are emailed once the API is connected.">
        <button type="button" className={BTN} onClick={() => setAdding(true)}>
          <UserPlus className="h-4 w-4" /> Add member
        </button>
      </PageHeader>

      <div className={PANEL}>
        <div className="border-b border-ink/8 p-4">
          <SearchBox value={q} onChange={setQ} placeholder="Search members" />
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-160">
            <thead>
              <tr className="border-b border-ink/8">
                <th className={TH}>Member</th>
                <th className={TH}>Organization</th>
                <th className={TH}>Role</th>
                <th className={TH}>
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {team.map((u) => (
                <tr key={u.id} className="border-b border-ink/6 last:border-0 hover:bg-mint/40">
                  <td className={TD}>
                    <div className="flex items-center gap-3">
                      <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-linear-to-br from-leaf-500 to-[#0b7a86] text-[12px] font-bold text-white">{initials(u.name) || '?'}</span>
                      <div>
                        <p className="font-semibold">
                          {u.name} {u.you && <span className="ml-1 rounded-full bg-mint px-2 py-0.5 text-[10.5px] font-semibold text-leaf-700">You</span>}
                        </p>
                        <p className="text-[12px] text-ink/55">{u.email}</p>
                      </div>
                    </div>
                  </td>
                  <td className={TD}>{u.organization || '—'}</td>
                  <td className={TD}>
                    {u.you ? (
                      <Badge tone={ROLE_TONE[u.role] || 'gray'}>{u.role}</Badge>
                    ) : (
                      <select value={u.role} onChange={(e) => db.update('users', u.id, { role: e.target.value })} className={`${INPUT} w-48 py-1.5`} aria-label={`Role for ${u.name}`}>
                        {USER_ROLES.map((r) => (
                          <option key={r}>{r}</option>
                        ))}
                      </select>
                    )}
                  </td>
                  <td className={`${TD} text-right`}>
                    {!u.you && (
                      <button type="button" className={`${ICON_BTN} hover:text-red-600`} aria-label={`Remove ${u.name}`} onClick={() => confirmDelete(`${u.name} from the team`) && db.remove('users', u.id)}>
                        <Trash2 className="h-4 w-4" />
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {adding && <MemberForm existing={[user, ...d.users]} onClose={() => setAdding(false)} />}
    </div>
  )
}

function MemberForm({ existing, onClose }) {
  const [v, setV] = useState({ name: '', email: '', role: 'Researcher', organization: '' })
  const [tried, setTried] = useState(false)
  const taken = existing.some((u) => u.email?.toLowerCase() === v.email.trim().toLowerCase())
  const errors = {
    name: !v.name.trim() && 'Enter a name.',
    email: !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email.trim()) ? 'Enter a valid email address.' : taken && 'This email is already on the team.',
  }
  const valid = !errors.name && !errors.email
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))

  const save = (e) => {
    e.preventDefault()
    setTried(true)
    if (!valid) return
    db.add('users', { ...v, name: v.name.trim(), email: v.email.trim() })
    onClose()
  }

  return (
    <Modal
      title="Add team member"
      onClose={onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose}>
            Cancel
          </button>
          <button type="submit" form="member-form" className={BTN}>
            Add member
          </button>
        </>
      }
    >
      <form id="member-form" onSubmit={save} noValidate className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Full name" required error={tried && errors.name}>
          <input value={v.name} onChange={set('name')} className={INPUT} />
        </Field>
        <Field label="Email" required error={tried && errors.email}>
          <input type="email" value={v.email} onChange={set('email')} className={INPUT} />
        </Field>
        <Field label="Role">
          <select value={v.role} onChange={set('role')} className={INPUT}>
            {USER_ROLES.map((r) => (
              <option key={r}>{r}</option>
            ))}
          </select>
        </Field>
        <Field label="Organization">
          <input value={v.organization} onChange={set('organization')} className={INPUT} />
        </Field>
      </form>
    </Modal>
  )
}
