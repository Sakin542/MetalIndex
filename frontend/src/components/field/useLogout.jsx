import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { logout } from '../../auth.js'
import { ConfirmDialog } from '../access/ui.jsx'
import { BTN_GHOST } from '../dashboard/ui.jsx'

/** Log out from anywhere. Work of Field Mode that is not on the server is first sent, or deleted on purpose. */
export function useLogout(userId) {
  const navigate = useNavigate()
  const [waiting, setWaiting] = useState(0)
  const leave = async () => {
    try { await logout() } catch { /* without a connection the session ends by itself */ } finally { navigate('/login', { replace: true }) }
  }
  const field = async () => {
    const { store, openStore } = await import('../../lib/field/app.js')
    await openStore()
    return store.get().status === 'ready' && store.get().person?.id === userId ? store : null
  }
  const ask = async () => {
    const store = await field().catch(() => null)
    const { isUnsent } = await import('../../lib/field/store.js')
    const count = store?.records().filter(isUnsent).length ?? 0
    if (count) return setWaiting(count)
    await store?.clear().catch(() => {})
    return leave()
  }
  const dialog = waiting > 0 && (
    <ConfirmDialog
      title={waiting === 1 ? '1 field record is not on the server' : `${waiting} field records are not on the server`} danger confirmLabel="Delete them and log out"
      consequences={['Samples, photos, notes or signatures of your visits are only on this device. If you log out now, they are deleted and cannot be brought back.', 'Send them first, then log out.']}
      onConfirm={async () => { await (await field())?.clear(); await leave() }} onClose={() => setWaiting(0)}
    >
      <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => { setWaiting(0); navigate('/field/sync') }}>Send them first</button>
    </ConfirmDialog>
  )
  return { ask, dialog }
}
