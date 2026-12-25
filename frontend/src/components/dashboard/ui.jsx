import { useEffect, useId, useLayoutEffect, useRef } from 'react'
import { Link } from 'react-router-dom'
import { X, Search } from 'lucide-react'

// Shared building blocks for the dashboard pages.

export const PANEL = 'rounded-xl border border-ink/12 bg-white'
export const INPUT =
  'w-full rounded-lg border border-ink/15 bg-white px-3 py-2 text-[13px] text-ink outline-none transition placeholder:text-ink/40 focus:border-leaf-500 focus:ring-4 focus:ring-leaf-500/15 disabled:bg-ink/4'
export const BTN =
  'inline-flex items-center justify-center gap-1.5 rounded-lg bg-leaf-600 px-3.5 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:bg-leaf-700 disabled:cursor-not-allowed disabled:opacity-50'
export const BTN_GHOST =
  'inline-flex items-center justify-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-[13px] font-semibold text-ink ring-1 ring-ink/12 transition hover:bg-mint disabled:opacity-50'
export const BTN_DANGER =
  'inline-flex items-center justify-center gap-1.5 rounded-lg bg-red-600 px-3.5 py-2 text-[13px] font-semibold text-white shadow-sm transition hover:bg-red-700'
export const ICON_BTN = 'grid h-8 w-8 place-items-center rounded-lg text-ink/60 transition hover:bg-mint hover:text-ink'
export const TH = 'whitespace-nowrap px-3 py-2.5 text-left text-[11.5px] font-semibold uppercase tracking-wide text-ink/55'
export const TD = 'px-3 py-2.5 align-middle text-[13px] text-ink'

export const TONE = {
  green: 'bg-[#eaf6e2] text-leaf-700',
  yellow: 'bg-[#fdf6d8] text-[#8a6d0a]',
  orange: 'bg-[#fdf1de] text-[#c46a14]',
  red: 'bg-red-50 text-red-600',
  blue: 'bg-[#e3f0fb] text-[#1d6fa8]',
  purple: 'bg-[#f1eafb] text-[#6a3fb0]',
  gray: 'bg-ink/6 text-ink/70',
}

export const STATUS_TONE = {
  Planning: 'orange',
  'In Progress': 'blue',
  'Under Review': 'purple',
  Completed: 'green',
  Collected: 'gray',
  Packaged: 'gray',
  Transferred: 'yellow',
  'Received by Laboratory': 'blue',
  Analyzed: 'green',
  Stored: 'purple',
  Archived: 'gray',
}

