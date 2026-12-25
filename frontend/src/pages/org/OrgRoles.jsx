import { useOutletContext } from 'react-router-dom'
import { Check, Minus, ShieldCheck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { PageHeader, PANEL, TD } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'

const EXTRA = [
  'A Department Head also manages the teams of their own department.',
  'A Team Leader edits their own team and chooses its members from the organization.',
  'Everybody can leave the organization, except its last Owner. A role here never gives rights on the MetalIndex platform.',
]

export default function OrgRoles() {
  const { org } = useOutletContext()
  const request = useApi(`/organizations/${org.id}/roles`)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ShieldCheck} title="Roles & Permissions" desc="What each role may do in an organization. It is the same everywhere and cannot be changed." />
      <section className={PANEL} aria-label="Roles and permissions">
        <Loadable request={request}>
          {({ roles, permissions }) => (
            <div className="overflow-x-auto">
              <table className="dash-table dash-sticky min-w-200">
                <thead>
                  <tr>
                    <th scope="col" className="border-b border-ink/10 p-3 text-left align-bottom text-[13px] font-semibold text-ink">Permission</th>
                    {roles.map((r) => (
                      <th key={r.value} scope="col" className={`border-b border-ink/10 p-3 text-center align-top text-[13px] font-semibold text-ink ${r.value === org.my_role ? 'bg-mint/70' : ''}`}>
                        {r.label}
                        {r.value === org.my_role && <span className="block text-[11.5px] font-normal text-leaf-700">Your role</span>}
                        <span className="mt-1 block text-[11.5px] font-normal text-ink/60">{r.description}</span>
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {permissions.map((p) => (
                    <tr key={p.value}>
                      <th scope="row" className={`${TD} text-left font-semibold`}>{p.label}<span className="block text-[12px] font-normal text-ink/60">{p.description}</span></th>
                      {roles.map((r) => {
                        const yes = r.permissions.includes(p.value)
                        const Icon = yes ? Check : Minus
                        return <td key={r.value} className={`${TD} text-center ${r.value === org.my_role ? 'bg-mint/70' : ''}`}><Icon role="img" aria-label={yes ? 'Yes' : 'No'} className={`mx-auto h-5 w-5 ${yes ? 'text-leaf-600' : 'text-ink/30'}`} /></td>
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Loadable>
        <ul className="list-disc space-y-1 border-t border-ink/8 py-4 pl-9 pr-5 text-[13px] text-ink/75">{EXTRA.map((text) => <li key={text}>{text}</li>)}</ul>
      </section>
    </div>
  )
}
