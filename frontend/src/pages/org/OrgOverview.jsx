import { useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Activity, Archive, Building2, LogOut, MailPlus, Microscope, Pencil, RotateCcw, ShieldOff, UserPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { useCountries } from '../../data/countries.js'
import { BTN, BTN_GHOST, Empty, Field, PageHeader, StatRow } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section, Timeline } from '../../components/access/ui.jsx'
import { FormDialog } from '../../components/organization/parts.jsx'
import OrganizationFields, { organizationBody, organizationValues } from '../../components/organization/OrganizationFields.jsx'
import { orgCan, orgDate, supervises } from '../../lib/organizations.js'

function Profile({ org }) {
  const country = useCountries().find(([code]) => code === org.country)?.[1] ?? org.country
  // The API only accepts http(s) addresses; older records might hold something else.
  const website = /^https?:\/\//i.test(org.website ?? '') ? <a href={org.website} target="_blank" rel="noopener noreferrer" className="text-[#0b7a86] hover:underline">{org.website}</a> : org.website
  const rows = [
    ['Type', org.organization_type_label],
    ['Email', org.email && <a href={`mailto:${org.email}`} className="text-[#0b7a86] underline-offset-2 hover:underline">{org.email}</a>],
    ['Phone', org.phone],
    ['Website', website],
    ['Address', [org.address, org.city, country].filter(Boolean).join(', ')],
  ]
  return (
    <Section icon={Building2} title="About">
      <div className="flex flex-1 flex-col px-4 text-[13.5px] text-ink sm:px-5">
        <p className="max-w-[70ch] whitespace-pre-line py-4 text-[15px] leading-relaxed wrap-anywhere">{org.description || 'No description yet.'}</p>
        <dl className="flex flex-1 flex-col divide-y divide-ink/8 border-t border-ink/8">
          {rows.map(([label, value]) => (
            <div key={label} className="grid flex-1 grid-cols-[6rem_1fr] items-center gap-3 py-2.5">
              <dt className="text-ink/65">{label}</dt>
              <dd className="min-w-0 wrap-anywhere">{value || <span className="text-ink/60">Not given</span>}</dd>
            </div>
          ))}
        </dl>
      </div>
    </Section>
  )
}

