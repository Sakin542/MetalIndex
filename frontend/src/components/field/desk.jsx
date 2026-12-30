// What the Field monitor and the page of a field record share.
import { useState } from 'react'
import { AlertTriangle, CircleCheck, CircleX, Info, ShieldOff, Smartphone } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useCalm, useLive } from '../../hooks/useLive.js'
import { api } from '../../lib/api.js'
import { fmtTime } from '../../lib/research.js'
import { ConfirmDialog } from '../access/ui.jsx'
import { BTN_GHOST, DataTable, TD, TH } from '../dashboard/ui.jsx'
import { useWorkspace } from '../research/context.js'

export const FIELD_HOME = '/dashboard/field'
export const recordPath = (id) => `${FIELD_HOME}/visits/${id}`
export const ROLES = { collector: 'Collector', leader: 'Team leader', witness: 'Witness' }
export const GPS = { gps: 'Device GPS', manual: 'Typed by hand', map: 'Map pin' }
export const count = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

/** heads: names of the columns; rows: [key, cells] */
export function Table({ heads, rows }) {
  return (
    <div className="overflow-x-auto">
      <DataTable>
        <thead className="border-b border-ink/8"><tr>{heads.map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
        <tbody className="divide-y divide-ink/6">{rows.map(([key, cells]) => <tr key={key}>{cells.map((cell, i) => <td key={heads[i]} className={`${TD} wrap-anywhere`}>{cell ?? '–'}</td>)}</tr>)}</tbody>
      </DataTable>
    </div>
  )
}

const LEVEL = { error: ['Error', CircleX, 'text-red-700'], warning: ['Warning', AlertTriangle, 'text-[#9a4a06]'], info: ['Info', Info, 'text-ink/70'], solved: ['Solved', CircleCheck, 'text-leaf-700'] }
export function Level({ value }) {
  const [label, Icon, look] = LEVEL[value]
  return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap font-semibold ${look}`}><Icon className="h-4 w-4 shrink-0" aria-hidden="true" /> {label}</span>
}

/** Both times of something that arrived late: when it happened, and when the server got it. */
export function Times({ at, received }) {
  const { p } = useWorkspace()
  const late = at && received && new Date(received) - new Date(at) > 120000
  return <span className="tabular-nums">{at ? fmtTime(at, p) : 'Time not known'}{late && <span className="block text-[12px] text-ink/70">Received {fmtTime(received, p)}</span>}</span>
}

/** What each phone said last. Nobody can know more about a phone without a connection. */
export function Phones({ rows, withVisit, onChange }) {
  const { p } = useWorkspace()
  const [ask, setAsk] = useState(null)
  return (
    <>
      <ul className="max-h-96 divide-y divide-ink/6 overflow-y-auto">
      {rows.map((s, i) => (
        <li key={`${s.device_id}-${i}`} className="px-4 py-2.5 text-[13px] text-ink sm:px-5">
          <strong className="block wrap-anywhere">{s.user.name}</strong>
          <span className="block">{s.signed_out ? 'Device signed out. ' : ''}{s.last_sync_at ? `Last sync ${fmtTime(s.last_sync_at, p)}` : `No sync yet, prepared ${fmtTime(s.prepared_at, p)}`}</span>
          <span className="block text-ink/75 wrap-anywhere">{s.device}{withVisit && `, ${withVisit(s)}`}</span>
          {s.last_sync_at && (s.waiting > 0 || s.drafts > 0) && <span className="block">Then on the phone: {[s.waiting > 0 && `${s.waiting} waiting`, s.drafts > 0 && `${s.drafts} not finished`].filter(Boolean).join(', ')}</span>}
          <button type="button" className={`${BTN_GHOST} mt-2`} onClick={() => setAsk(s)}>{s.signed_out ? <Smartphone className="h-4 w-4" aria-hidden="true" /> : <ShieldOff className="h-4 w-4" aria-hidden="true" />} {s.signed_out ? 'Allow again' : 'Sign out device'}</button>
        </li>
      ))}
    </ul>
    {ask && (
      <ConfirmDialog
        title={ask.signed_out ? `Allow the device of ${ask.user.name} again?` : `Sign out the device of ${ask.user.name}?`} confirmLabel={ask.signed_out ? 'Allow again' : 'Sign out'} danger={!ask.signed_out}
        consequences={ask.signed_out ? ['It can prepare visits and send its records again, after a new login.'] : ['It gets no data any more and cannot send. Its login ends.', 'What is stored on it stays there, because the server cannot reach into a phone.', 'Records on it that were not sent are not lost. Allow it again to receive them.']}
        onConfirm={async () => { await api.post(`/field/devices/${ask.device_id}/block`, { blocked: !ask.signed_out }); setAsk(null); onChange() }} onClose={() => setAsk(null)}
      />
    )}
    </>
  )
}

/** An answer of the API that follows the field work of a project. wants(message): which messages matter. */
export function useFieldData(url, projectId, wants = () => true) {
  const { user } = useWorkspace()
  const request = useApi(url)
  const calm = useCalm(request.refresh)
  const live = useLive(projectId ? [Number(projectId)] : [], user.id, 'field', (message) => { if (!message || wants(message)) calm() })
  return { request, live }
}
