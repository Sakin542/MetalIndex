import { useEffect, useRef } from 'react'
import { Link } from 'react-router-dom'
import { AlertTriangle, ChevronLeft, ChevronRight, CircleCheck, CircleSlash, CircleX, Clock3, CloudUpload, Hourglass, Info, Loader, PencilLine, Smartphone } from 'lucide-react'
import { BTN, BTN_GHOST } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'

/** One screen: where it leads back to, its name, how far the work is, and the main button within reach of the thumb. */
export function Screen({ back, title, progress, children, action }) {
  const heading = useRef(null)
  // A new screen starts at its name, for a screen reader too.
  useEffect(() => { heading.current?.focus({ preventScroll: true }) }, [title])
  return (
    <>
      <div className="flex items-center gap-1 pb-3">
        {back && <Link to={back} aria-label="Back" className="-ml-3 grid h-12 w-12 shrink-0 place-items-center rounded-lg text-ink"><ChevronLeft className="h-7 w-7" aria-hidden="true" /></Link>}
        <div className="min-w-0">
          <h1 ref={heading} tabIndex={-1} className="font-display text-[1.5rem] font-semibold leading-tight text-ink outline-none wrap-anywhere">{title}</h1>
          {progress && <p className="text-[1rem] text-ink">{progress}</p>}
        </div>
      </div>
      <div className="space-y-5 pb-6">{children}</div>
      {action && <div className="field-action sticky bottom-[var(--field-nav)] z-20 -mx-4 border-t border-ink/20 bg-white px-4 py-3">{action}</div>}
    </>
  )
}

export const MAIN = `${BTN} field-main-btn w-full`
export const SIDE = `${BTN_GHOST} field-main-btn w-full`

export function Block({ title, children, aside }) {
  return (
    <section className="space-y-3">
      {title && <div className="flex flex-wrap items-center justify-between gap-2"><h2 className="font-display text-[1.1875rem] font-semibold text-ink">{title}</h2>{aside}</div>}
      {children}
    </section>
  )
}

/** Rows that open something, one under the other. */
export const Rows = ({ children }) => <ul className="divide-y divide-[var(--field-line)] overflow-hidden rounded-xl border border-ink/20 bg-white">{children}</ul>
export function Row({ to, state, onClick, title, children, end }) {
  const inner = <><span className="min-w-0 flex-1"><strong className="block font-semibold wrap-anywhere">{title}</strong>{children}</span>{end}<ChevronRight className="h-6 w-6 shrink-0" aria-hidden="true" /></>
  const look = 'flex min-h-16 w-full items-center gap-3 px-4 py-3 text-left text-ink active:bg-mint'
  return <li>{to ? <Link to={to} state={state} className={look}>{inner}</Link> : <button type="button" onClick={onClick} className={look}>{inner}</button>}</li>
}

const Mark = ({ icon: Icon, children }) => <span className="inline-flex items-center gap-1.5"><Icon className="h-5 w-5 shrink-0" aria-hidden="true" /> {children}</span>

const STATES = { waiting: [Smartphone, 'On this phone'], saved: [CircleCheck, 'Saved on server'], attention: [AlertTriangle, 'Needs attention'], held: [Hourglass, 'Waits for a Project Manager'], refused: [CircleX, 'Not accepted'] }
/** Where a record is. Saved is only said after the server has confirmed it. */
export function RecordState({ record, sending }) {
  if (!record) return <Mark icon={CircleCheck}>Saved on server</Mark>
  if (record.draft) return <Mark icon={PencilLine}>On this phone, not finished</Mark>
  if (sending?.includes(record.uuid)) return <Mark icon={CloudUpload}>Sending</Mark>
  return <Mark icon={STATES[record.state][0]}>{STATES[record.state][1]}</Mark>
}

const PROGRESS = { not_started: [Clock3, 'Not started'], in_progress: [Loader, 'In progress'], done: [CircleCheck, 'Done'], skipped: [CircleSlash, 'Skipped'] }
export const SiteState = ({ value }) => <Mark icon={PROGRESS[value][0]}>{PROGRESS[value][1]}</Mark>

const LEVELS = { error: [CircleX, 'Error'], warning: [AlertTriangle, 'Warning'], info: [Info, 'Info'] }
export const Level = ({ value }) => <Mark icon={LEVELS[value][0]}><strong className="font-semibold">{LEVELS[value][1]}</strong></Mark>

export const Saved = () => <p role="status" className="flex items-center gap-1.5 text-[1rem] text-ink"><Smartphone className="h-5 w-5" aria-hidden="true" /> Every change is kept on this phone at once.</p>

export function Missing({ title = 'This is not on the phone', children }) {
  return <Screen back="/field" title={title}><Notice>{children ?? 'Prepare the visit for offline work first, while you have a connection.'}</Notice><Link to="/field" className={MAIN}>Open today&apos;s visits</Link></Screen>
}
