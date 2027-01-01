import { useState } from 'react'
import { Camera as CameraIcon, Volume2, VolumeX } from 'lucide-react'
import { useKeyboardScanner } from '../../hooks/useScanner.js'
import { readCode, readScan } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Field, INPUT, PANEL } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import Camera from './Camera.jsx'

const FOREIGN = 'This is not a MetalIndex label. Nothing was opened.'
const TYPO = 'This code is not complete, or one character is wrong. Compare it with the label.'

/**
 * Camera, a scanner that types like a keyboard, and typing by hand. onCode(code) gets only codes of MetalIndex.
 * read(text): another way to read a label, e.g. that of a storage place.
 * sound: of useScanSound. paused: why a scan cannot be taken now, e.g. while a dialog is open.
 */
export default function Scanner({ onCode, sound, paused = '', action = 'Find', read = null, label = 'Code on the label', placeholder = '7K2M XQ9R TBC' }) {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState('')
  const [problem, setProblem] = useState('')
  const refuse = (message) => { setProblem(message); sound.play('bad') }
  const take = (scanned) => {
    if (paused) return refuse(paused)
    const code = (read ?? readScan)(scanned)
    if (!code) return refuse(FOREIGN)
    setProblem('')
    return onCode(code)
  }
  useKeyboardScanner(take)
  const submit = (e) => {
    e.preventDefault()
    const code = read ? read(text) : /:\/\//.test(text) ? readScan(text) : readCode(text)
    if (!code) return refuse(TYPO)
    setText('')
    setProblem('')
    return onCode(code)
  }
  return (
    <section aria-label="Scan" className={`${PANEL} space-y-4 p-4 sm:p-5`}>
      {open && <Camera onText={take} onClose={() => setOpen(false)} />}
      <div className="grid grid-cols-[minmax(0,1fr)] items-end gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
        {!open && <button type="button" className={`${BTN} max-sm:min-h-12`} onClick={() => setOpen(true)}><CameraIcon className="h-4 w-4" aria-hidden="true" /> Use the camera</button>}
        <form onSubmit={submit} noValidate className={`flex flex-wrap items-end gap-2 ${open ? 'sm:col-span-2' : ''}`}>
          <Field label={label} className="min-w-28 flex-1 sm:min-w-60"><input value={text} onChange={(e) => setText(e.target.value)} maxLength={300} autoComplete="off" autoCapitalize="characters" spellCheck={false} placeholder={placeholder} className={`${INPUT} font-mono uppercase placeholder:normal-case`} /></Field>
          <button type="submit" className={BTN_GHOST} disabled={!text.trim()}>{action}</button>
        </form>
        <button type="button" className={BTN_GHOST} aria-pressed={sound.muted} onClick={() => sound.mute(!sound.muted)}>{sound.muted ? <VolumeX className="h-4 w-4" aria-hidden="true" /> : <Volume2 className="h-4 w-4" aria-hidden="true" />} {sound.muted ? 'Sound is off' : 'Sound is on'}</button>
      </div>
      <Notice>{problem}</Notice>
      <p className="text-[12.5px] text-ink/65">A USB or Bluetooth scanner works at once: point it at the label. It does not write into other fields.</p>
    </section>
  )
}
