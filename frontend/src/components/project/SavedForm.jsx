import { useEffect, useRef, useState } from 'react'
import { useBlocker } from 'react-router-dom'
import { Loader2 } from 'lucide-react'
import { ConfirmDialog, Notice } from '../access/ui.jsx'
import { useForm } from '../organization/parts.jsx'
import { BTN, BTN_GHOST } from '../dashboard/ui.jsx'

/** Asks before somebody leaves with unsaved changes. A page that saved first navigates with { state: { saved: true } }. */
export function LeaveGuard({ dirty }) {
  const blocker = useBlocker(({ currentLocation: from, nextLocation: to }) => dirty && !to.state?.saved && from.pathname + from.search !== to.pathname + to.search)
  useEffect(() => {
    if (!dirty) return undefined
    const ask = (e) => e.preventDefault()
    window.addEventListener('beforeunload', ask)
    return () => window.removeEventListener('beforeunload', ask)
  }, [dirty])
  if (blocker.state !== 'blocked') return null
  return <ConfirmDialog title="Leave without saving?" consequences={['The changes on this page are lost.']} confirmLabel="Leave" danger onConfirm={async () => blocker.proceed()} onClose={() => blocker.reset()} />
}

/**
 * A form on a page: warns before leaving, and when somebody else saved in the meantime.
 * send(values) returns the request; onSaved(body, button) gets the button that was used.
 * buttons: [[key, label], …], the first one is the main one. onReload loads the newest version.
 * extra: something outside the values would be lost too, e.g. chosen photos.
 */
export default function SavedForm({ initial, send, onSaved, buttons = [['save', 'Save']], onCancel, onReload, extra = false, children }) {
  const [start] = useState(initial)
  const [conflict, setConflict] = useState(false)
  const button = useRef(buttons[0][0])
  const form = useForm(start, (values) => {
    setConflict(false)
    return send(values).catch((err) => {
      setConflict(err.response?.data?.code === 'edit_conflict')
      throw err
    })
  }, (body) => onSaved(body, button.current))
  const top = useRef(null)
  useEffect(() => { if (form.failure) top.current.scrollIntoView({ block: 'center' }) }, [form.failure])
  const dirty = extra || JSON.stringify(form.values) !== JSON.stringify(start)
  return (
    <form onSubmit={form.submit} noValidate className="space-y-4">
      <LeaveGuard dirty={dirty} />
      <div ref={top}><Notice>{form.failure}</Notice></div>
      {conflict && <button type="button" className={BTN_GHOST} onClick={onReload}>Load the newest version (what you typed here is lost)</button>}
      {children(form)}
      <div className="flex flex-wrap gap-2 border-t border-ink/8 pt-4">
        {buttons.map(([key, label], i) => (
          <button key={key} type="submit" className={i ? BTN_GHOST : BTN} disabled={form.busy} onClick={() => { button.current = key }}>
            {form.busy && button.current === key && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {label}
          </button>
        ))}
        {onCancel && <button type="button" className={BTN_GHOST} onClick={onCancel} disabled={form.busy}>Cancel</button>}
      </div>
    </form>
  )
}
