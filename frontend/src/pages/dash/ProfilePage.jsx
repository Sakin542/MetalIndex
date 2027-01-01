import { useRef, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Camera, Loader2, Mail, SlidersHorizontal, Trash2, UserRound } from 'lucide-react'
import { cancelEmailChange, changeEmail, removePhoto, updateProfile, uploadPhoto } from '../../auth.js'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { Badge, BTN, BTN_GHOST, Field, INPUT, PageHeader } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, PasswordField, Section } from '../../components/access/ui.jsx'
import PhotoZoom from '../../components/access/PhotoZoom.jsx'
import RoleCard from '../../components/access/RoleCard.jsx'
import { Options, useForm } from '../../components/organization/parts.jsx'
import { DATE_FORMATS, LANGUAGES, NUMBER_FORMATS, SOIL_UNITS, TIMEZONES, WATER_UNITS } from '../../lib/organizations.js'
import ProfileForm from '../../components/access/ProfileForm.jsx'

const IDLE = { ok: false, message: '' }

function PhotoCard({ user }) {
  const input = useRef(null)
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(IDLE)

  const run = async (request) => {
    setBusy(true)
    setResult(IDLE)
    try {
      setResult({ ok: true, message: (await request()).message })
    } catch (err) {
      setResult({ ok: false, message: apiError(err).message })
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }
  const choose = (file) => {
    if (!file) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return setResult({ ok: false, message: 'The photo must be a JPG, PNG or WebP image.' })
    if (file.size > 2 * 1024 * 1024) return setResult({ ok: false, message: 'The photo must not be larger than 2 MB.' })
    return run(() => uploadPhoto(file))
  }

  return (
    <Section icon={Camera} title="Photo">
      <div className="flex flex-1 flex-col gap-3 p-4 sm:p-5">
        <div className="flex flex-1 flex-wrap items-center gap-5">
          <PhotoZoom name={user.name} photoUrl={user.photo_url} className="h-36 w-36 text-[42px]" onUse={async (file) => { setResult({ ok: true, message: (await uploadPhoto(file)).message }) }} />
          <div className="btn-row">
            <input ref={input} id="photo" type="file" accept="image/jpeg,image/png,image/webp" className="peer sr-only" onChange={(e) => choose(e.target.files[0])} disabled={busy} />
            <label htmlFor="photo" className={`${BTN_GHOST} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-leaf-600`}>
              {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Camera className="h-4 w-4" aria-hidden="true" />} {user.photo_url ? 'Change photo' : 'Upload photo'}
            </label>
            {user.photo_url && (
              <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(removePhoto)}>
                <Trash2 className="h-4 w-4" aria-hidden="true" /> Remove
              </button>
            )}
          </div>
        </div>
        <p className="text-[12px] text-ink/60">JPG, PNG or WebP, up to 2 MB. Seen by you and by administrators.</p>
        <Notice ok={result.ok}>{result.message}</Notice>
      </div>
    </Section>
  )
}

function EmailCard({ user }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState(IDLE)
  const [busy, setBusy] = useState(false)

  const run = async (request) => {
    setBusy(true)
    setErrors({})
    setResult(IDLE)
    try {
      setResult({ ok: true, message: (await request()).message })
      setEmail('')
      setPassword('')
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      if (!Object.keys(fields).length) setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Section icon={Mail} title="Email address">
      <form
        noValidate
        className="space-y-3.5 p-5 pt-3"
        onSubmit={(e) => {
          e.preventDefault()
          run(() => changeEmail({ email: email.trim(), current_password: password }))
        }}
      >
        <p className="break-all text-[13px] text-ink">
          {user.email} <Badge tone={user.emailVerified ? 'green' : 'yellow'}>{user.emailVerified ? 'Verified' : 'Not verified'}</Badge>
        </p>
        {user.pending_email && (
          <p className="rounded-xl bg-[#fdf6e6] px-3.5 py-2.5 text-[13px] text-[#8a5a1e]">
            Waiting for you to open the link sent to <strong className="break-all">{user.pending_email}</strong>.{' '}
            <button type="button" className="font-semibold underline" disabled={busy} onClick={() => run(cancelEmailChange)}>Cancel change</button>
          </p>
        )}
        <Field label="New email address" required error={errors.email} hint="We send a link to the new address. Until you open it, nothing changes.">
          <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} className={INPUT} />
        </Field>
        <PasswordField value={password} onChange={setPassword} error={errors.current_password} />
        <Notice ok={result.ok}>{result.message}</Notice>
        <button type="submit" className={BTN} disabled={busy || !email || !password}>Send confirmation link</button>
      </form>
    </Section>
  )
}

const DISPLAY = [
  ['timezone', 'Time zone', TIMEZONES], ['language', 'Language', LANGUAGES, 'The pages stay in English until the translation is ready.'], ['date_format', 'Date format', DATE_FORMATS], ['number_format', 'Number format', NUMBER_FORMATS],
  ['water_unit', 'Unit for water', WATER_UNITS], ['soil_sediment_unit', 'Unit for soil and sediment', SOIL_UNITS],
]

function DisplayForm({ preferences, onSaved }) {
  const [saved, setSaved] = useState('')
  const form = useForm(Object.fromEntries(DISPLAY.map(([key]) => [key, preferences[key] ?? ''])), (values) => {
    setSaved('')
    return api.put('/auth/preferences', Object.fromEntries(Object.entries(values).map(([key, value]) => [key, value || null])))
  }, ({ message }) => { setSaved(message); onSaved() })
  return (
    <form aria-label="Display" noValidate onSubmit={form.submit} className="space-y-3.5 p-5 pt-3">
      <div className="grid gap-3.5 sm:grid-cols-2">
        {DISPLAY.map(([key, label, list, hint]) => (
          <Field key={key} label={label} error={form.errors[key]} hint={hint}><select {...form.bind(key)}><option value="">As the organization</option><Options list={list} /></select></Field>
        ))}
      </div>
      <Notice>{form.failure}</Notice>
      <Notice ok>{saved}</Notice>
      <button type="submit" className={BTN} disabled={form.busy}>Save</button>
    </form>
  )
}

/** How dates, numbers and units are shown to this person, in every organization. */
function DisplayCard() {
  const request = useApi('/auth/preferences')
  const { workspace } = useOutletContext()
  return (
    <Section icon={SlidersHorizontal} title="Display">
      <Loadable request={request}>{(preferences) => <DisplayForm preferences={preferences} onSaved={workspace.reload} />}</Loadable>
    </Section>
  )
}

export default function ProfilePage() {
  const { user } = useOutletContext()
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={UserRound} title="My profile" desc="Your details, email address and role." />
      <div className="grid gap-5 xl:auto-rows-fr xl:grid-cols-2">
        <PhotoCard user={user} />
        <EmailCard user={user} />
        <Section icon={UserRound} title="Details">
          <div className="p-5 pt-3"><ProfileForm profile={user} onSave={updateProfile} /></div>
        </Section>
        <RoleCard user={user} />
      </div>
      {user.emailVerified && <DisplayCard />}
    </div>
  )
}
