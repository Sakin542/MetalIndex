import { Link, useOutletContext, useParams } from 'react-router-dom'
import { MapPinOff } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { BTN, PANEL } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import AccessDenied from '../../pages/dash/AccessDenied.jsx'

export const SITES_HOME = '/dashboard/sampling-sites'

/** Loads the site of the address. children(context) gets site, setSite (the site a save sent back) and reload. live: false for a form. */
export function WithSite({ live, children }) {
  const { id } = useParams()
  return <Loaded key={id} id={id} live={live}>{children}</Loaded>
}

function Loaded({ id, live, children }) {
  const context = useOutletContext()
  const request = useApi(`/sites/${id}`, {}, null, { live })
  if (request.error?.status === 403) return <AccessDenied />
  if (request.error?.status === 404) {
    return (
      <div className="p-4 sm:p-6">
        <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
          <MapPinOff className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
          <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Site not found</h1>
          <p className="mt-2 text-[14px] text-ink/70">It does not exist, was deleted, or belongs to a project you are not a member of.</p>
          <Link to={SITES_HOME} className={`${BTN} mt-6`}>Open the sampling sites</Link>
        </section>
      </div>
    )
  }
  const setSite = (next) => {
    request.mutate(() => next)
    context.summary.reload()
  }
  return <Loadable request={request}>{(site) => children({ ...context, site, setSite, reload: request.reload })}</Loadable>
}
