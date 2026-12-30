import { useState } from 'react'
import { Link, useNavigate, useOutletContext } from 'react-router-dom'
import { CircleCheck, RefreshCw, Trash2 } from 'lucide-react'
import { samplePath, sendPhotosNow, store, sync, useField, useNow, useSync, visitPath } from '../../lib/field/app.js'
import { at, conflictText, recordTitle } from '../../lib/field/screens.js'
import { isUnsent } from '../../lib/field/store.js'
import { fmtSize } from '../../lib/research.js'
import { BTN, BTN_GHOST } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../../components/access/ui.jsx'
import { Block, MAIN, RecordState, Screen, SIDE } from '../../components/field/ui.jsx'

function Conflict({ record, conflict, view }) {
  const { label, mine, theirs } = conflictText(record, conflict, view)
  return (
    <fieldset className="space-y-2 rounded-xl border border-ink/20 p-3">
      <legend className="px-1 font-semibold">{label}</legend>
      {[['mine', 'On this phone', mine], ['theirs', 'On the server', theirs]].map(([which, name, value]) => <button key={which} type="button" className="block min-h-14 w-full rounded-lg border border-ink/20 bg-white px-3 py-2 text-left active:bg-mint" onClick={() => store.chooseValue(record.uuid, conflict.path, which)}><span className="block">{name}. Use this:</span><strong className="block font-semibold wrap-anywhere">{value}</strong></button>)}
      <p>Both values stay in the history.</p>
    </fieldset>
  )
}

function Record({ record, view, sending, progress, onDelete }) {
  const navigate = useNavigate()
  const { problem } = record
  const visit = record.visitId
  const open = record.kind === 'sample' ? samplePath(visit, record.ref, '?step=check') : record.kind === 'site' ? visitPath(visit, `/sites/new?ref=${record.ref}`) : ['finish', 'signature'].includes(record.kind) ? visitPath(visit, '/review') : visitPath(visit)
  return (
    <li className="space-y-2 rounded-xl border border-ink/20 bg-white p-4 text-ink">
      <strong className="block font-semibold wrap-anywhere">{recordTitle(record, view)}</strong>
      <p className="flex flex-wrap gap-x-4"><RecordState record={record} sending={sending} />{progress?.uuid === record.uuid && <span className="tabular-nums">{Math.round(progress.part * 100)} %</span>}<span>Recorded {at(record.recordedAt)}</span></p>
      {record.tries > 0 && record.state === 'waiting' && <p>Tried {record.tries} times. It is tried again by itself.</p>}
      <Notice>{problem?.message}</Notice>
      {problem && !record.conflicts?.length && Object.values(problem.errors ?? {}).map((message, i) => <p key={i}>{message}</p>)}
      {record.conflicts?.map((c) => <Conflict key={c.path} record={record} conflict={c} view={view} />)}
      {record.state === 'held' && <p>The server has it. A Project Manager decides whether it becomes part of the project.</p>}
      {view && (record.draft || record.state === 'attention') && !record.conflicts?.length && <button type="button" className={`${BTN} w-full`} onClick={() => navigate(open)}>Open it</button>}
      {record.state === 'attention' && !record.conflicts?.length && <button type="button" className={`${BTN_GHOST} w-full`} onClick={async () => { await store.retry(record.uuid); sync.run() }}><RefreshCw className="h-5 w-5" aria-hidden="true" /> Send it again</button>}
      {(record.state === 'attention' || record.state === 'refused' || record.draft) && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => onDelete(record)}><Trash2 className="h-5 w-5" aria-hidden="true" /> Delete it from this phone</button>}
    </li>
  )
}

