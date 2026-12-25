import { useEffect, useRef } from 'react'
import { Link, NavLink, Outlet, useLocation, useOutletContext, useParams } from 'react-router-dom'
import { Building2, Lock } from 'lucide-react'
import Spectrum from '../../components/dashboard/Spectrum.jsx'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { BTN, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, StatusBadge } from '../../components/access/ui.jsx'
import { OrganizationLogo, RoleBadge } from '../../components/organization/parts.jsx'
import { ORG_STATUS, runsOrganization, supervises } from '../../lib/organizations.js'

const TABS = [
  ['Overview', ''],
  ['Members', 'members'],
  ['Invitations', 'invitations', supervises],
  ['Departments', 'departments'],
  ['Teams', 'teams'],
  ['Settings', 'settings', runsOrganization],
  ['Roles & Permissions', 'roles'],
]

function NotFoundHere() {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
        <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-mint text-leaf-700"><Building2 className="h-7 w-7" aria-hidden="true" /></span>
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Organization not found</h1>
        <p className="mt-2 text-[14px] text-ink/70">It does not exist, or you are not a member of it any more.</p>
        <Link to="/dashboard/organization" className={`${BTN} mt-6`}>Open my organization</Link>
      </section>
    </div>
  )
}

function Tabs({ org, user }) {
  const nav = useRef(null)
  const { pathname } = useLocation()

  // On a phone the row scrolls sideways: keep the open tab in sight.
  useEffect(() => {
    const tab = nav.current.querySelector('[aria-current=page]')
    if (tab) nav.current.scrollLeft = tab.offsetLeft - (nav.current.clientWidth - tab.offsetWidth) / 2
  }, [pathname])

  return (
    <nav ref={nav} aria-label="Organization" className="-mx-4 mt-4 overflow-x-auto px-4 [scrollbar-width:none] sm:-mx-6 sm:px-6">
      <ul className="flex gap-1">
        {TABS.filter(([, , visible]) => !visible || visible(org, user)).map(([label, path]) => (
          <li key={label}>
            <NavLink
              to={`/dashboard/organizations/${org.id}${path && `/${path}`}`}
              end={!path}
              className={({ isActive }) =>
                `block whitespace-nowrap rounded-t-xl px-3.5 py-2.5 text-[13.5px] font-semibold transition focus-visible:-outline-offset-2 ${isActive ? 'bg-[#f7f9f4] text-leaf-700' : 'text-white/85 hover:bg-white/12 hover:text-white'}`
              }
            >
              {label}
            </NavLink>
          </li>
        ))}
      </ul>
    </nav>
  )
}

function OrganizationFrame({ id }) {
  const context = useOutletContext()
  const { user, organizations } = context
  const request = useApi(`/organizations/${id}`)

  // Remember the organization that is open, for the next visit.
  const { data: mine, reload } = organizations
  const remember = !!mine && mine.current_organization_id !== id && mine.organizations.some((o) => o.id === id)
  useEffect(() => {
    if (remember) api.put('/auth/organizations/current', { organization_id: id }).then(reload, () => {})
  }, [remember, id, reload])

  if (request.error?.status === 404) return <NotFoundHere />
  return (
    <Loadable request={request}>
      {({ organization: org }) => (
        <>
          <div className="relative isolate overflow-hidden bg-[#122b36] px-4 pt-5 sm:px-6 print:hidden">
            <Spectrum />
            <div className="flex items-center gap-3">
              <OrganizationLogo org={org} className="h-14 w-14 text-[18px]" />
              <div className="min-w-0">
                <p className="font-display text-[19px] font-semibold leading-tight text-white wrap-anywhere sm:text-[22px]">{org.name}</p>
                <p className="mt-1 flex flex-wrap items-center gap-1.5 text-[12.5px] text-white/85">
                  {org.code}
                  {org.my_role && <RoleBadge role={org.my_role} />}
                  {org.status !== 'active' && <StatusBadge map={ORG_STATUS} value={org.status} />}
                </p>
              </div>
            </div>
            <Tabs org={org} user={user} />
          </div>
          {org.status !== 'active' && (
            <p role="status" className="flex items-center gap-2 border-b border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900 sm:px-6">
              <Lock className="h-4 w-4 shrink-0" aria-hidden="true" />
              {`This organization is ${org.status}: everything can be read, but nothing can be changed. A MetalIndex administrator can restore it.`}
            </p>
          )}
          <Outlet context={{ ...context, org, reloadOrg: request.reload }} />
        </>
      )}
    </Loadable>
  )
}

/** The key rebuilds everything for another organization, so nothing of the previous one stays on the screen. */
export default function OrganizationLayout() {
  const { orgId } = useParams()
  return /^\d+$/.test(orgId) ? <OrganizationFrame key={orgId} id={Number(orgId)} /> : <NotFoundHere />
}
