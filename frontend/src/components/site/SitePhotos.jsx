import { useEffect, useRef, useState } from 'react'
import { Camera, Download, ImageOff, ImagePlus, Maximize2, Pencil, Star, Trash2, TriangleAlert, Upload } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { loadPhoto } from '../../lib/photos.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { PHOTO_DIRECTIONS } from '../../lib/sites.js'
import { Badge, BTN, Field, ICON_BTN, Modal, today } from '../dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { useWorkspace } from '../research/context.js'
import { toBody } from '../research/fields.jsx'
import { ExamplePhoto } from './ExamplePhoto.jsx'
import { PhotoQueue, usePhotoQueue } from './PhotoQueue.jsx'

const altOf = (photo, site) => photo.caption || `Photo of ${site}`

/** A private picture, loaded through the API client. */
export function SitePicture({ url, alt, className }) {
  const [src, setSrc] = useState(undefined)
  useEffect(() => {
    let current = true
    setSrc(undefined)
    loadPhoto(url).then((loaded) => current && setSrc(loaded))
    return () => { current = false }
  }, [url])
  if (src) return <img src={src} alt={alt} className={className} />
  return <span role="img" aria-label={alt} className={`${className} grid place-items-center bg-ink/6 text-ink/45 ${src === undefined ? 'animate-pulse' : ''}`}>{src === null && <ImageOff className="h-6 w-6" aria-hidden="true" />}</span>
}

const distance = (m) => (m >= 1000 ? `${(m / 1000).toFixed(1)} km` : `${Math.round(m)} m`)

