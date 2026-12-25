import { useRef, useState } from 'react'
import { Download, Loader2, Paperclip, Trash2, Upload } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { fmtSize, fmtTime } from '../../lib/research.js'
import { BTN_GHOST, ICON_BTN } from '../dashboard/ui.jsx'
import { Loadable, Notice } from '../access/ui.jsx'
import { useWorkspace } from './context.js'

/** Photos and documents of a record. A download link is made when it is needed and works for a few minutes. */
export default function Files({ type, id }) {
  const { p } = useWorkspace()
  const request = useApi('/attachments', { type, id })
  const input = useRef(null)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')

  const run = async (work) => {
    setBusy(true)
    setFailure('')
    try {
      await work()
    } catch (err) {
      setFailure(apiError(err).message)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }
  const upload = (file) => file && run(async () => {
    const form = new FormData()
    Object.entries({ type, id, file }).forEach(([k, v]) => form.append(k, v))
    await api.post('/attachments', form, { timeout: 120000 })
    request.reload()
  })
  const open = (file) => run(async () => {
    const { data } = await api.get(`/attachments/${file.id}/link`)
    window.location.assign(api.defaults.baseURL + data.data.url)
  })
  const remove = (file) => window.confirm(`Delete ${file.name}? This cannot be undone.`) && run(async () => {
    await api.delete(`/attachments/${file.id}`)
    request.reload()
  })

  return (
    <section aria-label="Files" className="mt-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="flex items-center gap-2 font-display text-[15px] font-semibold text-ink"><Paperclip className="h-4 w-4 text-ink/60" aria-hidden="true" /> Photos and files</h3>
        {request.meta?.can_upload && (
          <label className={`${BTN_GHOST} cursor-pointer focus-within:ring-2 focus-within:ring-leaf-600`}>
            {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Upload className="h-4 w-4" aria-hidden="true" />} Add file
            <input ref={input} type="file" className="sr-only" accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.txt,.xlsx,.docx" disabled={busy} onChange={(e) => upload(e.target.files[0])} />
          </label>
        )}
      </div>
      <Notice className="mt-2">{failure}</Notice>
      <Loadable request={request} empty={<p className="py-3 text-[13px] text-ink/60">No files yet.</p>}>
        {(files) => (
          <ul className="mt-1 divide-y divide-ink/8">
            {files.map((f) => (
              <li key={f.id} className="flex items-center gap-2 py-2 text-[13px] text-ink">
                <span className="min-w-0 flex-1 wrap-anywhere">{f.name} <span className="block text-[12px] text-ink/60">{fmtSize(f.size)} · {f.uploaded_by} · {fmtTime(f.created_at, p)}</span></span>
                <button type="button" className={ICON_BTN} aria-label={`Download ${f.name}`} disabled={busy} onClick={() => open(f)}><Download className="h-4 w-4" aria-hidden="true" /></button>
                {f.can.delete && <button type="button" className={ICON_BTN} aria-label={`Delete ${f.name}`} disabled={busy} onClick={() => remove(f)}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
              </li>
            ))}
          </ul>
        )}
      </Loadable>
    </section>
  )
}
