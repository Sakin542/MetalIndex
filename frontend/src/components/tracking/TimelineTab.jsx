import { useEffect, useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { ArrowRightLeft, Barcode, Camera as CameraIcon, CirclePlus, Download, History, PackageOpen, Pencil, TestTube, TriangleAlert, Truck, Undo2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useServerNow, useTrackingLive } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { loadPhoto } from '../../lib/photos.js'
import { fmtTime } from '../../lib/research.js'
import { newKey, spanOf } from '../../lib/samples.js'
import { transferPath } from '../../lib/custody.js'
import { CONDITIONS, KINDS } from '../../lib/tracking.js'
import { BTN_GHOST, Empty, Field, PANEL } from '../dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { LiveState, Pick } from '../samples/parts.jsx'
import CustodyDialog from './CustodyDialog.jsx'
import { Condition, Holder, LabStatus, Place, Since, useTrackingOptions } from './parts.jsx'

const ICONS = { created: CirclePlus, collected: TestTube, status: ArrowRightLeft, label: Barcode, custody: PackageOpen, correction: Undo2, transfer: Truck, change: Pencil, photo: CameraIcon }
const PAGE = 50

function Photo({ url, name }) {
  const [src, setSrc] = useState(null)
  useEffect(() => { let here = true; loadPhoto(url).then((s) => here && setSrc(s)); return () => { here = false } }, [url])
  return src && <a href={src} target="_blank" rel="noreferrer" className="mt-1.5 block w-fit"><img src={src} alt={name} className="h-28 rounded-lg border border-ink/12 object-cover" /></a>
}

/** The wrong entry stays. This one says what is right. */
function CorrectDialog({ entry, options, onDone, onClose }) {
  const key = useRef(newKey())
  const { event } = entry
  const send = (v) => api.post(`/custody-events/${event.id}/correct`, { note: v.note, request_key: key.current, ...(v.did_not_happen ? { did_not_happen: true } : { location: v.location || null, condition: v.condition || null, temperature: v.temperature === '' ? null : Number(v.temperature) }) })
  return (
    <FormDialog title={`Correct "${entry.title}"`} submitLabel="Save correction" initial={{ did_not_happen: false, location: event.location ?? '', condition: event.condition ?? '', temperature: event.temperature ?? '', note: '' }} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, set, bind }) => (
        <>
          <p className="text-[13px] text-ink">The first entry stays in the history. Your correction is linked to it.</p>
          <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={values.did_not_happen} onChange={(e) => set('did_not_happen', e.target.checked)} /> This did not happen</label>
          {!values.did_not_happen && (
            <>
              <Field label="Location" error={errors.location}><input maxLength={255} {...bind('location')} /></Field>
              <div className="grid gap-3.5 sm:grid-cols-2">
                <Field label="Condition" error={errors.condition}><select {...bind('condition')}><option value="">Not checked</option><Options list={options.conditions.map((c) => [c.value, CONDITIONS[c.value][0]])} /></select></Field>
                <Field label="Temperature (°C)" error={errors.temperature}><input type="number" step="any" min={-100} max={100} {...bind('temperature')} /></Field>
              </div>
            </>
          )}
          <Field label="What was wrong?" required error={errors.note}><textarea rows={2} maxLength={1000} {...bind('note')} /></Field>
        </>
      )}
    </FormDialog>
  )
}

