import { useRef, useState } from 'react'
import { ArrowDown, ArrowUp, FolderHeart, ListOrdered, Loader2, Pencil, Plus, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useMetalOptions, useMetalsLive } from '../../hooks/useMetals.js'
import { api, apiError } from '../../lib/api.js'
import { metalName } from '../../lib/metals.js'
import { BTN, BTN_GHOST, Empty, ICON_BTN, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LeaveGuard } from '../../components/project/SavedForm.jsx'
import { LiveState } from '../../components/samples/parts.jsx'
import GroupDialog from '../../components/metals/GroupDialog.jsx'
import { MetalLink, MetalTile } from '../../components/metals/parts.jsx'
import { MetalTabs } from './frame.jsx'

export function MetalGroups() {
  const { user } = useWorkspace()
  const request = useMetalOptions()
  const live = useMetalsLive(request.refresh, (m) => m.kind === 'group' || m.kind === 'metal')
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const can = request.data?.can ?? {}
  const done = (body) => { setDialog(null); setMessage(body.message); request.refresh() }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderHeart} title="Saved groups of metals" desc="Lists that people of your organization made, to choose several metals at once. They are not lists of an authority.">
        {can.create && <button type="button" className={BTN} onClick={() => { setMessage(''); setDialog({ kind: 'edit' }) }}><Plus className="h-4 w-4" aria-hidden="true" /> New group</button>}
      </PageHeader>
      <MetalTabs />
      <LiveState live={live} />
      <Notice ok>{message}</Notice>
      <Loadable request={request}>
        {({ groups, metals }) => (groups.length === 0 ? <section className={PANEL}><Empty icon={FolderHeart} title="No saved groups yet">{can.create ? 'Make one for the metals you often choose together.' : 'A Project Manager can make one.'}</Empty></section> : (
          <ul className="grid gap-4 lg:grid-cols-2">
            {groups.map((g) => (
              <li key={g.id} className={`${PANEL} p-4 sm:p-5`}>
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0"><h2 className="font-display text-[17px] font-semibold text-ink wrap-anywhere">{g.name}</h2><p className="text-[12.5px] text-ink/70">Made by {g.created_by?.name ?? 'somebody who has left'} for your organization</p></div>
                  {can.create && (g.created_by?.id === user.id || can.manage_settings) && (
                    <span className="flex gap-1">
                      <button type="button" className={ICON_BTN} aria-label={`Change ${g.name}`} title="Change" onClick={() => setDialog({ kind: 'edit', group: g })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                      <button type="button" className={ICON_BTN} aria-label={`Delete ${g.name}`} title="Delete" onClick={() => setDialog({ kind: 'delete', group: g })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
                    </span>
                  )}
                </div>
                {g.description && <p className="mt-2 text-[13px] text-ink wrap-anywhere">{g.description}</p>}
                <ul className="mt-3 flex flex-wrap gap-2">
                  {g.metal_ids.map((id) => metals.find((m) => m.id === id)).filter(Boolean).map((m) => <li key={m.id} className="flex items-center gap-2 rounded-lg border border-ink/12 py-1 pl-1 pr-2.5 text-[13px]"><MetalTile metal={m} /><span><MetalLink metal={m} />{m.state === 'archived' && <span className="block text-[12px] text-ink/70">Archived</span>}</span></li>)}
                </ul>
              </li>
            ))}
          </ul>
        ))}
      </Loadable>
      {dialog?.kind === 'edit' && <GroupDialog group={dialog.group} onDone={done} onClose={() => setDialog(null)} />}
      {dialog?.kind === 'delete' && <ConfirmDialog title={`Delete ${dialog.group.name}?`} confirmLabel="Delete" danger consequences={['Projects that were filled from it keep their metals.']} onConfirm={async () => done((await api.delete(`/metal-groups/${dialog.group.id}`)).data)} onClose={() => setDialog(null)} />}
    </div>
  )
}

const same = (a, b) => a.length === b.length && a.every((id, i) => id === b[i])

