import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Plus, Ruler } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLaboratoryLive } from '../../hooks/useLaboratory.js'
import { METHOD_KINDS, methodPath, publishedPath, typesText } from '../../lib/laboratory.js'
import { labelOf } from '../../lib/research.js'
import { BTN, Empty, PANEL, Table } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { useMetalNames } from '../../components/metals/select.jsx'
import { NewMethodDialog } from '../../components/laboratory/MethodDialogs.jsx'
import { VersionState } from '../../components/laboratory/parts.jsx'

export default function Methods({ laboratory: l }) {
  const { readOnly } = useWorkspace()
  const navigate = useNavigate()
  const names = useMetalNames()
  const request = useApi(`/laboratories/${l.id}/methods`, {}, l.id)
  const write = l.can.work && !readOnly && l.status !== 'archived'
  const instruments = useApi(write ? `/laboratories/${l.id}/instruments` : null, {}, l.id)
  useLaboratoryLive(() => { request.refresh(); instruments.refresh() }, (m) => ['method', 'instrument'].includes(m.kind) && (m.laboratory_id === l.id || m.laboratory_id === null))
  const [adding, setAdding] = useState(false)
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <p className="max-w-[75ch] text-[13px] text-ink/75">Methods as this laboratory does them. Only an approved version can be chosen for an analysis.</p>
        {write && <button type="button" className={BTN} onClick={() => setAdding(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New method</button>}
      </div>
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={Ruler} title="No methods yet">{l.can.inside ? 'Add your version of a published method, or an in-house method.' : 'No method of this laboratory is approved yet.'}</Empty>}>
          {(rows) => (
            <Table
              free heads={['Method', 'Type', 'Versions', 'Metals', 'Sample types', 'Based on']}
              rows={rows.map((m) => {
                const shown = m.versions.find((v) => v.state === 'approved') ?? m.versions[0]
                return [m.id, [
                  <span key="n"><Link to={methodPath(m.id)} className={LINK}>{m.code}</Link><span className="block text-[12px] text-ink/70 wrap-anywhere">{m.name}</span></span>, labelOf(METHOD_KINDS, m.kind),
                  <ul key="v" className="space-y-1">{m.versions.filter((v) => v.state !== 'replaced').map((v) => <li key={v.id} className="flex items-center gap-2">{v.number} <VersionState value={v.state} /></li>)}</ul>, names(shown?.metal_ids), typesText(shown?.sample_types),
                  m.published ? <Link key="p" to={publishedPath(m.published.id)} className={LINK}>{m.published.method_code}</Link> : 'In-house method',
                ]]
              })}
            />
          )}
        </Loadable>
      </section>
      {adding && <NewMethodDialog laboratoryId={l.id} instruments={instruments.data ?? []} onClose={() => setAdding(false)} onDone={({ data }) => navigate(methodPath(data.id))} />}
    </div>
  )
}
