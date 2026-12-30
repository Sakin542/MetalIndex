import { useEffect, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { LayoutDashboard, LogOut, ShieldOff } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { askPersistent, freeSpace, isPersistent, store, useField } from '../../lib/field/app.js'
import { at } from '../../lib/field/screens.js'
import { fmtSize } from '../../lib/research.js'
import { BTN_GHOST } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../../components/access/ui.jsx'
import { Choice } from '../../components/samples/fields.jsx'
import InstallHelp from '../../components/field/InstallHelp.jsx'
import { useLogout } from '../../components/field/useLogout.jsx'
import { Block, Screen, SIDE } from '../../components/field/ui.jsx'

/** Phones of this person. One that was lost can be shut out from another one. */
export function Devices({ organizationId, here, button = BTN_GHOST }) {
  const [state, setState] = useState({ rows: null, problem: '' })
  const [block, setBlock] = useState(null)
  const options = { organizationId, skipAuthRedirect: true }
  const load = () => api.get('/field/devices', options).then(({ data }) => setState({ rows: data.data, problem: '' })).catch((error) => setState((s) => ({ ...s, problem: apiError(error).message })))
  useEffect(() => { load() }, [organizationId]) // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <>
      <Notice>{state.problem}</Notice>
      <ul className="space-y-3">
        {(state.rows ?? []).map((d) => (
          <li key={d.id} className="space-y-2 rounded-xl border border-ink/20 bg-white p-4 text-ink">
            <strong className="block font-semibold wrap-anywhere">{d.name}{d.uuid === here && ' (this one)'}</strong>
            <p>{d.signed_out ? 'Signed out' : d.last_sync_at ? `Last sync ${at(d.last_sync_at)}` : 'No sync yet'}</p>
            {!d.signed_out && <button type="button" className={`${button} w-full`} onClick={() => setBlock(d)}><ShieldOff className="h-5 w-5" aria-hidden="true" /> Sign out this device</button>}
          </li>
        ))}
      </ul>
      {state.rows?.length === 0 && <p className="text-ink">No device prepared a visit yet.</p>}
      {block && <ConfirmDialog title="Sign out this device?" danger confirmLabel="Sign out this device" consequences={['It gets no data any more and cannot send. Its login ends.', 'What is stored on it stays there, because the server cannot reach into a phone. Records on it that were not sent are not lost.', 'Only a Project Manager can allow it again.']} onConfirm={async () => { await api.post(`/field/devices/${block.id}/block`, { blocked: true }, options); setBlock(null); load() }} onClose={() => setBlock(null)} />}
    </>
  )
}

export default function Phone() {
  const { online, signedIn, person } = useOutletContext()
  const { prefs, device } = useField()
  const [space, setSpace] = useState({ free: null, persistent: null })
  const { ask, dialog } = useLogout(person.id)
  const look = async () => setSpace({ free: await freeSpace(), persistent: await isPersistent() })
  useEffect(() => { look() }, [])
  const set = (patch) => store.setPrefs(patch).catch(() => {})
  return (
    <Screen title="This phone" progress={`${person.name}, ${person.organization}`}>
      <Choice legend="Screen" value={prefs.theme} options={[['outdoor', 'For sunlight'], ['dark', 'Dark']]} onChange={(theme) => set({ theme })} />
      <Choice legend="Send photos" value={prefs.wifiOnly ? 'wifi' : 'always'} options={[['always', 'With every connection'], ['wifi', 'On Wi-Fi only']]} onChange={(value) => set({ wifiOnly: value === 'wifi' })} hint="An iPhone does not tell the app which connection it uses. Then you are asked first." />
      <Block title="Storage">
        <p className="text-ink">{space.free === null ? 'This browser does not say how much space is free.' : `${fmtSize(space.free)} free for the app.`} {space.persistent === null ? '' : space.persistent ? 'The browser keeps the data until you delete it.' : 'The browser may remove the data when the phone is almost full.'}</p>
        {space.persistent === false && <button type="button" className={SIDE} onClick={async () => { await askPersistent(); look() }}>Ask the browser to keep the data</button>}
        <p className="text-ink">If you clear the data of the browser or delete the app, records that were not sent are lost. The data is not strongly protected when somebody has your unlocked phone, so use a screen lock.</p>
      </Block>
      <InstallHelp always />
      {online && signedIn && <Block title="Your devices"><Devices organizationId={person.organizationId} here={device} /></Block>}
      <div className="grid gap-2">
        <Link className={SIDE} to="/dashboard"><LayoutDashboard className="h-5 w-5" aria-hidden="true" /> Open the dashboard</Link>
        <button type="button" className={SIDE} onClick={ask}><LogOut className="h-5 w-5" aria-hidden="true" /> Log out</button>
      </div>
      {dialog}
    </Screen>
  )
}
