import { Link, Navigate, useOutletContext } from 'react-router-dom'
import { Building2 } from 'lucide-react'
import { BTN, BTN_GHOST, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { isPlatformAdmin } from '../../lib/organizations.js'

/** /dashboard/organization: opens the organization last worked in, or explains how to get one. */
export default function OrganizationHome() {
  const { user, organizations } = useOutletContext()
  return (
    <Loadable request={organizations}>
      {({ current_organization_id: id }) =>
        id ? (
          <Navigate to={`/dashboard/organizations/${id}`} replace />
        ) : (
          <div className="p-4 sm:p-6">
            <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`}>
              <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-mint text-leaf-700"><Building2 className="h-7 w-7" aria-hidden="true" /></span>
              <h1 className="mt-4 font-display text-[24px] font-bold text-ink">You are not in an organization yet</h1>
              <p className="mt-2 text-[14px] text-ink/70">
                Ask the Owner or an administrator of your university, laboratory or agency to invite <strong className="break-all text-ink">{user.email}</strong>. Open the link in that email to join.
              </p>
              <div className="mt-6 flex flex-wrap justify-center gap-2">
                {isPlatformAdmin(user) && <Link to="/dashboard/organizations" className={BTN}>Manage organizations</Link>}
                <Link to="/dashboard" className={BTN_GHOST}>Go to dashboard</Link>
              </div>
            </section>
          </div>
        )
      }
    </Loadable>
  )
}
