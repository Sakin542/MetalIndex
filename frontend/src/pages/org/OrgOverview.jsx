import { useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { Activity, Building2, LogOut, MailPlus, Microscope, Pencil, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { clearWorkspace } from '../../lib/workspace.js'
import { useCountries } from '../../data/countries.js'
import { BTN_GHOST, Empty, PageHeader, StatRow } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section, Timeline } from '../../components/access/ui.jsx'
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
  const { user, org, organizations } = useOutletContext()
  const navigate = useNavigate()
  const counts = useApi(`/organizations/${org.id}/overview`)
  const [leaving, setLeaving] = useState(false)
  const base = `/dashboard/organizations/${org.id}`

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Building2} title="Overview" desc="The organization at a glance.">
        {orgCan(org, 'organization.update') && <Link to={`${base}/settings`} className={BTN_GHOST}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</Link>}
        {org.is_member && org.status === 'active' && <button type="button" className={BTN_GHOST} onClick={() => setLeaving(true)}><LogOut className="h-4 w-4" aria-hidden="true" /> Leave organization</button>}
      </PageHeader>
      {!org.has_owner && supervises(org, user) && <Notice>This organization has no active Owner. A MetalIndex administrator can assign one.</Notice>}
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

      {leaving && (
        <ConfirmDialog
          title={`Leave ${org.name}?`} confirmLabel="Leave" danger
          consequences={['You lose access to this organization and leave its teams.', 'Your past work and its history are kept.', 'To come back you need a new invitation.']}
          onConfirm={async () => {
            await api.post(`/organizations/${org.id}/leave`)
            organizations.mutate((data) => ({ ...data, current_organization_id: null, organizations: data.organizations.filter((o) => o.id !== org.id) }))
            clearWorkspace()
            navigate('/dashboard', { replace: true })
          }}
          onClose={() => setLeaving(false)}
        />
      )}
    </div>
  )
}
