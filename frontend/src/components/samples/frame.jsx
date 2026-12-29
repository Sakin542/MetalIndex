import { Link, useOutletContext, useParams } from 'react-router-dom'
import { TestTube } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { SAMPLES_HOME } from '../../lib/samples.js'
import { BTN, PANEL } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import AccessDenied from '../../pages/dash/AccessDenied.jsx'

/** Loads the sample of the address. children(context) gets sample, setSample (what a save sent back), refresh and reload. live: false for a form. */
export function WithSample({ live, children }) {
  const { id } = useParams()
  return <Loaded key={id} id={id} live={live}>{children}</Loaded>
}

function Loaded({ id, live, children }) {
  const context = useOutletContext()
  const request = useApi(`/samples/${id}`, {}, null, { live })
  if (request.error?.status === 403) return <AccessDenied />
  if (request.error?.status === 404) {
    return (
      <div className="p-4 sm:p-6">
        <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
          <TestTube className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
          <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Sample not found</h1>
          <p className="mt-2 text-[14px] text-ink/70">It does not exist, was deleted, or belongs to a project you are not a member of.</p>
          <Link to={SAMPLES_HOME} className={`${BTN} mt-6`}>Open the samples</Link>
        </section>
      </div>
    )
  }
  const setSample = (next) => {
    request.mutate(() => next)
    context.summary.reload()
  }
  return <Loadable request={request}>{(sample) => children({ ...context, sample, setSample, reload: request.reload, refresh: request.refresh })}</Loadable>
}
