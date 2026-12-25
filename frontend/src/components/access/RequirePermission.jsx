import { Outlet, useOutletContext } from 'react-router-dom'
import { useUser } from '../../auth.js'
import { can } from '../../lib/access.js'
import AccessDenied from '../../pages/dash/AccessDenied.jsx'

/** Route guard: shows Access Denied unless the user has one of the permissions. */
export default function RequirePermission({ any }) {
  const user = useUser()
  const context = useOutletContext()
  if (!can(user, ...any)) return <AccessDenied />
  if (!user.emailVerified) return <AccessDenied unverified />
  return <Outlet context={context} />
}