export default function SitePhotos({ site, onChange }) {
  const { p } = useWorkspace()
  const path = `/sites/${site.id}/photos`
  const request = useApi(path)
  const queue = usePhotoQueue()
  const [busy, setBusy] = useState(false)
  const [adding, setAdding] = useState(false)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const alive = useRef(true)
  useEffect(() => { alive.current = true; return () => { alive.current = false } }, [])
  const close = () => setDialog(null)
  const done = (message) => {
    close()
    setResult({ ok: true, message })
    request.reload()
    onChange()
  }
  const run = (work) => work().catch((err) => setResult({ ok: false, message: apiError(err).message }))
  const upload = async () => {
    setBusy(true)
    setResult({ ok: true, message: '' })
    const failed = await queue.upload(site.id)
    if (!alive.current) return
    setBusy(false)
    queue.clear()
    if (failed) { request.reload(); onChange(); setResult({ ok: false, message: `${failed} ${failed === 1 ? 'photo was' : 'photos were'} not saved.` }) } else done('Photos added.')
  }
  const max = request.meta?.max ?? 20
  const count = request.data?.length ?? 0
  const none = !request.error && request.data?.length === 0
  return (
    <Section icon={Camera} title="Photos" action={<span className="text-[13px] text-ink/70">{count} of {max}</span>}>
      <LeaveGuard dirty={queue.waiting} />
      <div className="field-form space-y-4 p-4 sm:px-5">
        <Notice ok={result.ok}>{result.message}</Notice>
        {none && (
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-[14px] font-semibold text-ink">No photos of this site yet</p>
            {site.can.update && <button type="button" className={`${BTN} max-sm:w-full`} aria-expanded={adding} onClick={() => setAdding(!adding)} disabled={busy}><ImagePlus className="h-4 w-4" aria-hidden="true" /> Add photo</button>}
          </div>
        )}
        {site.can.update && request.data && (count > 0 || adding || queue.waiting) && (
          <>
            <PhotoQueue queue={queue} room={max - count} busy={busy} onRetry={upload} />
            {queue.waiting && <button type="button" className={`${BTN} max-sm:w-full`} onClick={upload} disabled={busy}><Upload className="h-4 w-4" aria-hidden="true" /> {busy ? 'Sending…' : `Add ${queue.items.length} ${queue.items.length === 1 ? 'photo' : 'photos'}`}</button>}
          </>
        )}
        <Loadable request={request} empty={<ExamplePhoto type={site.site_type} />}>
          {(photos) => (
            <ul className="grid auto-rows-fr gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {photos.map((photo) => {
                const image = `${path}/${photo.id}/image`
                const name = photo.caption || photo.name
                const icon = (label, Icon, onClick) => <button type="button" className={ICON_BTN} title={label} aria-label={`${label}: ${name}`} onClick={onClick}><Icon className="h-4 w-4" aria-hidden="true" /></button>
                return (
                  <li key={photo.id} className="flex min-w-0 flex-col overflow-hidden rounded-xl border border-ink/12">
                    <SitePicture url={`${image}?size=thumb`} alt={altOf(photo, site.site_name)} className="h-44 w-full object-cover" />
                    <div className="flex flex-1 flex-col gap-1 p-3 text-[13px] text-ink">
                      <span className="flex flex-wrap gap-1">{photo.is_cover && <Badge tone="green">Cover</Badge>}{photo.direction && <Badge>{labelOf(PHOTO_DIRECTIONS, photo.direction)}</Badge>}</span>
                      <span className="font-semibold wrap-anywhere">{photo.caption || 'No caption'}</span>
                      <span className="text-[12px] text-ink/70">{[photo.taken_on && `Taken ${fmtDay(photo.taken_on, p)}`, photo.uploaded_by && `added by ${photo.uploaded_by}`].filter(Boolean).join(', ')}</span>
                      {photo.far && <span className="flex items-start gap-1.5 text-[12.5px] text-amber-900"><TriangleAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> Taken {distance(photo.distance_m)} away from this site, says its own position.</span>}
                      <span className="mt-auto flex flex-wrap gap-1 pt-2">
                        {icon('Open', Maximize2, () => setDialog({ kind: 'open', photo }))}
                        {icon('Download', Download, () => run(() => downloadFromApi(image, { download: 1 }, photo.name)))}
                        {photo.can.update && !photo.is_cover && icon('Use as cover', Star, () => run(async () => { await api.put(`${path}/${photo.id}`, { is_cover: true }); done('Cover photo changed.') }))}
                        {photo.can.update && icon('Edit', Pencil, () => setDialog({ kind: 'edit', photo }))}
                        {photo.can.delete && icon('Delete', Trash2, () => setDialog({ kind: 'delete', photo }))}
                      </span>
                    </div>
                  </li>
                )
              })}
            </ul>
          )}
        </Loadable>
      </div>
      {dialog?.kind === 'open' && <Modal title={dialog.photo.caption || dialog.photo.name} wide onClose={close}><SitePicture url={`${path}/${dialog.photo.id}/image`} alt={altOf(dialog.photo, site.site_name)} className="max-h-[70vh] min-h-48 w-full object-contain" /></Modal>}
      {dialog?.kind === 'edit' && (
        <FormDialog title="Edit photo" submitLabel="Save" initial={{ caption: dialog.photo.caption ?? '', direction: dialog.photo.direction ?? '', taken_on: dialog.photo.taken_on ?? '' }} send={(values) => api.put(`${path}/${dialog.photo.id}`, toBody(values))} onDone={({ message }) => done(message)} onClose={close}>
          {({ errors, bind }) => (
            <>
              <Field label="Caption" error={errors.caption} hint="Also read out to people who cannot see the picture."><input maxLength={255} {...bind('caption')} /></Field>
              <Field label="Direction" error={errors.direction}><select {...bind('direction')}><option value="">Not said</option><Options list={PHOTO_DIRECTIONS} /></select></Field>
              <Field label="Taken on" error={errors.taken_on}><input type="date" max={today()} {...bind('taken_on')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'delete' && <ConfirmDialog title="Delete this photo?" confirmLabel="Delete" danger consequences={['The picture is deleted for everybody. This cannot be undone.']} onConfirm={async () => { await api.delete(`${path}/${dialog.photo.id}`); done('Photo deleted.') }} onClose={close} />}
    </Section>
  )
}
