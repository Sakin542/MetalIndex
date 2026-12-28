import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { Check, ChevronDown } from 'lucide-react'
import { StatusBadge } from '../access/ui.jsx'
import { OrganizationLogo } from './parts.jsx'
import { chooseOrganization } from '../../lib/workspace.js'
import { ORG_STATUS } from '../../lib/organizations.js'

// Lists exist in every organization; a single record does not, so its list opens. Filters are dropped.
const SAME_PAGE = /^\/dashboard\/organizations\/\d+\/(members|departments|teams|roles)/

/** Menu in the top bar: always shows the organization of this tab. */
export default function OrganizationSwitcher({ user, organizations, current: selected }) {
  const [open, setOpen] = useState(false)
  const root = useRef(null)
  const button = useRef(null)
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const current = selected ?? { id: null, name: 'Choose an organization' }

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
    if (id === current.id) return
    chooseOrganization(user.id, id)
    if (/^\/dashboard\/organizations\/\d+/.test(pathname)) {
      const page = SAME_PAGE.exec(pathname)?.[1]
      navigate(`/dashboard/organizations/${id}${page ? `/${page}` : ''}`)
    } else {
      navigate(pathname.split('/').slice(0, 3).join('/'), { replace: true })
    }
  }

  return (
    <div ref={root} className="relative shrink-0 md:min-w-0 md:shrink">
      <button
        ref={button}
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label={`Switch organization, now ${current.name}`}
        className="flex max-w-full items-center gap-2 rounded-xl p-1.5 md:px-2.5 md:py-2 text-ink ring-1 ring-ink/12 transition hover:bg-mint"
      >
        <OrganizationLogo org={current} className="h-7 w-7 text-[11px]" />
        <span className="hidden min-w-0 max-w-56 truncate text-[13px] md:block font-semibold sm:text-[13.5px]">{current.name}</span>
        <ChevronDown className={`hidden h-4 w-4 shrink-0 text-ink/60 transition md:block ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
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
                <span className="block text-[11.5px] text-ink/60">{o.visit ? 'Support visit, read-only' : o.role_label}</span>
              </span>
              {o.status !== 'active' && <StatusBadge map={ORG_STATUS} value={o.status} />}
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
