import { Suspense } from 'react'
import { Link, Outlet, useOutletContext } from 'react-router-dom'
import { Building2, DoorClosed, Lock } from 'lucide-react'
import { api } from '../../lib/api.js'
import { chooseOrganization } from '../../lib/workspace.js'
import { isPlatformAdmin } from '../../lib/organizations.js'
import { BTN, BTN_GHOST, Field, INPUT, PANEL } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import { FormDialog } from './parts.jsx'

function Screen({ icon: Icon, title, children, actions }) {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`}>
        <Icon className="mx-auto h-9 w-9 text-leaf-700" aria-hidden="true" />
        <h1 className="mt-4 font-display text-[24px] font-semibold text-ink">{title}</h1>
        <div className="mt-2 space-y-2 text-[14px] text-ink/70">{children}</div>
        <div className="mt-6 flex flex-wrap justify-center gap-2">{actions}</div>
      </section>
    </div>
  )
}

function OtherOrganizations({ user, rows }) {
  return rows.filter((o) => o.status !== 'suspended').map((o) => (
    <button key={o.id} type="button" className={BTN} onClick={() => chooseOrganization(user.id, o.id)}>Open {o.name}</button>
  ))
}

export function NoOrganization() {
  const { user } = useOutletContext()
  if (user.roleKey === 'admin') {
    return (
      <Screen icon={Building2} title="There is no organization yet" actions={<Link to="/dashboard/organizations" className={BTN}>Create an organization</Link>}>
        <p>Projects, sites and samples belong to an organization.</p>
      </Screen>
    )
  }
  return (
    <Screen
      icon={Building2} title="You are not in an organization yet"
      actions={(
        <>
          {isPlatformAdmin(user) && <Link to="/dashboard/organizations" className={BTN}>Manage organizations</Link>}
          <Link to="/dashboard" className={BTN_GHOST}>Go to dashboard</Link>
        </>
      )}
    >
      <p>Ask the Owner or an administrator of your university, laboratory or agency to invite <strong className="break-all text-ink">{user.email}</strong>. Open the link in that email to join.</p>
    </Screen>
  )
}

export function LostAccess() {
  const { user, lost, organizations } = useOutletContext()
  return (
    <Screen
      icon={DoorClosed} title="You no longer have access"
      actions={<><OtherOrganizations user={user} rows={organizations.data.organizations} /><Link to="/dashboard/profile" className={BTN_GHOST}>My profile</Link></>}
    >
      <p>{lost.visit ? 'Your visit to this organization has ended.' : 'Your membership of this organization was suspended or has ended. Its Owner or an administrator there can tell you more.'}</p>
      <p>Your account and your other organizations are not affected.</p>
    </Screen>
  )
}

function Suspended() {
  const { user, current, organizations } = useOutletContext()
  return (
    <Screen icon={Lock} title={`${current.name} is suspended`} actions={<OtherOrganizations user={user} rows={organizations.data.organizations} />}>
      <p>Its data cannot be opened until a MetalIndex administrator restores the organization. Nothing was deleted.</p>
    </Screen>
  )
}

const LOADING = { data: null, error: null }

/** Shows pages with data of an organization only when there is one that can be used. children(context) or the nested routes. */
export default function WorkspaceGate({ children }) {
  const context = useOutletContext()
  const { user, organizations, current, lost, workspace } = context
  if (organizations.data === null) return <Loadable request={organizations} />
  if (lost) return <LostAccess />
  if (!current) return <NoOrganization />
  if (current.status === 'suspended' && user.roleKey !== 'admin') return <Suspended />
  return (
    <Loadable request={workspace}>
      {() => children?.(context) ?? <Suspense fallback={<Loadable request={LOADING} />}><Outlet context={context} /></Suspense>}
    </Loadable>
  )
}

/** A platform administrator opens an organization they do not belong to. */
export function VisitDialog({ organization, onDone, onClose }) {
  const { user } = useOutletContext()
  return (
    <FormDialog
      title={`Visit ${organization.name}`} submitLabel="Start visit" initial={{ reason: '' }}
      send={(values) => api.post(`/organizations/${organization.id}/support-access`, values)}
      onDone={(body) => { chooseOrganization(user.id, organization.id); onDone(body) }} onClose={onClose}
    >
      {({ bind, errors }) => (
        <>
          <ul className="list-disc space-y-1 rounded-xl bg-mint/70 py-3 pl-8 pr-4 text-[13px] text-ink">
            <li>You can read everything, but change nothing.</li>
            <li>The visit ends by itself after a set time.</li>
            <li>Your name and the reason appear in the activity of the organization, where its Owner sees them.</li>
          </ul>
          <Field label="Reason" required error={errors.reason} hint="At least 10 characters, e.g. a support request."><textarea rows={3} maxLength={500} {...bind('reason')} className={INPUT} /></Field>
        </>
      )}
    </FormDialog>
  )
}