function Entry({ entry: e, sampleId, all, manages, options, onCorrect }) {
  const { user, p } = useWorkspace()
  const Icon = ICONS[e.kind]
  const other = all.find((x) => x.key === (e.corrects ?? e.corrected_by))
  const mayCorrect = options?.can.track && e.kind === 'custody' && !e.corrected_by && (manages || e.event.user_id === user.id)
  const { event } = e
  return (
    <li id={e.key} className="relative scroll-mt-24 border-b border-ink/6 py-3 pl-14 pr-4 text-[13px] text-ink last:border-b-0 sm:pr-5">
      <span className="absolute left-4 top-3 grid h-7 w-7 place-items-center rounded-full bg-mint text-leaf-700" aria-hidden="true"><Icon className="h-4 w-4" /></span>
      <p className="flex flex-wrap items-center gap-x-2 gap-y-1"><strong className={`wrap-anywhere ${e.corrected_by ? 'line-through decoration-ink/50' : ''}`}>{e.title}</strong>{e.container && <span className="text-ink/75">Container {e.container}</span>}{event?.condition && event.condition !== 'good' && <Condition value={event.condition} />}</p>
      <p className="text-ink/75"><time dateTime={e.at}>{fmtTime(e.at, p)} ({p.timezone})</time>{e.person && `, ${e.person}`}</p>
      {e.details && <p className="wrap-anywhere">{e.details}</p>}
      {e.note && <p className="wrap-anywhere">Note: {e.note}</p>}
      {event?.is_late && <p className="font-semibold text-[#9a4a06]">Happened at {fmtTime(e.at, p)}, received by the server at {fmtTime(event.recorded_at, p)}.</p>}
      {event?.transfer && <p>Transfer <Link to={transferPath(event.transfer.id)} className={LINK}>{event.transfer.number}</Link></p>}
      {e.signatures?.map((s) => <p key={s.id}>Signed by {s.printed_name} ({s.role}), {fmtTime(s.signed_at, p)}</p>)}
      {event?.fingerprint && <details className="text-[12px] text-ink/70"><summary className="w-fit cursor-pointer">Entry {event.sequence}, saved {fmtTime(event.recorded_at, p)}</summary><span className="block font-mono wrap-anywhere">SHA-256 {event.fingerprint}</span></details>}
      {event?.latitude != null && <p className="text-ink/75">GPS at that moment: {event.latitude.toFixed(5)}, {event.longitude.toFixed(5)}{event.gps_accuracy != null && `, accurate to ${Math.round(event.gps_accuracy)} m`}</p>}
      {event?.has_photo && <Photo url={`/custody-events/${event.id}/photo?size=thumb`} name={`Photo of container ${e.container}`} />}
      {e.photo_id && <Photo url={`/samples/${sampleId}/photos/${e.photo_id}/image?size=thumb`} name="Photo of the sample" />}
      {(e.corrects || e.corrected_by) && <p>{e.corrects ? 'Corrects ' : 'Corrected later: '}{other ? <a href={`#${other.key}`} className={LINK}>{other.title}, {fmtTime(other.at, p)}</a> : 'an entry that is not shown here'}</p>}
      {e.gap_seconds && <p className="mt-1 flex items-center gap-1.5 font-semibold text-[#9a4a06]"><TriangleAlert className="h-4 w-4 shrink-0" aria-hidden="true" /> Custody gap: nothing was recorded for {spanOf(1000 * e.gap_seconds)} before this.</p>}
      {mayCorrect && <button type="button" className={`${LINK} mt-1`} aria-label={`Correct ${e.title}, container ${e.container}`} onClick={() => onCorrect(e)}>Correct</button>}
    </li>
  )
}

function Containers({ rows, sample, now, gapHours, options, onRecord }) {
  const here = rows.filter((c) => !c.removed)
  const recorded = here.filter((c) => c.last_event_id).length
  return (
    <Section icon={PackageOpen} title="Custody of the containers" action={<LabStatus value={sample.laboratory_status} />}>
      <p className="border-b border-ink/8 px-4 py-2.5 text-[13px] text-ink sm:px-5">{here.length === 0 ? 'This sample has no containers yet.' : `${recorded} of ${here.length} ${here.length === 1 ? 'container has' : 'containers have'} a custody event.`}</p>
      <ul className="grid gap-px sm:grid-cols-2 xl:grid-cols-3">
        {rows.map((c) => {
          const since = c.last_event_at ?? sample.collected_at ?? sample.entered_at
          const silent = gapHours && !c.removed && since && now - new Date(since) > gapHours * 3600000
          return (
            <li key={c.id} className="flex flex-col gap-1.5 px-4 py-3 text-[13px] text-ink outline-1 outline-ink/8 sm:px-5">
              <p className="flex items-center justify-between gap-2"><strong>Container {c.number}{c.removed && ', removed'}</strong><Condition value={c.last_condition} /></p>
              <Holder container={c} /><Place container={c} />
              <p className={silent ? 'font-semibold text-[#9a4a06]' : 'text-ink/75'}>{silent && 'Custody gap. '}{c.last_event_at ? <Since at={c.last_event_at} now={now} /> : 'No custody event yet'}</p>
              {c.can.custody && <button type="button" className={`${BTN_GHOST} mt-auto w-full`} disabled={!options} aria-label={`Record custody of container ${c.number}`} onClick={() => onRecord(c)}>Record custody</button>}
            </li>
          )
        })}
      </ul>
    </Section>
  )
}

