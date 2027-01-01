import { useEffect, useId, useState } from 'react'
import { AlertCircle, ChevronLeft, ChevronRight, Loader2, RotateCcw } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { loadPhoto } from '../../lib/photos.js'
import { Badge, BTN, BTN_DANGER, BTN_GHOST, Empty, Field, INPUT, Modal, PANEL } from '../dashboard/ui.jsx'

export const initials = (name) =>
  String(name ?? '').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || 'U'

/** Photo or initials. Photos are private, so they are loaded through the API client. */
export function Avatar({ name, photoUrl, className = 'h-9 w-9 text-[12px]' }) {
  const [src, setSrc] = useState(null)

  useEffect(() => {
    setSrc(null)
    if (!photoUrl) return undefined
    let current = true
    loadPhoto(photoUrl).then((loaded) => current && setSrc(loaded))
    return () => {
      current = false
    }
  }, [photoUrl])

  // The photos in memory are cleared when the organization is set, also while this one is still being drawn.
  const again = () => loadPhoto(photoUrl).then((next) => setSrc((now) => (now !== src ? now : next === src ? null : next)))

  const shape = `${className} shrink-0 rounded-full`
  if (src) return <img src={src} alt="" onError={again} className={`${shape} object-cover`} />
  return (
    <span aria-hidden="true" className={`${shape} grid place-items-center bg-leaf-600 font-display font-bold text-white`}>
      {initials(name)}
    </span>
  )
}

/** Badge from a { value: [label, tone] } map (src/lib/access.js). */
export function StatusBadge({ map, value }) {
  const [label, tone] = map[value] ?? [value, 'gray']
  return <Badge tone={tone}>{label}</Badge>
}

/** One plain line after an action. Only a problem gets a colour and an icon. */
export function Notice({ ok = false, children, className = '' }) {
  if (!children) return null
  return (
    <p role={ok ? 'status' : 'alert'} className={`flex items-start gap-2 rounded-lg border bg-white px-3.5 py-2.5 text-[13px] leading-snug ${ok ? 'border-ink/15 text-ink' : 'border-red-300 text-red-700'} ${className}`}>
      {!ok && <AlertCircle className="mt-px h-4 w-4 shrink-0" aria-hidden="true" />}
      <span>{children}</span>
    </p>
  )
}

/** Loading, error and empty states around the content of a request (see useApi). */
export function Loadable({ request, empty, children }) {
  const { data, loading, error, reload } = request
  if (error) {
    return (
      <Empty icon={AlertCircle} title="This could not be loaded">
        <span role="alert">{error.message}</span>
        <button type="button" onClick={reload} className={`${BTN_GHOST} mx-auto mt-3 flex`}>
          <RotateCcw className="h-4 w-4" aria-hidden="true" /> Try again
        </button>
      </Empty>
    )
  }
  if (data === null) {
    return (
      <div role="status" aria-busy="true" className="space-y-2.5 p-4">
        <span className="sr-only">Loading…</span>
        {[0, 1, 2, 3].map((i) => (
          <div key={i} className="h-9 animate-pulse rounded-lg bg-ink/6" />
        ))}
      </div>
    )
  }
  if (Array.isArray(data) && data.length === 0 && empty) return empty
  return <div className={`flex min-w-0 flex-1 flex-col ${loading ? 'opacity-60 transition-opacity' : ''}`} aria-busy={loading}>{children(data)}</div>
}

export function Pagination({ meta, onPage }) {
  if (!meta || meta.total === 0) return null
  return (
    <nav aria-label="Pages" className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/65">
      <span>
        {meta.from ?? 0}–{meta.to ?? 0} of {meta.total}
      </span>
      <span className="flex items-center gap-2">
        <button type="button" className={BTN_GHOST} disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>
          <ChevronLeft className="h-4 w-4" aria-hidden="true" /> Previous
        </button>
        <span>
          Page {meta.current_page} of {meta.last_page}
        </span>
        <button type="button" className={BTN_GHOST} disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>
          Next <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </button>
      </span>
    </nav>
  )
}

export function PasswordField({ label = 'Your current password', value, onChange, error, hint, autoComplete = 'current-password' }) {
  return (
    <Field label={label} required error={error} hint={hint}>
      <input type="password" value={value} onChange={(e) => onChange(e.target.value)} autoComplete={autoComplete} className={INPUT} />
    </Field>
  )
}

/**
 * Asks before a change with consequences: says what will happen, optionally
 * collects a reason and the current password, and shows errors of the API.
 *
 * onConfirm({ reason, current_password }) must return the request promise.
 */
