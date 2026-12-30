// The position of the phone, only while the person captures it. Nothing is followed afterwards.
import { useCallback, useEffect, useRef, useState } from 'react'
import { distanceM } from './rules.js'
import { seconds } from './form.js'

const KEEP_MS = 60000 // so long the best reading counts, and so long it is looked for
const PROBLEMS = {
  1: 'This app may not use the position. Allow it in the settings of the browser for this page, then try again. You can also type the position.',
  2: 'The phone does not find its position. Go under open sky and check that location is switched on.',
  3: 'No position was found in 60 seconds. Go under open sky and try again.',
}

/** The better of two readings; one that is too old does not count. */
export const better = (old, next, now) => (!old || now - old.at > KEEP_MS || next.accuracy <= old.accuracy ? next : old)

export function useGps() {
  const [state, setState] = useState({ phase: 'idle', best: null, last: null, problem: '' })
  const watch = useRef(null)
  const end = useRef(null)
  const stop = useCallback(() => {
    if (watch.current !== null) navigator.geolocation.clearWatch(watch.current)
    clearTimeout(end.current)
    watch.current = null
  }, [])
  useEffect(() => stop, [stop])
  const start = () => {
    stop()
    if (!window.isSecureContext || !navigator.geolocation) return setState({ phase: 'failed', best: null, last: null, problem: 'The position is only available over HTTPS. Type it instead.' })
    setState({ phase: 'looking', best: null, last: null, problem: '' })
    watch.current = navigator.geolocation.watchPosition(({ coords, timestamp }) => {
      const reading = { latitude: Number(coords.latitude.toFixed(7)), longitude: Number(coords.longitude.toFixed(7)), accuracy: coords.accuracy, altitude: Number.isFinite(coords.altitude) ? coords.altitude : null, at: Math.min(timestamp, Date.now()) }
      if ((reading.latitude === 0 && reading.longitude === 0) || Math.abs(reading.latitude) > 90 || Math.abs(reading.longitude) > 180) return
      setState((s) => ({ ...s, last: reading, best: better(s.best, reading, Date.now()), problem: '' }))
    }, ({ code }) => {
      // Some phones say "not found" once and find it a moment later.
      if (code !== 1) return
      stop()
      setState({ phase: 'failed', best: null, last: null, problem: PROBLEMS[1] })
    }, { enableHighAccuracy: true, timeout: 30000, maximumAge: 0 })
    end.current = setTimeout(() => {
      stop()
      setState((s) => (s.best ? { ...s, phase: 'done' } : { ...s, phase: 'failed', problem: PROBLEMS[s.last ? 2 : 3] }))
    }, KEEP_MS)
    return undefined
  }
  const finish = () => { stop(); setState({ phase: 'idle', best: null, last: null, problem: '' }) }
  return { ...state, start, finish }
}

/** As it is stored with a sample */
export const placeOf = (reading) => ({ latitude: reading.latitude, longitude: reading.longitude, gps_accuracy: Math.round(reading.accuracy * 10) / 10, gps_source: 'gps', gps_altitude: reading.altitude === null ? null : Math.round(reading.altitude * 10) / 10, gps_captured_at: seconds(reading.at) })

const WINDS = ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west']
const rad = (deg) => (deg * Math.PI) / 180
/** { metres, degrees, wind } from here to the site */
export function wayTo(from, site) {
  const [a, b, d] = [rad(from.latitude), rad(site.latitude), rad(site.longitude - from.longitude)]
  const degrees = (Math.atan2(Math.sin(d) * Math.cos(b), Math.cos(a) * Math.sin(b) - Math.sin(a) * Math.cos(b) * Math.cos(d)) * 180 / Math.PI + 360) % 360
  return { metres: distanceM(from, site), degrees: Math.round(degrees) % 360, wind: WINDS[Math.round(degrees / 45) % 8] }
}
export const far = (metres) => (metres < 1000 ? `${metres} m` : `${(metres / 1000).toFixed(metres < 10000 ? 2 : 1)} km`)

/** The map app of the phone. It gets the position of the site, and only after the person pressed the button. */
export function directionsUrl({ latitude, longitude }, agent = navigator.userAgent) {
  if (/Android/.test(agent)) return `geo:${latitude},${longitude}?q=${latitude},${longitude}`
  return /iPhone|iPad/.test(agent) ? `https://maps.apple.com/?daddr=${latitude},${longitude}` : `https://www.google.com/maps/dir/?api=1&destination=${latitude},${longitude}`
}
