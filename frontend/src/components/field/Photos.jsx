import { useEffect, useRef, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Camera, Images, Loader2, LocateFixed, Trash2 } from 'lucide-react'
import { freeSpace, store, useSync } from '../../lib/field/app.js'
import { seconds } from '../../lib/field/form.js'
import { placeOf, useGps } from '../../lib/field/gps.js'
import { accepted, preparePhoto } from '../../lib/field/images.js'
import { at } from '../../lib/field/screens.js'
import { loadPhoto } from '../../lib/photos.js'
import { labelOf } from '../../lib/research.js'
import { BTN, BTN_GHOST, Field, INPUT, Modal } from '../dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { MAIN, RecordState, SIDE } from './ui.jsx'

const SOURCES = { camera: 'Taken in the app', gallery: 'From the gallery' }
export const categoryLabel = (view, value) => labelOf(view.photo_categories.map((c) => [c.value, c.label]), value)

/** The small picture: from this phone, or from the server when there is a connection. */
export function Thumb({ photo, visitId, alt }) {
  const { online } = useOutletContext()
  const [src, setSrc] = useState(null)
  useEffect(() => {
    let url = null
    let gone = false
    const show = (found) => (gone ? null : setSrc(found))
    store.file(photo.uuid).then((file) => {
      if (file) { url = URL.createObjectURL(new Blob([file.thumb], { type: file.type })); return show(url) }
      return online && !photo.local ? loadPhoto(`/visits/${visitId}/photos/${photo.id}/image?size=thumb`).then(show) : null
    }).catch(() => {})
    return () => { gone = true; if (url) URL.revokeObjectURL(url) }
  }, [photo.uuid, photo.local, photo.id, visitId, online])
  return src ? <img src={src} alt={alt} className="h-24 w-24 shrink-0 rounded-lg object-cover" /> : <span className="grid h-24 w-24 shrink-0 place-items-center rounded-lg border border-ink/20 px-1 text-center">{online ? 'Loading' : 'On the server'}</span>
}

/** Category, caption and, if wanted, the place. The picture is on the phone already. */
function Details({ uuid, view, onClose }) {
  const record = store.record(uuid)
  const gps = useGps()
  const [values, setValues] = useState(record.values)
  const change = (patch) => { const next = { ...values, ...patch }; setValues(next); store.savePhoto(uuid, next, { draft: true }).catch(() => {}) }
  const done = async () => { await store.savePhoto(uuid, { ...values, caption: values.caption?.trim() || null }, { draft: false }).catch(() => {}); onClose() }
  const place = values.latitude ? values : null
  return (
    <Modal title="About this photo" onClose={done} footer={<button type="button" className={`${BTN} w-full`} onClick={done}>Keep the photo</button>}>
      <div className="space-y-4">
        <Field label="What it shows" required><select className={INPUT} value={values.category} onChange={(e) => change({ category: e.target.value })}><Options list={view.photo_categories.map((c) => [c.value, c.label])} /></select></Field>
        <Field label="Caption (optional)"><input className={INPUT} maxLength={255} value={values.caption ?? ''} onChange={(e) => change({ caption: e.target.value })} /></Field>
        <p className="text-ink">{SOURCES[values.source]}. {values.captured_at ? `Taken ${at(values.captured_at)}.` : 'The picture does not say when it was taken.'}</p>
        {place && <p role="status" className="text-ink">{place.latitude.toFixed(5)}, {place.longitude.toFixed(5)}, accurate to {Math.round(place.gps_accuracy)} m</p>}
        <Notice>{gps.problem}</Notice>
        {values.source === 'camera' && (gps.phase === 'looking' || gps.best
          ? <button type="button" className={SIDE} disabled={!gps.best} onClick={() => { const { latitude, longitude, gps_accuracy } = placeOf(gps.best); change({ latitude, longitude, gps_accuracy }); gps.finish() }}><LocateFixed className="h-5 w-5" aria-hidden="true" /> {gps.best ? `Use the position (${Math.round(gps.best.accuracy)} m)` : 'Looking for satellites…'}</button>
          : <button type="button" className={SIDE} onClick={place ? () => change({ latitude: null, longitude: null, gps_accuracy: null }) : gps.start}><LocateFixed className="h-5 w-5" aria-hidden="true" /> {place ? 'Remove the position' : 'Add the position (optional)'}</button>)}
      </div>
    </Modal>
  )
}