export function ConfirmDialog({ title, consequences, confirmLabel, danger = false, reason, password = false, disabled = false, children, onConfirm, onClose }) {
  const [values, setValues] = useState({ reason: '', current_password: '' })
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)
  const formId = useId()
  const set = (key) => (value) => {
    setValues((v) => ({ ...v, [key]: value }))
    setErrors(({ [key]: _drop, ...rest }) => rest)
  }
  const required = reason === 'required'

  const submit = async (e) => {
    e.preventDefault()
    e.stopPropagation() // a dialog can be open inside a form, which must not be sent too
    const missing = {}
    if (required && values.reason.trim().length < 3) missing.reason = 'Give a reason. It is kept in the activity log.'
    if (password && !values.current_password) missing.current_password = 'Enter your current password to confirm this change.'
    setErrors(missing)
    if (Object.keys(missing).length) return
    setBusy(true)
    setFailure('')
    try {
      await onConfirm({
        ...(reason && values.reason.trim() ? { reason: values.reason.trim() } : {}),
        ...(password ? { current_password: values.current_password } : {}),
      })
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      if (!fields.reason && !fields.current_password) setFailure(message)
      setBusy(false)
    }
  }

  return (
    <Modal
      title={title}
      onClose={busy ? () => {} : onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose} disabled={busy}>
            Cancel
          </button>
          <button type="submit" form={formId} className={`${danger ? BTN_DANGER : BTN} disabled:opacity-50`} disabled={busy || disabled}>
            {busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {confirmLabel}
          </button>
        </>
      }
    >
      <form id={formId} onSubmit={submit} noValidate className="space-y-3.5">
        <Notice>{failure}</Notice>
        {consequences && (
          <ul className={`list-disc space-y-1 rounded-xl py-3 pl-8 pr-4 text-[13px] text-ink ${danger ? 'bg-red-50' : 'bg-mint/70'}`}>
            {consequences.filter(Boolean).map((text) => (
              <li key={text}>{text}</li>
            ))}
          </ul>
        )}
        {children}
        {reason && (
          <Field label="Reason" required={required} error={errors.reason} hint="Kept in the activity log.">
            <textarea rows={2} maxLength={500} value={values.reason} onChange={(e) => set('reason')(e.target.value)} className={INPUT} />
          </Field>
        )}
        {password && <PasswordField value={values.current_password} onChange={set('current_password')} error={errors.current_password} />}
      </form>
    </Modal>
  )
}

export function Section({ icon: Icon, title, action, children, className = '' }) {
  return (
    <section className={`${PANEL} flex min-w-0 flex-col overflow-hidden ${className}`}>
      <div className="flex min-h-13 flex-wrap items-center justify-between gap-2 border-b border-ink/10 px-4 py-2.5 sm:px-5">
        <h2 className="flex items-center gap-2.5 font-display text-[16px] font-semibold text-ink">
          {Icon && <Icon className="h-4.5 w-4.5 shrink-0 text-ink/60" aria-hidden="true" />} {title}
        </h2>
        {action}
      </div>
      {children}
    </section>
  )
}

const EVENT_TONE = [
  [/suspend|deactivat|cancel|reject|fail/, 'bg-[#f2702f]'],
  [/remov|archiv|delet|left|leave/, 'bg-red-500'],
  [/creat|add|join|accept|restor|reactivat|activat|approv|assign/, 'bg-leaf-500'],
]

/** Activity log entries on a line. render(entry) returns the text below the description. */
export function Timeline({ entries, render }) {
  return (
    <ol className="flex-1 px-4 pb-3 pt-4 sm:px-5">
      {entries.map((e, i) => (
        <li key={e.id} className="relative pb-3.5 pl-6 text-[13px] text-ink">
          {i < entries.length - 1 && <span className="absolute bottom-0 left-[5px] top-3 w-0.5 bg-ink/10" aria-hidden="true" />}
          <span className={`absolute left-0 top-1 h-3 w-3 rounded-full ring-3 ring-white ${EVENT_TONE.find(([pattern]) => pattern.test(e.action ?? ''))?.[1] ?? 'bg-[#2a93d8]'}`} aria-hidden="true" />
          <span className="font-medium wrap-anywhere">{e.description}</span>
          {render(e)}
        </li>
      ))}
    </ol>
  )
}

/** Downloads a file made by the API; the server decides the name and logs the export. */
export async function downloadFromApi(url, params, fallbackName) {
  const response = await api
    .get(url, { params: Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v != null)), responseType: 'blob', timeout: 120000 })
    .catch(async (err) => {
      // The error body arrives as a blob too.
      if (err.response?.data instanceof Blob) {
        try {
          err.response.data = JSON.parse(await err.response.data.text())
        } catch {
          err.response.data = null
        }
      }
      throw err
    })
  const href = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = href
  link.download = /filename="?([^";]+)/.exec(response.headers['content-disposition'] ?? '')?.[1] ?? fallbackName
  link.click()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}
