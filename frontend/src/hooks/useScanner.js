import { useCallback, useEffect, useRef, useState } from 'react'
import { readScan } from '../lib/tracking.js'

/** Keys that follow each other faster than this come from a device, not from fingers. */
const FAST_MS = 50
const SHORTEST = 11
const editable = (el) => el?.matches?.('input:not([type="checkbox"], [type="radio"], [type="button"], [type="submit"]), textarea, select') ? el : null

/** Sets a field that React controls. */
function putBack(field, value) {
  if (field.value === value) return
  Object.getOwnPropertyDescriptor(Object.getPrototypeOf(field), 'value').set.call(field, value)
  field.dispatchEvent(new Event(field.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }))
}

/** Who takes scans: the part of the page that opened last, e.g. a dialog above the page. */
const takers = []

/**
 * USB and Bluetooth scanners type like a keyboard, into whatever field is active. This finds what they type
 * by its speed, gives it to onText, and puts the field back as it was before.
 */
export function useKeyboardScanner(onText) {
  const latest = useRef(onText)
  latest.current = onText
  useEffect(() => {
    let burst = { text: '', last: 0, field: null, before: '' }
    let timer = null
    const finish = () => {
      clearTimeout(timer)
      const { text, field, before } = burst
      burst = { text: '', last: 0, field: null, before: '' }
      // Words with spaces are text that a program typed for the person.
      if (text.length < SHORTEST || (/\s/.test(text) && !readScan(text))) return false
      if (field?.isConnected) putBack(field, before)
      latest.current(text)
      return true
    }
    const me = {}
    takers.push(me)
    const onKey = (e) => {
      if (takers.at(-1) !== me) return
      if (e.ctrlKey || e.altKey || e.metaKey || e.isComposing) return
      const now = performance.now()
      if (now - burst.last > FAST_MS && burst.text) burst = { text: '', last: 0, field: null, before: '' }
      if (e.key === 'Enter' || e.key === 'Tab') {
        if (finish()) { e.preventDefault(); e.stopPropagation() }
        return
      }
      if (e.key.length !== 1) return
      if (!burst.text) {
        const field = editable(document.activeElement)
        burst = { text: '', last: now, field, before: field?.value ?? '' }
      }
      burst.text += e.key
      burst.last = now
      // Not every scanner ends with Enter.
      clearTimeout(timer)
      timer = setTimeout(finish, FAST_MS * 2)
    }
    document.addEventListener('keydown', onKey, true)
    return () => { takers.splice(takers.indexOf(me), 1); clearTimeout(timer); document.removeEventListener('keydown', onKey, true) }
  }, [])
}

const MUTED = 'metalindex.scan-muted'
const TONES = { ok: [[880, 0, 0.12]], repeat: [[520, 0, 0.1], [520, 0.16, 0.1]], bad: [[220, 0, 0.35]] }
const SHAKES = { ok: 80, repeat: [60, 60, 60], bad: [250, 80, 250] }
let audio = null

/** Sound and vibration of a scan: { muted, mute(on), play('ok' | 'repeat' | 'bad') }. The text on the page says the same. */
export function useScanSound() {
  const [muted, setMuted] = useState(() => { try { return localStorage.getItem(MUTED) === '1' } catch { return false } })
  const mute = (on) => {
    setMuted(on)
    try { localStorage.setItem(MUTED, on ? '1' : '0') } catch { /* holds until the page is closed */ }
  }
  const play = useCallback((kind) => {
    if (muted) return
    navigator.vibrate?.(SHAKES[kind])
    const Context = window.AudioContext
    if (!Context) return
    try {
      audio ??= new Context()
      for (const [pitch, start, length] of TONES[kind]) {
        const tone = audio.createOscillator()
        const volume = audio.createGain()
        tone.frequency.value = pitch
        volume.gain.value = 0.15
        tone.connect(volume).connect(audio.destination)
        tone.start(audio.currentTime + start)
        tone.stop(audio.currentTime + start + length)
      }
    } catch { /* a browser without sound still shows the text */ }
  }, [muted])
  return { muted, mute, play }
}
