import { Link, useOutletContext, useParams } from 'react-router-dom'
import { MapPinOff } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { PLANS_HOME } from '../../lib/sampling.js'
import { BTN, PANEL } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import AccessDenied from '../../pages/dash/AccessDenied.jsx'

/** Loads the plan of the address. children(context) gets plan, setPlan (the plan a save sent back) and reload. live: false for a form. */
export function WithPlan({ live, children }) {
  const { id } = useParams()
  return <Loaded key={id} id={id} live={live}>{children}</Loaded>
}

export function PlanNotFound() {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
        <MapPinOff className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Sampling plan not found</h1>
        <p className="mt-2 text-[14px] text-ink/70">It does not exist, is not approved yet, or belongs to a project you are not a member of.</p>
        <Link to={PLANS_HOME} className={`${BTN} mt-6`}>Open the sampling plans</Link>
      </section>
    </div>
  )
}

function Loaded({ id, live, children }) {
  const context = useOutletContext()
  const request = useApi(`/sampling-plans/${id}`, {}, null, { live })
  if (request.error?.status === 403) return <AccessDenied />
  if (request.error?.status === 404) return <PlanNotFound />
  return <Loadable request={request}>{(plan) => children({ ...context, plan, setPlan: (next) => request.mutate(() => next), reload: request.reload })}</Loadable>
}
