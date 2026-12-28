import { useEffect, useMemo, useRef, useState } from 'react'
import { PenLine, Trash2, Undo2, Upload } from 'lucide-react'
import { distanceKm, formatArea, formatDistance } from '../../lib/geo.js'
import { boundaryArea } from '../../lib/projects.js'
import { areaOf, lineOf, partsOf, readCorners } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'

const MAX_BYTES = 2000000 // the API refuses more
const FILES = '.geojson,.json,application/geo+json,application/json'

/** A button that reads a GeoJSON file. onRead(geojson), onFail(message). The API checks the content again. */
export function UploadButton({ label = 'Upload GeoJSON', onRead, onFail }) {
  const input = useRef(null)
  const read = async (file) => {
    input.current.value = ''
    if (!file) return
    if (file.size > MAX_BYTES) { onFail('This file is larger than 2 MB. Simplify the shapes first.'); return }
    let geojson = null
    try { geojson = JSON.parse(await file.text()) } catch { /* said below */ }
    if (geojson === null || typeof geojson !== 'object') onFail('This is not a GeoJSON file.')
    else onRead(geojson)
  }
  return (
    <label className={`${BTN_GHOST} cursor-pointer focus-within:ring-2 focus-within:ring-leaf-600`}>
      <Upload className="h-4 w-4" aria-hidden="true" /> {label}
      <input ref={input} type="file" className="sr-only" accept={FILES} onChange={(e) => read(e.target.files[0])} />
    </label>
  )
}

/**
 * Areas (with holes) or, with line, lines: drawn on the map, typed as coordinates, or from a file.
 * onChange(geometry or null, 'drawn' or 'uploaded'); around: shapes to show with it; children: more buttons.
 */
export default function DrawField({ legend, value, onChange, line = false, error, around, className = 'h-80 sm:h-[30rem]', children }) {
  const [drawing, setDrawing] = useState(null) // { text, hole: number of the area or null }
  const [failure, setFailure] = useState('')
  const box = useRef(null)
  const parts = useMemo(() => partsOf(value, line), [value, line])
  const { corners, wrong } = useMemo(() => readCorners(drawing?.text ?? ''), [drawing])
  const least = line ? 2 : 3
  const make = line ? lineOf : areaOf
  const what = line ? 'Line' : 'Area'

  // Saving the form around it would lose the corners without a word. The listener on the form runs before the one of React.
  const unfinished = !!drawing?.text.trim()
  useEffect(() => {
    const { form } = box.current
    if (!unfinished || !form) return undefined
    const stop = (e) => { e.preventDefault(); e.stopPropagation(); setFailure('Finish the drawing first, or stop it.') }
    form.addEventListener('submit', stop)
    return () => { form.removeEventListener('submit', stop); setFailure('') }
  }, [unfinished])

  const shapes = useMemo(() => [...(around ?? []), ...(value ? [{ kind: line ? 'line' : 'area', geometry: value }] : [])], [around, value, line])
  const start = (hole = null) => { setDrawing({ text: '', hole }); setFailure('') }
  const write = (text) => setDrawing((d) => ({ ...d, text }))
  const finish = () => {
    const path = corners.map(({ lat, lng }) => [lng, lat])
    const ring = [...path, path[0]]
    const next = line ? [...parts, path] : drawing.hole === null ? [...parts, [ring]] : parts.map((rings, i) => (i === drawing.hole ? [...rings, ring] : rings))
    onChange(make(next), 'drawn')
    setDrawing(null)
  }
  const upload = (geojson) => {
    setFailure('')
    try {
      const next = make(partsOf(geojson, line))
      if (!next) throw new TypeError('Nothing in it')
      setDrawing(null)
      onChange(next, 'uploaded')
    } catch {
      setFailure(line ? 'This file has something else than lines in it. Only LineString and MultiLineString can be used here.' : 'This file has something else than areas in it. Only Polygon and MultiPolygon can be used here.')
    }
  }
  return (
    <fieldset ref={box} className="space-y-2.5">
      {legend && <legend className="text-[12.5px] font-semibold text-ink">{legend}</legend>}
      <div className="btn-row">
        {drawing === null ? (
          <>
            <button type="button" className={BTN_GHOST} onClick={() => start()}><PenLine className="h-4 w-4" aria-hidden="true" /> {parts.length ? `Draw another ${what.toLowerCase()}` : `Draw ${line ? 'a line' : 'an area'}`}</button>
            <UploadButton onRead={upload} onFail={setFailure} />
            {children}
          </>
        ) : (
          <>
            <button type="button" className={BTN} disabled={corners.length < least || wrong !== null} onClick={finish}>{drawing.hole === null ? `Finish ${what.toLowerCase()}` : 'Finish hole'}</button>
            <button type="button" className={BTN_GHOST} disabled={!drawing.text.trim()} onClick={() => write(drawing.text.trimEnd().split('\n').slice(0, -1).map((row) => `${row}\n`).join(''))}><Undo2 className="h-4 w-4" aria-hidden="true" /> Undo {line ? 'point' : 'corner'}</button>
            <button type="button" className={BTN_GHOST} onClick={() => setDrawing(null)}>Stop drawing</button>
          </>
        )}
      </div>
      {drawing && (
        <Field
          label={drawing.hole === null ? 'Coordinates' : `Coordinates of the hole in area ${drawing.hole + 1}`} error={wrong && `Line ${wrong} cannot be read. Write latitude, longitude.`}
          hint={`Click on the map, or type one place in each line: latitude, longitude. ${corners.length} so far, at least ${least}.`}
        >
          <textarea rows={4} value={drawing.text} onChange={(e) => write(e.target.value)} placeholder="23.7104, 90.4074" className={`${INPUT} font-mono`} />
        </Field>
      )}
      {(failure || error) && <p role="alert" className="text-[12.5px] text-red-600">{failure || error}</p>}
      <BoundaryMap
        className={className} label={legend ?? what} shapes={shapes} corners={drawing && corners} open={line}
        onPick={drawing ? ({ lat, lng }) => setDrawing((d) => ({ ...d, text: `${d.text}${d.text && !d.text.endsWith('\n') ? '\n' : ''}${lat.toFixed(6)}, ${lng.toFixed(6)}\n` })) : undefined}
      />
      {parts.length > 0 && drawing === null && (
        <ul className="divide-y divide-ink/8 rounded-lg border border-ink/12">
          {parts.map((part, i) => (
            <li key={i} className="flex flex-wrap items-center gap-2 px-3 py-2 text-[13px] text-ink">
              <span className="mr-auto">
                {what} {i + 1}: {line ? formatDistance(distanceKm(part.map(([lng, lat]) => ({ lat, lng })))) : formatArea(boundaryArea({ type: 'Polygon', coordinates: part }))}{!line && part.length > 1 && `, ${part.length - 1} ${part.length === 2 ? 'hole' : 'holes'}`}
              </span>
              {!line && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Draw a hole in area ${i + 1}`} onClick={() => start(i)}>Add hole</button>}
              {!line && part.length > 1 && <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Remove the holes of area ${i + 1}`} onClick={() => onChange(make(parts.map((rings, j) => (j === i ? rings.slice(0, 1) : rings))), 'drawn')}>Remove holes</button>}
              <button type="button" className={`${BTN_GHOST} px-2.5! py-1.5!`} aria-label={`Remove ${what.toLowerCase()} ${i + 1}`} onClick={() => onChange(make(parts.filter((_, j) => j !== i)), 'drawn')}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
            </li>
          ))}
        </ul>
      )}
    </fieldset>
  )
}
