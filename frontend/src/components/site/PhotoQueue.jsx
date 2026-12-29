import { useEffect, useRef, useState } from 'react'
import { Camera, CheckCircle2, ImagePlus, Loader2, RotateCcw, X } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { fmtSize } from '../../lib/research.js'
import { PHOTO_DIRECTIONS } from '../../lib/sites.js'
import { BTN_GHOST, Field, ICON_BTN, INPUT, today } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'

export const MAX_PHOTOS = 20
const MAX_BYTES = 10 * 1024 * 1024
const TYPES = ['image/jpeg', 'image/png', 'image/webp']

let next = 1

/** Photos that were chosen but are not on the server yet. upload(id) sends them one after the other to a site, or to a record of another kind (path). */
export function usePhotoQueue(path = 'sites') {
  const [items, setItems] = useState([])
  const latest = useRef(items)
  latest.current = items
  useEffect(() => () => latest.current.forEach((item) => URL.revokeObjectURL(item.src)), [])
  const change = (id, patch) => setItems((all) => all.map((item) => (item.id === id ? { ...item, ...patch } : item)))
  const add = (files) => setItems((all) => [...all, ...files.map((file) => ({ id: next++, file, src: URL.createObjectURL(file), caption: '', direction: '', taken_on: '', state: 'waiting', progress: 0, error: '' }))])
  const remove = (id) => setItems((all) => all.filter((item) => item.id !== id))

  /** Resolves to the number of photos that could not be sent; they stay in the list. */
  const upload = async (recordId, onDone) => {
    let failed = 0
    for (const { id, file, caption, direction, taken_on: day } of latest.current.filter((item) => item.state !== 'done')) {
      const body = new FormData()
      Object.entries({ photo: file, caption, direction, taken_on: day }).forEach(([key, value]) => value && body.append(key, value))
      change(id, { state: 'sending', progress: 0, error: '' })
      try {
        const { data } = await api.post(`/${path}/${recordId}/photos`, body, { timeout: 300000, onUploadProgress: ({ loaded, total }) => total && change(id, { progress: Math.round((loaded / total) * 100) }) })
        change(id, { state: 'done', progress: 100 })
        onDone?.(data.data)
      } catch (err) {
        failed += 1
        change(id, { state: 'failed', error: apiError(err).message })
      }
    }
    return failed
  }
  const clear = () => setItems((all) => all.filter((item) => item.state !== 'done'))
  return { items, add, change, remove, upload, clear, waiting: items.some((item) => item.state !== 'done') }
}

/** Buttons to choose photos and the list of the chosen ones. room: how many more the site (or what it belongs to) can have, of max. */
export function PhotoQueue({ queue, max = MAX_PHOTOS, room = max, owner = 'site', busy = false, onRetry }) {
  const [failure, setFailure] = useState('')
  const left = room - queue.items.filter((item) => item.state !== 'done').length
  const choose = (e) => {
    const files = [...e.target.files]
    e.target.value = ''
    const good = files.filter((file) => TYPES.includes(file.type) && file.size <= MAX_BYTES)
    const refused = files.filter((file) => !good.includes(file)).map((file) => `${file.name} is ${file.size > MAX_BYTES ? 'larger than 10 MB' : 'not a JPG, PNG or WebP picture'}.`)
    if (good.length > left) refused.push(`A ${owner} can have ${max} photos. Only the first ${left} were added.`)
    setFailure(refused.join(' '))
    queue.add(good.slice(0, Math.max(0, left)))
  }
  const button = (label, Icon, props) => (
    <label className={`${BTN_GHOST} w-full cursor-pointer focus-within:ring-2 focus-within:ring-leaf-600 max-sm:min-h-12 sm:w-auto ${busy || left <= 0 ? 'pointer-events-none opacity-50' : ''}`}>
      <Icon className="h-4 w-4" aria-hidden="true" /> {label}
      <input type="file" className="sr-only" accept={TYPES.join(',')} disabled={busy || left <= 0} onChange={choose} {...props} />
    </label>
  )
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap gap-2">
        {button('Take a photo', Camera, { capture: 'environment' })}
        {button('Choose photos', ImagePlus, { multiple: true })}
      </div>
      <p className="text-[12.5px] text-ink/70">JPG, PNG or WebP, up to 10 MB each and {max} per {owner}. Place and device details are removed from the stored picture.</p>
      <Notice>{failure}</Notice>
      {queue.items.length > 0 && (
        <ul className="divide-y divide-ink/8 rounded-xl border border-ink/12">
          {queue.items.map((item) => {
            const locked = busy || item.state === 'done'
            const set = (key) => (e) => queue.change(item.id, { [key]: e.target.value })
            return (
              <li key={item.id} className="grid gap-3 p-3 sm:grid-cols-[7rem_1fr]">
                <img src={item.src} alt="" className="h-40 w-full rounded-lg object-cover sm:h-24" />
                <div className="min-w-0 space-y-2">
                  <p className="flex items-center gap-2 text-[12.5px] text-ink/75">
                    <span className="min-w-0 flex-1 truncate">{item.file.name}, {fmtSize(item.file.size)}</span>
                    {item.state === 'done' ? <span className="flex items-center gap-1 text-leaf-700"><CheckCircle2 className="h-4 w-4" aria-hidden="true" /> Saved</span>
                      : <button type="button" className={ICON_BTN} aria-label={`Remove ${item.file.name}`} disabled={busy} onClick={() => queue.remove(item.id)}><X className="h-4 w-4" aria-hidden="true" /></button>}
                  </p>
                  {item.state === 'sending' && (
                    <p className="flex items-center gap-2 text-[12.5px] text-ink"><Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /><progress className="h-2 flex-1 accent-leaf-600" max={100} value={item.progress} aria-label={`Sending ${item.file.name}`} /> {item.progress} %</p>
                  )}
                  {item.state === 'failed' && (
                    <p role="alert" className="flex flex-wrap items-center gap-2 text-[12.5px] text-red-700">{item.error} {onRetry && <button type="button" className={BTN_GHOST} disabled={busy} onClick={onRetry}><RotateCcw className="h-4 w-4" aria-hidden="true" /> Try again</button>}</p>
                  )}
                  {!locked && (
                    <div className={`grid gap-2 ${owner === 'site' ? 'sm:grid-cols-[1fr_9rem_10rem]' : ''}`}>
                      <Field label="Caption"><input value={item.caption} maxLength={255} onChange={set('caption')} placeholder="What the picture shows" className={INPUT} /></Field>
                      {owner === 'site' && <><Field label="Direction"><select value={item.direction} onChange={set('direction')} className={INPUT}><option value="">Not said</option><Options list={PHOTO_DIRECTIONS} /></select></Field>
                      <Field label="Taken on"><input type="date" max={today()} value={item.taken_on} onChange={set('taken_on')} className={INPUT} /></Field></>}
                    </div>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
