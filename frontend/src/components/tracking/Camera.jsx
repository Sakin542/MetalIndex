import { useEffect, useRef, useState } from 'react'
import { Flashlight, FlashlightOff, SwitchCamera, VideoOff } from 'lucide-react'
import { BTN_GHOST } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'

/** The same code in front of the camera counts again after this time. */
const AGAIN_MS = 3000
const PAUSE_MS = 120
const LARGEST = 1280

const PROBLEMS = {
  NotAllowedError: 'The camera is blocked for this site. Open the site settings next to the address of the page, allow the camera, and press Use the camera again.',
  NotFoundError: 'This device has no camera.',
  NotReadableError: 'Another app uses the camera. Close it and try again.',
}
export const cameraProblem = (error) => `${PROBLEMS[error?.name] ?? 'The camera could not be started.'} You can type the code instead.`
export const NO_CAMERA = 'The camera only works over HTTPS or on localhost. You can type the code instead.'

/** Mounted after the person pressed the button: then the browser asks for permission. Stops the camera when it goes. */
export default function Camera({ onText, onClose }) {
  const video = useRef(null)
  const track = useRef(null)
  const latest = useRef(onText)
  latest.current = onText
  const [facing, setFacing] = useState('environment')
  const [problem, setProblem] = useState('')
  const [light, setLight] = useState(null) // null: this camera has none

  useEffect(() => {
    let gone = false
    let timer = null
    let stream = null
    const seen = new Map()
    const canvas = document.createElement('canvas')
    const stop = () => {
      clearTimeout(timer)
      stream?.getTracks().forEach((t) => t.stop())
      track.current = null
    }
    const start = async () => {
      setProblem('')
      setLight(null)
      if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) return setProblem(NO_CAMERA)
      try {
        const [{ decode }, opened] = await Promise.all([import('../../lib/decoder.js'), navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: facing }, width: { ideal: 1920 }, height: { ideal: 1080 } } })])
        stream = opened
        if (gone) return stop()
        ;[track.current] = stream.getVideoTracks()
        if (track.current.getCapabilities?.().torch) setLight(false)
        video.current.srcObject = stream
        await video.current.play()
        const look = async () => {
          const { videoWidth: w, videoHeight: h } = video.current ?? {}
          if (w && !document.hidden) {
            const scale = Math.min(1, LARGEST / Math.max(w, h))
            canvas.width = Math.round(w * scale)
            canvas.height = Math.round(h * scale)
            const context = canvas.getContext('2d', { willReadFrequently: true })
            context.drawImage(video.current, 0, 0, canvas.width, canvas.height)
            const texts = await decode(context.getImageData(0, 0, canvas.width, canvas.height)).catch(() => [])
            const now = Date.now()
            for (const text of gone ? [] : texts) {
              if (now - (seen.get(text) ?? 0) > AGAIN_MS) latest.current(text)
              seen.set(text, now)
            }
          }
          if (!gone) timer = setTimeout(look, PAUSE_MS)
        }
        look()
      } catch (error) {
        stop()
        if (!gone) setProblem(cameraProblem(error))
      }
      return undefined
    }
    start()
    return () => { gone = true; stop() }
  }, [facing])

  const shine = async () => {
    try {
      await track.current?.applyConstraints({ advanced: [{ torch: !light }] })
      setLight(!light)
    } catch { setLight(null) }
  }
  return (
    <div className="space-y-3">
      <Notice>{problem}</Notice>
      {!problem && (
        <div className="relative mx-auto aspect-[4/3] w-full max-w-xl overflow-hidden rounded-xl bg-ink">
          <video ref={video} playsInline muted className="h-full w-full object-cover" aria-label="Picture of the camera" />
          <span className="pointer-events-none absolute inset-[14%] rounded-xl border-2 border-white/85" aria-hidden="true" />
        </div>
      )}
      <div className="btn-row justify-center">
        <button type="button" className={BTN_GHOST} onClick={onClose}><VideoOff className="h-4 w-4" aria-hidden="true" /> Stop the camera</button>
        <button type="button" className={BTN_GHOST} onClick={() => setFacing(facing === 'environment' ? 'user' : 'environment')}><SwitchCamera className="h-4 w-4" aria-hidden="true" /> {facing === 'environment' ? 'Front camera' : 'Back camera'}</button>
        {light !== null && <button type="button" className={BTN_GHOST} aria-pressed={light} onClick={shine}>{light ? <FlashlightOff className="h-4 w-4" aria-hidden="true" /> : <Flashlight className="h-4 w-4" aria-hidden="true" />} {light ? 'Light off' : 'Light on'}</button>}
      </div>
    </div>
  )
}
