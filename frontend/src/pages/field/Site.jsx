import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Check, Navigation, Plus, RotateCcw, SkipForward } from 'lucide-react'
import { sampleTitle, samplePath, sitePath, store, useSync, visitPath } from '../../lib/field/app.js'
import { directionsUrl } from '../../lib/field/gps.js'
import { at, isDone, planOf, useVisit } from '../../lib/field/screens.js'
import { labelOf } from '../../lib/research.js'
import { newKey, typeName } from '../../lib/samples.js'
import { ConfirmDialog, Notice } from '../../components/access/ui.jsx'
import { Block, MAIN, Missing, RecordState, Row, Rows, Screen, SIDE, SiteState } from '../../components/field/ui.jsx'
import Notes from '../../components/field/Notes.jsx'
import Photos from '../../components/field/Photos.jsx'

export default function Site() {
  const { ref } = useParams()
  const { visitId, view, locked, closed, writable } = useVisit()
  const { sending } = useSync()
  const navigate = useNavigate()
  const [skip, setSkip] = useState(false)
  const site = view?.sites.find((s) => s.ref === ref)
  if (!site) return <Missing>This site is not in a visit on this phone.</Missing>
  const index = view.sites.indexOf(site)
  const { points, samples, open, taken } = planOf(view, site)
  const { status, reason } = site.progress
  const mark = (value, why) => store.add(visitId, 'site_status', { site: site.ref, status: value, reason: why ?? null }).catch(() => {})
  const collect = () => {
    if (status === 'not_started' || status === 'skipped') mark('in_progress')
    navigate(samplePath(visitId, newKey(), `?site=${encodeURIComponent(site.ref)}`))
  }
  const finish = async () => {
    await mark('done')
    const next = view.sites.find((s) => s.ref !== site.ref && !isDone(s))
    navigate(next ? sitePath(visitId, next.ref) : visitPath(visitId))
  }
  const planned = samples.filter((s) => s.status === 'planned' && !s.draft)
  const left = open.length + planned.length
  const own = store.record(site.ref)
  const action = !writable ? null : left ? <button type="button" className={MAIN} onClick={() => (planned.length ? navigate(samplePath(visitId, planned[0].ref)) : collect())}><Plus className="h-5 w-5" aria-hidden="true" /> Collect sample {taken.length + 1} of {points.length}</button>
    : status !== 'done' ? <button type="button" className={MAIN} onClick={finish}><Check className="h-5 w-5" aria-hidden="true" /> This site is done</button> : null
  return (
    <Screen back={visitPath(visitId)} title={site.site_name} progress={`Site ${index + 1} of ${view.sites.length}, ${site.site_code}`} action={action}>
      <Notice>{closed}</Notice>
      <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-ink"><SiteState value={status} />{reason && <span className="wrap-anywhere">Reason: {reason}</span>}</p>
      {site.site_status === 'proposed' && <Notice ok>{site.proposed?.reason ? `Proposed: ${site.proposed.reason}. ` : ''}A Project Manager decides about this site.</Notice>}
      {own && <p className="text-ink"><RecordState record={own} sending={sending} /></p>}
      <Notice>{own?.problem?.message}</Notice>
      <Block title="Samples" aside={<span className="tabular-nums text-ink">{taken.length} of {Math.max(points.length, taken.length)}</span>}>
        {samples.length + open.length > 0 ? (
          <Rows>
            {samples.map((s) => (
              <Row key={s.ref} to={samplePath(visitId, s.ref)} title={sampleTitle(s)}>
                <span className="block">{[s.sample_type && typeName(s.sample_type), s.qc_kind !== 'normal' && labelOf(view.options.qc_kinds.map((k) => [k.value, k.label]), s.qc_kind), s.field_code && `field ID ${s.field_code}`].filter(Boolean).join(', ') || 'Not filled in yet'}</span>
                {s.status === 'planned' ? <span className="block">Planned, not collected</span> : <RecordState record={store.sampleRecord(visitId, s.ref)} sending={sending} />}
                {s.collected_at && s.received_at && <span className="block">Collected {at(s.collected_at)}, received by the server {at(s.received_at)}</span>}
              </Row>
            ))}
            {writable && open.map((p) => <Row key={p.id} onClick={collect} title={`Planned sample ${p.label}`}><span className="block">Not collected yet</span></Row>)}
          </Rows>
        ) : <p className="text-ink">No sample is planned here.</p>}
        {writable && !left && <button type="button" className={SIDE} onClick={collect}><Plus className="h-5 w-5" aria-hidden="true" /> {points.length ? 'Add an unplanned sample' : 'Collect a sample'}</button>}
        {writable && left > 0 && status !== 'done' && <button type="button" className={SIDE} onClick={finish}><Check className="h-5 w-5" aria-hidden="true" /> Done without the other samples</button>}
      </Block>
      {(site.planned_depths || site.directions) && <Block title="About the site">{site.planned_depths && <p className="text-ink">Planned depth: {site.planned_depths}</p>}{site.directions && <p className="whitespace-pre-wrap text-ink wrap-anywhere">{site.directions}</p>}</Block>}
      {site.latitude !== null && (
        <div className="space-y-2">
          <a className={SIDE} href={directionsUrl(site)} target="_blank" rel="noreferrer"><Navigation className="h-5 w-5" aria-hidden="true" /> Open directions</a>
          <p className="text-ink">This gives the coordinates of the site ({site.latitude.toFixed(5)}, {site.longitude.toFixed(5)}) to the map app of your phone.</p>
        </div>
      )}
      <Block title="Photos"><Photos visitId={visitId} view={view} about={{ site }} writable={writable} first="site_overview" /></Block>
      <Block title="Notes"><Notes visitId={visitId} view={view} about={{ site }} writable={writable} locked={locked} /></Block>
      {writable && (isDone(site)
        ? <button type="button" className={SIDE} onClick={() => mark('in_progress')}><RotateCcw className="h-5 w-5" aria-hidden="true" /> Open this site again</button>
        : <button type="button" className={SIDE} onClick={() => setSkip(true)}><SkipForward className="h-5 w-5" aria-hidden="true" /> Skip this site</button>)}
      {skip && <ConfirmDialog title="Skip this site?" consequences={['The team sees the reason. You can open the site again until the record is signed.']} confirmLabel="Skip the site" reason="required" onConfirm={async ({ reason: why }) => { await mark('skipped', why); setSkip(false); navigate(visitPath(visitId)) }} onClose={() => setSkip(false)} />}
    </Screen>
  )
}
