import { useState } from 'react'
import { Bookmark, Share2, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { BTN, Empty, Field, ICON_BTN, INPUT } from '../dashboard/ui.jsx'
import { Loadable, Notice } from '../access/ui.jsx'

/** Named views: the position, layers and filters, not the data. */
export default function ViewsPanel({ project, stateOf, onOpen }) {
  const request = useApi('/map/views', { project_id: project }, project)
  const [name, setName] = useState('')
  const [shared, setShared] = useState(false)
  const [message, setMessage] = useState(null) // { ok, text }
  const run = async (action, done) => {
    setMessage(null)
    try {
      const { data } = await action()
      done?.()
      setMessage({ ok: true, text: data.message })
      request.reload()
    } catch (err) {
      setMessage({ ok: false, text: apiError(err).message })
    }
  }
  const save = (e) => {
    e.preventDefault()
    run(() => api.post('/map/views', { name: name.trim(), project_id: project || null, is_shared: shared, state: stateOf() }), () => { setName(''); setShared(false) })
  }
  return (
    <div className="space-y-4">
      <form onSubmit={save} className="space-y-2.5">
        <Field label="Save what the map shows now"><input value={name} maxLength={100} required onChange={(e) => setName(e.target.value)} placeholder="Name of the view" className={INPUT} /></Field>
        {/* In place before the permission is known, so that the button does not move under the pointer. */}
        {project && request.meta?.can_share !== false && <label className="flex cursor-pointer items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={shared} disabled={!request.meta?.can_share} onChange={(e) => setShared(e.target.checked)} /> Share it with the project</label>}
        <button type="submit" className={BTN} disabled={!name.trim()}><Bookmark className="h-4 w-4" aria-hidden="true" /> Save view</button>
      </form>
      <Notice ok={message?.ok}>{message?.text}</Notice>
      <div className="rounded-lg border border-ink/12 bg-white">
        <Loadable request={request} empty={<Empty icon={Bookmark} title="No saved views yet" />}>
          {(views) => (
            <ul className="divide-y divide-ink/8">
              {views.map((view) => (
                <li key={view.id} className="flex items-center gap-1 pr-1.5">
                  <button type="button" onClick={() => onOpen(view.state)} className="min-w-0 flex-1 px-3 py-2 text-left text-[13px] text-ink hover:bg-mint focus-visible:-outline-offset-2">
                    <span className="block font-semibold wrap-anywhere">{view.name}</span>
                    <span className="block text-[12px] text-ink/70">{view.is_shared ? `Shared with the project${view.is_own ? '' : ` by ${view.owner}`}` : 'Only for you'}</span>
                  </button>
                  {view.can_change && (request.meta?.can_share || view.is_shared) && <button type="button" className={ICON_BTN} aria-label={view.is_shared ? `Stop sharing ${view.name}` : `Share ${view.name}`} title={view.is_shared ? 'Stop sharing' : 'Share with the project'} onClick={() => run(() => api.put(`/map/views/${view.id}`, { is_shared: !view.is_shared }))}><Share2 className={`h-4 w-4 ${view.is_shared ? 'text-leaf-700' : ''}`} aria-hidden="true" /></button>}
                  {view.can_change && <button type="button" className={ICON_BTN} aria-label={`Delete ${view.name}`} title="Delete" onClick={() => run(() => api.delete(`/map/views/${view.id}`))}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
                </li>
              ))}
            </ul>
          )}
        </Loadable>
      </div>
      <p className="text-[12px] text-ink/70">A view and the address of this page give no access: whoever opens them sees only what they may see.</p>
    </div>
  )
}
