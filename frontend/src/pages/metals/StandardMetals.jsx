import { useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { History, Pencil, Plus, ShieldCheck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalsLive } from '../../hooks/useMetals.js'
import { metalName } from '../../lib/metals.js'
import { fmtTime } from '../../lib/research.js'
import { BTN, DataTable, ICON_BTN, PageHeader, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { LiveMark } from '../../components/samples/parts.jsx'
import { Bangla, MetalMarks, MetalTile } from '../../components/metals/parts.jsx'
import { HistoryDialog, MetalActions } from './frame.jsx'
import { STANDARD } from './MetalFormPages.jsx'

/** The metals that everybody shares, for a platform administrator. They are never deleted. */
export default function StandardMetals() {
  const context = useOutletContext()
  const p = context.workspace.data?.organization.preferences
  const request = useApi('/metals', { per_page: 100 })
  const live = useMetalsLive(request.refresh, undefined, { standard: true })
  const [history, setHistory] = useState(null)
  const [message, setMessage] = useState('')
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ShieldCheck} title="Standard metals" desc="The metals every organization shares. Every change needs a source and a reason, and reaches all open pages at once.">
        <Link to={`${STANDARD}/new`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> Add standard metal</Link>
      </PageHeader>
      <LiveMark live={live} timezone={p?.timezone} />
      <Notice ok>{message}</Notice>
      <section className={PANEL} aria-label="Standard metals">
        <Loadable request={request}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable free className="min-w-240">
                <thead className="border-b border-ink/8"><tr>{['Metal', 'Status', 'Not set', 'Last change', 'Actions'].map((h) => <th key={h} scope="col" className={`${TH} ${{ Metal: 'w-68', Actions: 'w-36' }[h] ?? ''}`}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((m) => (
                    <tr key={m.id}>
                      <td className={TD}><span className="flex items-center gap-3"><MetalTile metal={m} /><span><Link to={`${STANDARD}/${m.id}/edit`} className={LINK}>{m.name}</Link><Bangla className="block text-ink/75">{m.name_bn}</Bangla></span></span></td>
                      <td className={TD}><MetalMarks metal={m} /></td>
                      <td className={TD}>{m.missing.map((field) => field.replace('_', ' ').replace('iarc', 'IARC').replace('cas', 'CAS')).join(', ').replace(/^./, (c) => c.toUpperCase()) || 'Everything is set'}</td>
                      <td className={TD}>Version {m.version}<span className="block text-[12px] text-ink/70">{fmtTime(m.updated_at, p)}</span></td>
                      <td className={TD}>
                        <span className="flex flex-wrap items-center gap-1.5">
                          {m.state !== 'archived' && <Link to={`${STANDARD}/${m.id}/edit`} className={ICON_BTN} aria-label={`Edit ${metalName(m)}`} title="Edit"><Pencil className="h-4 w-4" aria-hidden="true" /></Link>}
                          <button type="button" className={ICON_BTN} aria-label={`History of ${metalName(m)}`} title="History" onClick={() => setHistory(m)}><History className="h-4 w-4" aria-hidden="true" /></button>
                          <MetalActions small metal={m} path="/metals" can={{ archive: m.state === 'active', restore: m.state === 'archived' }} onDone={(body) => { setMessage(body.message); request.refresh() }} />
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
      </section>
      {history && <HistoryDialog metal={history} url={`/metals/${history.id}/history`} p={p} onClose={() => setHistory(null)} />}
    </div>
  )
}
