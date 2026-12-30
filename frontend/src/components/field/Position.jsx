import { useState } from 'react'
import { Check, Loader2, LocateFixed, MapPin, PencilLine, RotateCcw, X } from 'lucide-react'
import { parseCoordinate } from '../../lib/coordinates.js'
import { useNow } from '../../lib/field/app.js'
import { seconds } from '../../lib/field/form.js'
import { far, placeOf, useGps, wayTo } from '../../lib/field/gps.js'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import FieldMap from './FieldMap.jsx'
import { MAIN, SIDE } from './ui.jsx'

const SOURCE = { gps: 'Measured by the GPS of this phone', manual: 'Typed by hand, not measured', map: 'Set on the map, not measured' }
const ago = (ms) => (ms < 60000 ? `${Math.max(0, Math.round(ms / 1000))} s ago` : `${Math.round(ms / 60000)} min ago`)

function Facts({ place, site, now, wanted }) {
  const way = site?.latitude != null ? wayTo(place, site) : null
  const rows = [
    ['Latitude', place.latitude.toFixed(6)], ['Longitude', place.longitude.toFixed(6)],
    ['Accuracy', place.gps_accuracy == null ? 'Not known' : `${Math.round(place.gps_accuracy)} m${wanted ? `, ${wanted} m asked` : ''}`],
    ...(place.gps_altitude != null ? [['Altitude', `${place.gps_altitude} m`]] : []), ...(place.gps_captured_at ? [['Measured', ago(now - Date.parse(place.gps_captured_at))]] : []),
    ...(way ? [['To the planned site', way.metres < 3 ? 'You are there' : `${far(way.metres)} to the ${way.wind} (${way.degrees}°)`]] : []),
  ]
  return <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-ink">{rows.map(([label, value]) => <div key={label} className={label.startsWith('To') ? 'col-span-2' : ''}><dt>{label}</dt><dd className="font-semibold tabular-nums">{value}</dd></div>)}</dl>
}

/**
 * Where something was taken. value: { latitude, longitude, gps_accuracy, gps_source, gps_altitude, gps_captured_at } or null.
 * The position of the phone is read only after the button, and never followed.
 */
export default function Position({ value, onChange, site, sites = [], area, wanted, children }) {
  const gps = useGps()
  const now = useNow(1000)
  const [mode, setMode] = useState('')
  const [typed, setTyped] = useState({ latitude: '', longitude: '' })
  const [problem, setProblem] = useState('')
  const [pin, setPin] = useState(null)
  const looking = gps.phase === 'looking'
  const reading = gps.best && placeOf(gps.best)
  const take = (place) => { onChange(place); gps.finish(); setMode(''); setPin(null); setTyped({ latitude: '', longitude: '' }); setProblem('') }
  const byHand = () => {
    const [lat, lng] = [parseCoordinate(typed.latitude, 'latitude'), parseCoordinate(typed.longitude, 'longitude')]
    if (lat === null || lng === null || Math.abs(lat) > 90 || Math.abs(lng) > 180) return setProblem('These coordinates cannot be read. Write them like 23.7104167 and 90.4074444.')
    if (lat === 0 && lng === 0) return setProblem('0, 0 is a place in the Atlantic Ocean. Enter the real position.')
    return take({ latitude: lat, longitude: lng, gps_accuracy: null, gps_source: 'manual', gps_altitude: null, gps_captured_at: null })
  }

  if (looking || reading) {
    return (
      <section aria-label="Capture GPS" className="space-y-4 rounded-xl border border-ink/20 bg-white p-4">
        <p role="status" className="flex items-center gap-2 font-semibold text-ink">{looking && <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" />} {reading ? (looking ? 'Best reading so far. Wait for a better one, or use it.' : 'The best reading of the last minute') : 'Looking for satellites. Hold the phone under open sky.'}</p>
        {reading && <Facts place={reading} site={site} now={now} wanted={wanted} />}
        {looking && gps.last && gps.last !== gps.best && <p className="text-ink">Newest reading: {Math.round(gps.last.accuracy)} m, {ago(now - gps.last.at)}</p>}
        <div className="grid gap-2">
          {reading && <button type="button" className={MAIN} onClick={() => take(reading)}><Check className="h-5 w-5" aria-hidden="true" /> Use this position</button>}
          <button type="button" className={SIDE} onClick={gps.start}><RotateCcw className="h-5 w-5" aria-hidden="true" /> Try again</button>
          <button type="button" className={SIDE} onClick={gps.finish}><X className="h-5 w-5" aria-hidden="true" /> Stop</button>
        </div>
      </section>
    )
  }
  return (
    <div className="space-y-4" data-field="latitude">
      {value && (
        <section aria-label="Position" className="space-y-3 rounded-xl border border-ink/20 bg-white p-4">
          <p className="font-semibold text-ink">{SOURCE[value.gps_source] ?? 'Where it comes from is not known'}</p>
          <Facts place={value} site={site} now={now} wanted={wanted} />
          <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => onChange(null)}>Remove the position</button>
        </section>
      )}
      {children}
      <Notice>{gps.problem}</Notice>
      <p className="text-ink">The position shows where the sample was really taken. It is read only when you press the button. The site is not moved.</p>
      <button type="button" className={value ? SIDE : MAIN} onClick={gps.start}><LocateFixed className="h-5 w-5" aria-hidden="true" /> {value ? 'Capture GPS again' : 'Capture GPS'}</button>
      <div className="grid gap-2 sm:grid-cols-2">
        <button type="button" className={BTN_GHOST} aria-expanded={mode === 'manual'} onClick={() => setMode(mode === 'manual' ? '' : 'manual')}><PencilLine className="h-5 w-5" aria-hidden="true" /> Type the position</button>
        <button type="button" className={BTN_GHOST} aria-expanded={mode === 'map'} onClick={() => setMode(mode === 'map' ? '' : 'map')}><MapPin className="h-5 w-5" aria-hidden="true" /> Set it on the map</button>
      </div>
      {mode === 'manual' && (
        <div className="space-y-3">
          <Notice>{problem}</Notice>
          {[['latitude', 'Latitude'], ['longitude', 'Longitude']].map(([key, label]) => <Field key={key} label={label}><input inputMode="text" autoComplete="off" maxLength={40} className={INPUT} value={typed[key]} onChange={(e) => { setTyped({ ...typed, [key]: e.target.value }); setProblem('') }} /></Field>)}
          <button type="button" className={`${BTN} w-full`} onClick={byHand}>Use what I typed</button>
        </div>
      )}
      {mode === 'map' && (
        <div className="space-y-3">
          <p className="text-ink">Tap the place on the map.</p>
          <FieldMap sites={sites} area={area} active={site?.ref} picked={pin} onPick={setPin} />
          <button type="button" className={`${BTN} w-full`} disabled={!pin} onClick={() => take({ ...pin, gps_accuracy: null, gps_source: 'map', gps_altitude: null, gps_captured_at: null })}>Use the pin</button>
        </div>
      )}
    </div>
  )
}
/** The position of a new site in the words of the site form */
export const siteCoordinates = (place) => (place ? { latitude: place.latitude, longitude: place.longitude, coordinate_source: place.gps_source === 'gps' ? 'phone' : place.gps_source, coordinate_accuracy: place.gps_accuracy, coordinates_captured_at: place.gps_captured_at ? seconds(place.gps_captured_at) : null } : { latitude: null, longitude: null })