function RecentActivity({ org }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/organizations/${org.id}/activity`, { page, per_page: 6 })
  return (
    <Section icon={Activity} title="Recent activity">
      <Loadable request={request} empty={<Empty icon={Activity} title="Nothing has happened yet" />}>
        {(entries) => (
          <Timeline
            entries={entries}
            render={(e) => (
              <>
                {e.reason && <span className="block text-ink/70">Reason: {e.reason}</span>}
                <span className="block text-[11.5px] text-ink/60">{e.user ?? 'System'} · {orgDate(e.created_at, org.preferences, true)}</span>
              </>
            )}
          />
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={setPage} />
    </Section>
  )
}

export default function OrgOverview() {
  const { user, org, reloadOrg, organizations } = useOutletContext()
  const navigate = useNavigate()
  const counts = useApi(`/organizations/${org.id}/overview`)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const base = `/dashboard/organizations/${org.id}`
  const active = org.status === 'active'
  const platform = can(user, 'organizations.update')

  const done = ({ message, data }) => {
    setDialog(null)
    setResult({ ok: data?.email_sent !== false, message })
    reloadOrg()
    organizations.reload()
    counts.reload()
  }
  const post = (path) => async (values) => done((await api.post(`/organizations/${org.id}/${path}`, values)).data)
  const close = () => setDialog(null)
  const button = (key, Icon, label, primary) => (
    <button type="button" className={primary ? BTN : BTN_GHOST} onClick={() => setDialog(key)}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  )

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Building2} title="Overview" desc="The organization at a glance.">
        {platform && !org.has_owner && active && button('owner', UserPlus, 'Assign Owner', true)}
        {platform ? button('edit', Pencil, 'Edit') : orgCan(org, 'organization.update') && <Link to={`${base}/settings`} className={BTN_GHOST}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</Link>}
        {platform && active && button('suspend', ShieldOff, 'Suspend')}
        {can(user, 'organizations.delete') && org.status !== 'archived' && button('archive', Archive, 'Archive')}
        {can(user, 'organizations.delete') && !active && button('restore', RotateCcw, 'Restore', true)}
        {org.my_role && active && button('leave', LogOut, 'Leave organization')}
      </PageHeader>
      <Notice ok={result.ok}>{result.message}</Notice>
      {platform && !org.has_owner && <Notice>This organization has no active Owner. Assign one so it can manage itself.</Notice>}
      {counts.error && <Notice>{counts.error.message}</Notice>}

      <StatRow
        items={[
          { icon: Users, label: 'Members', value: counts.data?.members, to: `${base}/members` },
          { icon: Building2, label: 'Departments', value: counts.data?.departments, to: `${base}/departments` },
          { icon: Microscope, label: 'Research teams', value: counts.data?.teams, to: `${base}/teams` },
          supervises(org, user) && { icon: MailPlus, label: 'Pending invitations', value: counts.data?.pending_invitations, to: `${base}/invitations?status=pending` },
        ].filter(Boolean)}
      />

      <div className={`grid gap-5 ${supervises(org, user) ? 'xl:grid-cols-2' : ''}`}>
        <Profile org={org} />
        {supervises(org, user) && <RecentActivity org={org} />}
      </div>

      {dialog === 'edit' && (
        <FormDialog
          title="Edit organization" submitLabel="Save" wide initial={organizationValues(org)}
          send={(values) => api.put(`/organizations/${org.id}`, organizationBody(values, true))} onDone={done} onClose={close}
        >
          {(form) => <OrganizationFields form={form} org={org} withCode />}
        </FormDialog>
      )}
      {dialog === 'owner' && (
        <FormDialog title="Assign the first Owner" submitLabel="Assign Owner" initial={{ email: '' }} send={(values) => api.post(`/organizations/${org.id}/owner`, { email: values.email.trim() })} onDone={done} onClose={close}>
          {({ bind, errors }) => (
            <>
              <p className="text-[13px] text-ink/70">A member becomes Owner at once. Anybody else gets an invitation and becomes Owner after accepting it.</p>
              <Field label="Email address" required error={errors.email}><input type="email" autoComplete="off" {...bind('email')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog === 'suspend' && (
        <ConfirmDialog title={`Suspend ${org.name}?`} confirmLabel="Suspend" danger reason="required" consequences={['Members can still read everything, but nobody can change anything.', 'You can restore it at any time.']} onConfirm={post('suspend')} onClose={close} />
      )}
      {dialog === 'archive' && (
        <ConfirmDialog title={`Archive ${org.name}?`} confirmLabel="Archive" danger reason="optional" password consequences={['The organization becomes read-only for its members.', 'All data is kept. An administrator can restore it.']} onConfirm={post('archive')} onClose={close} />
      )}
      {dialog === 'restore' && (
        <ConfirmDialog title={`Restore ${org.name}?`} confirmLabel="Restore" consequences={['Members can work in it again with the roles they had.']} onConfirm={post('restore')} onClose={close} />
      )}
      {dialog === 'leave' && (
        <ConfirmDialog
          title={`Leave ${org.name}?`} confirmLabel="Leave" danger
          consequences={['You lose access to this organization and leave its teams.', 'Your past work and its history are kept.', 'To come back you need a new invitation.']}
          onConfirm={async () => {
            await api.post(`/organizations/${org.id}/leave`)
            organizations.reload()
            navigate(can(user, 'organizations.view') ? '/dashboard/organizations' : '/dashboard', { replace: true })
          }}
          onClose={close}
        />
      )}
    </div>
  )
}
