import { useEffect, useState } from 'react'
import { BTN, BTN_GHOST } from '../dashboard/ui.jsx'

// The browser says once that the app can be installed, often before this page is drawn.
let offer = null
const told = new Set()
if (typeof window !== 'undefined') window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); offer = e; told.forEach((fn) => fn()) })

export const isInstalled = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true
const isIPhone = () => /iPhone|iPad/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)
const HIDDEN = 'metalindex.install-hidden'

/** always: on the page of the phone; else it can be hidden. */
export default function InstallHelp({ always = false }) {
  const [hidden, setHidden] = useState(() => { try { return localStorage.getItem(HIDDEN) === '1' } catch { return false } })
  const [, draw] = useState(0)
  useEffect(() => { const fn = () => draw((n) => n + 1); told.add(fn); return () => told.delete(fn) }, [])
  if (isInstalled()) return always ? <p>The app is installed on this phone.</p> : null
  if (hidden && !always) return null
  const hide = () => { setHidden(true); try { localStorage.setItem(HIDDEN, '1') } catch { /* shown again the next time */ } }
  const install = async () => { await offer.prompt(); offer = null; draw((n) => n + 1) }
  return (
    <section aria-label="Install the app" className="space-y-3 rounded-xl border border-ink/20 bg-mint p-4 text-ink">
      <h2 className="font-display text-[1.1875rem] font-semibold">Install the app before you prepare a visit</h2>
      {isIPhone() ? (
        <ol className="list-decimal space-y-1 pl-6"><li>Open this page in Safari.</li><li>Tap Share, then Add to Home Screen.</li><li>Open MetalIndex from the Home Screen, log in and prepare the visit there. The app does not share its data with Safari.</li></ol>
      ) : offer ? <button type="button" className={`${BTN} w-full`} onClick={install}>Install</button> : (
        <ol className="list-decimal space-y-1 pl-6"><li>Open this page in Chrome.</li><li>Open the menu with the three dots.</li><li>Tap Add to Home screen, then Install.</li></ol>
      )}
      {!always && <button type="button" className={`${BTN_GHOST} w-full`} onClick={hide}>Not now</button>}
    </section>
  )
}
