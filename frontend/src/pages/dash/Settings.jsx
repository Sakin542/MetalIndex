import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Settings as SettingsIcon, Save, Database, RotateCcw, Trash2, Download, CheckCircle2 } from 'lucide-react'
import { useDB, db } from '../../data/store.js'
import { USER_ROLES } from '../../data/reference.js'
import { updateUser } from '../../auth.js'
import { PANEL, INPUT, BTN, BTN_GHOST, BTN_DANGER, PageHeader, Field, download } from '../../components/dashboard/ui.jsx'

export default function Settings() {
  const d = useDB()
  const { user } = useOutletContext()
  const [v, setV] = useState({ name: user.name, role: user.role, organization: user.organization || '' })
  const [saved, setSaved] = useState(false)
  const set = (k) => (e) => setV((s) => ({ ...s, [k]: e.target.value }))

  const saveProfile = (e) => {
    e.preventDefault()
    if (!v.name.trim()) return
    updateUser({ ...v, name: v.name.trim() })
    setSaved(true)
    setTimeout(() => setSaved(false), 2000)
  }

  const counts = [
    ['Projects', d.projects.length],
    ['Sampling sites', d.sites.length],
    ['Samples', d.samples.length],
    ['Lab results', d.measurements.length],
    ['Team members', d.users.length + 1],
  ]

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={SettingsIcon} title="Settings" desc="Your profile and the data stored in this browser." />

      <div className="grid gap-5 lg:grid-cols-2">
        <form onSubmit={saveProfile} className={`${PANEL} space-y-3.5 p-5`}>
          <h2 className="font-display text-[16px] font-semibold text-ink">Profile</h2>
          <Field label="Full name" required error={!v.name.trim() && 'Enter your name.'}>
            <input value={v.name} onChange={set('name')} className={INPUT} />
          </Field>
          <Field label="Email" hint="Your sign-in email can be changed once the API is connected.">
            <input value={user.email} disabled className={INPUT} />
          </Field>
          <Field label="Role">
            <select value={v.role} onChange={set('role')} className={INPUT}>
              {USER_ROLES.map((r) => (
                <option key={r}>{r}</option>
              ))}
            </select>
          </Field>
          <Field label="Organization / Institution">
            <input value={v.organization} onChange={set('organization')} className={INPUT} />
          </Field>
          <button type="submit" className={BTN}>
            {saved ? <CheckCircle2 className="h-4 w-4" /> : <Save className="h-4 w-4" />} {saved ? 'Saved' : 'Save profile'}
          </button>
        </form>

        <section className={`${PANEL} space-y-4 p-5`}>
          <h2 className="flex items-center gap-2 font-display text-[16px] font-semibold text-ink">
            <Database className="h-4.5 w-4.5" /> Data
          </h2>
          <p className="text-[13px] text-ink/65">
            Until the Laravel API is connected, everything is saved in this browser only.{' '}
            {d.sample && <strong className="text-[#9a5b22]">You are using the built-in sample dataset.</strong>}
          </p>
          <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
            {counts.map(([k, n]) => (
              <div key={k} className="rounded-xl bg-mint/60 px-3 py-2">
                <dt className="text-[11.5px] text-ink/60">{k}</dt>
                <dd className="font-display text-[20px] font-bold text-ink">{n}</dd>
              </div>
            ))}
          </dl>
          <div className="flex flex-wrap gap-2 pt-1">
            <button
              type="button"
              className={BTN_GHOST}
              onClick={() => download('metalindex-backup.json', JSON.stringify({ ...d, exportedAt: new Date().toISOString() }, null, 2), 'application/json')}
            >
              <Download className="h-4 w-4" /> Export backup
            </button>
            <button type="button" className={BTN_GHOST} onClick={() => window.confirm('Replace all data with the built-in sample dataset?') && db.restoreSample()}>
              <RotateCcw className="h-4 w-4" /> Restore sample data
            </button>
            <button type="button" className={BTN_DANGER} onClick={() => window.confirm('Delete all projects, sites, samples and results from this browser? This cannot be undone.') && db.clear()}>
              <Trash2 className="h-4 w-4" /> Clear all data
            </button>
          </div>
        </section>
      </div>
    </div>
  )
}