/** Everything that happened to a sample, newest first. What comes in while somebody reads waits behind a button. */
export default function TimelineTab({ sample }) {
  const [search] = useSearchParams()
  const [kind, setKind] = useState('')
  const [container, setContainer] = useState(search.get('container') ?? '')
  const [limit, setLimit] = useState(PAGE)
  const filter = { kinds: kind ? [kind] : null, container_id: container }
  const scope = `${sample.id} ${kind} ${container} ${limit}`
  const request = useApi(`/samples/${sample.id}/timeline`, { ...filter, limit }, String(sample.id))
  const live = useTrackingLive(sample.project?.id ?? 'custody', request.refresh, (m) => ['custody', 'code', 'sample'].includes(m.type) && m.id === sample.id)
  const options = useTrackingOptions(sample.project?.id).data
  const now = useServerNow(request.meta?.server_time)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState({ ok: true, text: '' })
  // The entries on screen: they change only when the person asks for it, changes a filter or saved something.
  const [shown, setShown] = useState({ scope: null, keys: null })
  const fresh = !request.loading && request.data
  if (fresh && (shown.scope !== scope || shown.keys === null)) setShown({ scope, keys: request.data.entries.map((e) => e.key) })
  const showAll = () => setShown({ scope: null, keys: null })
  const entries = request.data?.entries ?? []
  const news = shown.scope === scope && shown.keys ? entries.slice(0, entries.findIndex((e) => shown.keys.includes(e.key))).filter((e) => !shown.keys.includes(e.key)).length : 0
  const own = useRef(false)
  useEffect(() => { if (own.current && news) { own.current = false; showAll() } }, [news])
  const done = (body) => { setDialog(null); setMessage({ ok: true, text: body.message }); own.current = true; request.refresh() }
  const save = (format) => downloadFromApi(`/samples/${sample.id}/timeline/export`, { ...filter, format }, `timeline.${format}`).then(() => setMessage({ ok: true, text: '' }), (err) => setMessage({ ok: false, text: apiError(err).message }))
  const { meta } = request
  const current = dialog?.container && request.data?.containers.find((c) => c.id === dialog.container.id)
  return (
    <div className="space-y-5">
      <Notice ok={message.ok}>{message.text}</Notice>
      {request.data && <Containers rows={request.data.containers} sample={sample} now={now} gapHours={meta.gap_hours} options={options} onRecord={(c) => setDialog({ container: c })} />}
      <section aria-label="Timeline" className={PANEL}>
        <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4">
          <div className="w-full sm:w-48"><Pick label="Event" all="All events" value={kind} list={KINDS} onChange={(v) => { setKind(v); setLimit(PAGE) }} /></div>
          <div className="w-full sm:w-48"><Pick label="Container" all="All containers" value={container} list={(request.data?.containers ?? []).map((c) => [String(c.id), `Container ${c.number}`])} onChange={(v) => { setContainer(v); setLimit(PAGE) }} /></div>
          <LiveState live={live} />
          {meta?.can_export && <span className="ml-auto flex gap-2">{['csv', 'pdf'].map((format) => <button key={format} type="button" className={BTN_GHOST} onClick={() => save(format)}><Download className="h-4 w-4" aria-hidden="true" /> {format.toUpperCase()}</button>)}</span>}
        </div>
        <p role="status" className={news ? 'border-b border-ink/10 bg-mint/60 px-4 py-2.5 text-[13px] font-semibold text-ink' : 'sr-only'}>{news > 0 && <>{news} new {news === 1 ? 'entry' : 'entries'}. <button type="button" className={LINK} onClick={showAll}>Show</button></>}</p>
        <Loadable request={request}>
          {() => {
            const rows = shown.keys ? entries.slice(news) : entries
            return rows.length === 0 ? <Empty icon={History} title={kind || container ? 'Nothing fits these filters' : 'Nothing has happened yet'} /> : <ol>{rows.map((e) => <Entry key={e.key} entry={e} sampleId={sample.id} all={entries} manages={meta?.manages} options={options} onCorrect={(entry) => setDialog({ entry })} />)}</ol>
          }}
        </Loadable>
        {meta && meta.total > entries.length && <p className="border-t border-ink/8 p-3 text-center"><button type="button" className={BTN_GHOST} disabled={request.loading} onClick={() => setLimit(limit + 2 * PAGE)}>Load more ({meta.total - entries.length})</button></p>}
        <p className="border-t border-ink/8 px-4 py-2.5 text-[12px] text-ink/70 sm:px-5">Chain-of-custody record: what people recorded in MetalIndex. Entries are never changed. A mistake is corrected with a new entry.</p>
      </section>
      {current && options && <CustodyDialog containers={[current]} options={options} onRefresh={request.refresh} onDone={done} onClose={() => setDialog(null)} />}
      {dialog?.entry && <CorrectDialog entry={dialog.entry} options={options} onDone={done} onClose={() => setDialog(null)} />}
    </div>
  )
}