/** In which order the organization sees the metals, in every list and selector. */
export function MetalOrder() {
  const request = useApi('/organization-metals', { per_page: 100, is_active: 1 })
  const live = useMetalsLive(request.refresh, (m) => m.kind === 'metal' || m.kind === 'settings')
  const [state, setState] = useState({ busy: false, ok: true, message: '' })
  const [ids, setIds] = useState(null) // what this person moved and has not saved
  const started = useRef(null) // the order they saw when they began
  const metals = request.data ?? []
  const placed = metals.filter((m) => m.settings.position !== null).sort((a, b) => a.settings.position - b.settings.position).map((m) => m.id)
  const all = metals.map((m) => m.id)
  const shown = ids ? [...ids.filter((id) => all.includes(id)), ...all.filter((id) => !ids.includes(id))] : all
  const manages = request.meta?.can?.manage_settings
  const changed = ids !== null && !same(started.current, placed)
  const names = (list) => list.map((id) => metals.find((m) => m.id === id)?.symbol).filter(Boolean).join(', ') || 'by atomic number'

  const move = (index, by) => {
    if (ids === null) started.current = placed
    const next = [...shown]
    next.splice(index + by, 0, ...next.splice(index, 1))
    setIds(next)
    setState({ busy: false, ok: true, message: '' })
  }
  const save = async (order) => {
    setState({ busy: true, ok: true, message: '' })
    try {
      const { data } = await api.put('/organization-metals/order', { ids: order, before: started.current ?? placed })
      setIds(null)
      setState({ busy: false, ok: true, message: data.message })
    } catch (err) {
      setState({ busy: false, ok: false, message: apiError(err).message })
    }
    request.refresh()
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ListOrdered} title="Order of the metals" desc="How your organization sees the metals in every list. Favourites always come first when you choose one." />
      <MetalTabs />
      <LiveState live={live} />
      <LeaveGuard dirty={ids !== null} />
      <Notice ok={state.ok}>{state.message}</Notice>
      {changed && (
        <div role="alert" className="rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3 text-[13px] text-amber-900">
          <p className="font-semibold">Somebody else saved another order in the meantime.</p>
          <p className="mt-1">Theirs: {names(placed)}</p><p>Yours: {names(shown)}</p>
          <span className="mt-2.5 flex flex-wrap gap-2"><button type="button" className={BTN_GHOST} onClick={() => setIds(null)}>Take theirs</button><button type="button" className={BTN_GHOST} onClick={() => { started.current = placed; setState({ busy: false, ok: true, message: 'Your order is kept. Save it to replace theirs.' }) }}>Keep mine</button></span>
        </div>
      )}
      <section className={PANEL} aria-label="Order">
        <Loadable request={request}>
          {() => (
            <ol className="divide-y divide-ink/8">
              {shown.map((id, i) => {
                const m = metals.find((x) => x.id === id)
                const button = (by, label, Icon) => <button type="button" className={`${ICON_BTN} disabled:opacity-30`} disabled={state.busy || (by < 0 ? i === 0 : i === shown.length - 1)} aria-label={`Move ${metalName(m)} ${label}`} onClick={() => move(i, by)}><Icon className="h-4 w-4" aria-hidden="true" /></button>
                return <li key={id} className="flex items-center gap-3 px-4 py-2 text-[13px] text-ink"><span className="w-6 text-right tabular-nums text-ink/70">{i + 1}</span><MetalTile metal={m} /><span className="min-w-0 flex-1 wrap-anywhere">{metalName(m)}</span>{manages && <span className="flex">{button(-1, 'up', ArrowUp)}{button(1, 'down', ArrowDown)}</span>}</li>
              })}
            </ol>
          )}
        </Loadable>
        {manages && (
          <div className="flex flex-wrap gap-2 border-t border-ink/8 p-4">
            <button type="button" className={BTN} disabled={ids === null || state.busy || changed} onClick={() => save(shown)}>{state.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Save order</button>
            {ids !== null && <button type="button" className={BTN_GHOST} disabled={state.busy} onClick={() => setIds(null)}>Cancel</button>}
            {ids === null && placed.length > 0 && <button type="button" className={BTN_GHOST} disabled={state.busy} onClick={() => { started.current = placed; save([]) }}>Back to the order by atomic number</button>}
          </div>
        )}
      </section>
      {request.data && !manages && <p className="text-[12.5px] text-ink/70">The Owner or an Admin of your organization can change the order.</p>}
    </div>
  )
}
