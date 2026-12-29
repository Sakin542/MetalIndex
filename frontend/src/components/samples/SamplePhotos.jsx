import { useEffect, useRef, useState } from 'react'
import { Camera, Download, Maximize2, Trash2, Upload } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { fmtTime } from '../../lib/research.js'
import { BTN, Empty, ICON_BTN, Modal } from '../dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Section } from '../access/ui.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { useWorkspace } from '../research/context.js'
import { PhotoQueue, usePhotoQueue } from '../site/PhotoQueue.jsx'
import { SitePicture } from '../site/SitePhotos.jsx'

/** onChange: the number of photos of the sample is another one. */
export default function SamplePhotos({ sample, onChange }) {
  const { p } = useWorkspace()
  const path = `/samples/${sample.id}/photos`
  const request = useApi(path)
  const queue = usePhotoQueue('samples')
  const [busy, setBusy] = useState(false)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const alive = useRef(true)
  useEffect(() => { alive.current = true; return () => { alive.current = false } }, [])
  const [seen, setSeen] = useState(sample.photos_count)
  if (seen !== sample.photos_count) { // somebody else added one
    setSeen(sample.photos_count)
    request.refresh()
  }
  const close = () => setDialog(null)
  const upload = async () => {
    setBusy(true)
    setResult({ ok: true, message: '' })
    const failed = await queue.upload(sample.id)
    if (!alive.current) return
    setBusy(false)
    queue.clear()
    setResult(failed ? { ok: false, message: `${failed} ${failed === 1 ? 'photo was' : 'photos were'} not saved.` } : { ok: true, message: 'Photos added.' })
    request.refresh()
    onChange()
  }
  const max = request.meta?.max ?? 10
  const count = request.data?.length ?? 0
  return (
    <Section icon={Camera} title="Photos" action={<span className="text-[13px] text-ink/70">{count} of {max}</span>}>
      <LeaveGuard dirty={queue.waiting} />
      <div className="field-form space-y-4 p-4 sm:px-5">
        <Notice ok={result.ok}>{result.message}</Notice>
        {sample.can.update && request.data && (
          <>
            <PhotoQueue queue={queue} max={max} room={max - count} owner="sample" busy={busy} onRetry={upload} />
            {queue.waiting && <button type="button" className={`${BTN} max-sm:w-full`} onClick={upload} disabled={busy}><Upload className="h-4 w-4" aria-hidden="true" /> {busy ? 'Sending…' : `Add ${queue.items.length} ${queue.items.length === 1 ? 'photo' : 'photos'}`}</button>}
          </>
        )}
        <Loadable request={request} empty={<Empty icon={Camera} title="No photos of this sample" />}>
          {(photos) => (
            <ul className="grid auto-rows-fr gap-4 sm:grid-cols-2 xl:grid-cols-4">
              {photos.map((photo) => {
                const image = `${path}/${photo.id}/image`
                const name = photo.caption || photo.name
                const icon = (label, Icon, onClick) => <button type="button" className={ICON_BTN} title={label} aria-label={`${label}: ${name}`} onClick={onClick}><Icon className="h-4 w-4" aria-hidden="true" /></button>
                return (
                  <li key={photo.id} className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-ink/12">
                    <SitePicture url={`${image}?size=thumb`} alt={photo.caption || `Photo of ${sample.sample_code}`} className="h-40 w-full object-cover" />
                    <div className="flex flex-1 flex-col gap-1 p-3 text-[13px] text-ink">
                      <span className="font-semibold wrap-anywhere">{photo.caption || 'No caption'}</span>
                      <span className="text-[12px] text-ink/70">{fmtTime(photo.created_at, p)}{photo.uploaded_by && `, ${photo.uploaded_by}`}</span>
                      <span className="mt-auto flex gap-1 pt-2">
                        {icon('Open', Maximize2, () => setDialog({ kind: 'open', photo, image }))}
                        {icon('Download', Download, () => downloadFromApi(image, { download: 1 }, photo.name).catch((err) => setResult({ ok: false, message: apiError(err).message })))}
                        {photo.can_delete && icon('Delete', Trash2, () => setDialog({ kind: 'delete', photo }))}
                      </span>
                    </div>
                  </li>
                )
              })}
            </ul>
          )}
        </Loadable>
      </div>
      {dialog?.kind === 'open' && <Modal title={dialog.photo.caption || dialog.photo.name} wide onClose={close}><SitePicture url={dialog.image} alt={dialog.photo.caption || `Photo of ${sample.sample_code}`} className="max-h-[70vh] min-h-48 w-full object-contain" /></Modal>}
      {dialog?.kind === 'delete' && <ConfirmDialog title="Delete this photo?" confirmLabel="Delete" danger consequences={['The picture is deleted for everybody. This cannot be undone.']} onConfirm={async () => { await api.delete(`${path}/${dialog.photo.id}`); close(); setResult({ ok: true, message: 'Photo deleted.' }); request.refresh(); onChange() }} onClose={close} />}
    </Section>
  )
}
