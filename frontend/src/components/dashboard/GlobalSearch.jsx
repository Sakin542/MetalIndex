import { useEffect, useId, useMemo, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { useNavigate } from 'react-router-dom'
import { FolderKanban, LayoutGrid, MapPin, Search, TestTube } from 'lucide-react'
import { indexBy, useDB } from '../../data/store.js'

const PER_GROUP = 5
const isMac = /Mac|iPhone|iPad/.test(navigator.userAgent)

function findMatches(d, pages, query) {
  const text = query.trim().toLowerCase()
  const sites = indexBy(d.sites)
  const projects = indexBy(d.projects)
  const groups = [
    ['Pages', LayoutGrid, pages.map(([label, , path]) => ({ title: label, detail: '', to: path ? `/dashboard/${path}` : '/dashboard' }))],
    ['Projects', FolderKanban, d.projects.map((p) => ({ title: p.name, detail: `${p.location} · ${p.status}`, to: `/dashboard/projects?q=${encodeURIComponent(p.name)}` }))],
    ['Sampling sites', MapPin, d.sites.map((s) => ({ title: s.name, detail: `${s.sampleType} · ${projects[s.projectId]?.name ?? 'No project'}`, to: `/dashboard/sites?q=${encodeURIComponent(s.name)}` }))],
    ['Samples', TestTube, d.samples.map((s) => ({ title: s.code, detail: `${s.type} · ${sites[s.siteId]?.name ?? 'No site'} · ${s.status}`, to: `/dashboard/samples?q=${encodeURIComponent(s.code)}` }))],
  ]
  // Without a query only the pages are listed, as shortcuts.
  return groups
    .filter(([label]) => text || label === 'Pages')
    .map(([label, Icon, items]) => ({
      label,
      Icon,
      items: text ? items.filter((i) => `${i.title} ${i.detail}`.toLowerCase().includes(text)).slice(0, PER_GROUP) : items,
    }))
    .filter((g) => g.items.length)
}

function SearchDialog({ pages, onClose }) {
  const d = useDB()
  const navigate = useNavigate()
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(0)
  const listId = useId()
  const input = useRef(null)
  const list = useRef(null)
  const groups = useMemo(() => findMatches(d, pages, query), [d, pages, query])
  const flat = groups.flatMap((g) => g.items)

  useEffect(() => {
    const opener = document.activeElement
    input.current.focus()
    return () => opener?.focus?.()
  }, [])

  useEffect(() => {
    list.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' })
  }, [active])

  const open = (item) => {
    onClose()
    navigate(item.to)
  }

  const onKeyDown = (e) => {
    if (e.key === 'Escape') onClose()
    else if (e.key === 'Tab') e.preventDefault() // the input is the dialog's only tab stop
    else if (!flat.length) return
    else if (e.key === 'ArrowDown') {
      e.preventDefault()
      setActive((i) => (i + 1) % flat.length)
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      setActive((i) => (i - 1 + flat.length) % flat.length)
    } else if (e.key === 'Enter' && flat[active]) {
      e.preventDefault()
      open(flat[active])
    }
  }

  let index = -1
  return (
    <div className="fixed inset-0 z-60 flex items-start justify-center p-4 pt-[12vh]">
      <button type="button" tabIndex={-1} aria-label="Close search" onClick={onClose} className="fixed inset-0 bg-ink/45 backdrop-blur-[2px]" />
      <div role="dialog" aria-modal="true" aria-label="Search" className="relative w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div className="flex items-center gap-3 border-b border-ink/8 px-4">
          <Search className="h-5 w-5 shrink-0 text-ink/45" aria-hidden="true" />
          <input
            ref={input}
            value={query}
            onChange={(e) => {
              setQuery(e.target.value)
              setActive(0)
            }}
            onKeyDown={onKeyDown}
            role="combobox"
            aria-expanded="true"
            aria-controls={listId}
            aria-activedescendant={flat[active] ? `${listId}-${active}` : undefined}
            aria-label="Search projects, sites and samples"
            placeholder="Search projects, sites, samples..."
            className="w-full bg-transparent py-4 text-[15px] text-ink outline-none placeholder:text-ink/45"
          />
        </div>
        <div ref={list} id={listId} role="listbox" aria-label="Results" className="max-h-[55vh] overflow-y-auto p-2">
          {groups.map(({ label, Icon, items }) => (
            <div key={label} role="group" aria-label={label}>
              <p className="px-3 pb-1 pt-2 text-[12px] font-semibold text-ink/55" aria-hidden="true">
                {label}
              </p>
              {items.map((item) => {
                const i = ++index
                return (
                  <div
                    key={item.to}
                    id={`${listId}-${i}`}
                    role="option"
                    aria-selected={i === active}
                    onMouseMove={() => setActive(i)}
                    onClick={() => open(item)}
                    className={`flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 ${i === active ? 'bg-mint' : ''}`}
                  >
                    <Icon className="h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" />
                    <span className="shrink-0 text-[13.5px] font-medium text-ink">{item.title}</span>
                    <span className="min-w-0 truncate text-[12px] text-ink/60">{item.detail}</span>
                  </div>
                )
              })}
            </div>
          ))}
          {!flat.length && <p className="px-3 py-8 text-center text-[13px] text-ink/60">No matches for “{query.trim()}”.</p>}
        </div>
      </div>
    </div>
  )
}

/** Search box in the top bar. Opens with a click or Ctrl/⌘ + K. */
export default function GlobalSearch({ pages }) {
  const [open, setOpen] = useState(false)

  useEffect(() => {
    const onKey = (e) => {
      if (e.key.toLowerCase() !== 'k' || !(e.ctrlKey || e.metaKey) || e.shiftKey || e.altKey) return
      e.preventDefault()
      // Not on top of an open form: opening a result would discard what was typed there.
      if (!document.querySelector('[role="dialog"]')) setOpen(true)
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [])

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        aria-label="Search projects, sites and samples"
        aria-haspopup="dialog"
        aria-keyshortcuts="Control+K Meta+K"
        className="ml-auto grid h-10 w-10 shrink-0 place-items-center rounded-xl text-ink transition hover:bg-mint md:mx-auto md:flex md:w-full md:min-w-0 md:max-w-xl md:shrink md:gap-3 md:rounded-full md:border md:border-ink/12 md:bg-white md:px-4 md:hover:border-leaf-500 md:hover:bg-white"
      >
        <Search className="h-5 w-5 md:h-4 md:w-4 md:text-ink/45" aria-hidden="true" />
        <span className="hidden flex-1 truncate text-left text-[13px] text-ink/50 md:block">Search projects, samples, sites...</span>
        <kbd className="hidden rounded-md bg-ink/6 px-1.5 py-0.5 font-sans text-[11px] text-ink/60 md:block">{isMac ? '⌘ K' : 'Ctrl K'}</kbd>
      </button>
      {/* in <body>: the top bar's backdrop blur would otherwise confine the overlay to the bar */}
      {open && createPortal(<SearchDialog pages={pages} onClose={() => setOpen(false)} />, document.body)}
    </>
  )
}
