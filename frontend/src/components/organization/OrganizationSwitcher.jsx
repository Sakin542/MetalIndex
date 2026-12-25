import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { Building2, Check, ChevronDown } from 'lucide-react'
import { StatusBadge } from '../access/ui.jsx'
import { ORG_STATUS } from '../../lib/organizations.js'

// Lists exist in every organization; records and anything else open the overview.
const SAME_PAGE = /^\/dashboard\/organizations\/\d+\/(members|departments|teams|roles)/

/** Menu in the top bar. Opening an organization also remembers it (OrganizationLayout). */
export default function OrganizationSwitcher({ organizations, currentId }) {
  const [open, setOpen] = useState(false)
  const root = useRef(null)
  const button = useRef(null)
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const openId = Number(/^\/dashboard\/organizations\/(\d+)/.exec(pathname)?.[1])
  const current = organizations.find((o) => o.id === openId) ?? organizations.find((o) => o.id === currentId) ?? organizations[0]

  useEffect(() => {
    if (!open) return undefined
    const items = () => [...root.current.querySelectorAll('[role=menuitemradio]')]
    ;(items().find((el) => el.getAttribute('aria-checked') === 'true') ?? items()[0])?.focus()
    const onPointer = (e) => !root.current?.contains(e.target) && setOpen(false)
    const onKey = (e) => {
      if (e.key === 'Escape' || e.key === 'Tab') {
        setOpen(false)
        if (e.key === 'Escape') button.current?.focus()
        return
      }
      const list = items()
      const at = list.indexOf(document.activeElement)
      const next = { ArrowDown: (at + 1) % list.length, ArrowUp: (at - 1 + list.length) % list.length, Home: 0, End: list.length - 1 }[e.key]
      if (next === undefined) return
      e.preventDefault()
      list[next].focus()
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  const choose = (id) => {
    setOpen(false)
    button.current?.focus()
    const page = SAME_PAGE.exec(pathname)?.[1]
    navigate(`/dashboard/organizations/${id}${page ? `/${page}` : ''}`)
  }

  return (
    <div ref={root} className="relative min-w-0">
      <button
        ref={button}
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label={`Switch organization, now ${current.name}`}
        className="flex max-w-full items-center gap-2 rounded-xl px-2.5 py-2 text-ink ring-1 ring-ink/12 transition hover:bg-mint"
      >
        <Building2 className="h-4.5 w-4.5 shrink-0 text-leaf-700" aria-hidden="true" />
        <span className="hidden min-w-0 max-w-56 truncate text-[13.5px] font-semibold sm:block">{current.name}</span>
        <ChevronDown className={`h-4 w-4 shrink-0 text-ink/60 transition ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
      </button>
      {open && (
        <div role="menu" aria-label="Your organizations" className="animate-fade-up fixed inset-x-3 top-16 z-50 max-h-[70vh] overflow-y-auto rounded-xl bg-white p-1.5 shadow-xl ring-1 ring-ink/10 sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80">
          {organizations.map((o) => (
            <button
              key={o.id}
              type="button"
              role="menuitemradio"
              aria-checked={o.id === current.id}
              onClick={() => choose(o.id)}
              className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-[13px] text-ink hover:bg-mint focus:bg-mint"
            >
              <Check className={`h-4 w-4 shrink-0 text-leaf-600 ${o.id === current.id ? '' : 'invisible'}`} aria-hidden="true" />
              <span className="min-w-0 flex-1">
                <span className="block truncate font-semibold">{o.name}</span>
                <span className="block text-[11.5px] text-ink/60">{o.role_label}</span>
              </span>
              {o.status !== 'active' && <StatusBadge map={ORG_STATUS} value={o.status} />}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
