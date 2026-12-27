import { Activity, LogIn } from 'lucide-react'
import { formatDate, humanize, LOGIN_FAILURE } from '../../lib/access.js'
import { Badge, DataTable, Empty, TD, TH } from '../dashboard/ui.jsx'
import { Loadable } from './ui.jsx'

const show = (value) => (Array.isArray(value) ? value.join(', ') || 'none' : value === null || value === '' ? 'empty' : typeof value === 'object' ? JSON.stringify(value) : String(value))

/** Old and new values of one entry. */
export function Changes({ entry }) {
  const before = entry.old_values ?? {}
  const after = entry.new_values ?? {}
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])].filter((k) => show(before[k] ?? null) !== 'none' && show(after[k] ?? null) !== 'none')
  if (keys.length === 0) return null
  return (
    <details className="mt-1 text-[12px] text-ink/70">
      <summary className="w-fit cursor-pointer rounded font-semibold text-[#0b7a86]">Details</summary>
      <dl className="mt-1 space-y-0.5 wrap-anywhere">
        {keys.map((k) => (
          <div key={k}>
            <dt className="inline font-semibold">{humanize(k)}: </dt>
            <dd className="inline">
              {k in before && <span className={k in after ? 'line-through' : ''}>{show(before[k])}</span>}
              {k in before && k in after && ' → '}
              {k in after && show(after[k])}
            </dd>
          </div>
        ))}
      </dl>
    </details>
  )
}

export function ActivityList({ request }) {
  return (
    <Loadable request={request} empty={<Empty icon={Activity} title="No entries">Nothing was recorded for this selection.</Empty>}>
      {(entries) => (
        <div className="overflow-x-auto">
          <DataTable className="dash-table-tall min-w-180">
            <thead className="border-b border-ink/8">
              <tr>
                {['Time', 'Who', 'What', 'IP address'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-ink/6">
              {entries.map((e) => (
                <tr key={e.id}>
                  <td className={`${TD} whitespace-nowrap align-top`}>{formatDate(e.created_at)}</td>
                  <td className={`${TD} align-top`}>
                    {e.user?.name ?? 'System'}
                    {e.user && <span className="block text-[12px] text-ink/55">{e.user.email}</span>}
                  </td>
                  <td className={`${TD} align-top`}>
                    <Badge tone="blue">{humanize(e.action)}</Badge>
                    <span className="mt-1 block">{e.description}</span>
                    {e.reason && <span className="block text-[12px] text-ink/65">Reason: {e.reason}</span>}
                    <Changes entry={e} />
                  </td>
                  <td className={`${TD} align-top text-[12px]`}>{e.ip_address ?? '–'}</td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </div>
      )}
    </Loadable>
  )
}

export function LoginTable({ request, withUser = false }) {
  return (
    <Loadable request={request} empty={<Empty icon={LogIn} title="No sign-ins">Nothing was recorded for this selection.</Empty>}>
      {(entries) => (
        <div className="overflow-x-auto">
          <DataTable className="min-w-140">
            <thead className="border-b border-ink/8">
              <tr>
                {['Time', ...(withUser ? ['Email'] : []), 'Result', 'Device', 'IP address'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-ink/6">
              {entries.map((e) => (
                <tr key={e.id}>
                  <td className={`${TD} whitespace-nowrap`}>{formatDate(e.created_at)}</td>
                  {withUser && (
                    <td className={TD}>
                      {e.email}
                      <span className="block text-[12px] text-ink/55">{e.user?.name ?? 'No such account'}</span>
                    </td>
                  )}
                  <td className={TD}>
                    <Badge tone={e.successful ? 'green' : 'red'}>{e.successful ? 'Success' : 'Failed'}</Badge>
                    {!e.successful && <span className="ml-2 text-[12px] text-ink/65">{LOGIN_FAILURE[e.failure_reason] ?? e.failure_reason}</span>}
                  </td>
                  <td className={TD}>{e.device}</td>
                  <td className={`${TD} text-[12px]`}>{e.ip_address ?? '–'}</td>
                </tr>
              ))}
            </tbody>
          </DataTable>
        </div>
      )}
    </Loadable>
  )
}