/** Photos of a visit, a site or a sample. about: {}, { site } or { sample } with the row of the view. */
export default function Photos({ visitId, view, about = {}, writable, first = 'equipment' }) {
  const { sending } = useSync()
  const [state, setState] = useState({ busy: false, problem: '' })
  const [open, setOpen] = useState(null)
  const [remove, setRemove] = useState(null)
  const [camera, gallery] = [useRef(null), useRef(null)]
  const { site, sample } = about
  const rows = view.photos.filter((p) => (sample ? p.sample_id === sample.id : site ? p.site_id === site.id && !p.sample_id : !p.site_id && !p.sample_id))
  const asked = (view.visit.requirements.photos ?? []).filter((c) => (sample ? ['sample', 'label'] : site ? ['site_overview', 'sampling_point'] : ['equipment', 'problem']).includes(c))
  const missing = asked.filter((c) => !rows.some((p) => p.category === c))

  const add = (source) => async (e) => {
    const files = [...e.target.files]
    e.target.value = ''
    if (!files.length) return
    setState({ busy: true, problem: '' })
    try {
      let last = null
      for (const [i, file] of files.entries()) {
        const free = await freeSpace()
        if (free !== null && free < 20 * 1048576) throw new Error('There is not enough space on this phone for more photos. Send the waiting photos first, or free some space.')
        const { taken, ...photo } = await preparePhoto(file)
        const { uuid } = await store.addPhoto(visitId, {
          ...photo, category: missing[i] ?? missing[0] ?? first, source, captured_at: seconds(taken ?? (source === 'camera' ? store.now() : null)), caption: null, latitude: null, longitude: null, gps_accuracy: null,
          ...(sample ? { sample: sample.ref } : site ? { site: site.ref } : {}),
        }, { draft: true })
        last = uuid
      }
      setState({ busy: false, problem: '' })
      setOpen(last)
    } catch (error) {
      setState({ busy: false, problem: error.name === 'QuotaExceededError' ? 'The storage of this phone is full. This photo is not saved.' : error.message })
    }
  }
  return (
    <div className="space-y-3" data-field="photos">
      {missing.length > 0 && <p className="text-ink">The plan asks for: <strong>{missing.map((c) => categoryLabel(view, c).toLowerCase()).join(', ')}</strong>.</p>}
      {rows.length > 0 && (
        <ul className="space-y-3">
          {rows.map((p) => {
            const record = store.record(p.uuid)
            return (
              <li key={p.uuid} className="flex gap-3 rounded-xl border border-ink/20 bg-white p-3 text-ink">
                <Thumb photo={p} visitId={visitId} alt={p.caption || categoryLabel(view, p.category)} />
                <div className="min-w-0 flex-1 space-y-1">
                  <strong className="block font-semibold">{categoryLabel(view, p.category)}</strong>
                  {p.caption && <span className="block wrap-anywhere">{p.caption}</span>}
                  <span className="block">{p.captured_at ? at(p.captured_at) : 'Time not known'}, {SOURCES[p.source].toLowerCase()}, {p.user?.name}</span>
                  {p.latitude !== null && <span className="block tabular-nums">{Number(p.latitude).toFixed(5)}, {Number(p.longitude).toFixed(5)}{p.gps_accuracy !== null && ` (${Math.round(p.gps_accuracy)} m)`}</span>}
                  <RecordState record={record} sending={sending} />
                  {record?.problem && <Notice>{record.problem.message}</Notice>}
                  {writable && record && ['waiting', 'attention'].includes(record.state) && (
                    <div className="grid grid-cols-2 gap-2 pt-1"><button type="button" style={{ minWidth: 0 }} className={`${BTN_GHOST} w-full`} onClick={() => setOpen(p.uuid)}>Edit</button><button type="button" style={{ minWidth: 0 }} className={`${BTN_GHOST} w-full`} onClick={() => setRemove(record)}><Trash2 className="h-5 w-5" aria-hidden="true" /> Delete</button></div>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
      {!rows.length && !writable && <p className="text-ink">No photos.</p>}
      <Notice>{state.problem}</Notice>
      {writable && (
        <>
          <input ref={camera} type="file" accept={accepted()} capture="environment" className="sr-only" tabIndex={-1} aria-label="Take a photo" onChange={add('camera')} />
          <input ref={gallery} type="file" accept={accepted()} multiple className="sr-only" tabIndex={-1} aria-label="Choose from the gallery" onChange={add('gallery')} />
          <button type="button" className={MAIN} disabled={state.busy} onClick={() => camera.current.click()}>{state.busy ? <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" /> : <Camera className="h-5 w-5" aria-hidden="true" />} {state.busy ? 'Saving the photo…' : 'Take a photo'}</button>
          <button type="button" className={SIDE} disabled={state.busy} onClick={() => gallery.current.click()}><Images className="h-5 w-5" aria-hidden="true" /> Choose from the gallery</button>
          <p className="text-ink">Avoid faces and private property where you can.</p>
        </>
      )}
      {open && store.record(open) && <Details key={open} uuid={open} view={view} onClose={() => setOpen(null)} />}
      {remove && <ConfirmDialog title="Delete this photo?" consequences={['The photo is only on this phone. It cannot be brought back.']} confirmLabel="Delete" danger onConfirm={async () => { await store.drop([remove]); setRemove(null) }} onClose={() => setRemove(null)} />}
    </div>
  )
}