export function Badge({ tone = 'gray', children }) {
  return <span className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold ${TONE[tone]}`}>{children}</span>
}

export function PageHeader({ icon: Icon, title, desc, children }) {
  return (
    <div className="flex flex-col gap-3 border-b border-ink/12 pb-4 md:flex-row md:items-end md:justify-between">
      <div className="min-w-0">
        <h1 className="flex items-center gap-2.5 font-display text-[24px] font-semibold leading-tight text-ink sm:text-[28px]">
          <Icon className="h-6 w-6 shrink-0 text-leaf-600" aria-hidden="true" />
          <span className="min-w-0 wrap-anywhere">{title}</span>
        </h1>
        {desc && <p className="mt-1 max-w-[70ch] text-[13.5px] text-ink/70">{desc}</p>}
      </div>
      {children && <div className="flex flex-wrap gap-2 md:shrink-0 md:justify-end print:hidden">{children}</div>}
    </div>
  )
}

/**
 * Table that becomes a list of cards on phones: every cell carries the name of
 * its column (see .dash-cards in index.css). The roles keep it a table for
 * screen readers when CSS changes its display.
 */
export function DataTable({ className = '', children }) {
  const ref = useRef(null)
  useLayoutEffect(() => {
    const heads = [...ref.current.querySelectorAll('thead tr:first-child > *')].map((th) => th.textContent.trim())
    ref.current.querySelectorAll('thead, tbody').forEach((el) => el.setAttribute('role', 'rowgroup'))
    ref.current.querySelectorAll('tr').forEach((el) => el.setAttribute('role', 'row'))
    ref.current.querySelectorAll('thead th').forEach((el) => el.setAttribute('role', 'columnheader'))
    ref.current.querySelectorAll('tbody tr').forEach((row) =>
      [...row.children].forEach((cell, i) => {
        cell.setAttribute('role', cell.tagName === 'TH' ? 'rowheader' : 'cell')
        if (cell.colSpan === 1 && heads[i]) cell.dataset.label = heads[i]
      }),
    )
  })
  return <table ref={ref} role="table" className={`dash-table dash-cards ${className}`}>{children}</table>
}

/** Numbers side by side in one box. items: { icon, label, value, note, to } */
export function StatRow({ items }) {
  return (
    <ul className={`grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-ink/12 bg-ink/12 ${items.length === 3 ? 'max-sm:[&>li:last-child]:col-span-2 sm:grid-cols-3' : 'lg:grid-cols-4'}`}>
      {items.map(({ icon: Icon, label, value, note, to }) => (
        <li key={label} className="bg-white">
          <Link to={to} className="block h-full px-4 py-3.5 transition-colors hover:bg-mint focus-visible:-outline-offset-2 sm:px-5">
            <span className="flex items-center gap-1.5 text-[13px] text-ink/70"><Icon className="h-4 w-4 shrink-0" aria-hidden="true" /> {label}</span>
            <span className="mt-1 block font-display text-[30px] font-semibold leading-none tabular-nums text-ink">{value ?? '…'}</span>
            {note && <span className="mt-1.5 block text-[12px] text-ink/65">{note}</span>}
          </Link>
        </li>
      ))}
    </ul>
  )
}

export function Modal({ title, onClose, children, footer, wide = false }) {
  const titleId = useId()
  const ref = useRef(null)
  const close = useRef(onClose)
  close.current = onClose

  // Keyboard: Escape closes, Tab stays inside, focus returns to where it was.
  useEffect(() => {
    const opener = document.activeElement
    const focusable = () => [...(ref.current?.querySelectorAll('input,select,textarea,button,a[href]') ?? [])].filter((el) => !el.disabled)
    const onKey = (e) => {
      if (e.key === 'Escape') close.current()
      if (e.key !== 'Tab') return
      const items = focusable()
      const [first, last] = [items[0], items[items.length - 1]]
      const outside = !ref.current?.contains(document.activeElement)
      if (e.shiftKey && (outside || document.activeElement === first)) {
        e.preventDefault()
        last?.focus()
      } else if (!e.shiftKey && (outside || document.activeElement === last)) {
        e.preventDefault()
        first?.focus()
      }
    }
    document.addEventListener('keydown', onKey)
    ;(ref.current?.querySelector('form input,form select,form textarea') ?? focusable()[1] ?? focusable()[0])?.focus()
    return () => {
      document.removeEventListener('keydown', onKey)
      opener?.focus?.()
    }
  }, [])

  return (
    <div className="fixed inset-0 z-60 flex items-start justify-center overflow-y-auto p-4 sm:items-center">
      <button type="button" aria-label="Close" onClick={onClose} className="fixed inset-0 bg-ink/45 backdrop-blur-[2px]" />
      <div
        ref={ref}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className={`animate-fade-up relative my-8 w-full rounded-2xl bg-white shadow-2xl ${wide ? 'max-w-3xl' : 'max-w-lg'}`}
      >
        <div className="flex items-center justify-between border-b border-ink/8 px-5 py-4">
          <h2 id={titleId} className="font-display text-[18px] font-semibold text-ink">
            {title}
          </h2>
          <button type="button" onClick={onClose} aria-label="Close" className={ICON_BTN}>
            <X className="h-4.5 w-4.5" />
          </button>
        </div>
        <div className="px-5 py-4">{children}</div>
        {footer && <div className="flex flex-wrap justify-end gap-2 border-t border-ink/8 px-5 py-3.5">{footer}</div>}
      </div>
    </div>
  )
}

export function Field({ label, error, hint, required, children, className = '' }) {
  return (
    <label className={`block ${className}`}>
      <span className="mb-1 block text-[12.5px] font-semibold text-ink">
        {label}
        {required && <span className="text-red-500"> *</span>}
      </span>
      {children}
      {error ? <span className="mt-1 block text-[11.5px] text-red-600">{error}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/55">{hint}</span>}
    </label>
  )
}

export function SearchBox({ value, onChange, placeholder = 'Search…' }) {
  return (
    <div className="relative w-full sm:w-64">
      <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink/40" aria-hidden="true" />
      <input type="search" value={value} onChange={(e) => onChange(e.target.value)} placeholder={placeholder} aria-label={placeholder} className={`${INPUT} pl-9`} />
    </div>
  )
}

export function Empty({ icon: Icon, title, children }) {
  return (
    <div className="flex flex-col items-center px-6 py-12 text-center">
      <Icon className="h-7 w-7 text-ink/40" aria-hidden="true" />
      <p className="mt-3 font-display text-[16px] font-semibold text-ink">{title}</p>
      {children && <div className="mt-1 max-w-sm text-[13px] text-ink/60">{children}</div>}
    </div>
  )
}

export function SampleDataNote({ show }) {
  if (!show) return null
  return (
    <p className="rounded-xl bg-[#fdf6e6] px-3.5 py-2 text-[12px] text-[#8a5a1e] ring-1 ring-[#f2a12f]/25 print:hidden">
      Showing the built-in <strong>sample dataset</strong>, saved in this browser. Clear or restore it in Settings.
    </p>
  )
}

export const today = () => new Date().toISOString().slice(0,10)

export const confirmDelete = (what) => window.confirm(`Delete ${what}? This cannot be undone.`)

/** Escape text for HTML strings (e.g. Leaflet popups). */
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])

/** CSV with quoting, plus protection against spreadsheet formula injection. */
export function toCSV(rows, columns) {
  const cell = (v) => {
    let s = String(v ?? '')
    if (/^[=+\-@]/.test(s) && !/^-?\d/.test(s)) s = `'${s}`
    return /[",\n]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
  }
  return [columns.map(([, label]) => cell(label)).join(','), ...rows.map((r) => columns.map(([key]) => cell(typeof key === 'function' ? key(r) : r[key])).join(','))].join('\n')
}

export function download(filename, content, type = 'text/csv') {
  const url = URL.createObjectURL(new Blob([content], { type: `${type};charset=utf-8` }))
  const a = document.createElement('a')
  a.href = url
  a.download = filename
  a.click()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
