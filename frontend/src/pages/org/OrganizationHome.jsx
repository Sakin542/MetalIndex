import { Navigate, useOutletContext } from 'react-router-dom'
import { LostAccess, NoOrganization } from '../../components/organization/WorkspaceGate.jsx'
import { Loadable } from '../../components/access/ui.jsx'

/** /dashboard/organization: opens the organization of this tab, or explains how to get one. */
export default function OrganizationHome() {
  const { organizations, current, lost } = useOutletContext()
  if (lost) return <LostAccess />
  return (
    <Loadable request={organizations}>
      {() => (current ? <Navigate to={`/dashboard/organizations/${current.id}`} replace /> : <NoOrganization />)}
    </Loadable>
  )
}
