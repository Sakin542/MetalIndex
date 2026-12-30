import { useState } from 'react'
import { useRegisterSW } from 'virtual:pwa-register/react'
import { store, sync, useField, useSync } from '../../lib/field/app.js'
import { isUnsent } from '../../lib/field/store.js'
import { BTN } from '../dashboard/ui.jsx'

/** A new version waits until nothing on this phone is unsent; the person decides when it starts. */
export default function UpdatePrompt() {
  useField()
  const { phase } = useSync()
  const [busy, setBusy] = useState(false)
  const { needRefresh: [ready], updateServiceWorker } = useRegisterSW({
    onRegisteredSW: (_url, registration) => { if (registration) setInterval(() => navigator.onLine && registration.update().catch(() => {}), 3600000) },
  })
  if (!ready) return null
  const waiting = store.records().filter(isUnsent).length
  return (
    <div role="status" className="space-y-2 rounded-xl border border-ink/20 bg-mint p-4 text-ink">
      <p>{waiting ? 'A new version of the app is ready. It can start when everything on this phone is on the server.' : 'A new version of the app is ready.'}</p>
      {waiting ? <button type="button" className={BTN} disabled={phase === 'syncing'} onClick={() => sync.run()}>Sync now</button> : <button type="button" className={BTN} disabled={busy} onClick={() => { setBusy(true); updateServiceWorker(true) }}>Update now</button>}
    </div>
  )
}
