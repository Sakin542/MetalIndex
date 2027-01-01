import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Atom, CircleCheck, FolderHeart, Loader2, Pencil, TriangleAlert } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalOptions, useMetalsLive } from '../../hooks/useMetals.js'
import { api, apiError } from '../../lib/api.js'
import { countsText, differences, TARGET_USES } from '../../lib/metals.js'
import { BTN, BTN_GHOST, DataTable, Empty, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { LiveState } from '../../components/samples/parts.jsx'
import { LeaveGuard } from '../../components/project/SavedForm.jsx'
import RemovalDialog from '../../components/metals/RemovalDialog.jsx'
import ConflictDialog from '../../components/metals/ConflictDialog.jsx'
import GroupDialog from '../../components/metals/GroupDialog.jsx'
import { MetalChecks, useMetalNames } from '../../components/metals/select.jsx'
import { Bangla, MetalLink, MetalMarks, MetalTile } from '../../components/metals/parts.jsx'
import { useProject } from './ProjectLayout.jsx'

const sorted = (ids) => [...ids].sort((a, b) => a - b)
const same = (a, b) => JSON.stringify(sorted(a)) === JSON.stringify(sorted(b))

function TargetForm({ url, saved, onSaved, onClose }) {
  const [start, setStart] = useState(() => ({ ids: saved.metals.map((m) => m.id), version: saved.project.version }))
  const [ids, setIds] = useState(start.ids)
  const [state, setState] = useState({ busy: false, failure: '', errors: {} })
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const names = useMetalNames()
  const can = useMetalOptions().data?.can
  const put = (confirm) => api.put(url, { metal_ids: ids, version: start.version, ...(confirm ? { confirm_removal: true } : {}) })
  const finish = ({ data }) => onSaved(data)
  const fail = async (err) => {
    const { code, data } = err.response?.data ?? {}
    if (code === 'edit_conflict') {
      const now = (await api.get(url)).data.data
      const theirs = now.metals.map((m) => m.id)
      // Somebody changed something else of the project: nothing to decide, save on top of it.
      if (same(theirs, start.ids)) setStart({ ids: theirs, version: now.project.version })
      setDialog({ kind: 'conflict', theirs, version: now.project.version })
      return
    }
    if (code === 'target_metals_in_use') return setDialog({ kind: 'removal', metals: data.metals })
    const { message: failure, errors } = apiError(err)
    setState({ busy: false, failure, errors })
  }
  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, failure: '', errors: {} })
    await put(false).then(finish).catch(fail).catch((err) => setState({ busy: false, failure: apiError(err).message, errors: {} }))
    setState((s) => ({ ...s, busy: false }))
  }
  const errors = Object.entries(state.errors).find(([key]) => key.startsWith('metal_ids'))?.[1]
  return (
    <>
      <LeaveGuard dirty={!same(ids, start.ids)} />
      <form onSubmit={submit} className={`${PANEL} space-y-4 p-4 sm:p-5`} aria-label="Change the target metals">
        <Notice>{!errors && state.failure}</Notice>
        <Notice ok>{message}</Notice>
        <MetalChecks label="Target metals" value={ids} onChange={setIds} error={errors} hint="A form, for example chromium VI, is chosen on its own. Its results are never counted in the total.">
          {can?.create && ids.length > 0 && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'group' })}><FolderHeart className="h-4 w-4" aria-hidden="true" /> Save these as a group</button>}
        </MetalChecks>
        <div className="btn-row border-t border-ink/8 pt-4">
          <button type="submit" className={BTN} disabled={state.busy}>{state.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Save target metals</button>
          <button type="button" className={BTN_GHOST} disabled={state.busy} onClick={onClose}>Cancel</button>
        </div>
      </form>
      {dialog?.kind === 'removal' && <RemovalDialog metals={dialog.metals} onConfirm={async () => finish(await put(true))} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'group' && <GroupDialog ids={ids} onDone={(body) => { setDialog(null); setMessage(body.message) }} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'conflict' && (
        <ConflictDialog
          rows={differences({ ids: sorted(start.ids) }, { ids: sorted(ids) }, { ids: sorted(dialog.theirs) })} labelOf={() => 'Target metals'} show={(value) => names(value) || 'None'} onClose={() => setDialog(null)}
          onApply={(taken) => { if (taken.length) setIds(dialog.theirs); setStart({ ids: dialog.theirs, version: dialog.version }); setDialog(null) }}
        />
      )}
    </>
  )
}

/** The metals a project looks for, what is there for each of them, and what nobody has set yet. */
export default function TargetMetals() {
  const { project, reload } = useProject()
  const url = `/projects/${project.id}/target-metals`
  const request = useApi(url)
  const live = useMetalsLive(request.refresh, (m) => m.kind !== 'group' && (m.kind !== 'targets' || m.id === project.id))
  const [editing, setEditing] = useState(false)
  const [message, setMessage] = useState('')
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <LiveState live={live} />
        {request.data?.can_update && !editing && <button type="button" className={BTN} onClick={() => { setMessage(''); setEditing(true) }}><Pencil className="h-4 w-4" aria-hidden="true" /> Change target metals</button>}
      </div>
      <Notice ok>{message}</Notice>
      <Loadable request={request}>
        {(data) => (
          <div className="space-y-4">
            {editing && <TargetForm url={url} saved={data} onClose={() => setEditing(false)} onSaved={(body) => { request.mutate(() => body.data); setEditing(false); setMessage(body.message); reload() }} />}
            <section className={PANEL} aria-label="Target metals">
              {data.metals.length === 0 ? <Empty icon={Atom} title="No target metals yet">{data.can_update ? 'Choose the metals this project looks for.' : 'A Project Manager chooses them.'}</Empty> : (
                <div className="overflow-x-auto">
                  <DataTable className="min-w-180">
                    <thead className="border-b border-ink/8"><tr>{['Metal', 'In this project', 'Missing'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                    <tbody className="divide-y divide-ink/6">
                      {data.metals.map((m) => (
                        <tr key={m.id}>
                          <td className={TD}><span className="flex items-center gap-3"><MetalTile metal={m} /><span className="space-y-1"><MetalLink metal={m} /><Bangla className="block text-ink/75">{m.name_bn}</Bangla><MetalMarks metal={m} /></span></span></td>
                          <td className={TD}>{countsText(m.uses, TARGET_USES) || <span className="text-ink/65">Nothing yet</span>}</td>
                          <td className={TD}>
                            {m.warnings.length ? <ul className="space-y-1">{m.warnings.map((w) => <li key={w.kind} className="flex items-start gap-1.5 font-semibold text-[#9a4a06]"><TriangleAlert className="mt-px h-4 w-4 shrink-0" aria-hidden="true" /> {w.text}</li>)}</ul>
                              : data.sample_types.length ? <span className="flex items-center gap-1.5"><CircleCheck className="h-4 w-4 shrink-0 text-leaf-700" aria-hidden="true" /> Holding times and limits are there</span> : <span className="text-ink/65">Choose the sample environments of the project first</span>}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </DataTable>
                </div>
              )}
            </section>
            {data.metals.some((m) => m.warnings.length > 0) && <p className="text-[13px] text-ink/75">Checked for {data.sample_types.map((t) => t.label.toLowerCase()).join(', ')}. Holding times are entered under <Link to="/dashboard/preservation-rules" className={LINK}>Preservation rules</Link>, each with its source.</p>}
          </div>
        )}
      </Loadable>
    </div>
  )
}