export default function Sync() {
  const { online, signedIn } = useOutletContext()
  const field = useField()
  const state = useSync()
  const now = useNow(5000)
  const [remove, setRemove] = useState(null)
  const [forget, setForget] = useState(null)
  const waiting = store.records().filter(isUnsent)
  const [attention, rest] = [waiting.filter((r) => ['attention', 'refused'].includes(r.state)), waiting.filter((r) => !['attention', 'refused'].includes(r.state))]
  const packages = store.packages()
  const busy = state.phase === 'syncing'
  const photos = waiting.filter((r) => r.kind === 'photo' && r.state === 'waiting').length
  const list = (rows) => <ul className="space-y-3">{rows.map((r) => <Record key={r.uuid} record={r} view={store.view(r.visitId)} sending={state.sending} progress={state.progress} onDelete={setRemove} />)}</ul>
  return (
    <Screen title="Sync" progress={field.lastSync ? `Last sync ${at(field.lastSync)}` : 'Nothing was sent yet'} action={<button type="button" className={MAIN} disabled={busy || !online || !signedIn} onClick={() => sync.run()}><RefreshCw className={`h-5 w-5 ${busy ? 'animate-spin' : ''}`} aria-hidden="true" /> {busy ? 'Syncing…' : 'Sync now'}</button>}>
      {!online && <p role="status" className="text-ink">You are offline. Everything is kept on this phone and is sent when the connection is back.</p>}
      {state.tries > 0 && state.nextAt > now && <p role="status" className="text-ink">The server does not answer. Next try in {Math.ceil((state.nextAt - now) / 1000)} s.</p>}
      {photos > 0 && (state.ask || state.waitsForWifi) && (
        <Block title={photos === 1 ? '1 photo waits' : `${photos} photos wait`}>
          <p className="text-ink">{state.waitsForWifi ? 'You chose photos on Wi-Fi only, and the phone uses mobile data now.' : 'You chose photos on Wi-Fi only. This browser does not say which connection is used. Are you on Wi-Fi?'}</p>
          <button type="button" className={SIDE} onClick={sendPhotosNow}>Send the photos now</button>
        </Block>
      )}
      {attention.length > 0 && <Block title={`Needs attention (${attention.length})`}>{list(attention)}</Block>}
      {rest.length > 0 && <Block title={`On this phone (${rest.length})`}>{list(rest)}</Block>}
      {!waiting.length && <p className="flex items-center gap-2 text-ink"><CircleCheck className="h-6 w-6" aria-hidden="true" /> Nothing waits on this phone.</p>}
      {packages.length > 0 && (
        <Block title="Prepared visits">
          <ul className="space-y-3">
            {packages.map((p) => {
              const own = waiting.filter((r) => r.visitId === p.visitId).length
              return (
                <li key={p.visitId} className="space-y-2 rounded-xl border border-ink/20 bg-white p-4 text-ink">
                  <Link to={visitPath(p.visitId)} className="flex min-h-12 items-center font-semibold underline wrap-anywhere">{p.data.visit.plan.name}, {p.data.visit.start_date}</Link>
                  <p>{fmtSize(p.size)}, loaded {at(p.loadedAt)}. {own ? `${own} waiting` : `Removed from this phone ${p.data.settings.keep_days} days after the last change`}.</p>
                  <button type="button" className={`${BTN_GHOST} w-full`} disabled={own > 0} onClick={() => setForget(p)}>Remove it from this phone</button>
                </li>
              )
            })}
          </ul>
        </Block>
      )}
      {remove && <ConfirmDialog title="Delete this record?" consequences={[`${recordTitle(remove, store.view(remove.visitId))} is not on the server. It cannot be brought back.`, ...(remove.kind === 'sample' && remove.version ? ['Only the change is deleted. The sample on the server stays as it is.'] : [])]} confirmLabel="Delete" danger onConfirm={async () => { await store.drop([remove]); setRemove(null) }} onClose={() => setRemove(null)} />}
      {forget && <ConfirmDialog title="Remove this visit from the phone?" consequences={['Everything of it is on the server. You can prepare it again with a connection.']} confirmLabel="Remove" onConfirm={async () => { await store.removePackage(forget.visitId); setForget(null) }} onClose={() => setForget(null)} />}
    </Screen>
  )
}
