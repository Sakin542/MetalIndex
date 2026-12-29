import { useEffect, useState } from 'react'
import { ArrowLeftRight, Check, Loader2, LocateFixed, TriangleAlert } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { parseCoordinate, pointOf, suggestArea, toDms } from '../../lib/coordinates.js'
import { POOR_M, SOURCES } from '../../lib/sites.js'
import { useCountries } from '../../data/countries.js'
import AREAS from '../../data/geo/areas.json'
import { BTN, BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'

/** What looks wrong, without stopping anybody. */
export function Warnings({ rows, children }) {
  if (!rows?.length) return null
  return (
    <div role="status" className="rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3 text-[13px] text-amber-900">
      <ul className="space-y-1">{rows.map((text) => <li key={text} className="flex items-start gap-2"><TriangleAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> <span className="min-w-0 wrap-anywhere">{text}</span></li>)}</ul>
      {children}
    </div>
  )
}

const GPS_ERRORS = {
  1: 'The browser may not use the location of this device. Allow it in the settings of the browser and try again, or type the coordinates.',
  2: 'No GPS signal. Go outside, away from walls and trees, and try again, or type the coordinates.',
  3: 'Finding the position took too long. Try again under open sky, or type the coordinates.',
}

/** ISO time <-> the value of a datetime-local input, in the time zone of the device. */
export const toLocalTime = (iso) => {
  if (!iso) return ''
  const date = new Date(iso)
  return new Date(date - date.getTimezoneOffset() * 60000).toISOString().slice(0, 19)
}
export const toIso = (local) => (local ? new Date(local).toISOString() : null)

/** onFound: the position of the phone as fields of a site. */
export function DeviceGps({ onFound }) {
  const [state, setState] = useState({ busy: false, message: '', accuracy: null })
  const find = () => {
    if (!window.isSecureContext || !navigator.geolocation) {
      setState({ busy: false, accuracy: null, message: 'The position of this device is only available over HTTPS or on localhost. Type the coordinates instead.' })
      return
    }
    setState({ busy: true, message: '', accuracy: null })
    navigator.geolocation.getCurrentPosition(
      ({ coords, timestamp }) => {
        setState({ busy: false, message: '', accuracy: coords.accuracy })
        onFound({
          latitude: coords.latitude.toFixed(7), longitude: coords.longitude.toFixed(7), coordinate_source: 'phone', coordinate_accuracy: coords.accuracy.toFixed(1), coordinates_captured_at: toLocalTime(timestamp),
          ...(coords.altitude === null ? {} : { elevation: coords.altitude.toFixed(1) }),
        })
      },
      (error) => setState({ busy: false, accuracy: null, message: GPS_ERRORS[error.code] ?? GPS_ERRORS[2] }),
      { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 },
    )
  }
  const { busy, message, accuracy } = state
  return (
    <div className="space-y-2">
      <button type="button" className={`${BTN} w-full sm:w-auto`} onClick={find} disabled={busy}>
        {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <LocateFixed className="h-4 w-4" aria-hidden="true" />} {busy ? 'Finding the position…' : accuracy === null ? 'Use the position of this device' : 'Measure again'}
      </button>
      {message && <p role="alert" className="text-[13px] text-red-700">{message}</p>}
      {accuracy !== null && accuracy <= POOR_M && <p role="status" className="text-[13px] text-leaf-700">Found, accurate to {Math.round(accuracy)} m.</p>}
      {accuracy > POOR_M && <Warnings rows={[`Accurate to ${Math.round(accuracy)} m only. For a place that others can find again it should be ${POOR_M} m or better: wait a moment under open sky and measure again.`]} />}
    </div>
  )
}

/** Waits until somebody stops typing. */
function useSettled(value, delay = 500) {
  const [settled, setSettled] = useState(value)
  useEffect(() => {
    const timer = setTimeout(() => setSettled(value), delay)
    return () => clearTimeout(timer)
  }, [value, delay])
  return settled
}

/** The coordinates: typed, from the map or from the device. They mean the same, so a map is never needed. */
export function LocationFields({ form, projectId, site, outline }) {
  const { values, errors, bind, set } = form
  const { latitude, longitude, coordinate_source: source } = values
  const point = pointOf(latitude, longitude)
  const place = useSettled(point ? `${point.lat}|${point.lng}` : '')
  const [lat, lng] = place.split('|')
  const check = useApi(projectId && place ? `/projects/${projectId}/sites/check` : null, { latitude: lat, longitude: lng, except: site?.id }, null, { live: false })
  const warnings = point && place ? (check.data?.warnings ?? []) : []
  const moved = site && point && (point.lat !== site.latitude || point.lng !== site.longitude)

  const take = (patch) => Object.entries(patch).forEach(([key, value]) => set(key, value))
  /** Accuracy and time belong to a measured position, not to a typed or clicked one. */
  const type = (key) => (e) => take({ [key]: e.target.value, ...(source === 'gps' ? {} : { coordinate_source: 'manual', coordinate_accuracy: '', coordinates_captured_at: '' }) })
  const pick = ({ lat: y, lng: x }) => take({ latitude: y.toFixed(7), longitude: x.toFixed(7), coordinate_source: 'map', coordinate_accuracy: '', coordinates_captured_at: '' })
  const swap = () => take({ latitude: longitude, longitude: latitude })
  const canSwap = warnings.some((w) => w.code === 'swapped') || (!point && !!pointOf(longitude, latitude))

  const input = (key, label, example) => {
    const value = parseCoordinate(values[key], key)
    const hint = values[key] === '' ? `For example ${example}` : value === null ? 'This cannot be read yet.' : `${value} = ${toDms(value, key)}`
    return <Field label={label} required error={errors[key]} hint={hint}><input inputMode="text" autoComplete="off" maxLength={40} {...bind(key)} onChange={type(key)} /></Field>
  }
  return (
    <div className="space-y-4">
      <p className="text-[13px] text-ink/75">Use the device, click on the map, or type the coordinates. Decimal degrees and degrees, minutes and seconds both work (WGS 84).</p>
      <DeviceGps onFound={take} />
      <div className="grid gap-4 sm:grid-cols-2">
        {input('latitude', 'Latitude', '23.7104167 or 23°42\'37.5"N')}
        {input('longitude', 'Longitude', '90.4074444 or 90°24\'26.8"E')}
      </div>
      <Warnings rows={warnings.filter((w) => w.code !== 'zero').map((w) => w.message)} />
      {canSwap && <button type="button" className={BTN_GHOST} onClick={swap}><ArrowLeftRight className="h-4 w-4" aria-hidden="true" /> Exchange latitude and longitude</button>}
      {point?.lat === 0 && point.lng === 0 && (
        <label className="flex items-start gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-3 text-[13px] text-amber-900">
          <input type="checkbox" className="mt-0.5 h-4 w-4 accent-leaf-600" checked={values.confirm_zero} onChange={(e) => set('confirm_zero', e.target.checked)} /> 0, 0 is a place in the Atlantic Ocean. The site really is there.
        </label>
      )}
      {errors.confirm_zero && <p role="alert" className="text-[13px] text-red-700">{errors.confirm_zero}</p>}
      <BoundaryMap className="h-80 sm:h-96" label="Position of the site. Click, or drag the pin. The fields above do the same." outline={outline} picked={point} onPick={pick} />
      {moved && (site.samples_count > 0 || errors.reason) && (
        <Field label="Why do the coordinates change?" required error={errors.reason} hint={`This site has ${site.samples_count} samples. The old coordinates stay in the history.`}><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>
      )}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Where the coordinates come from" error={errors.coordinate_source}><select {...bind('coordinate_source')}>{source === '' && <option value="">Not known</option>}<Options list={SOURCES} /></select></Field>
        <Field label="Elevation (m)" error={errors.elevation}><input type="number" step="any" inputMode="decimal" {...bind('elevation')} /></Field>
        {!['map', 'manual', ''].includes(source) && (
          <>
            <Field label="Accuracy (m)" error={errors.coordinate_accuracy} hint={Number(values.coordinate_accuracy) > POOR_M ? `Worse than ${POOR_M} m. Measure again if you can.` : 'What the device shows, for example 5.'}><input type="number" step="any" min={0} inputMode="decimal" {...bind('coordinate_accuracy')} /></Field>
            <Field label="Measured at" error={errors.coordinates_captured_at}><input type="datetime-local" step={1} {...bind('coordinates_captured_at')} /></Field>
          </>
        )}
      </div>
    </div>
  )
}

const NOT_LISTED = '-'

/** A list where the names are known, otherwise free text. */
function AreaSelect({ form, name, label, names, onPick }) {
  const { values, errors, bind, set } = form
  const value = values[name]
  const [typing, setTyping] = useState(false)
  if (!names) return <Field label={label} error={errors[name]}><input maxLength={100} {...bind(name)} /></Field>
  const own = value && !names.includes(value)
  const change = (e) => {
    const next = e.target.value === NOT_LISTED ? '' : e.target.value
    setTyping(e.target.value === NOT_LISTED)
    set(name, next)
    onPick?.()
  }
  return (
    <div className="space-y-1.5">
      <Field label={label} error={errors[name]}>
        <select value={typing || own ? NOT_LISTED : value} onChange={change} className={INPUT}><option value="">Choose</option>{names.map((n) => <option key={n}>{n}</option>)}<option value={NOT_LISTED}>Not in this list</option></select>
      </Field>
      {(typing || own) && <input aria-label={`${label}, typed`} maxLength={100} value={value} onChange={(e) => set(name, e.target.value)} className={INPUT} />}
    </div>
  )
}

export function AreaFields({ form }) {
  const { values, errors, bind, set } = form
  const countries = useCountries()
  const [suggestion, setSuggestion] = useState(null)
  const point = pointOf(values.latitude, values.longitude)
  const place = useSettled(point ? `${point.lat}|${point.lng}` : '')
  useEffect(() => {
    let current = true
    const [lat, lng] = place.split('|').map(Number)
    Promise.resolve(place ? suggestArea({ lat, lng }) : null).then((area) => current && setSuggestion(area), () => {})
    return () => { current = false }
  }, [place])

  const listed = values.country === 'BD'
  const districts = listed && values.division ? AREAS.areas[values.division] : null
  const known = listed ? Object.keys(AREAS.areas) : null
  const same = suggestion && listed && values.division === suggestion.division && values.district === suggestion.district
  const use = () => {
    set('country', 'BD')
    set('division', suggestion.division)
    if (values.district !== suggestion.district) set('subdistrict', '')
    set('district', suggestion.district)
  }
  return (
    <div className="space-y-4">
      {suggestion && !same && (
        <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink">
          <span>The coordinates lie in <strong>{suggestion.district} district, {suggestion.division} division</strong>. Is that right?</span>
          <button type="button" className={BTN_GHOST} onClick={use}><Check className="h-4 w-4" aria-hidden="true" /> Use this area</button>
        </div>
      )}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field label="Country" error={errors.country}><select {...bind('country')} onChange={(e) => ['country', 'division', 'district', 'subdistrict'].forEach((key) => set(key, key === 'country' ? e.target.value : ''))}><option value="">Choose</option><Options list={countries} /></select></Field>
        <AreaSelect key={`d-${values.country}`} form={form} name="division" label="Division or state" names={known} onPick={() => { set('district', ''); set('subdistrict', '') }} />
        <AreaSelect key={`t-${values.country}-${values.division}`} form={form} name="district" label="District" names={districts ? Object.keys(districts) : null} onPick={() => set('subdistrict', '')} />
        <AreaSelect key={`u-${values.country}-${values.division}-${values.district}`} form={form} name="subdistrict" label="Sub-district or upazila" names={districts?.[values.district] ?? null} />
        <Field label="Union or ward" error={errors.union_ward}><input maxLength={100} {...bind('union_ward')} /></Field>
        <Field label="Village or locality" error={errors.village}><input maxLength={100} {...bind('village')} /></Field>
        <Field label="Postal code" error={errors.postal_code}><input maxLength={20} inputMode="numeric" {...bind('postal_code')} /></Field>
        <Field label="Address or landmark" error={errors.address}><input maxLength={255} {...bind('address')} /></Field>
      </div>
      {listed && <p className="text-[12px] text-ink/65">Area names: geoBoundaries, Bangladesh Bureau of Statistics and OCHA, 2020 (CC BY 3.0 IGO). Choose “Not in this list” for a newer upazila.</p>}
    </div>
  )
}
